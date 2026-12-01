<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('marketing', 'akuntan');

$pdo     = db();
$action  = input('action', 'list');
$id      = input_int('id');
$STATUS  = ['Diminta', 'Berjalan', 'Selesai', 'Ditagih'];

/** Catat perubahan status ke riwayat_status_proyek. */
function catat_riwayat(int $idProyek, string $status): void
{
    $st = db()->prepare(
        'INSERT INTO riwayat_status_proyek (id_proyek, no_urut, status_baru)
         SELECT ?, COALESCE(MAX(no_urut), 0) + 1, ? FROM riwayat_status_proyek WHERE id_proyek = ?'
    );
    $st->execute([$idProyek, $status, $idProyek]);
}

// ------------------------------------------------------------------ simpan
if ($action === 'save') {
    require_post();
    csrf_check();

    $data = [
        'nama_kapal'        => input('nama_kapal'),
        'lokasi_dock'       => input('lokasi_dock') ?: null,
        'tgl_permintaan'    => input('tgl_permintaan'),
        'status_proyek'     => input('status_proyek', 'Diminta'),
        'id_customer'       => input_int('id_customer'),
        'id_staf_marketing' => input_int('id_staf_marketing'),
    ];

    $errors = [];
    if (!$data['nama_kapal'])        $errors[] = 'Nama kapal wajib diisi.';
    if (!$data['tgl_permintaan'])    $errors[] = 'Tanggal permintaan wajib diisi.';
    if (!$data['id_customer'])       $errors[] = 'Customer wajib dipilih.';
    if (!$data['id_staf_marketing']) $errors[] = 'Staf marketing wajib dipilih.';
    if (!in_array($data['status_proyek'], $STATUS, true)) $errors[] = 'Status tidak valid.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }

    // Transisi status tidak boleh melompat, dan dua transisi butuh syarat data.
    if ($id) {
        $cek = $pdo->prepare('SELECT status_proyek FROM proyek WHERE id_proyek = ?');
        $cek->execute([$id]);
        $statusLama = $cek->fetchColumn();
        $baru = $data['status_proyek'];

        if ($statusLama !== false && $statusLama !== $baru) {
            $urutan = array_search($statusLama, $STATUS, true);
            $tujuan = array_search($baru, $STATUS, true);

            if ($tujuan !== $urutan + 1 && $tujuan !== $urutan) {
                flash("Status tidak bisa dilompati: dari $statusLama ke $baru.", 'error');
                redirect(self_url() . '?action=edit&id=' . $id);
            }
            if ($baru === 'Berjalan') {
                $n = $pdo->prepare("SELECT COUNT(*) FROM repair_list
                                     WHERE id_proyek = ? AND status_persetujuan = 'Disetujui'");
                $n->execute([$id]);
                if ((int)$n->fetchColumn() === 0) {
                    flash('Proyek belum bisa Berjalan: belum ada repair list yang disetujui manajer.', 'error');
                    redirect(self_url() . '?action=edit&id=' . $id);
                }
            }
            if ($baru === 'Ditagih') {
                $n = $pdo->prepare('SELECT COUNT(*) FROM invoice WHERE id_proyek = ?');
                $n->execute([$id]);
                if ((int)$n->fetchColumn() === 0) {
                    flash('Proyek belum bisa Ditagih: belum ada invoice.', 'error');
                    redirect(self_url() . '?action=edit&id=' . $id);
                }
            }
        }
    }

    try {
        $pdo->beginTransaction();

        if ($id) {
            $old = $pdo->prepare('SELECT status_proyek FROM proyek WHERE id_proyek = ?');
            $old->execute([$id]);
            $statusLama = $old->fetchColumn();

            $pdo->prepare(
                'UPDATE proyek SET nama_kapal=?, lokasi_dock=?, tgl_permintaan=?,
                        status_proyek=?, id_customer=?, id_staf_marketing=? WHERE id_proyek=?'
            )->execute([...array_values($data), $id]);

            if ($statusLama !== $data['status_proyek']) {
                catat_riwayat($id, $data['status_proyek']);
            }
            flash('Proyek berhasil diperbarui.');
        } else {
            $pdo->prepare(
                'INSERT INTO proyek (nama_kapal, lokasi_dock, tgl_permintaan, status_proyek, id_customer, id_staf_marketing)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute(array_values($data));
            catat_riwayat((int)$pdo->lastInsertId('proyek_id_proyek_seq'), $data['status_proyek']);
            flash('Proyek berhasil ditambahkan.');
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        flash('Gagal menyimpan: ' . $ex->getMessage(), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }
    redirect(self_url());
}

// ------------------------------------------------------------------ hapus
if ($action === 'delete') {
    require_post();
    csrf_check();
    try {
        $pdo->prepare('DELETE FROM proyek WHERE id_proyek = ?')->execute([$id]);
        flash('Proyek berhasil dihapus.');
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23503'
            ? 'Tidak bisa dihapus: proyek masih punya repair list / HPP / invoice.'
            : 'Gagal menghapus: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url());
}

// ------------------------------------------------------------------ detail
if ($action === 'detail' && $id) {
    $st = $pdo->prepare(
        'SELECT p.*, c.nama_customer, s.nama AS marketing
           FROM proyek p JOIN customer c ON c.id_customer = p.id_customer
           JOIN staf s ON s.id_staf = p.id_staf_marketing WHERE p.id_proyek = ?'
    );
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) { flash('Proyek tidak ditemukan.', 'error'); redirect(self_url()); }

    $riwayat = $pdo->prepare('SELECT * FROM riwayat_status_proyek WHERE id_proyek = ? ORDER BY no_urut');
    $riwayat->execute([$id]);
    $riwayat = $riwayat->fetchAll();

    $rl = $pdo->prepare(
        'SELECT r.*, u.nomor_rab,
                (SELECT COUNT(*) FROM detail_repair_list d WHERE d.id_repair_list = r.id_repair_list) AS jumlah_item
           FROM repair_list r LEFT JOIN repair_list_utama u ON u.id_repair_list = r.id_repair_list
          WHERE r.id_proyek = ? ORDER BY r.id_repair_list'
    );
    $rl->execute([$id]);
    $rl = $rl->fetchAll();

    $hpp = $pdo->prepare('SELECT * FROM hpp WHERE id_proyek = ? ORDER BY versi DESC');
    $hpp->execute([$id]);
    $hpp = $hpp->fetchAll();

    $page_title = 'Proyek · ' . $p['nama_kapal'];
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <div class="grid grid--4">
      <div class="card"><div class="card__label">Customer</div><div style="font-size:16px;font-weight:600"><?= e($p['nama_customer']) ?></div></div>
      <div class="card"><div class="card__label">Marketing</div><div style="font-size:16px;font-weight:600"><?= e($p['marketing']) ?></div></div>
      <div class="card"><div class="card__label">Lokasi Dock</div><div style="font-size:16px;font-weight:600"><?= e($p['lokasi_dock'] ?: '-') ?></div></div>
      <div class="card"><div class="card__label">Status</div><div style="margin-top:4px"><?= badge_status($p['status_proyek']) ?></div></div>
    </div>

    <div class="section-head"><h2>Repair List</h2><div class="section-head__spacer"></div>
      <?php if (can_open('repair_list.php')): ?>
        <a class="btn btn--sm" href="<?= url('repair_list.php') . '?action=new&amp;proyek=' . $id ?>">Tambah Repair List</a>
      <?php endif; ?></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>ID</th><th>No RAB</th><th>Tgl Dibuat</th><th class="num">Item</th><th>Persetujuan</th><th class="num">Aksi</th></tr></thead>
        <tbody>
          <?php if (!$rl): ?><tr><td colspan="6" class="empty">Belum ada repair list.</td></tr><?php endif; ?>
          <?php foreach ($rl as $r): ?>
            <tr>
              <td class="muted">#<?= (int)$r['id_repair_list'] ?></td>
              <td><?= e($r['nomor_rab'] ?: '-') ?></td>
              <td><?= tanggal($r['tgl_dibuat']) ?></td>
              <td class="num"><?= (int)$r['jumlah_item'] ?></td>
              <td><?= badge_status($r['status_persetujuan']) ?></td>
              <td class="actions">
                <?php if (can_open('repair_list.php')): ?>
                  <a class="btn btn--sm" href="<?= url('repair_list.php') . '?action=detail&amp;id=' . (int)$r['id_repair_list'] ?>">Buka</a>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="grid grid--2" style="margin-top:26px">
      <div>
        <div class="section-head"><h2>Riwayat Status</h2></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th class="num">#</th><th>Status</th><th>Waktu</th></tr></thead>
            <tbody>
              <?php if (!$riwayat): ?><tr><td colspan="3" class="empty">Belum ada riwayat.</td></tr><?php endif; ?>
              <?php foreach ($riwayat as $r): ?>
                <tr>
                  <td class="num muted"><?= (int)$r['no_urut'] ?></td>
                  <td><?= badge_status($r['status_baru']) ?></td>
                  <td class="muted"><?= e(date('d M Y H:i', strtotime($r['tgl_perubahan']))) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php if (can_open('hpp.php')): ?>
      <div>
        <div class="section-head"><h2>Versi HPP</h2><div class="section-head__spacer"></div>
          <a class="btn btn--sm" href="<?= url('hpp.php') . '?action=new&amp;proyek=' . $id ?>">Hitung HPP</a></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th class="num">Versi</th><th class="num">Total HPP</th><th>Status</th><th class="num">Aksi</th></tr></thead>
            <tbody>
              <?php if (!$hpp): ?><tr><td colspan="4" class="empty">Belum ada HPP.</td></tr><?php endif; ?>
              <?php foreach ($hpp as $h): ?>
                <tr>
                  <td class="num"><?= (int)$h['versi'] ?></td>
                  <td class="num"><?= rupiah($h['total_hpp']) ?></td>
                  <td><?= badge_status($h['status_hpp']) ?></td>
                  <td class="actions"><a class="btn btn--sm" href="<?= url('hpp.php') . '?action=detail&amp;proyek=' . $id . '&amp;versi=' . (int)$h['versi'] ?>">Buka</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div class="form-actions">
      <a class="btn" href="<?= e(self_url()) ?>">Kembali</a>
      <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= $id ?>">Ubah Proyek</a>
    </div>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------ form tambah/edit
if ($action === 'new' || $action === 'edit') {
    $row = ['status_proyek' => 'Diminta', 'tgl_permintaan' => date('Y-m-d')];
    if ($action === 'edit' && $id) {
        $st = $pdo->prepare('SELECT * FROM proyek WHERE id_proyek = ?');
        $st->execute([$id]);
        $row = $st->fetch() ?: $row;
    }

    $customers = options_from('SELECT id_customer, nama_customer FROM customer ORDER BY nama_customer', 'id_customer', 'nama_customer');
    $marketing = options_from("SELECT id_staf, nama FROM staf WHERE divisi = 'Marketing' ORDER BY nama", 'id_staf', 'nama');

    $page_title = ($action === 'edit' ? 'Ubah' : 'Tambah') . ' Proyek';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="nama_kapal">Nama Kapal *</label>
            <input id="nama_kapal" name="nama_kapal" type="text" required maxlength="100" value="<?= e($row['nama_kapal'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="lokasi_dock">Lokasi Dock</label>
            <input id="lokasi_dock" name="lokasi_dock" type="text" maxlength="100" value="<?= e($row['lokasi_dock'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="tgl_permintaan">Tanggal Permintaan *</label>
            <input id="tgl_permintaan" name="tgl_permintaan" type="date" required value="<?= e($row['tgl_permintaan'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="status_proyek">Status *</label>
            <select id="status_proyek" name="status_proyek" required>
              <?php foreach ($STATUS as $s): ?>
                <option value="<?= e($s) ?>" <?= ($row['status_proyek'] ?? '') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Perubahan status otomatis tercatat di riwayat.</span>
          </div>
          <div class="field">
            <label for="id_customer">Customer *</label>
            <select id="id_customer" name="id_customer" required>
              <?php foreach ($customers as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_customer'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="id_staf_marketing">Staf Marketing *</label>
            <select id="id_staf_marketing" name="id_staf_marketing" required>
              <?php foreach ($marketing as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_staf_marketing'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Simpan</button>
          <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
        </div>
      </div>
    </form>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------------- daftar
$rows = $pdo->query(
    "SELECT p.*, c.nama_customer, s.nama AS marketing,
            (SELECT COUNT(*) FROM repair_list r WHERE r.id_proyek = p.id_proyek) AS jumlah_rl
       FROM proyek p JOIN customer c ON c.id_customer = p.id_customer
       JOIN staf s ON s.id_staf = p.id_staf_marketing
      ORDER BY p.id_proyek DESC"
)->fetchAll();

$page_title = 'Proyek';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2><?= count($rows) ?> proyek</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Tambah Proyek</a>
</div>
<div class="table-wrap">
  <table>
    <thead>
      <tr><th>ID</th><th>Kapal</th><th>Customer</th><th>Marketing</th><th>Tgl Permintaan</th>
          <th class="num">Repair List</th><th>Status</th><th class="num">Aksi</th></tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada proyek.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="muted">#<?= (int)$r['id_proyek'] ?></td>
          <td><strong><?= e($r['nama_kapal']) ?></strong><div class="muted" style="font-size:11.5px"><?= e($r['lokasi_dock'] ?: '-') ?></div></td>
          <td><?= e($r['nama_customer']) ?></td>
          <td><?= e($r['marketing']) ?></td>
          <td class="muted"><?= tanggal($r['tgl_permintaan']) ?></td>
          <td class="num"><?= (int)$r['jumlah_rl'] ?></td>
          <td><?= badge_status($r['status_proyek']) ?></td>
          <td class="actions">
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= (int)$r['id_proyek'] ?>">Buka</a>
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= (int)$r['id_proyek'] ?>">Ubah</a>
            <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus proyek ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id_proyek'] ?>">
              <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
