<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = db();

// Kartu ringkasan hanya untuk modul yang boleh dibuka role ini,
// supaya dashboard tidak menampilkan angka dari halaman yang terlarang.
$cards = [];

if (can_open('proyek.php')) {
    $cards[] = [
        'Proyek Berjalan',
        $pdo->query("SELECT COUNT(*) FROM proyek WHERE status_proyek = 'Berjalan'")->fetchColumn(),
        'dari ' . $pdo->query('SELECT COUNT(*) FROM proyek')->fetchColumn() . ' proyek terdaftar',
    ];
}

if (can_open('hpp.php')) {
    $cards[] = [
        'HPP Final',
        $pdo->query("SELECT COUNT(*) FROM hpp WHERE status_hpp = 'Final'")->fetchColumn(),
        'versi HPP yang sudah dikunci',
    ];
    $cards[] = [
        'Nilai HPP Final',
        rupiah($pdo->query("SELECT COALESCE(SUM(total_hpp),0) FROM hpp WHERE status_hpp = 'Final'")->fetchColumn()),
        'akumulasi seluruh versi final',
    ];
}

if (can_open('invoice.php')) {
    $cards[] = [
        'Piutang',
        rupiah($pdo->query("SELECT COALESCE(SUM(nominal),0) FROM invoice WHERE status_bayar <> 'Lunas'")->fetchColumn()),
        $pdo->query("SELECT COUNT(*) FROM invoice WHERE status_bayar <> 'Lunas'")->fetchColumn() . ' invoice belum lunas',
    ];
}

if (can_open('gudang.php')) {
    $cards[] = [
        'Stok Menipis',
        $pdo->query('SELECT COUNT(*) FROM persediaan WHERE jumlah_stok < 10')->fetchColumn(),
        'material dengan stok di bawah 10',
    ];
}

$proyek = can_open('proyek.php') ? $pdo->query(
    "SELECT p.id_proyek, p.nama_kapal, p.status_proyek, c.nama_customer, s.nama AS marketing
       FROM proyek p
       JOIN customer c ON c.id_customer = p.id_customer
       JOIN staf s ON s.id_staf = p.id_staf_marketing
      ORDER BY p.id_proyek DESC LIMIT 6"
)->fetchAll() : [];

$stok = can_open('gudang.php') ? $pdo->query(
    "SELECT m.nama_material, m.satuan, ps.kode_lokasi, ps.jumlah_stok
       FROM persediaan ps JOIN material m ON m.id_material = ps.id_material
      WHERE ps.jumlah_stok < 10 ORDER BY ps.jumlah_stok"
)->fetchAll() : [];

$invoice = can_open('invoice.php') ? $pdo->query(
    "SELECT i.no_invoice, i.jenis_invoice, i.nominal, i.status_bayar, i.tgl_terbit, p.nama_kapal
       FROM invoice i JOIN proyek p ON p.id_proyek = i.id_proyek
      ORDER BY i.tgl_terbit DESC LIMIT 5"
)->fetchAll() : [];

$page_title = 'Dashboard';
require __DIR__ . '/includes/layout-top.php';
?>

<?php $cardCols = min(count($cards), 4) ?: 1; ?>
<div class="grid grid--<?= $cardCols ?>">
  <?php foreach ($cards as [$label, $value, $note]): ?>
    <div class="card">
      <div class="card__label"><?= e($label) ?></div>
      <div class="card__value"><?= $value ?></div>
      <div class="card__note"><?= e($note) ?></div>
    </div>
  <?php endforeach; ?>
</div>

<?php if (can_open('proyek.php')): ?>
<div class="section-head">
  <h2>Proyek Terbaru</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--sm" href="<?= url('proyek.php') ?>">Lihat semua</a>
</div>
<div class="table-wrap">
  <table>
    <thead>
      <tr><th>ID</th><th>Kapal</th><th>Customer</th><th>Marketing</th><th>Status</th></tr>
    </thead>
    <tbody>
      <?php if (!$proyek): ?>
        <tr><td colspan="5" class="empty">Belum ada proyek.</td></tr>
      <?php endif; ?>
      <?php foreach ($proyek as $p): ?>
        <tr>
          <td class="muted">#<?= (int)$p['id_proyek'] ?></td>
          <td><strong><?= e($p['nama_kapal']) ?></strong></td>
          <td><?= e($p['nama_customer']) ?></td>
          <td><?= e($p['marketing']) ?></td>
          <td><?= badge_status($p['status_proyek']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php
$panelStok    = can_open('gudang.php');
$panelInvoice = can_open('invoice.php');
?>
<?php if ($panelStok || $panelInvoice): ?>
<div class="grid <?= $panelStok && $panelInvoice ? 'grid--2' : '' ?>" style="margin-top:26px">
  <?php if ($panelStok): ?>
    <div>
      <div class="section-head"><h2>Stok Menipis</h2><div class="section-head__spacer"></div>
        <a class="btn btn--sm" href="<?= url('gudang.php') ?>">Gudang</a></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Material</th><th>Lokasi</th><th class="num">Stok</th></tr></thead>
          <tbody>
            <?php if (!$stok): ?>
              <tr><td colspan="3" class="empty">Semua stok aman.</td></tr>
            <?php endif; ?>
            <?php foreach ($stok as $s): ?>
              <tr>
                <td><?= e($s['nama_material']) ?></td>
                <td class="muted"><?= e($s['kode_lokasi']) ?></td>
                <td class="num"><span class="badge badge--bad"><?= (float)$s['jumlah_stok'] ?> <?= e($s['satuan']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($panelInvoice): ?>
    <div>
      <div class="section-head"><h2>Invoice Terakhir</h2><div class="section-head__spacer"></div>
        <a class="btn btn--sm" href="<?= url('invoice.php') ?>">Keuangan</a></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>No</th><th>Kapal</th><th class="num">Nominal</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$invoice): ?>
              <tr><td colspan="4" class="empty">Belum ada invoice.</td></tr>
            <?php endif; ?>
            <?php foreach ($invoice as $i): ?>
              <tr>
                <td class="muted"><?= e($i['no_invoice']) ?></td>
                <td><?= e($i['nama_kapal']) ?></td>
                <td class="num"><?= rupiah($i['nominal']) ?></td>
                <td><?= badge_status($i['status_bayar']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
