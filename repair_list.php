<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('marketing', 'akuntan', 'gudang');

$pdo    = db();
$action = input('action', 'list');
$id     = input_int('id');

/** Kembalikan status repair list ke Menunggu bila sebelumnya sudah diputuskan. */
function rl_reset_persetujuan(int $idRl): void
{
    db()->prepare("UPDATE repair_list SET status_persetujuan = 'Menunggu'
                    WHERE id_repair_list = ? AND status_persetujuan <> 'Menunggu'")
        ->execute([$idRl]);
}

/** Total barang keluar (dalam satuan material) untuk satu repair list. */
function rl_total_keluar(int $idRl): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM barang_keluar WHERE id_repair_list = ?');
    $st->execute([$idRl]);
    return (int)$st->fetchColumn();
}

// ------------------------------------------------------- simpan header RL
if ($action === 'save') {
    require_post();
    csrf_check();

    $idProyek = input_int('id_proyek');
    $tgl      = input('tgl_dibuat', date('Y-m-d'));
    $nomorRab = input('nomor_rab');
    $tipe     = input('tipe', 'utama');   // utama | tambahan
    $alasan   = input('alasan_tambahan');

    $errors = [];
    if (!$idProyek) $errors[] = 'Proyek wajib dipilih.';
    if ($tipe === 'utama' && !$nomorRab) $nomorRab = nomor_rab_berikut();
    if ($tipe === 'tambahan' && !$alasan) $errors[] = 'Alasan tambahan wajib diisi.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id, 'proyek' => $idProyek]));
    }

    try {
        $pdo->beginTransaction();
        if ($id) {
            // Status persetujuan tidak lagi diambil dari form; ia hanya berubah
            // lewat aksi approve/reject, atau kembali ke Menunggu bila isinya diubah.
            $pdo->prepare('UPDATE repair_list SET tgl_dibuat=?, id_proyek=? WHERE id_repair_list=?')
                ->execute([$tgl, $idProyek, $id]);
            if ($tipe === 'utama') {
                $pdo->prepare('DELETE FROM repair_list_tambahan WHERE id_repair_list = ?')->execute([$id]);
                $pdo->prepare(
                    'INSERT INTO repair_list_utama (id_repair_list, nomor_rab) VALUES (?,?)
                     ON CONFLICT (id_repair_list) DO UPDATE SET nomor_rab = EXCLUDED.nomor_rab'
                )->execute([$id, $nomorRab]);
            } else {
                $pdo->prepare('DELETE FROM repair_list_utama WHERE id_repair_list = ?')->execute([$id]);
                $pdo->prepare(
                    'INSERT INTO repair_list_tambahan (id_repair_list, no_tambahan, alasan_tambahan) VALUES (?,1,?)
                     ON CONFLICT (id_repair_list) DO UPDATE SET alasan_tambahan = EXCLUDED.alasan_tambahan'
                )->execute([$id, $alasan]);
            }
            rl_reset_persetujuan($id);
            $pdo->commit();
            flash('Repair list berhasil diperbarui. Status persetujuan kembali ke Menunggu.');
            redirect(self_url() . '?action=detail&id=' . $id);
        }

        $pdo->prepare("INSERT INTO repair_list (tgl_dibuat, status_persetujuan, id_proyek) VALUES (?, 'Menunggu', ?)")
            ->execute([$tgl, $idProyek]);
        $newId = (int)$pdo->lastInsertId('repair_list_id_repair_list_seq');

        if ($tipe === 'utama') {
            $pdo->prepare('INSERT INTO repair_list_utama (id_repair_list, nomor_rab) VALUES (?,?)')
                ->execute([$newId, $nomorRab]);
        } else {
            $pdo->prepare('INSERT INTO repair_list_tambahan (id_repair_list, no_tambahan, alasan_tambahan) VALUES (?,1,?)')
                ->execute([$newId, $alasan]);
        }
        $pdo->commit();
        flash('Repair list berhasil dibuat. Tambahkan item di bawah.');
        redirect(self_url() . '?action=detail&id=' . $newId);
    } catch (PDOException $ex) {
        $pdo->rollBack();
        flash($ex->getCode() === '23505'
            ? 'Nomor RAB sudah dipakai. Gunakan nomor lain.'
            : 'Gagal menyimpan: ' . $ex->getMessage(), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }
}

// ------------------------------------------------- setujui / tolak (manajer)
if ($action === 'approve' || $action === 'reject') {
    require_post();
    csrf_check();
    require_role('manajer');

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT status_persetujuan FROM repair_list WHERE id_repair_list = ? FOR UPDATE');
        $st->execute([$id]);
        $statusLama = $st->fetchColumn();
        if ($statusLama === false) throw new RuntimeException('Repair list tidak ditemukan.');

        if ($action === 'approve') {
            $jml = $pdo->prepare('SELECT COUNT(*) FROM detail_repair_list WHERE id_repair_list = ?');
            $jml->execute([$id]);
            if ((int)$jml->fetchColumn() === 0) {
                throw new RuntimeException('Tidak bisa disetujui: repair list belum punya item.');
            }
            $pdo->prepare("UPDATE repair_list SET status_persetujuan = 'Disetujui' WHERE id_repair_list = ?")
                ->execute([$id]);
            flash('Repair list disetujui.');
        } else {
            // Peringatan, bukan larangan: manajer tetap berwenang mencabut
            // persetujuan, tapi harus tahu stoknya tidak ikut kembali.
            $pdo->prepare("UPDATE repair_list SET status_persetujuan = 'Ditolak' WHERE id_repair_list = ?")
                ->execute([$id]);
            $keluar = rl_total_keluar($id);
            flash($keluar > 0
                ? "Repair list ditolak. Catatan: sudah ada $keluar transaksi barang keluar untuk RAB ini; stoknya tidak dikembalikan."
                : 'Repair list ditolak.');
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $id);
}

// --------------------------------------------------------- tambah/edit item
if ($action === 'save_item') {
    require_post();
    csrf_check();

    $rl      = input_int('id_repair_list');
    $noItem  = input_int('no_item');
    $jenis   = input('jenis_item');
    $jumlah  = input_num('jumlah_diminta');
    $material= input_int('id_material') ?: null;
    $jasa    = input_int('id_jasa') ?: null;

    $errors = [];
    if (!$rl) $errors[] = 'Repair list tidak valid.';
    if (!in_array($jenis, ['Material', 'Jasa'], true)) $errors[] = 'Jenis item tidak valid.';
    if ($jumlah <= 0) $errors[] = 'Jumlah harus lebih dari 0.';
    if ($jenis === 'Material' && !$material) $errors[] = 'Material wajib dipilih.';
    if ($jenis === 'Jasa' && !$jasa) $errors[] = 'Jasa wajib dipilih.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?action=detail&id=' . $rl);
    }

    try {
        if ($noItem) {
            $pdo->prepare(
                'UPDATE detail_repair_list SET jenis_item=?, jumlah_diminta=?, id_material=?, id_jasa=?
                  WHERE id_repair_list=? AND no_item=?'
            )->execute([$jenis, $jumlah, $jenis === 'Material' ? $material : null,
                        $jenis === 'Jasa' ? $jasa : null, $rl, $noItem]);
            flash('Item berhasil diperbarui.');
        } else {
            $next = $pdo->prepare('SELECT COALESCE(MAX(no_item),0)+1 FROM detail_repair_list WHERE id_repair_list = ?');
            $next->execute([$rl]);
            $pdo->prepare(
                'INSERT INTO detail_repair_list (id_repair_list, no_item, jenis_item, jumlah_diminta, id_material, id_jasa)
                 VALUES (?,?,?,?,?,?)'
            )->execute([$rl, (int)$next->fetchColumn(), $jenis, $jumlah,
                        $jenis === 'Material' ? $material : null,
                        $jenis === 'Jasa' ? $jasa : null]);
            flash('Item berhasil ditambahkan.');
        }
    } catch (PDOException $ex) {
        flash('Gagal menyimpan item: ' . $ex->getMessage(), 'error');
    }
    // Perubahan item membatalkan persetujuan sebelumnya.
    rl_reset_persetujuan($rl);
    redirect(self_url() . '?action=detail&id=' . $rl);
}

// ------------------------------------------------------------- hapus item
if ($action === 'delete_item') {
    require_post();
    csrf_check();
    $rl = input_int('id_repair_list');
    try {
        $pdo->prepare('DELETE FROM detail_repair_list WHERE id_repair_list=? AND no_item=?')
            ->execute([$rl, input_int('no_item')]);
        flash('Item berhasil dihapus. Status persetujuan kembali ke Menunggu.');
        rl_reset_persetujuan($rl);
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23503'
            ? 'Item tidak bisa dihapus: sudah dipakai di barang keluar.'
            : 'Gagal menghapus item: ' . $ex->getMessage(), 'error');
    }
    rl_reset_persetujuan($rl);
    redirect(self_url() . '?action=detail&id=' . $rl);
}

// ------------------------------------------------------------ hapus header
if ($action === 'delete') {
    require_post();
    csrf_check();
    try {
        $pdo->prepare('DELETE FROM repair_list WHERE id_repair_list = ?')->execute([$id]);
        flash('Repair list berhasil dihapus.');
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23503'
            ? 'Tidak bisa dihapus: repair list masih dipakai pembelian / barang keluar.'
            : 'Gagal menghapus: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url());
}

// ------------------------------------------------------------------ detail
if ($action === 'detail' && $id) {
    $st = $pdo->prepare(
        'SELECT r.*, p.nama_kapal, u.nomor_rab, t.alasan_tambahan
           FROM repair_list r
           JOIN proyek p ON p.id_proyek = r.id_proyek
           LEFT JOIN repair_list_utama u ON u.id_repair_list = r.id_repair_list
           LEFT JOIN repair_list_tambahan t ON t.id_repair_list = r.id_repair_list
          WHERE r.id_repair_list = ?'
    );
    $st->execute([$id]);
    $rl = $st->fetch();
    if (!$rl) { flash('Repair list tidak ditemukan.', 'error'); redirect(self_url()); }

    $items = $pdo->prepare(
        'SELECT d.*, m.nama_material, m.satuan AS satuan_material, m.harga_satuan_terkini,
                j.nama_jasa, j.satuan AS satuan_jasa, j.tarif_standar
           FROM detail_repair_list d
           LEFT JOIN material m ON m.id_material = d.id_material
           LEFT JOIN jasa_pekerjaan j ON j.id_jasa = d.id_jasa
          WHERE d.id_repair_list = ? ORDER BY d.no_item'
    );
    $items->execute([$id]);
    $items = $items->fetchAll();

    $materials = options_from('SELECT id_material, nama_material FROM material ORDER BY nama_material', 'id_material', 'nama_material');
    $jasas     = options_from('SELECT id_jasa, nama_jasa FROM jasa_pekerjaan ORDER BY nama_jasa', 'id_jasa', 'nama_jasa');

    $editItem = null;
    $editNo   = input_int('item');
    if ($editNo) {
        foreach ($items as $it) { if ((int)$it['no_item'] === $editNo) $editItem = $it; }
    }
    $rlKeluar = rl_total_keluar($id);

    $page_title = 'Repair List #' . $id;
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <div class="grid grid--4">
      <div class="card"><div class="card__label">Proyek</div><div style="font-size:16px;font-weight:600"><?= e($rl['nama_kapal']) ?></div></div>
      <div class="card"><div class="card__label">No RAB</div><div style="font-size:16px;font-weight:600"><?= e($rl['nomor_rab'] ?: '-') ?></div></div>
      <div class="card"><div class="card__label">Tgl Dibuat</div><div style="font-size:16px;font-weight:600"><?= tanggal($rl['tgl_dibuat']) ?></div></div>
      <div class="card"><div class="card__label">Persetujuan</div><div style="margin-top:4px"><?= badge_status($rl['status_persetujuan']) ?></div></div>
    </div>

    <?php if ($rl['alasan_tambahan']): ?>
      <div class="alert alert--info" style="margin-top:16px">
        <strong>Repair list tambahan:</strong> <?= e($rl['alasan_tambahan']) ?>
      </div>
    <?php endif; ?>

    <div class="section-head"><h2>Detail Item (<?= count($items) ?>)</h2></div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th class="num">#</th><th>Jenis</th><th>Item</th><th class="num">Jumlah</th>
              <th>Satuan</th><th class="num">Harga Acuan</th><th class="num">Subtotal</th><th class="num">Aksi</th></tr>
        </thead>
        <tbody>
          <?php if (!$items): ?><tr><td colspan="8" class="empty">Belum ada item.</td></tr><?php endif; ?>
          <?php $total = 0; foreach ($items as $it):
              $harga = (float)($it['jenis_item'] === 'Material' ? $it['harga_satuan_terkini'] : $it['tarif_standar']);
              $sub   = $harga * (float)$it['jumlah_diminta'];
              $total += $sub; ?>
            <tr>
              <td class="num muted"><?= (int)$it['no_item'] ?></td>
              <td><span class="badge <?= $it['jenis_item'] === 'Material' ? 'badge--accent' : '' ?>"><?= e($it['jenis_item']) ?></span></td>
              <td><?= e($it['jenis_item'] === 'Material' ? $it['nama_material'] : $it['nama_jasa']) ?></td>
              <td class="num"><?= (float)$it['jumlah_diminta'] ?></td>
              <td class="muted"><?= e($it['jenis_item'] === 'Material' ? $it['satuan_material'] : $it['satuan_jasa']) ?></td>
              <td class="num"><?= rupiah($harga) ?></td>
              <td class="num"><?= rupiah($sub) ?></td>
              <td class="actions">
                <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= $id ?>&amp;item=<?= (int)$it['no_item'] ?>">Ubah</a>
                <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus item ini?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_item">
                  <input type="hidden" name="id_repair_list" value="<?= $id ?>">
                  <input type="hidden" name="no_item" value="<?= (int)$it['no_item'] ?>">
                  <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if ($items): ?>
          <tfoot>
            <tr><td colspan="6" style="text-align:right;font-weight:600">Total estimasi</td>
                <td class="num" style="font-weight:700"><?= rupiah($total) ?></td><td></td></tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>

    <div class="section-head"><h2><?= $editItem ? 'Ubah Item #' . (int)$editItem['no_item'] : 'Tambah Item' ?></h2></div>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_item">
      <input type="hidden" name="id_repair_list" value="<?= $id ?>">
      <input type="hidden" name="no_item" value="<?= $editItem ? (int)$editItem['no_item'] : 0 ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="jenis_item">Jenis Item *</label>
            <select id="jenis_item" name="jenis_item" required onchange="toggleJenis(this.value)">
              <option value="Material" <?= ($editItem['jenis_item'] ?? '') === 'Material' ? 'selected' : '' ?>>Material</option>
              <option value="Jasa" <?= ($editItem['jenis_item'] ?? '') === 'Jasa' ? 'selected' : '' ?>>Jasa</option>
            </select>
          </div>
          <div class="field">
            <label for="jumlah_diminta">Jumlah Diminta *</label>
            <input id="jumlah_diminta" name="jumlah_diminta" type="number" step="0.01" min="0.01" required
                   value="<?= e($editItem['jumlah_diminta'] ?? '') ?>">
          </div>
          <div class="field" id="wrap_material">
            <label for="id_material">Material</label>
            <select id="id_material" name="id_material">
              <?php foreach ($materials as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($editItem['id_material'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field" id="wrap_jasa">
            <label for="id_jasa">Jasa</label>
            <select id="id_jasa" name="id_jasa">
              <?php foreach ($jasas as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($editItem['id_jasa'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit"><?= $editItem ? 'Simpan Perubahan' : 'Tambah Item' ?></button>
          <?php if ($editItem): ?><a class="btn" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= $id ?>">Batal Ubah</a><?php endif; ?>
        </div>
      </div>
    </form>

    <div class="form-actions">
      <a class="btn" href="<?= url('repair_list.php') ?>">Kembali</a>
      <?php if (can_open('proyek.php')): ?>
        <a class="btn" href="<?= url('proyek.php') . '?action=detail&amp;id=' . (int)$rl['id_proyek'] ?>">Lihat Proyek</a>
      <?php endif; ?>
      <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= $id ?>">Ubah Header</a>

      <?php if (can('manajer') && $rl['status_persetujuan'] !== 'Disetujui'): ?>
        <form method="post" action="<?= e(self_url()) ?>" style="display:inline"
              data-confirm="Setujui repair list ini? Setelah disetujui, stok gudang bisa dikeluarkan untuk RAB ini.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="approve">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn--primary" type="submit" id="btn-approve">Setujui</button>
        </form>
      <?php endif; ?>
      <?php if (can('manajer') && $rl['status_persetujuan'] !== 'Ditolak'): ?>
        <form method="post" action="<?= e(self_url()) ?>" style="display:inline"
              data-confirm="<?= $rlKeluar > 0
                  ? 'RAB ini sudah punya ' . $rlKeluar . ' transaksi barang keluar. Menolak TIDAK mengembalikan stok. Tetap tolak?'
                  : 'Tolak repair list ini?' ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reject">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn--danger" type="submit">Tolak</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($rlKeluar > 0 && $rl['status_persetujuan'] === 'Disetujui'): ?>
      <div class="alert alert--info" style="margin-top:14px">
        RAB ini sudah punya <strong><?= $rlKeluar ?> transaksi barang keluar</strong>.
        Membatalkan persetujuan tidak mengembalikan stok yang sudah keluar.
      </div>
    <?php endif; ?>

    <script>
      function toggleJenis(v) {
        document.getElementById('wrap_material').style.display = v === 'Material' ? '' : 'none';
        document.getElementById('wrap_jasa').style.display = v === 'Jasa' ? '' : 'none';
      }
      toggleJenis(document.getElementById('jenis_item').value);
    </script>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------- form header
if ($action === 'new' || $action === 'edit') {
    $row = ['tgl_dibuat' => date('Y-m-d'), 'id_proyek' => input_int('proyek')];
    $tipe = 'utama';
    if ($action === 'edit' && $id) {
        $st = $pdo->prepare(
            'SELECT r.*, u.nomor_rab, t.alasan_tambahan
               FROM repair_list r
               LEFT JOIN repair_list_utama u ON u.id_repair_list = r.id_repair_list
               LEFT JOIN repair_list_tambahan t ON t.id_repair_list = r.id_repair_list
              WHERE r.id_repair_list = ?'
        );
        $st->execute([$id]);
        $row = $st->fetch() ?: $row;
        $tipe = $row['alasan_tambahan'] ? 'tambahan' : 'utama';
    }

    $proyeks = options_from('SELECT id_proyek, nama_kapal FROM proyek ORDER BY id_proyek DESC', 'id_proyek', 'nama_kapal');
    $nomorRabOtomatis = nomor_rab_berikut();

    $page_title = ($action === 'edit' ? 'Ubah' : 'Tambah') . ' Repair List';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="id_proyek">Proyek *</label>
            <select id="id_proyek" name="id_proyek" required>
              <?php foreach ($proyeks as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_proyek'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="tgl_dibuat">Tanggal Dibuat *</label>
            <input id="tgl_dibuat" name="tgl_dibuat" type="date" required value="<?= e($row['tgl_dibuat'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="tipe">Tipe Repair List *</label>
            <select id="tipe" name="tipe" required onchange="toggleTipe(this.value)">
              <option value="utama" <?= $tipe === 'utama' ? 'selected' : '' ?>>Utama (nomor RAB)</option>
              <option value="tambahan" <?= $tipe === 'tambahan' ? 'selected' : '' ?>>Tambahan (alasan)</option>
            </select>
            <span class="hint">Status persetujuan diatur manajer lewat tombol Setujui/Tolak, bukan di form ini.</span>
          </div>
          <div class="field field--full" id="wrap_rab">
            <label for="nomor_rab">Nomor RAB</label>
            <input id="nomor_rab" name="nomor_rab" type="text" maxlength="30"
                   placeholder="<?= e($nomorRabOtomatis) ?>"
                   value="<?= e($row['nomor_rab'] ?? '') ?>">
            <span class="hint">Kosongkan untuk memakai nomor otomatis <strong><?= e($nomorRabOtomatis) ?></strong>.</span>
          </div>
          <div class="field field--full" id="wrap_alasan">
            <label for="alasan_tambahan">Alasan Tambahan</label>
            <textarea id="alasan_tambahan" name="alasan_tambahan" maxlength="255"><?= e($row['alasan_tambahan'] ?? '') ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Simpan</button>
          <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
        </div>
      </div>
    </form>
    <script>
      function toggleTipe(v) {
        document.getElementById('wrap_rab').style.display = v === 'utama' ? '' : 'none';
        document.getElementById('wrap_alasan').style.display = v === 'tambahan' ? '' : 'none';
      }
      toggleTipe(document.getElementById('tipe').value);
    </script>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------------- daftar
$rows = $pdo->query(
    "SELECT r.*, p.nama_kapal, u.nomor_rab, t.alasan_tambahan,
            (SELECT COUNT(*) FROM detail_repair_list d WHERE d.id_repair_list = r.id_repair_list) AS jumlah_item
       FROM repair_list r
       JOIN proyek p ON p.id_proyek = r.id_proyek
       LEFT JOIN repair_list_utama u ON u.id_repair_list = r.id_repair_list
       LEFT JOIN repair_list_tambahan t ON t.id_repair_list = r.id_repair_list
      ORDER BY r.id_repair_list DESC"
)->fetchAll();

$page_title = 'Repair List';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2><?= count($rows) ?> repair list</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Tambah Repair List</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>ID</th><th>Proyek</th><th>Tipe</th><th>Tgl</th><th class="num">Item</th><th>Persetujuan</th><th class="num">Aksi</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="7" class="empty">Belum ada repair list.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="muted">#<?= (int)$r['id_repair_list'] ?></td>
          <td><strong><?= e($r['nama_kapal']) ?></strong></td>
          <td>
            <?php if ($r['alasan_tambahan']): ?>
              <span class="badge badge--warn">Tambahan</span>
            <?php else: ?>
              <span class="badge">Utama</span>
              <div class="muted" style="font-size:11.5px"><?= e($r['nomor_rab'] ?: '-') ?></div>
            <?php endif; ?>
          </td>
          <td class="muted"><?= tanggal($r['tgl_dibuat']) ?></td>
          <td class="num"><?= (int)$r['jumlah_item'] ?></td>
          <td><?= badge_status($r['status_persetujuan']) ?></td>
          <td class="actions">
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= (int)$r['id_repair_list'] ?>">Buka</a>
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= (int)$r['id_repair_list'] ?>">Ubah</a>
            <?php if (can('manajer') && $r['status_persetujuan'] === 'Menunggu'): ?>
              <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Setujui repair list ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= (int)$r['id_repair_list'] ?>">
                <button class="btn btn--sm btn--primary" type="submit">Setujui</button>
              </form>
            <?php endif; ?>
            <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus repair list ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id_repair_list'] ?>">
              <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
