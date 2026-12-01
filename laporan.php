<?php
require_once __DIR__ . '/includes/init.php';
require_login();

/**
 * Laporan Mission Objective (MO-1 .. MO-9) sesuai dokumen proyek.
 * Semua query memakai bentuk asli dari dokumen; filter hanya ditambahkan
 * sebagai WHERE opsional supaya laporan tetap sama saat diperiksa dosen.
 */
$pdo  = db();
$mo   = input('mo', '1');
$idRL = input_int('id_repair_list', 1);

$daftar = [
    '1' => 'MO-1 · Proyek + customer + staf marketing',
    '2' => 'MO-2 · Repair list tiap proyek + status persetujuan',
    '3' => 'MO-3 · Rincian kebutuhan pada satu repair list',
    '4' => 'MO-4 · Pembelian + pemasok + status',
    '5' => 'MO-5 · Stok material menipis (< 10)',
    '6' => 'MO-6 · Total biaya material per proyek',
    '7' => 'MO-7 · Total biaya jasa per proyek',
    '8' => 'MO-8 · HPP versi terbaru tiap proyek',
    '9' => 'MO-9 · Invoice + proyek + HPP dasar penagihan',
];

$judul = $daftar[$mo] ?? $daftar['1'];

$columns = [];
$rows    = [];

switch ($mo) {
    case '1':
        $columns = ['ID', 'Nama Kapal', 'Customer', 'Marketing', 'Status'];
        $rows = $pdo->query(
            'SELECT p.id_proyek, p.nama_kapal, c.nama_customer, s.nama AS marketing, p.status_proyek
               FROM proyek p
               JOIN customer c ON p.id_customer = c.id_customer
               JOIN staf s ON p.id_staf_marketing = s.id_staf
              ORDER BY p.id_proyek'
        )->fetchAll();
        break;

    case '2':
        $columns = ['Nama Kapal', 'ID Repair List', 'Tgl Dibuat', 'Status Persetujuan'];
        $rows = $pdo->query(
            'SELECT p.nama_kapal, r.id_repair_list, r.tgl_dibuat, r.status_persetujuan
               FROM repair_list r
               JOIN proyek p ON r.id_proyek = p.id_proyek
              ORDER BY p.nama_kapal, r.id_repair_list'
        )->fetchAll();
        break;

    case '3':
        $columns = ['ID RL', 'No Item', 'Jenis', 'Jumlah Diminta', 'Material', 'Jasa'];
        $st = $pdo->prepare(
            'SELECT d.id_repair_list, d.no_item, d.jenis_item, d.jumlah_diminta,
                    m.nama_material, j.nama_jasa
               FROM detail_repair_list d
               LEFT JOIN material m ON d.id_material = m.id_material
               LEFT JOIN jasa_pekerjaan j ON d.id_jasa = j.id_jasa
              WHERE d.id_repair_list = ?
              ORDER BY d.no_item'
        );
        $st->execute([$idRL]);
        $rows = $st->fetchAll();
        break;

    case '4':
        $columns = ['ID', 'Tgl Pembelian', 'Pemasok', 'Total Nominal', 'Status'];
        $rows = $pdo->query(
            'SELECT b.id_pembelian, b.tgl_pembelian, ps.nama_pemasok, b.total_nominal, b.status_pembelian
               FROM pembelian b
               JOIN pemasok ps ON b.id_pemasok = ps.id_pemasok
              ORDER BY b.id_pembelian'
        )->fetchAll();
        break;

    case '5':
        $columns = ['Material', 'Lokasi', 'Stok', 'Satuan'];
        $rows = $pdo->query(
            'SELECT m.nama_material, s.kode_lokasi, s.jumlah_stok, m.satuan
               FROM persediaan s
               JOIN material m ON s.id_material = m.id_material
              WHERE s.jumlah_stok < 10
              ORDER BY s.jumlah_stok'
        )->fetchAll();
        break;

    case '6':
        $columns = ['Nama Kapal', 'Total Biaya Material'];
        $rows = $pdo->query(
            'SELECT p.nama_kapal, SUM(t.jumlah * t.harga_satuan_tercatat) AS total_biaya_material
               FROM barang_keluar bk
               JOIN transaksi_barang t ON bk.id_transaksi = t.id_transaksi
               JOIN repair_list r ON bk.id_repair_list = r.id_repair_list
               JOIN proyek p ON r.id_proyek = p.id_proyek
              GROUP BY p.nama_kapal
              ORDER BY p.nama_kapal'
        )->fetchAll();
        break;

    case '7':
        $columns = ['Nama Kapal', 'Total Biaya Jasa'];
        $rows = $pdo->query(
            'SELECT p.nama_kapal, SUM(pj.volume * pj.tarif_aktual) AS total_biaya_jasa
               FROM pemakaian_jasa pj
               JOIN proyek p ON pj.id_proyek = p.id_proyek
              GROUP BY p.nama_kapal
              ORDER BY p.nama_kapal'
        )->fetchAll();
        break;

    case '8':
        $columns = ['Nama Kapal', 'Versi', 'Total Material', 'Total Jasa', 'Total HPP', 'Status'];
        $rows = $pdo->query(
            'SELECT p.nama_kapal, h.versi, h.total_material, h.total_jasa, h.total_hpp, h.status_hpp
               FROM hpp h
               JOIN proyek p ON h.id_proyek = p.id_proyek
              WHERE h.versi = (SELECT MAX(versi) FROM hpp WHERE id_proyek = h.id_proyek)
              ORDER BY p.nama_kapal'
        )->fetchAll();
        break;

    case '9':
        $columns = ['No Invoice', 'Nama Kapal', 'Jenis', 'Nominal', 'Status Bayar', 'Versi HPP', 'Total HPP'];
        $rows = $pdo->query(
            'SELECT i.no_invoice, p.nama_kapal, i.jenis_invoice, i.nominal, i.status_bayar,
                    h.versi AS versi_hpp, h.total_hpp
               FROM invoice i
               JOIN hpp h ON i.id_proyek = h.id_proyek AND i.versi_hpp = h.versi
               JOIN proyek p ON h.id_proyek = p.id_proyek
              ORDER BY i.no_invoice'
        )->fetchAll();
        break;
}

// Kolom uang ditampilkan sebagai rupiah.
$kolomUang = ['Total Nominal', 'Total Biaya Material', 'Total Biaya Jasa',
              'Total Material', 'Total Jasa', 'Total HPP', 'Nominal'];

$rlOptions = options_from(
    'SELECT r.id_repair_list, p.nama_kapal || \' — RL #\' || r.id_repair_list AS label
       FROM repair_list r JOIN proyek p ON p.id_proyek = r.id_proyek ORDER BY r.id_repair_list',
    'id_repair_list', 'label'
);

$page_title = 'Laporan';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="card" style="margin-bottom:20px">
  <form method="get" action="<?= e(self_url()) ?>" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
    <div class="field" style="min-width:340px;flex:1">
      <label for="mo">Mission Objective</label>
      <select id="mo" name="mo" onchange="this.form.submit()">
        <?php foreach ($daftar as $k => $l): ?>
          <option value="<?= e($k) ?>" <?= (string)$mo === (string)$k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($mo === '3'): ?>
      <div class="field" style="min-width:300px;flex:1">
        <label for="id_repair_list">Repair List</label>
        <select id="id_repair_list" name="id_repair_list" onchange="this.form.submit()">
          <?php foreach ($rlOptions as $v => $l): ?>
            <option value="<?= e($v) ?>" <?= (string)$idRL === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <button class="btn" type="submit">Tampilkan</button>
  </form>
</div>

<div class="section-head" style="margin-top:0">
  <h2><?= e($judul) ?></h2>
  <div class="section-head__spacer"></div>
  <span class="muted"><?= count($rows) ?> baris</span>
</div>

<div class="table-wrap">
  <table>
    <thead>
      <tr>
        <?php foreach ($columns as $c): ?>
          <th class="<?= in_array($c, $kolomUang, true) || in_array($c, ['ID', 'ID Repair List', 'No Item', 'Jumlah Diminta', 'Stok', 'Versi', 'Versi HPP'], true) ? 'num' : '' ?>"><?= e($c) ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="<?= count($columns) ?>" class="empty">Tidak ada data untuk laporan ini.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <?php $i = 0; foreach ($r as $key => $val): $col = $columns[$i++] ?? ''; ?>
            <td class="<?= in_array($col, $kolomUang, true) || in_array($col, ['ID', 'ID Repair List', 'No Item', 'Jumlah Diminta', 'Stok', 'Versi', 'Versi HPP'], true) ? 'num' : '' ?>">
              <?php
              if (in_array($col, $kolomUang, true)) {
                  echo rupiah($val);
              } elseif (in_array($col, ['Status', 'Status Persetujuan', 'Status Bayar'], true)) {
                  echo badge_status((string)$val);
              } elseif (in_array($col, ['Tgl Dibuat', 'Tgl Pembelian'], true)) {
                  echo tanggal((string)$val);
              } else {
                  echo e($val);
              }
              ?>
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
