<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('gudang');

$pdo    = db();
$action = input('action', 'list');

// ------------------------------------------------------ barang keluar
if ($action === 'keluar' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_post();
    csrf_check();

    $rlId    = input_int('id_repair_list');
    $noItem  = input_int('no_item');
    $jumlah  = input_num('jumlah');
    $noForm  = input('no_form_pb') ?: nomor_form_pb_berikut();
    $errors = [];
    if (!$rlId || !$noItem) $errors[] = 'Item repair list wajib dipilih.';
    if ($jumlah <= 0)       $errors[] = 'Jumlah harus lebih dari 0.';
    if (!$noForm)           $errors[] = 'No form PB wajib diisi.';
    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?action=keluar');
    }

    try {
        $pdo->beginTransaction();

        // Item repair list harus material, bukan jasa.
        $st = $pdo->prepare(
            'SELECT d.*, m.nama_material, m.satuan, m.harga_satuan_terkini
               FROM detail_repair_list d JOIN material m ON m.id_material = d.id_material
              WHERE d.id_repair_list = ? AND d.no_item = ?'
        );
        $st->execute([$rlId, $noItem]);
        $item = $st->fetch();
        if (!$item) throw new RuntimeException('Item tidak ditemukan atau item tersebut bukan material.');

        // Sisa permintaan = jumlah diminta - yang sudah keluar untuk item ini.
        // Tanpa batas ini, HPP bisa menggelembung karena harga ikut harga tercatat.
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(t.jumlah), 0)
               FROM barang_keluar bk
               JOIN transaksi_barang t ON t.id_transaksi = bk.id_transaksi
              WHERE bk.id_repair_list = ? AND bk.no_item = ?'
        );
        $st->execute([$rlId, $noItem]);
        $sudahKeluar = (float)$st->fetchColumn();
        $sisa = (float)$item['jumlah_diminta'] - $sudahKeluar;

        if ($sisa <= 0) {
            throw new RuntimeException(sprintf(
                'Item ini sudah terpenuhi. Diminta %s %s, sudah keluar %s %s.',
                (float)$item['jumlah_diminta'], $item['satuan'], $sudahKeluar, $item['satuan']
            ));
        }
        if ($jumlah > $sisa) {
            throw new RuntimeException(sprintf(
                'Melebihi sisa permintaan. Diminta %s %s, sudah keluar %s %s, sisa %s %s.',
                (float)$item['jumlah_diminta'], $item['satuan'],
                $sudahKeluar, $item['satuan'],
                $sisa, $item['satuan']
            ));
        }

        // Kunci baris stok supaya dua permintaan bersamaan tidak oversell.
        $st = $pdo->prepare('SELECT jumlah_stok FROM persediaan WHERE id_material = ? FOR UPDATE');
        $st->execute([$item['id_material']]);
        $stok = $st->fetchColumn();
        if ($stok === false) throw new RuntimeException('Material ini belum punya baris persediaan.');
        if ((float)$stok < $jumlah) {
            throw new RuntimeException(sprintf(
                'Stok tidak cukup. Tersedia %s %s, diminta %s.',
                (float)$stok, $item['satuan'], $jumlah
            ));
        }

        $user = current_user();
        $pdo->prepare(
            'INSERT INTO transaksi_barang (jumlah, harga_satuan_tercatat, id_material, id_staf_input, id_staf_penyetuju)
             VALUES (?,?,?,?,NULL)'
        )->execute([$jumlah, $item['harga_satuan_terkini'], $item['id_material'], $user['id_staf']]);
        $trxId = (int)$pdo->lastInsertId('transaksi_barang_id_transaksi_seq');

        $pdo->prepare('INSERT INTO barang_keluar (id_transaksi, no_form_pb, id_repair_list, no_item) VALUES (?,?,?,?)')
            ->execute([$trxId, $noForm, $rlId, $noItem]);

        $pdo->prepare('UPDATE persediaan SET jumlah_stok = jumlah_stok - ?, tgl_update = CURRENT_TIMESTAMP
                        WHERE id_material = ?')->execute([$jumlah, $item['id_material']]);

        $pdo->commit();
        flash("Barang keluar tercatat. Stok {$item['nama_material']} berkurang {$jumlah} {$item['satuan']}.");
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Gagal mencatat barang keluar: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=keluar');
}

// -------------------------------------------------- penyesuaian stok
if ($action === 'adjust' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_post();
    csrf_check();

    $material = input_int('id_material');
    $lokasi   = input('kode_lokasi');
    $jumlah   = input_num('jumlah_stok', -1);

    $errors = [];
    if (!$material)   $errors[] = 'Material wajib dipilih.';
    if (!$lokasi)     $errors[] = 'Kode lokasi wajib diisi.';
    if ($jumlah < 0)  $errors[] = 'Stok tidak boleh negatif.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?action=adjust');
    }

    try {
        $pdo->prepare(
            'INSERT INTO persediaan (id_material, kode_lokasi, jumlah_stok, tgl_update)
             VALUES (?,?,?,CURRENT_TIMESTAMP)
             ON CONFLICT (id_material, kode_lokasi)
             DO UPDATE SET jumlah_stok = EXCLUDED.jumlah_stok, tgl_update = CURRENT_TIMESTAMP'
        )->execute([$material, $lokasi, $jumlah]);
        flash('Persediaan disimpan.');
    } catch (PDOException $ex) {
        flash('Gagal menyimpan persediaan: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url());
}

// ---------------------------------------------------------- form keluar
if ($action === 'keluar') {
    // Hanya item material pada repair list yang disetujui, dan yang sisanya
    // masih > 0. Sisa = jumlah_diminta - total yang sudah keluar.
    $items = $pdo->query(
        "SELECT d.id_repair_list, d.no_item, m.nama_material, m.satuan,
                p.nama_kapal, d.jumlah_diminta,
                COALESCE((SELECT SUM(t2.jumlah)
                            FROM barang_keluar bk2
                            JOIN transaksi_barang t2 ON t2.id_transaksi = bk2.id_transaksi
                           WHERE bk2.id_repair_list = d.id_repair_list
                             AND bk2.no_item = d.no_item), 0) AS sudah_keluar,
                COALESCE(SUM(ps.jumlah_stok),0) AS stok
           FROM detail_repair_list d
           JOIN material m ON m.id_material = d.id_material
           JOIN repair_list r ON r.id_repair_list = d.id_repair_list
           JOIN proyek p ON p.id_proyek = r.id_proyek
           LEFT JOIN persediaan ps ON ps.id_material = m.id_material
          WHERE d.jenis_item = 'Material' AND r.status_persetujuan = 'Disetujui'
          GROUP BY d.id_repair_list, d.no_item, m.nama_material, m.satuan, p.nama_kapal, d.jumlah_diminta
          ORDER BY d.id_repair_list DESC, d.no_item"
    )->fetchAll();

    $opts = ['' => '— pilih item repair list —'];
    $adaSisa = 0;
    foreach ($items as $it) {
        $sisa = (float)$it['jumlah_diminta'] - (float)$it['sudah_keluar'];
        if ($sisa <= 0) continue;   // sudah terpenuhi, jangan ditawarkan
        $adaSisa++;
        $opts[$it['id_repair_list'] . ':' . $it['no_item']] =
            $it['nama_kapal'] . ' · RL#' . $it['id_repair_list'] . ' item ' . $it['no_item']
            . ' — ' . $it['nama_material']
            . ' (diminta ' . (float)$it['jumlah_diminta']
            . ' · sudah keluar ' . (float)$it['sudah_keluar']
            . ' · sisa ' . $sisa
            . ' · stok ' . (float)$it['stok'] . ' ' . $it['satuan'] . ')';
    }

    $noPbOtomatis = nomor_form_pb_berikut();

    $page_title = 'Barang Keluar';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="keluar">
      <input type="hidden" name="id_repair_list" id="h_rl" value="">
      <input type="hidden" name="no_item" id="h_item" value="">
      <div class="card">
        <div class="form-grid">
          <div class="field field--full">
            <label for="picker">Item Repair List *</label>
            <select id="picker" required onchange="splitPicker(this.value)">
              <?php foreach ($opts as $v => $l): ?>
                <option value="<?= e($v) ?>"><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">
              Hanya item dari repair list berstatus Disetujui yang sisanya belum terpenuhi.
              <?php if ($adaSisa === 0): ?><strong>Tidak ada item yang bisa dikeluarkan saat ini.</strong><?php endif; ?>
            </span>
          </div>
          <div class="field">
            <label for="no_form_pb">No Form PB *</label>
            <input id="no_form_pb" name="no_form_pb" type="text" required maxlength="30"
                   placeholder="<?= e($noPbOtomatis) ?>" value="<?= e($noPbOtomatis) ?>">
            <span class="hint">Otomatis dari nomor terakhir. Boleh diubah manual.</span>
          </div>
          <div class="field">
            <label for="jumlah">Jumlah Keluar *</label>
            <input id="jumlah" name="jumlah" type="number" step="0.01" min="0.01" required>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit" <?= $adaSisa === 0 ? 'disabled' : '' ?>>Catat Barang Keluar</button>
          <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
        </div>
      </div>
    </form>
    <script>
      function splitPicker(v) {
        var p = v.split(':');
        document.getElementById('h_rl').value = p[0] || '';
        document.getElementById('h_item').value = p[1] || '';
      }
    </script>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------- form penyesuaian
if ($action === 'adjust') {
    $materials = options_from('SELECT id_material, nama_material FROM material ORDER BY nama_material', 'id_material', 'nama_material');

    $page_title = 'Penyesuaian Persediaan';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="adjust">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="id_material">Material *</label>
            <select id="id_material" name="id_material" required>
              <?php foreach ($materials as $v => $l): ?>
                <option value="<?= e($v) ?>"><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="kode_lokasi">Kode Lokasi *</label>
            <input id="kode_lokasi" name="kode_lokasi" type="text" required maxlength="20" placeholder="A-01">
          </div>
          <div class="field">
            <label for="jumlah_stok">Jumlah Stok *</label>
            <input id="jumlah_stok" name="jumlah_stok" type="number" step="0.01" min="0" required value="0">
            <span class="hint">Menyetel nilai stok (bukan menambah). Pasangan material+lokasi yang sudah ada akan diperbarui.</span>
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

// ------------------------------------------------------------------ daftar
$stok = $pdo->query(
    'SELECT ps.*, m.nama_material, m.satuan, m.harga_satuan_terkini
       FROM persediaan ps JOIN material m ON m.id_material = ps.id_material
      ORDER BY (ps.jumlah_stok < 10) DESC, m.nama_material'
)->fetchAll();

$keluar = $pdo->query(
    "SELECT bk.*, t.tgl_transaksi, t.jumlah, t.harga_satuan_tercatat, m.nama_material, m.satuan,
            p.nama_kapal, s.nama AS petugas
       FROM barang_keluar bk
       JOIN transaksi_barang t ON t.id_transaksi = bk.id_transaksi
       JOIN material m ON m.id_material = t.id_material
       JOIN detail_repair_list d ON d.id_repair_list = bk.id_repair_list AND d.no_item = bk.no_item
       JOIN repair_list r ON r.id_repair_list = bk.id_repair_list
       JOIN proyek p ON p.id_proyek = r.id_proyek
       JOIN staf s ON s.id_staf = t.id_staf_input
      ORDER BY t.tgl_transaksi DESC LIMIT 20"
)->fetchAll();

$masuk = $pdo->query(
    "SELECT bm.*, t.tgl_transaksi, t.jumlah, t.harga_satuan_tercatat, m.nama_material, m.satuan
       FROM barang_masuk bm
       JOIN transaksi_barang t ON t.id_transaksi = bm.id_transaksi
       JOIN material m ON m.id_material = t.id_material
      ORDER BY t.tgl_transaksi DESC LIMIT 20"
)->fetchAll();

$page_title = 'Gudang';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2>Persediaan</h2>
  <div class="section-head__spacer"></div>
  <a class="btn" href="<?= e(self_url()) ?>?action=adjust">Penyesuaian Stok</a>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=keluar">Barang Keluar</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>Material</th><th>Lokasi</th><th class="num">Stok</th><th>Satuan</th>
               <th class="num">Harga Terkini</th><th>Update</th></tr></thead>
    <tbody>
      <?php if (!$stok): ?><tr><td colspan="6" class="empty">Belum ada persediaan.</td></tr><?php endif; ?>
      <?php foreach ($stok as $s): ?>
        <tr>
          <td><?= e($s['nama_material']) ?></td>
          <td class="muted"><?= e($s['kode_lokasi']) ?></td>
          <td class="num">
            <?php if ((float)$s['jumlah_stok'] < 10): ?>
              <span class="badge badge--bad"><?= (float)$s['jumlah_stok'] ?></span>
            <?php else: ?>
              <?= (float)$s['jumlah_stok'] ?>
            <?php endif; ?>
          </td>
          <td class="muted"><?= e($s['satuan']) ?></td>
          <td class="num"><?= rupiah($s['harga_satuan_terkini']) ?></td>
          <td class="muted"><?= e(date('d M Y H:i', strtotime($s['tgl_update']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="grid grid--2" style="margin-top:26px">
  <div>
    <div class="section-head"><h2>Barang Keluar Terakhir</h2></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>No PB</th><th>Material</th><th class="num">Jumlah</th><th>Proyek</th><th>Waktu</th></tr></thead>
        <tbody>
          <?php if (!$keluar): ?><tr><td colspan="5" class="empty">Belum ada barang keluar.</td></tr><?php endif; ?>
          <?php foreach ($keluar as $k): ?>
            <tr>
              <td class="muted"><?= e($k['no_form_pb']) ?></td>
              <td><?= e($k['nama_material']) ?></td>
              <td class="num"><?= (float)$k['jumlah'] ?> <span class="muted"><?= e($k['satuan']) ?></span></td>
              <td><?= e($k['nama_kapal']) ?></td>
              <td class="muted"><?= e(date('d M H:i', strtotime($k['tgl_transaksi']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div>
    <div class="section-head"><h2>Barang Masuk Terakhir</h2></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>No HPB</th><th>Material</th><th class="num">Jumlah</th><th class="num">Harga</th><th>Waktu</th></tr></thead>
        <tbody>
          <?php if (!$masuk): ?><tr><td colspan="5" class="empty">Belum ada barang masuk.</td></tr><?php endif; ?>
          <?php foreach ($masuk as $m): ?>
            <tr>
              <td class="muted"><?= e($m['no_hpb']) ?></td>
              <td><?= e($m['nama_material']) ?></td>
              <td class="num"><?= (float)$m['jumlah'] ?> <span class="muted"><?= e($m['satuan']) ?></span></td>
              <td class="num"><?= rupiah($m['harga_satuan_tercatat']) ?></td>
              <td class="muted"><?= e(date('d M H:i', strtotime($m['tgl_transaksi']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
