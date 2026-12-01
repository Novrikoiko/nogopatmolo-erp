<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_role('gudang', 'akuntan');

$pdo     = db();
$action  = input('action', 'list');
$id      = input_int('id');
// $STATUS dipakai untuk badge di tampilan; perubahan status lewat aksi terkunci.

/** Kembalikan pembelian ke Diajukan bila isinya diubah setelah disetujui. */
function pembelian_reset_persetujuan(int $idPembelian): void
{
    db()->prepare("UPDATE pembelian SET status_pembelian = 'Diajukan', id_staf_penyetuju = NULL
                    WHERE id_pembelian = ? AND status_pembelian IN ('Disetujui', 'Dipesan')")
        ->execute([$idPembelian]);
}

// ------------------------------------------------------- simpan header
if ($action === 'save') {
    require_post();
    csrf_check();

    // Status dan penyetuju TIDAK diambil dari form; keduanya hanya berubah
    // lewat aksi approve / order / cancel / receive yang terkunci per peran.
    $data = [
        'tgl_pembelian'   => input('tgl_pembelian', date('Y-m-d')),
        'id_pemasok'      => input_int('id_pemasok'),
        'id_repair_list'  => input_int('id_repair_list'),
        'id_staf_pemohon' => input_int('id_staf_pemohon'),
    ];

    $errors = [];
    if (!$data['id_pemasok'])      $errors[] = 'Pemasok wajib dipilih.';
    if (!$data['id_repair_list'])  $errors[] = 'Repair list wajib dipilih.';
    if (!$data['id_staf_pemohon']) $errors[] = 'Staf pemohon wajib dipilih.';

    if ($id) {
        $st = $pdo->prepare('SELECT status_pembelian FROM pembelian WHERE id_pembelian = ?');
        $st->execute([$id]);
        $statusLama = $st->fetchColumn();
        if ($statusLama === false) {
            flash('Pembelian tidak ditemukan.', 'error');
            redirect(self_url());
        }
        if (in_array($statusLama, ['Diterima', 'Dibatalkan'], true)) {
            flash("Pembelian berstatus $statusLama tidak bisa diubah.", 'error');
            redirect(self_url() . '?action=detail&id=' . $id);
        }
    }

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }

    try {
        if ($id) {
            $pdo->prepare(
                'UPDATE pembelian SET tgl_pembelian=?, id_pemasok=?, id_repair_list=?, id_staf_pemohon=?
                  WHERE id_pembelian=?'
            )->execute([...array_values($data), $id]);
            pembelian_reset_persetujuan($id);
            flash('Pembelian berhasil diperbarui. Bila sebelumnya disetujui, status kembali ke Diajukan.');
        } else {
            $pdo->prepare(
                "INSERT INTO pembelian (tgl_pembelian, status_pembelian, id_pemasok, id_repair_list,
                                        id_staf_pemohon, id_staf_penyetuju)
                 VALUES (?, 'Diajukan', ?, ?, ?, NULL)"
            )->execute(array_values($data));
            $id = (int)$pdo->lastInsertId('pembelian_id_pembelian_seq');
            flash('Pembelian berhasil dibuat. Tambahkan item di bawah.');
            redirect(self_url() . '?action=detail&id=' . $id);
        }
    } catch (PDOException $ex) {
        flash('Gagal menyimpan: ' . $ex->getMessage(), 'error');
        redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
    }
    redirect(self_url() . '?action=detail&id=' . $id);
}

// ---------------------------------------- setujui / batalkan (manajer saja)
if ($action === 'approve' || $action === 'cancel') {
    require_post();
    csrf_check();
    require_role('manajer');

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT status_pembelian FROM pembelian WHERE id_pembelian = ? FOR UPDATE');
        $st->execute([$id]);
        $status = $st->fetchColumn();
        if ($status === false) throw new RuntimeException('Pembelian tidak ditemukan.');

        if ($action === 'approve') {
            if ($status !== 'Diajukan') {
                throw new RuntimeException("Hanya pembelian berstatus Diajukan yang bisa disetujui (sekarang: $status).");
            }
            $jml = $pdo->prepare('SELECT COUNT(*) FROM detail_pembelian WHERE id_pembelian = ?');
            $jml->execute([$id]);
            if ((int)$jml->fetchColumn() === 0) {
                throw new RuntimeException('Tidak bisa disetujui: pembelian belum punya item.');
            }
            $user = current_user();
            $pdo->prepare("UPDATE pembelian SET status_pembelian = 'Disetujui', id_staf_penyetuju = ?
                            WHERE id_pembelian = ?")->execute([$user['id_staf'], $id]);
            flash('Pembelian disetujui.');
        } else {
            if (in_array($status, ['Diterima', 'Dibatalkan'], true)) {
                throw new RuntimeException("Pembelian berstatus $status tidak bisa dibatalkan.");
            }
            $pdo->prepare("UPDATE pembelian SET status_pembelian = 'Dibatalkan' WHERE id_pembelian = ?")
                ->execute([$id]);
            flash('Pembelian dibatalkan.');
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $id);
}

// ------------------------------------------------- tandai dipesan (gudang)
if ($action === 'order') {
    require_post();
    csrf_check();

    try {
        $st = $pdo->prepare('SELECT status_pembelian FROM pembelian WHERE id_pembelian = ?');
        $st->execute([$id]);
        $status = $st->fetchColumn();
        if ($status !== 'Disetujui') {
            throw new RuntimeException('Hanya pembelian yang sudah disetujui bisa ditandai dipesan.');
        }
        $pdo->prepare("UPDATE pembelian SET status_pembelian = 'Dipesan' WHERE id_pembelian = ?")->execute([$id]);
        flash('Pembelian ditandai sudah dipesan ke pemasok.');
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $id);
}

// ---------------------------------------------------------- simpan item
if ($action === 'save_item') {
    require_post();
    csrf_check();

    $pembelian = input_int('id_pembelian');
    $noItem    = input_int('no_item');
    $jumlah    = input_num('jumlah');
    $harga     = input_num('harga_satuan');
    $material  = input_int('id_material');

    $errors = [];
    if (!$material) $errors[] = 'Material wajib dipilih.';
    if ($jumlah <= 0) $errors[] = 'Jumlah harus lebih dari 0.';
    if ($harga <= 0)  $errors[] = 'Harga satuan harus lebih dari 0.';

    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect(self_url() . '?action=detail&id=' . $pembelian);
    }

    try {
        $pdo->beginTransaction();
        if ($noItem) {
            $pdo->prepare('UPDATE detail_pembelian SET jumlah=?, harga_satuan=?, id_material=?
                            WHERE id_pembelian=? AND no_item=?')
                ->execute([$jumlah, $harga, $material, $pembelian, $noItem]);
        } else {
            $next = $pdo->prepare('SELECT COALESCE(MAX(no_item),0)+1 FROM detail_pembelian WHERE id_pembelian=?');
            $next->execute([$pembelian]);
            $pdo->prepare('INSERT INTO detail_pembelian (id_pembelian, no_item, jumlah, harga_satuan, id_material)
                           VALUES (?,?,?,?,?)')
                ->execute([$pembelian, (int)$next->fetchColumn(), $jumlah, $harga, $material]);
        }
        // total_nominal selalu diturunkan dari detail
        $pdo->prepare('UPDATE pembelian SET total_nominal =
                        (SELECT COALESCE(SUM(jumlah * harga_satuan),0) FROM detail_pembelian WHERE id_pembelian=?)
                        WHERE id_pembelian=?')->execute([$pembelian, $pembelian]);
        pembelian_reset_persetujuan($pembelian);
        $pdo->commit();
        flash($noItem ? 'Item berhasil diperbarui.' : 'Item berhasil ditambahkan.');
    } catch (PDOException $ex) {
        $pdo->rollBack();
        flash('Gagal menyimpan item: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $pembelian);
}

// ------------------------------------------------------------ hapus item
if ($action === 'delete_item') {
    require_post();
    csrf_check();
    $pembelian = input_int('id_pembelian');
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM detail_pembelian WHERE id_pembelian=? AND no_item=?')
            ->execute([$pembelian, input_int('no_item')]);
        $pdo->prepare('UPDATE pembelian SET total_nominal =
                        (SELECT COALESCE(SUM(jumlah * harga_satuan),0) FROM detail_pembelian WHERE id_pembelian=?)
                        WHERE id_pembelian=?')->execute([$pembelian, $pembelian]);
        pembelian_reset_persetujuan($pembelian);
        $pdo->commit();
        flash('Item berhasil dihapus.');
    } catch (PDOException $ex) {
        $pdo->rollBack();
        flash('Gagal menghapus item: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $pembelian);
}

// ------------------------------------------- terima barang (stok bertambah)
if ($action === 'receive') {
    require_post();
    csrf_check();

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT * FROM pembelian WHERE id_pembelian = ? FOR UPDATE');
        $st->execute([$id]);
        $p = $st->fetch();

        if (!$p) throw new RuntimeException('Pembelian tidak ditemukan.');
        if ($p['status_pembelian'] === 'Diterima') throw new RuntimeException('Pembelian ini sudah diterima.');
        if ($p['status_pembelian'] === 'Dibatalkan') throw new RuntimeException('Pembelian dibatalkan tidak bisa diterima.');
        // Barang hanya boleh diterima setelah manajer menyetujui.
        if (!in_array($p['status_pembelian'], ['Disetujui', 'Dipesan'], true)) {
            throw new RuntimeException(
                'Pembelian belum disetujui manajer (status: ' . $p['status_pembelian'] . '). Barang tidak bisa diterima.'
            );
        }

        $items = $pdo->prepare('SELECT * FROM detail_pembelian WHERE id_pembelian = ? ORDER BY no_item');
        $items->execute([$id]);
        $items = $items->fetchAll();
        if (!$items) throw new RuntimeException('Belum ada item untuk diterima.');
        $user   = current_user();
        // no_hpb UNIQUE per baris transaksi, jadi tiap item dapat nomor sendiri.
        $noHpb  = 'HPB/' . date('Y') . '/' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);

        foreach ($items as $it) {
            $noHpbItem = $noHpb . '-' . str_pad((string)$it['no_item'], 2, '0', STR_PAD_LEFT);

            $pdo->prepare(
                'INSERT INTO transaksi_barang (jumlah, harga_satuan_tercatat, id_material, id_staf_input, id_staf_penyetuju)
                 VALUES (?,?,?,?,?)'
            )->execute([$it['jumlah'], $it['harga_satuan'], $it['id_material'],
                        $user['id_staf'], $p['id_staf_penyetuju']]);
            $trxId = (int)$pdo->lastInsertId('transaksi_barang_id_transaksi_seq');

            $pdo->prepare('INSERT INTO barang_masuk (id_transaksi, no_hpb, id_pembelian) VALUES (?,?,?)')
                ->execute([$trxId, $noHpbItem, $id]);

            // Tambah stok. Baris persediaan material ini harus sudah ada.
            $upd = $pdo->prepare('UPDATE persediaan SET jumlah_stok = jumlah_stok + ?, tgl_update = CURRENT_TIMESTAMP
                                   WHERE id_material = ?');
            $upd->execute([$it['jumlah'], $it['id_material']]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException(
                    'Material #' . $it['id_material'] . ' belum punya baris persediaan. Tambahkan dulu di halaman Persediaan.'
                );
            }

            // Harga terkini material mengikuti pembelian terakhir.
            $pdo->prepare('UPDATE material SET harga_satuan_terkini = ? WHERE id_material = ?')
                ->execute([$it['harga_satuan'], $it['id_material']]);
        }

        $pdo->prepare("UPDATE pembelian SET status_pembelian = 'Diterima' WHERE id_pembelian = ?")->execute([$id]);
        $pdo->commit();
        flash("Barang diterima. Stok bertambah dan transaksi tercatat ($noHpb).");    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('Gagal menerima barang: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url() . '?action=detail&id=' . $id);
}

// ---------------------------------------------------------------- hapus
if ($action === 'delete') {
    require_post();
    csrf_check();
    try {
        $pdo->prepare('DELETE FROM pembelian WHERE id_pembelian = ?')->execute([$id]);
        flash('Pembelian berhasil dihapus.');
    } catch (PDOException $ex) {
        flash($ex->getCode() === '23503'
            ? 'Tidak bisa dihapus: pembelian sudah punya barang masuk.'
            : 'Gagal menghapus: ' . $ex->getMessage(), 'error');
    }
    redirect(self_url());
}

// ---------------------------------------------------------------- detail
if ($action === 'detail' && $id) {
    $st = $pdo->prepare(
        'SELECT b.*, ps.nama_pemasok, r.id_proyek, p.nama_kapal,
                sp.nama AS pemohon, sn.nama AS penyetuju
           FROM pembelian b
           JOIN pemasok ps ON ps.id_pemasok = b.id_pemasok
           JOIN repair_list r ON r.id_repair_list = b.id_repair_list
           JOIN proyek p ON p.id_proyek = r.id_proyek
           JOIN staf sp ON sp.id_staf = b.id_staf_pemohon
           LEFT JOIN staf sn ON sn.id_staf = b.id_staf_penyetuju
          WHERE b.id_pembelian = ?'
    );
    $st->execute([$id]);
    $b = $st->fetch();
    if (!$b) { flash('Pembelian tidak ditemukan.', 'error'); redirect(self_url()); }

    $items = $pdo->prepare(
        'SELECT d.*, m.nama_material, m.satuan FROM detail_pembelian d
           JOIN material m ON m.id_material = d.id_material
          WHERE d.id_pembelian = ? ORDER BY d.no_item'
    );
    $items->execute([$id]);
    $items = $items->fetchAll();

    $masuk = $pdo->prepare(
        'SELECT bm.*, t.jumlah, t.tgl_transaksi, m.nama_material
           FROM barang_masuk bm JOIN transaksi_barang t ON t.id_transaksi = bm.id_transaksi
           JOIN material m ON m.id_material = t.id_material
          WHERE bm.id_pembelian = ? ORDER BY bm.id_transaksi'
    );
    $masuk->execute([$id]);
    $masuk = $masuk->fetchAll();

    $materials = options_from('SELECT id_material, nama_material FROM material ORDER BY nama_material', 'id_material', 'nama_material');

    $editItem = null;
    $editNo = input_int('item');
    if ($editNo) {
        foreach ($items as $it) { if ((int)$it['no_item'] === $editNo) $editItem = $it; }
    }

    $page_title = 'Pembelian #' . $id;
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <div class="grid grid--4">
      <div class="card"><div class="card__label">Pemasok</div><div style="font-size:16px;font-weight:600"><?= e($b['nama_pemasok']) ?></div></div>
      <div class="card"><div class="card__label">Proyek</div><div style="font-size:16px;font-weight:600"><?= e($b['nama_kapal']) ?></div></div>
      <div class="card"><div class="card__label">Total</div><div class="card__value"><?= rupiah($b['total_nominal']) ?></div></div>
      <div class="card"><div class="card__label">Status</div><div style="margin-top:4px"><?= badge_status($b['status_pembelian']) ?></div></div>
    </div>

    <div class="section-head"><h2>Detail Item (<?= count($items) ?>)</h2></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th class="num">#</th><th>Material</th><th class="num">Jumlah</th><th>Satuan</th>
                   <th class="num">Harga Satuan</th><th class="num">Subtotal</th><th class="num">Aksi</th></tr></thead>
        <tbody>
          <?php if (!$items): ?><tr><td colspan="7" class="empty">Belum ada item.</td></tr><?php endif; ?>
          <?php foreach ($items as $it): ?>
            <tr>
              <td class="num muted"><?= (int)$it['no_item'] ?></td>
              <td><?= e($it['nama_material']) ?></td>
              <td class="num"><?= (float)$it['jumlah'] ?></td>
              <td class="muted"><?= e($it['satuan']) ?></td>
              <td class="num"><?= rupiah($it['harga_satuan']) ?></td>
              <td class="num"><?= rupiah((float)$it['jumlah'] * (float)$it['harga_satuan']) ?></td>
              <td class="actions">
                <?php if ($b['status_pembelian'] !== 'Diterima'): ?>
                  <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= $id ?>&amp;item=<?= (int)$it['no_item'] ?>">Ubah</a>
                  <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus item ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_item">
                    <input type="hidden" name="id_pembelian" value="<?= $id ?>">
                    <input type="hidden" name="no_item" value="<?= (int)$it['no_item'] ?>">
                    <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
                  </form>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($b['status_pembelian'] !== 'Diterima'): ?>
      <div class="section-head"><h2><?= $editItem ? 'Ubah Item #' . (int)$editItem['no_item'] : 'Tambah Item' ?></h2></div>
      <form method="post" action="<?= e(self_url()) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_item">
        <input type="hidden" name="id_pembelian" value="<?= $id ?>">
        <input type="hidden" name="no_item" value="<?= $editItem ? (int)$editItem['no_item'] : 0 ?>">
        <div class="card">
          <div class="form-grid">
            <div class="field">
              <label for="id_material">Material *</label>
              <select id="id_material" name="id_material" required>
                <?php foreach ($materials as $v => $l): ?>
                  <option value="<?= e($v) ?>" <?= (string)($editItem['id_material'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="jumlah">Jumlah *</label>
              <input id="jumlah" name="jumlah" type="number" step="0.01" min="0.01" required value="<?= e($editItem['jumlah'] ?? '') ?>">
            </div>
            <div class="field">
              <label for="harga_satuan">Harga Satuan (Rp) *</label>
              <input id="harga_satuan" name="harga_satuan" type="number" step="0.01" min="0.01" required value="<?= e($editItem['harga_satuan'] ?? '') ?>">
            </div>
          </div>
          <div class="form-actions">
            <button class="btn btn--primary" type="submit"><?= $editItem ? 'Simpan Perubahan' : 'Tambah Item' ?></button>
            <?php if ($editItem): ?><a class="btn" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= $id ?>">Batal Ubah</a><?php endif; ?>
          </div>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($masuk): ?>
      <div class="section-head"><h2>Barang Masuk</h2></div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>No HPB</th><th>Material</th><th class="num">Jumlah</th><th>Waktu</th></tr></thead>
          <tbody>
            <?php foreach ($masuk as $m): ?>
              <tr>
                <td><?= e($m['no_hpb']) ?></td>
                <td><?= e($m['nama_material']) ?></td>
                <td class="num"><?= (float)$m['jumlah'] ?></td>
                <td class="muted"><?= e(date('d M Y H:i', strtotime($m['tgl_transaksi']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="form-actions">
      <a class="btn" href="<?= e(self_url()) ?>">Kembali</a>
      <?php if (!in_array($b['status_pembelian'], ['Diterima', 'Dibatalkan'], true)): ?>
        <a class="btn" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= $id ?>">Ubah Header</a>
      <?php endif; ?>

      <?php if (can('manajer') && $b['status_pembelian'] === 'Diajukan' && $items): ?>
        <form method="post" action="<?= e(self_url()) ?>" data-confirm="Setujui pembelian ini?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="approve">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn--primary" type="submit">Setujui</button>
        </form>
      <?php endif; ?>

      <?php if ($b['status_pembelian'] === 'Disetujui'): ?>
        <form method="post" action="<?= e(self_url()) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="order">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn" type="submit">Tandai Dipesan</button>
        </form>
      <?php endif; ?>

      <?php if (in_array($b['status_pembelian'], ['Disetujui', 'Dipesan'], true) && $items): ?>
        <form method="post" action="<?= e(self_url()) ?>" data-confirm="Terima barang? Stok akan bertambah dan transaksi tercatat.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="receive">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn--primary" type="submit">Terima Barang</button>
        </form>
      <?php endif; ?>

      <?php if (can('manajer') && !in_array($b['status_pembelian'], ['Diterima', 'Dibatalkan'], true)): ?>
        <form method="post" action="<?= e(self_url()) ?>" data-confirm="Batalkan pembelian ini?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn--danger" type="submit">Batalkan</button>
        </form>
      <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/includes/layout-bottom.php';
    exit;
}

// ------------------------------------------------------------ form header
if ($action === 'new' || $action === 'edit') {
    $row = ['tgl_pembelian' => date('Y-m-d'), 'status_pembelian' => 'Diajukan'];
    if ($action === 'edit' && $id) {
        $st = $pdo->prepare('SELECT * FROM pembelian WHERE id_pembelian = ?');
        $st->execute([$id]);
        $row = $st->fetch() ?: $row;
    }

    $pemasoks = options_from('SELECT id_pemasok, nama_pemasok FROM pemasok ORDER BY nama_pemasok', 'id_pemasok', 'nama_pemasok');
    $repairs  = options_from(
        'SELECT r.id_repair_list, p.nama_kapal || \' — RL #\' || r.id_repair_list AS label
           FROM repair_list r JOIN proyek p ON p.id_proyek = r.id_proyek ORDER BY r.id_repair_list DESC',
        'id_repair_list', 'label'
    );
    $stafs = options_from('SELECT id_staf, nama FROM staf ORDER BY nama', 'id_staf', 'nama');

    $page_title = ($action === 'edit' ? 'Ubah' : 'Tambah') . ' Pembelian';
    require __DIR__ . '/includes/layout-top.php';
    ?>
    <form method="post" action="<?= e(self_url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <div class="card">
        <div class="form-grid">
          <div class="field">
            <label for="tgl_pembelian">Tanggal Pembelian *</label>
            <input id="tgl_pembelian" name="tgl_pembelian" type="date" required value="<?= e($row['tgl_pembelian'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="id_pemasok">Pemasok *</label>
            <select id="id_pemasok" name="id_pemasok" required>
              <?php foreach ($pemasoks as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_pemasok'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="id_repair_list">Repair List *</label>
            <select id="id_repair_list" name="id_repair_list" required>
              <?php foreach ($repairs as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_repair_list'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="id_staf_pemohon">Staf Pemohon *</label>
            <select id="id_staf_pemohon" name="id_staf_pemohon" required>
              <?php foreach ($stafs as $v => $l): ?>
                <option value="<?= e($v) ?>" <?= (string)($row['id_staf_pemohon'] ?? '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field--full">
            <span class="hint">
              Status pembelian diatur lewat tombol aksi: <strong>Setujui</strong> (manajer),
              <strong>Tandai Dipesan</strong> (gudang), <strong>Terima Barang</strong> (gudang).
              Staf penyetuju otomatis tercatat dari akun manajer yang menyetujui.
            </span>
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

// ----------------------------------------------------------------- daftar
$rows = $pdo->query(
    "SELECT b.*, ps.nama_pemasok, p.nama_kapal, sp.nama AS pemohon
       FROM pembelian b
       JOIN pemasok ps ON ps.id_pemasok = b.id_pemasok
       JOIN repair_list r ON r.id_repair_list = b.id_repair_list
       JOIN proyek p ON p.id_proyek = r.id_proyek
       JOIN staf sp ON sp.id_staf = b.id_staf_pemohon
      ORDER BY b.id_pembelian DESC"
)->fetchAll();

$page_title = 'Pembelian';
require __DIR__ . '/includes/layout-top.php';
?>
<div class="section-head" style="margin-top:0">
  <h2><?= count($rows) ?> pembelian</h2>
  <div class="section-head__spacer"></div>
  <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Tambah Pembelian</a>
</div>
<div class="table-wrap">
  <table>
    <thead><tr><th>ID</th><th>Tanggal</th><th>Pemasok</th><th>Proyek</th><th>Pemohon</th>
               <th class="num">Total</th><th>Status</th><th class="num">Aksi</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">Belum ada pembelian.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="muted">#<?= (int)$r['id_pembelian'] ?></td>
          <td class="muted"><?= tanggal($r['tgl_pembelian']) ?></td>
          <td><?= e($r['nama_pemasok']) ?></td>
          <td><?= e($r['nama_kapal']) ?></td>
          <td class="muted"><?= e($r['pemohon']) ?></td>
          <td class="num"><?= rupiah($r['total_nominal']) ?></td>
          <td><?= badge_status($r['status_pembelian']) ?></td>
          <td class="actions">
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=detail&amp;id=<?= (int)$r['id_pembelian'] ?>">Buka</a>
            <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= (int)$r['id_pembelian'] ?>">Ubah</a>
            <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus pembelian ini?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id_pembelian'] ?>">
              <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
