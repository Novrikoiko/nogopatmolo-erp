<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('akuntan');

$pdo    = db();
$action = input('action', 'list');
$id     = input_int('proyek');
$versi  = input_int('versi');

/**
 * Hitung ulang komponen HPP sebuah proyek dari data transaksi.
 * Material : barang_keluar → transaksi_barang (jumlah × harga_satuan_tercatat)
 * Jasa     : pemakaian_jasa (volume × tarif_aktual)
 */
function hitung_komponen_hpp(int $idProyek): array
{
    $pdo = db();

    $st = $pdo->prepare(
        'SELECT COALESCE(SUM(t.jumlah * t.harga_satuan_tercatat), 0)
           FROM barang_keluar bk
           JOIN transaksi_barang t ON t.id_transaksi = bk.id_transaksi
           JOIN repair_list r ON r.id_repair_list = bk.id_repair_list
          WHERE r.id_proyek = ?'
    );
    $st->execute([$idProyek]);
    $material = (float)$st->fetchColumn();

    $st = $pdo->prepare('SELECT COALESCE(SUM(volume * tarif_aktual), 0) FROM pemakaian_jasa WHERE id_proyek = ?');
    $st->execute([$idProyek]);
    $jasa = (float)$st->fetchColumn();

    return ['material' => $material, 'jasa' => $jasa, 'total' => $material + $jasa];
}

// ------------------------------------------------------ buat versi baru
if ($action === 'generate') {
    require_post();
    csrf_check();

    if (!$id) {
        flash('Proyek wajib dipilih.', 'error');
        redirect(self_url());
    }

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT nama_kapal FROM proyek WHERE id_proyek = ?');
        $st->execute([$id]);
        $nama = $st->fetchColumn();
        if ($nama === false) throw new RuntimeException('Proyek tidak ditemukan.');

        $h = hitung_komponen_hpp($id);

        $next = $pdo->prepare('SELECT COALESCE(MAX(versi),0)+1 FROM hpp WHERE id_proyek = ?');
        $next->execute([$id]);
        $versiBaru = (int)$next->fetchColumn();

        $user = current_user();
        $pdo->prepare(
            "INSERT INTO hpp (id_proyek, versi, total_material, total_jasa, total_hpp, status_hpp, id_staf_akuntan)
             VALUES (?,?,?,?,?,'Draft',?)"
        )->execute([$id, $versiBaru, $h['material'], $h['jasa'], $h['total'], $user['id_staf']]);

        $pdo->commit();
        flash("HPP versi $versiBaru untuk $nama berhasil dihitung (total " . rupiah($h['total']) . ').');
        redirect(self_url() . '?action=detail&proyek=' . $id . '&versi=' . $versiBaru);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Gagal menghitung HPP: ' . $ex->getMessage(), 'error');
        redirect(self_url());
    }
}

// -------------------------------------------------------------- finalisasi
if ($action === 'finalize') {
    require_post();
    csrf_check();
    require_role('manajer');

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT * FROM hpp WHERE id_proyek=? AND versi=? FOR UPDATE');
        $st->execute([$id, $versi]);
        $h = $st->fetch();
        if (!$h) throw new RuntimeException('Versi HPP tidak ditemukan.');
        if ($h['status_hpp'] === 'Final') throw new RuntimeException('Versi ini sudah final.');

        // Kunci versi lain proyek yang sama, supaya tidak ada dua "Final" aktif.
        $pdo->prepare("UPDATE hpp SET status_hpp = 'Draft' WHERE id_proyek = ? AND versi <> ?")->execute([$id, $versi]);

        // Hitung ulang sekali lagi saat finalisasi agar angkanya mencerminkan data terkini.
        $h2 = hitung_komponen_hpp($id);
        $pdo->prepare("UPDATE hpp SET total_material=?, total_jasa=?, total_hpp=?, status_hpp='Final'
                        WHERE id_proyek=? AND versi=?")
            ->execute([$h2['material'], $h2['jasa'], $h2['total'], $id, $versi]);

        $pdo->commit();
        flash('HPP versi ' . $versi . ' difinalkan dengan total ' . rupiah($h2['total']) . '.');
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Gagal finalisasi: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&proyek=' . $id . '&versi=' . $versi);
}

// ------------------------------------------------------- buka versi (detail)
if ($action === 'detail' && $id && $versi) {
    $st = $pdo->prepare(
        'SELECT h.*, p.nama_kapal, s.nama AS akuntan
           FROM hpp h JOIN proyek p ON p.id_proyek = h.id_proyek
           JOIN staf s ON s.id_staf = h.id_staf_akuntan
          WHERE h.id_proyek = ? AND h.versi = ?'
    );
    $st->execute([$id, $versi]);
    $h = $st->fetch();
    if (!$h) { flash('HPP tidak ditemukan.', 'error'); redirect(self_url()); }

    // Rincian material dari barang keluar proyek ini.
    $mat = $pdo->prepare(
        'SELECT m.nama_material, m.satuan, SUM(t.jumlah) AS qty,
                AVG(t.harga_satuan_tercatat) AS harga,
                SUM(t.jumlah * t.harga_satuan_tercatat) AS subtotal
           FROM barang_keluar bk
           JOIN transaksi_barang t ON t.id_transaksi = bk.id_transaksi
           JOIN material m ON m.id_material = t.id_material
           JOIN repair_list r ON r.id_repair_list = bk.id_repair_list
          WHERE r.id_proyek = ?
          GROUP BY m.id_material, m.nama_material, m.satuan
          ORDER BY m.nama_material'
    );
    $mat->execute([$id]);
    $mat = $mat->fetchAll();

    $jas = $pdo->prepare(
        'SELECT pj.*, j.nama_jasa, j.satuan, (pj.volume * pj.tarif_aktual) AS subtotal
           FROM pemakaian_jasa pj JOIN jasa_pekerjaan j ON j.id_jasa = pj.id_jasa
          WHERE pj.id_proyek = ? ORDER BY pj.no_urut'
    );
    $jas->execute([$id]);
    $jas = $jas->fetchAll();

    $komponen = hitung_komponen_hpp($id);
    $selisih  = $komponen['total'] - (float)$h['total_hpp'];

    $inv = $pdo->prepare('SELECT * FROM invoice WHERE id_proyek=? AND versi_hpp=? ORDER BY no_invoice');
    $inv->execute([$id, $versi]);
    $inv = $inv->fetchAll();

    $page_title = 'HPP · ' . $h['nama_kapal'] . ' v' . $versi;
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <div class="grid grid--4">
      <div class="card"><div class="card__label">Total Material</div><div class="card__value"><?= rupiah($h['total_material']) ?></div></div>
      <div class="card"><div class="card__label">Total Jasa</div><div class="card__value"><?= rupiah($h['total_jasa']) ?></div></div>
      <div class="card"><div class="card__label">Total HPP</div><div class="card__value" style="color:var(--accent-text)"><?= rupiah($h['total_hpp']) ?></div></div>
      <div class="card">
        <div class="card__label">Status</div>
        <div style="margin-top:4px"><?= badge_status($h['status_hpp']) ?></div>
        <div class="card__note">v<?= (int)$h['versi'] ?> · <?= e(date('d M Y H:i', strtotime($h['tgl_hitung']))) ?> · <?= e($h['akuntan']) ?></div>
      </div>
    </div>

    <?php if ($h['status_hpp'] === 'Draft' && abs($selisih) > 0.005): ?>
      <div class="alert alert--info" style="margin-top:16px">
        Data transaksi sudah berubah. Bila difinalkan sekarang, total akan menjadi
        <strong><?= rupiah($komponen['total']) ?></strong> (selisih <?= rupiah($selisih) ?>).
      </div>
    <?php endif; ?>

    <div class="grid grid--2" style="margin-top:20px">
      <div>
        <div class="section-head"><h2>Rincian Material</h2></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Material</th><th class="num">Qty</th><th class="num">Harga Rata</th><th class="num">Subtotal</th></tr></thead>
            <tbody>
              <?php if (!$mat): ?><tr><td colspan="4" class="empty">Belum ada barang keluar.</td></tr><?php endif; ?>
              <?php foreach ($mat as $m): ?>
                <tr>
                  <td><?= e($m['nama_material']) ?></td>
                  <td class="num"><?= (float)$m['qty'] ?> <span class="muted"><?= e($m['satuan']) ?></span></td>
                  <td class="num"><?= rupiah($m['harga']) ?></td>
                  <td class="num"><?= rupiah($m['subtotal']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div>
        <div class="section-head"><h2>Rincian Jasa</h2></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Jasa</th><th class="num">Volume</th><th class="num">Tarif</th><th class="num">Subtotal</th></tr></thead>
            <tbody>
              <?php if (!$jas): ?><tr><td colspan="4" class="empty">Belum ada pemakaian jasa.</td></tr><?php endif; ?>
              <?php foreach ($jas as $j): ?>
                <tr>
                  <td><?= e($j['nama_jasa']) ?></td>
                  <td class="num"><?= (float)$j['volume'] ?> <span class="muted"><?= e($j['satuan']) ?></span></td>
                  <td class="num"><?= rupiah($j['tarif_aktual']) ?></td>
                  <td class="num"><?= rupiah($j['subtotal']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php if ($inv): ?>
      <div class="section-head"><h2>Invoice yang Memakai Versi Ini</h2></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>No Invoice</th><th>Jenis</th><th class="num">Nominal</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($inv as $i): ?>
              <tr>
                <td><?= e($i['no_invoice']) ?></td>
                <td><?= e($i['jenis_invoice']) ?></td>
                <td class="num"><?= rupiah($i['nominal']) ?></td>
                <td><?= badge_status($i['status_bayar']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="form-actions">
      <a class="btn" href="<?= e(self_url()) ?>">Kembali</a>
      <?php if (can_open('invoice.php')): ?>
        <a class="btn" href="<?= url('invoice.php') . '?action=new&amp;proyek=' . $id . '&amp;versi=' . $versi ?>">Buat Invoice</a>
      <?php endif; ?>
      <?php if (can('manajer') && $h['status_hpp'] === 'Draft'): ?>
        <form method="post" action="<?= e(self_url()) ?>" data-confirm="Finalkan HPP versi ini? Angka akan dihitung ulang dari data terkini.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="finalize">
          <input type="hidden" name="proyek" value="<?= $id ?>">
          <input type="hidden" name="versi" value="<?= $versi ?>">
          <button class="btn btn--primary" type="submit" id="btn-finalize">Finalkan HPP</button>
        </form>
      <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------- form hitung
if ($action === 'new') {
    $proyeks = options_from('SELECT id_proyek, nama_kapal FROM proyek ORDER BY id_proyek DESC', 'id_proyek', 'nama_kapal');
    $pilih = input_int('proyek');

    $page_title = 'Hitung HPP';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="generate">
      <div class="card">
        <div class="form-grid">
          <div class="field field--full">
            <label for="proyek">Proyek *</label>
            <select id="proyek" name="proyek" required>
              <?php foreach ($proyeks as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)$pilih === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">
              Material dihitung dari barang keluar proyek, jasa dari pemakaian jasa.
              Versi baru dibuat sebagai Draft.
            </span>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Hitung &amp; Simpan Versi Baru</button>
          <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
        </div>
      </div>
    </form>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ----------------------------------------------------------------- daftar
$rows = $pdo->query(
    'SELECT h.*, p.nama_kapal, s.nama AS akuntan,
            (SELECT COUNT(*) FROM invoice i WHERE i.id_proyek = h.id_proyek AND i.versi_hpp = h.versi) AS jumlah_invoice
       FROM hpp h JOIN proyek p ON p.id_proyek = h.id_proyek
       JOIN staf s ON s.id_staf = h.id_staf_akuntan
      ORDER BY h.id_proyek DESC, h.versi DESC'
)->fetchAll();

$page_title = 'HPP';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2><?= count($rows) ?> versi HPP</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Hitung HPP</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>Proyek</th><th class="num">Versi</th><th class="num">Material</th><th class="num">Jasa</th>
               <th class="num">Total HPP</th><th>Status</th><th>Dihitung</th><th class="num">Aksi</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada HPP.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e($r['nama_kapal']) ?></strong></td>
          <td class="num">v<?= (int)$r['versi'] ?></td>
          <td class="num"><?= rupiah($r['total_material']) ?></td>
          <td class="num"><?= rupiah($r['total_jasa']) ?></td>
          <td class="num"><strong><?= rupiah($r['total_hpp']) ?></strong></td>
          <td><?= badge_status($r['status_hpp']) ?></td>
          <td class="muted"><?= e(date('d M Y', strtotime($r['tgl_hitung']))) ?></td>
          <td class="actions">
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;proyek=<?= (int)$r['id_proyek'] ?>&amp;versi=<?= (int)$r['versi'] ?>">Buka</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
