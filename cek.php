<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$checks = [];

// 1. Koneksi + versi
try {
    $v = db()->query('SHOW server_version')->fetchColumn();
    $checks[] = ['Koneksi PostgreSQL', true, 'versi ' . $v];
} catch (Throwable $e) {
    $checks[] = ['Koneksi PostgreSQL', false, $e->getMessage()];
}

// 2. Tabel wajib ada
$wajib = ['pengguna', 'staf', 'customer', 'pemasok', 'material', 'jasa_pekerjaan',
          'persediaan', 'proyek', 'riwayat_status_proyek', 'repair_list',
          'repair_list_utama', 'repair_list_tambahan', 'detail_repair_list',
          'pembelian', 'detail_pembelian', 'transaksi_barang', 'barang_masuk',
          'barang_keluar', 'pemakaian_jasa', 'hpp', 'invoice'];
$ada = db()->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public'")
           ->fetchAll(PDO::FETCH_COLUMN);
$hilang = array_diff($wajib, $ada);
$checks[] = ['Tabel lengkap', !$hilang, $hilang ? 'hilang: ' . implode(', ', $hilang) : count($wajib) . ' tabel'];

// 3. Akun login
$n = (int)db()->query('SELECT COUNT(*) FROM pengguna WHERE aktif')->fetchColumn();
$checks[] = ['Akun login aktif', $n > 0, $n . ' akun'];

// 4. Data contoh
$dataCek = ['customer', 'material', 'proyek', 'hpp', 'invoice'];
$kosong = [];
foreach ($dataCek as $t) {
    if ((int)db()->query("SELECT COUNT(*) FROM $t")->fetchColumn() === 0) $kosong[] = $t;
}
$checks[] = ['Data contoh terisi', !$kosong, $kosong ? 'kosong: ' . implode(', ', $kosong) . ' (jalankan sql/02_seed.sql)' : 'ok'];

// 5. Stok tidak minus
$minus = (int)db()->query('SELECT COUNT(*) FROM persediaan WHERE jumlah_stok < 0')->fetchColumn();
$checks[] = ['Tidak ada stok negatif', $minus === 0, $minus ? "$minus baris negatif" : 'ok'];

// 6. Satu HPP Final per proyek
$dobel = (int)db()->query(
    "SELECT COUNT(*) FROM (SELECT id_proyek FROM hpp WHERE status_hpp='Final'
      GROUP BY id_proyek HAVING COUNT(*) > 1) x"
)->fetchColumn();
$checks[] = ['Maksimal 1 HPP Final / proyek', $dobel === 0, $dobel ? "$dobel proyek bermasalah" : 'ok'];

// 7. Invoice hanya merujuk HPP Final
$draft = (int)db()->query(
    "SELECT COUNT(*) FROM invoice i JOIN hpp h ON h.id_proyek=i.id_proyek AND h.versi=i.versi_hpp
      WHERE h.status_hpp <> 'Final'"
)->fetchColumn();
$checks[] = ['Semua invoice merujuk HPP Final', $draft === 0, $draft ? "$draft invoice bermasalah" : 'ok'];

// 8. HPP konsisten dengan transaksi
$selisih = 0;
foreach (db()->query("SELECT DISTINCT id_proyek FROM hpp") as $p) {
    $id = (int)$p['id_proyek'];
    $st = db()->prepare('SELECT COALESCE(SUM(t.jumlah * t.harga_satuan_tercatat),0)
                           FROM barang_keluar bk JOIN transaksi_barang t ON t.id_transaksi = bk.id_transaksi
                           JOIN repair_list r ON r.id_repair_list = bk.id_repair_list WHERE r.id_proyek = ?');
    $st->execute([$id]);
    $mat = (float)$st->fetchColumn();

    $st = db()->prepare('SELECT COALESCE(SUM(volume * tarif_aktual),0) FROM pemakaian_jasa WHERE id_proyek = ?');
    $st->execute([$id]);
    $jas = (float)$st->fetchColumn();

    $st = db()->prepare("SELECT total_hpp FROM hpp WHERE id_proyek=? AND status_hpp='Final'");
    $st->execute([$id]);
    $final = $st->fetchColumn();
    if ($final !== false && abs((float)$final - ($mat + $jas)) > 0.01) $selisih++;
}
$checks[] = ['HPP Final = material + jasa terkini', $selisih === 0,
             $selisih ? "$selisih proyek selisih (finalkan ulang)" : 'ok'];

$gagal = count(array_filter($checks, fn($c) => !$c[1]));

$page_title = 'Pemeriksaan Sistem';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="alert alert--<?= $gagal ? 'error' : 'success' ?>">
  <?= $gagal ? "$gagal pemeriksaan gagal." : 'Semua pemeriksaan lolos.' ?>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>Pemeriksaan</th><th>Hasil</th><th>Keterangan</th></tr></thead>
    <tbody>
      <?php foreach ($checks as [$nama, $ok, $ket]): ?>
        <tr>
          <td><?= e($nama) ?></td>
          <td><?= $ok ? '<span class="badge badge--good">OK</span>' : '<span class="badge badge--bad">GAGAL</span>' ?></td>
          <td class="muted"><?= e($ket) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
