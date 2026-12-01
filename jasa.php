<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('gudang', 'akuntan');

$pdo    = db();
$action = input('action', 'list');
$id     = input_int('id');

// -------------------------------------------------------------- simpan
if ($action === 'save') {
    require_post();
    csrf_check();

    $data = [
        'id_proyek'     => input_int('id_proyek'),
        'volume'        => input_num('volume'),
        'tarif_aktual'  => input_num('tarif_aktual'),
        'tgl_pekerjaan' => input('tgl_pekerjaan', date('Y-m-d')),
        'id_jasa'       => input_int('id_jasa'),
    ];

    $errors = [];
    if (!$data['id_proyek'])     $errors[] = 'Proyek wajib dipilih.';
    if (!$data['id_jasa'])       $errors[] = 'Jasa wajib dipilih.';
    if ($data['volume'] <= 0)    $errors[] = 'Volume harus lebih dari 0.';
    if ($data['tarif_aktual'] < 0) $errors[] = 'Tarif tidak boleh negatif.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }

    try {
        if ($id) {
            $pdo->prepare('UPDATE pemakaian_jasa SET volume=?, tarif_aktual=?, tgl_pekerjaan=?, id_jasa=?
                            WHERE id_proyek=? AND no_urut=?')
                ->execute([$data['volume'], $data['tarif_aktual'], $data['tgl_pekerjaan'],
                           $data['id_jasa'], $data['id_proyek'], input_int('no_urut')]);
            flash('Pemakaian jasa berhasil diperbarui.');
        } else {
            $next = $pdo->prepare('SELECT COALESCE(MAX(no_urut),0)+1 FROM pemakaian_jasa WHERE id_proyek=?');
            $next->execute([$data['id_proyek']]);
            $pdo->prepare('INSERT INTO pemakaian_jasa (id_proyek, no_urut, volume, tarif_aktual, tgl_pekerjaan, id_jasa)
                           VALUES (?,?,?,?,?,?)')
                ->execute([$data['id_proyek'], (int)$next->fetchColumn(), $data['volume'],
                           $data['tarif_aktual'], $data['tgl_pekerjaan'], $data['id_jasa']]);
            flash('Pemakaian jasa berhasil dicatat.');
        }
    } catch (PDOException $ex) {
        flash('Gagal menyimpan: ' . $ex->getMessage(), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }
    redirect(self_url());
}

// --------------------------------------------------------------- hapus
if ($action === 'delete') {
    require_post();
    csrf_check();
    try {
        $pdo->prepare('DELETE FROM pemakaian_jasa WHERE id_proyek=? AND no_urut=?')
            ->execute([input_int('id_proyek'), input_int('no_urut')]);
        flash('Pemakaian jasa berhasil dihapus.');
    } catch (PDOException $ex) {
        flash('Gagal menghapus: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url());
}

// -------------------------------------------------------- form tambah/edit
if ($action === 'new' || $action === 'edit') {
    $row = ['tgl_pekerjaan' => date('Y-m-d')];
    if ($action === 'edit' && $id) {
        $st = $pdo->prepare('SELECT * FROM pemakaian_jasa WHERE id_proyek=? AND no_urut=?');
        $st->execute([$id, input_int('no_urut')]);
        $row = $st->fetch() ?: $row;
    }

    $proyeks = options_from('SELECT id_proyek, nama_kapal FROM proyek ORDER BY id_proyek DESC', 'id_proyek', 'nama_kapal');
    $jasas   = options_from('SELECT id_jasa, nama_jasa FROM jasa_pekerjaan ORDER BY nama_jasa', 'id_jasa', 'nama_jasa');
    $tarif   = db()->query('SELECT id_jasa, tarif_standar FROM jasa_pekerjaan')->fetchAll(PDO::FETCH_KEY_PAIR);

    $page_title = ($action === 'edit' ? 'Ubah' : 'Tambah') . ' Pemakaian Jasa';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="no_urut" value="<?= (int)($row['no_urut'] ?? 0) ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="id_proyek">Proyek *</label>
            <select id="id_proyek" name="id_proyek" required <?= $action === 'edit' ? 'disabled' : '' ?>>
              <?php foreach ($proyeks as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_proyek'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($action === 'edit'): ?>
              <input type="hidden" name="id_proyek" value="<?= (int)$row['id_proyek'] ?>">
              <span class="hint">Proyek tidak bisa diubah saat edit.</span>
            <?php endif; ?>
          </div>
          <div class="field">
            <label for="id_jasa">Jasa *</label>
            <select id="id_jasa" name="id_jasa" required onchange="isiTarif(this.value)">
              <?php foreach ($jasas as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_jasa'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="volume">Volume *</label>
            <input id="volume" name="volume" type="number" step="0.01" min="0.01" required value="<?= e($row['volume'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="tarif_aktual">Tarif Aktual (Rp) *</label>
            <input id="tarif_aktual" name="tarif_aktual" type="number" step="0.01" min="0" required value="<?= e($row['tarif_aktual'] ?? '') ?>">
            <span class="hint">Terisi otomatis dari tarif standar, bisa diubah.</span>
          </div>
          <div class="field">
            <label for="tgl_pekerjaan">Tanggal Pekerjaan *</label>
            <input id="tgl_pekerjaan" name="tgl_pekerjaan" type="date" required value="<?= e($row['tgl_pekerjaan'] ?? '') ?>">
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Simpan</button>
          <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
        </div>
      </div>
    </form>
    <script>
      var TARIF = <?= json_encode($tarif) ?>;
      function isiTarif(id) {
        var el = document.getElementById('tarif_aktual');
        if (el && TARIF[id] !== undefined && !el.value) el.value = TARIF[id];
      }
      if (!document.getElementById('tarif_aktual').value) isiTarif(document.getElementById('id_jasa').value);
    </script>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ----------------------------------------------------------------- daftar
$rows = $pdo->query(
    'SELECT pj.*, p.nama_kapal, j.nama_jasa, j.satuan,
            (pj.volume * pj.tarif_aktual) AS subtotal
       FROM pemakaian_jasa pj
       JOIN proyek p ON p.id_proyek = pj.id_proyek
       JOIN jasa_pekerjaan j ON j.id_jasa = pj.id_jasa
      ORDER BY pj.id_proyek DESC, pj.no_urut'
)->fetchAll();

$total = array_sum(array_map(fn($r) => (float)$r['subtotal'], $rows));

$page_title = 'Pemakaian Jasa';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2><?= count($rows) ?> baris · total <?= rupiah($total) ?></h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Tambah Pemakaian</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>Proyek</th><th class="num">#</th><th>Jasa</th><th class="num">Volume</th>
               <th>Satuan</th><th class="num">Tarif</th><th class="num">Subtotal</th><th>Tanggal</th><th class="num">Aksi</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="9" class="empty">Belum ada pemakaian jasa.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e($r['nama_kapal']) ?></strong></td>
          <td class="num muted"><?= (int)$r['no_urut'] ?></td>
          <td><?= e($r['nama_jasa']) ?></td>
          <td class="num"><?= (float)$r['volume'] ?></td>
          <td class="muted"><?= e($r['satuan']) ?></td>
          <td class="num"><?= rupiah($r['tarif_aktual']) ?></td>
          <td class="num"><?= rupiah($r['subtotal']) ?></td>
          <td class="muted"><?= tanggal($r['tgl_pekerjaan']) ?></td>
          <td class="actions">
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= (int)$r['id_proyek'] ?>&amp;no_urut=<?= (int)$r['no_urut'] ?>">Ubah</a>
            <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus pemakaian jasa ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id_proyek" value="<?= (int)$r['id_proyek'] ?>">
              <input type="hidden" name="no_urut" value="<?= (int)$r['no_urut'] ?>">
              <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
