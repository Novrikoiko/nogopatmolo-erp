<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('akuntan');

$pdo    = db();
$action = input('action', 'list');
$noInv  = input('id');                 // PK invoice = no_invoice (string)
$JENIS  = ['DP', 'Termin', 'Pelunasan'];
$BAYAR  = ['Belum Bayar', 'Sebagian', 'Lunas'];

// --------------------------------------------------------------- simpan
if ($action === 'save') {
    require_post();
    csrf_check();

    $data = [
        'no_invoice'    => input('no_invoice') ?: nomor_invoice_berikut(),
        'jenis_invoice' => input('jenis_invoice'),
        'tgl_terbit'    => input('tgl_terbit', date('Y-m-d')),
        'nominal'       => input_num('nominal'),
        'status_bayar'  => input('status_bayar', 'Belum Bayar'),
        'id_proyek'     => input_int('id_proyek'),
        'versi_hpp'     => input_int('versi_hpp'),
    ];
    $isEdit = input('is_edit') === '1';

    $errors = [];
    if (!$data['no_invoice'])  $errors[] = 'No invoice wajib diisi.';
    if (!in_array($data['jenis_invoice'], $JENIS, true)) $errors[] = 'Jenis invoice tidak valid.';
    if (!in_array($data['status_bayar'], $BAYAR, true))  $errors[] = 'Status bayar tidak valid.';
    if (!$data['id_proyek'] || !$data['versi_hpp'])      $errors[] = 'HPP (proyek + versi) wajib dipilih.';
    if ($data['nominal'] < 0)  $errors[] = 'Nominal tidak boleh negatif.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $isEdit ? 'edit' : 'new', 'id' => $noInv]));
    }

    try {
        // HPP yang dirujuk harus ada dan sudah Final.
        $cek = $pdo->prepare('SELECT status_hpp FROM hpp WHERE id_proyek=? AND versi=?');
        $cek->execute([$data['id_proyek'], $data['versi_hpp']]);
        $statusHpp = $cek->fetchColumn();
        if ($statusHpp === false) throw new RuntimeException('Kombinasi proyek + versi HPP tidak ditemukan.');
        if ($statusHpp !== 'Final') throw new RuntimeException('Invoice hanya boleh menagih HPP berstatus Final. Finalkan HPP-nya dulu.');

        if ($isEdit) {
            $pdo->prepare(
                'UPDATE invoice SET jenis_invoice=?, tgl_terbit=?, nominal=?, status_bayar=?,
                        id_proyek=?, versi_hpp=? WHERE no_invoice=?'
            )->execute([$data['jenis_invoice'], $data['tgl_terbit'], $data['nominal'],
                        $data['status_bayar'], $data['id_proyek'], $data['versi_hpp'], $noInv]);
            flash('Invoice berhasil diperbarui.');
        } else {
            $pdo->prepare(
                'INSERT INTO invoice (no_invoice, jenis_invoice, tgl_terbit, nominal, status_bayar, id_proyek, versi_hpp)
                 VALUES (?,?,?,?,?,?,?)'
            )->execute(array_values($data));
            flash('Invoice berhasil dibuat.');
        }
    } catch (PDOException $ex) {
        $msg = $ex->getCode() === '23505' ? 'No invoice sudah dipakai. Gunakan nomor lain.' : 'Gagal menyimpan: ' . $ex->getMessage();
        flash($msg, 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $isEdit ? 'edit' : 'new', 'id' => $noInv]));
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $isEdit ? 'edit' : 'new', 'id' => $noInv]));
    }
    redirect(self_url());
}

// ---------------------------------------------------- ubah status bayar
if ($action === 'bayar') {
    require_post();
    csrf_check();
    $status = input('status_bayar');
    if (!in_array($status, $BAYAR, true)) {
        flash('Status bayar tidak valid.', 'error');
    } else {
        $pdo->prepare('UPDATE invoice SET status_bayar=? WHERE no_invoice=?')->execute([$status, $noInv]);
        flash('Status pembayaran diperbarui menjadi ' . $status . '.');
    }
    redirect(self_url());
}

// ---------------------------------------------------------------- hapus
if ($action === 'delete') {
    require_post();
    csrf_check();
    $pdo->prepare('DELETE FROM invoice WHERE no_invoice=?')->execute([$noInv]);
    flash('Invoice berhasil dihapus.');
    redirect(self_url());
}

// ---------------------------------------------------------- form tambah/edit
if ($action === 'new' || $action === 'edit') {
    $row = [
        'tgl_terbit'   => date('Y-m-d'),
        'status_bayar' => 'Belum Bayar',
        'jenis_invoice'=> 'DP',
        'id_proyek'    => input_int('proyek'),
        'versi_hpp'    => input_int('versi'),
    ];
    $isEdit = false;
    if ($action === 'edit' && $noInv) {
        $st = $pdo->prepare('SELECT * FROM invoice WHERE no_invoice=?');
        $st->execute([$noInv]);
        $row = $st->fetch() ?: $row;
        $isEdit = true;
    }

    // Pilihan HPP: hanya versi Final yang boleh ditagih.
    $hppOpts = ['' => '— pilih HPP final —'];
    $rows = $pdo->query(
        "SELECT h.id_proyek, h.versi, p.nama_kapal, h.total_hpp
           FROM hpp h JOIN proyek p ON p.id_proyek = h.id_proyek
          WHERE h.status_hpp = 'Final'
          ORDER BY p.nama_kapal, h.versi DESC"
    )->fetchAll();
    foreach ($rows as $r) {
        $hppOpts[$r['id_proyek'] . ':' . $r['versi']] =
            $r['nama_kapal'] . ' — v' . $r['versi'] . ' (' . rupiah($r['total_hpp']) . ')';
    }
    $selectedKey = ($row['id_proyek'] ?? '') . ':' . ($row['versi_hpp'] ?? '');
    $nomorInvOtomatis = nomor_invoice_berikut();

    $page_title = ($isEdit ? 'Ubah' : 'Buat') . ' Invoice';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="is_edit" value="<?= $isEdit ? '1' : '0' ?>">
      <input type="hidden" name="id_proyek" id="h_proyek" value="<?= (int)($row['id_proyek'] ?? 0) ?>">
      <input type="hidden" name="versi_hpp" id="h_versi" value="<?= (int)($row['versi_hpp'] ?? 0) ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="no_invoice">No Invoice *</label>
            <input id="no_invoice" name="no_invoice" type="text" maxlength="20"
                   placeholder="<?= e($nomorInvOtomatis) ?>"
                   value="<?= e($row['no_invoice'] ?? '') ?>" <?= $isEdit ? 'readonly' : '' ?>>
            <?php if ($isEdit): ?>
              <span class="hint">No invoice tidak bisa diubah (primary key).</span>
            <?php else: ?>
              <span class="hint">Kosongkan untuk memakai nomor otomatis <strong><?= e($nomorInvOtomatis) ?></strong>.</span>
            <?php endif; ?>
          </div>
          <div class="field">
            <label for="jenis_invoice">Jenis *</label>
            <select id="jenis_invoice" name="jenis_invoice" required>
              <?php foreach ($JENIS as $j): ?>
                <option value="<?= e($j) ?>" <?= ($row['jenis_invoice'] ?? '') === $j ? 'selected' : '' ?>><?= e($j) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field--full">
            <label for="hpp_pick">Dasar HPP (Final) *</label>
            <select id="hpp_pick" required onchange="splitHpp(this.value)">
              <?php foreach ($hppOpts as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= $selectedKey === $v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Invoice hanya boleh menagih HPP berstatus Final.</span>
          </div>
          <div class="field">
            <label for="nominal">Nominal (Rp) *</label>
            <input id="nominal" name="nominal" type="number" step="0.01" min="0" required value="<?= e($row['nominal'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="tgl_terbit">Tanggal Terbit *</label>
            <input id="tgl_terbit" name="tgl_terbit" type="date" required value="<?= e($row['tgl_terbit'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="status_bayar">Status Bayar *</label>
            <select id="status_bayar" name="status_bayar" required>
              <?php foreach ($BAYAR as $b): ?>
                <option value="<?= e($b) ?>" <?= ($row['status_bayar'] ?? '') === $b ? 'selected' : '' ?>><?= e($b) ?></option>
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
    <script>
      function splitHpp(v) {
        var p = v.split(':');
        document.getElementById('h_proyek').value = p[0] || '';
        document.getElementById('h_versi').value = p[1] || '';
      }
    </script>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ----------------------------------------------------------------- daftar
$rows = $pdo->query(
    'SELECT i.*, p.nama_kapal, h.total_hpp, h.status_hpp,
            (SELECT COALESCE(SUM(nominal),0) FROM invoice x WHERE x.id_proyek = i.id_proyek AND x.status_bayar = \'Lunas\') AS total_lunas
       FROM invoice i
       JOIN proyek p ON p.id_proyek = i.id_proyek
       JOIN hpp h ON h.id_proyek = i.id_proyek AND h.versi = i.versi_hpp
      ORDER BY i.tgl_terbit DESC, i.no_invoice'
)->fetchAll();

$totalNominal = array_sum(array_map(fn($r) => (float)$r['nominal'], $rows));
$totalBelum   = array_sum(array_map(fn($r) => $r['status_bayar'] === 'Lunas' ? 0 : (float)$r['nominal'], $rows));

$page_title = 'Invoice';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="grid grid--3">
  <div class="card"><div class="card__label">Total Invoice</div><div class="card__value"><?= rupiah($totalNominal) ?></div><div class="card__note"><?= count($rows) ?> invoice</div></div>
  <div class="card"><div class="card__label">Belum Lunas</div><div class="card__value"><?= rupiah($totalBelum) ?></div></div>
  <div class="card"><div class="card__label">Sudah Lunas</div><div class="card__value"><?= rupiah($totalNominal - $totalBelum) ?></div></div>
</div>

<div class="section-head">
  <h2>Daftar Invoice</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Buat Invoice</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>No Invoice</th><th>Proyek</th><th>Jenis</th><th class="num">Nominal</th>
               <th class="num">HPP v</th><th>Status</th><th>Tgl</th><th class="num">Aksi</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada invoice.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e($r['no_invoice']) ?></strong></td>
          <td><?= e($r['nama_kapal']) ?></td>
          <td><span class="badge"><?= e($r['jenis_invoice']) ?></span></td>
          <td class="num"><?= rupiah($r['nominal']) ?></td>
          <td class="num">v<?= (int)$r['versi_hpp'] ?></td>
          <td><?= badge_status($r['status_bayar']) ?></td>
          <td class="muted"><?= tanggal($r['tgl_terbit']) ?></td>
          <td class="actions">
            <?php if ($r['status_bayar'] !== 'Lunas'): ?>
              <form method="post" action="<?= e(self_url()) ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="bayar">
                <input type="hidden" name="id" value="<?= e($r['no_invoice']) ?>">
                <input type="hidden" name="status_bayar" value="Lunas">
                <button class="btn btn--sm" type="submit">Tandai Lunas</button>
              </form>
            <?php endif; ?>
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= urlencode($r['no_invoice']) ?>">Ubah</a>
            <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus invoice ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= e($r['no_invoice']) ?>">
              <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
