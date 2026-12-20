<?php
/**
 * Mesin CRUD sederhana untuk tabel master.
 * Satu halaman cukup mendefinisikan $cfg lalu memanggil crud_run($cfg).
 *
 * Kunci konfigurasi:
 *   table, pk, title, order, list[], fields[]
 *   list  : ['kolom', 'Label', 'num'|'badge'|null, 'fmt'=>fn|'rupiah'|'tanggal']
 *   fields: ['name','label','type','required','options'=>[val=>label],'hint','step','min']
 */

function crud_column_value(array $row, array $col)
{
    $v = $row[$col[0]] ?? null;
    $fmt = $col[3]['fmt'] ?? null;
    if ($fmt === 'rupiah')  return rupiah($v);
    if ($fmt === 'tanggal') return tanggal($v);
    if (is_callable($fmt))  return $fmt($v, $row);
    return e($v);
}

function crud_input_html(array $f, $value): string
{
    $name = $f['name'];
    $type = $f['type'] ?? 'text';
    $req  = !empty($f['required']) ? ' required' : '';
    $id   = 'f_' . $name;
    $val  = (string)($value ?? '');

    if ($type === 'select') {
        $out = '<select id="' . e($id) . '" name="' . e($name) . '"' . $req . '>';
        if (!empty($f['blank'])) {
            $out .= '<option value="">— pilih —</option>';
        }
        foreach (($f['options'] ?? []) as $ov => $ol) {
            $sel = ((string)$ov === $val) ? ' selected' : '';
            $out .= '<option value="' . e($ov) . '"' . $sel . '>' . e($ol) . '</option>';
        }
        return $out . '</select>';
    }

    if ($type === 'textarea') {
        return '<textarea id="' . e($id) . '" name="' . e($name) . '"' . $req . '>' . e($val) . '</textarea>';
    }

    if ($type === 'satuan') {
        // Dropdown satuan + opsi "lain" untuk nilai di luar daftar.
        $list   = $f['list'] ?? SATUAN_MATERIAL;
        $known  = in_array($val, $list, true);
        $lainId = 'lain_' . $name;

        $out = '<select id="' . e($id) . '" name="' . e($name) . '"' . $req
             . ' onchange="satuanLain(this,\'' . e($lainId) . '\')">';
        if (!empty($f['blank'])) $out .= '<option value="">— pilih —</option>';
        foreach ($list as $u) {
            $sel = ($u === $val) ? ' selected' : '';
            $out .= '<option value="' . e($u) . '"' . $sel . '>' . e($u) . '</option>';
        }
        $out .= '<option value="__lain__"' . ($val !== '' && !$known ? ' selected' : '') . '>+ satuan lain…</option>';
        $out .= '</select>';

        $out .= '<input id="' . e($lainId) . '" name="' . e($name) . '_lain" type="text" maxlength="20"'
             . ' placeholder="tulis satuan" value="' . e($known ? '' : $val) . '"'
             . ($val !== '' && !$known ? '' : ' style="display:none"') . '>';

        $out .= '<script>
          function satuanLain(sel, lainId) {
            var el = document.getElementById(lainId);
            el.style.display = sel.value === "__lain__" ? "" : "none";
            if (sel.value === "__lain__") el.focus();
          }
        </script>';
        return $out;
    }

    $extra = '';
    if (!empty($f['maxlength'])) $extra .= ' maxlength="' . (int)$f['maxlength'] . '"';
    if (!empty($f['step']))      $extra .= ' step="' . e($f['step']) . '"';
    if (isset($f['min']))        $extra .= ' min="' . e($f['min']) . '"';
    if (!empty($f['pattern']))   $extra .= ' pattern="' . e($f['pattern']) . '" title="' . e($f['error'] ?? '') . '"';

    return '<input id="' . e($id) . '" name="' . e($name) . '" type="' . e($type) . '"'
        . ' value="' . e($val) . '"' . $req . $extra . '>';
}

/**
 * Jalankan siklus CRUD dan cetak halaman.
 * @return never
 */
function crud_run(array $cfg): never
{
    $pdo   = db();
    $table = $cfg['table'];
    $pk    = $cfg['pk'];
    $title = $cfg['title'];

    $action = input('action', 'list');
    $id     = input_int('id');

    // ---------------------------------------------------------- simpan
    if ($action === 'save') {
        require_post();
        csrf_check();

        $data = [];
        $errors = [];
        foreach ($cfg['fields'] as $f) {
            $name = $f['name'];
            $type = $f['type'] ?? 'text';

            // Satuan: dropdown + input "lain". Nilai "lain" diambil dari kolom teks.
            if ($type === 'satuan') {
                $raw = input($name, '');
                if ($raw === '__lain__') {
                    $raw = input($name . '_lain', '');
                }
                if (!empty($f['required']) && ($raw === null || $raw === '')) {
                    $errors[] = $f['label'] . ' wajib diisi.';
                    continue;
                }
                $data[$name] = ($raw === null || $raw === '') ? null : $raw;
                continue;
            }

            $raw = input($name, '');

            if (!empty($f['required']) && ($raw === null || $raw === '')) {
                $errors[] = $f['label'] . ' wajib diisi.';
                continue;
            }
            if ($raw === null || $raw === '') {
                $data[$name] = null;
                continue;
            }
            if (isset($f['validate']) && !$f['validate']($raw)) {
                $errors[] = $f['error'] ?? ($f['label'] . ' tidak valid.');
                continue;
            }
            if ($type === 'number') {
                $angka = input_num($name, NAN);
                if (!is_finite($angka)) {
                    $errors[] = $f['label'] . ' harus berupa angka.';
                    continue;
                }
                $data[$name] = $angka;
            } else {
                $data[$name] = $raw;
            }
        }

        if ($errors) {
            flash(implode(' ', $errors), 'error');
            redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
        }

        try {
            if ($id) {
                $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($data)));
                $st = $pdo->prepare("UPDATE $table SET $set WHERE $pk = :__pk");
                $st->execute($data + ['__pk' => $id]);
                flash("$title berhasil diperbarui.");
            } else {
                $cols = implode(', ', array_keys($data));
                $phs  = implode(', ', array_map(fn($c) => ":$c", array_keys($data)));
                $pdo->prepare("INSERT INTO $table ($cols) VALUES ($phs)")->execute($data);
                flash("$title berhasil ditambahkan.");
            }
        } catch (PDOException $ex) {
            $msg = match ($ex->getCode()) {
                '23505' => 'Data duplikat: ' . ($cfg['unique_hint'] ?? 'nilai unik sudah dipakai.'),
                '23514' => 'Nilai tidak memenuhi aturan data.',
                '23503' => 'Data terkait tidak ditemukan.',
                default => 'Gagal menyimpan: ' . $ex->getMessage(),
            };
            flash($msg, 'error');
            redirect(self_url() . '?' . http_build_query(['action' => $id ? 'edit' : 'new', 'id' => $id]));
        }
        redirect(self_url());
    }

    // --------------------------------------------------------- hapus
    if ($action === 'delete') {
        require_post();
        csrf_check();
        try {
            $pdo->prepare("DELETE FROM $table WHERE $pk = ?")->execute([$id]);
            flash("$title berhasil dihapus.");
        } catch (PDOException $ex) {
            $msg = $ex->getCode() === '23503'
                ? "Tidak bisa dihapus: data ini masih dipakai di tabel lain."
                : 'Gagal menghapus: ' . $ex->getMessage();
            flash($msg, 'error');
        }
        redirect(self_url());
    }

    // --------------------------------------------------- form tambah/edit
    if ($action === 'new' || $action === 'edit') {
        $row = [];
        if ($action === 'edit' && $id) {
            $st = $pdo->prepare("SELECT * FROM $table WHERE $pk = ?");
            $st->execute([$id]);
            $row = $st->fetch() ?: [];
            if (!$row) {
                flash('Data tidak ditemukan.', 'error');
                redirect(self_url());
            }
        }

        $page_title = ($action === 'edit' ? 'Ubah ' : 'Tambah ') . $title;
        require __DIR__ . '/layout-top.php';
        ?>
        <form method="post" action="<?= e(self_url()) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int)$id ?>">
          <div class="card">
            <div class="form-grid">
              <?php foreach ($cfg['fields'] as $f):
                  $full = !empty($f['full']) || ($f['type'] ?? '') === 'textarea'; ?>
                <div class="field <?= $full ? 'field--full' : '' ?>">
                  <label for="f_<?= e($f['name']) ?>">
                    <?= e($f['label']) ?><?= !empty($f['required']) ? ' *' : '' ?>
                  </label>
                  <?= crud_input_html($f, $row[$f['name']] ?? ($f['default'] ?? '')) ?>
                  <?php if (!empty($f['hint'])): ?>
                    <span class="hint"><?= e($f['hint']) ?></span>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="form-actions">
              <button class="btn btn--primary" type="submit">Simpan</button>
              <a class="btn" href="<?= e(self_url()) ?>">Batal</a>
            </div>
          </div>
        </form>
        <?php
        require __DIR__ . '/layout-bottom.php';
        exit;
    }

    // ---------------------------------------------------------- daftar
    $sql = $cfg['list_query'] ?? "SELECT * FROM $table ORDER BY " . ($cfg['order'] ?? $pk);
    $rows = $pdo->query($sql)->fetchAll();

    $page_title = $title;
    require __DIR__ . '/layout-top.php';
    ?>
    <div class="section-head" style="margin-top:0">
      <h2><?= count($rows) ?> data</h2>
      <div class="section-head__spacer"></div>
      <?php if (!empty($cfg['can_create'])): ?>
        <a class="btn btn--primary" href="<?= e(self_url()) ?>?action=new">Tambah <?= e($title) ?></a>
      <?php endif; ?>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <?php foreach ($cfg['list'] as $c): ?>
              <th class="<?= ($c[2] ?? '') === 'num' ? 'num' : '' ?>"><?= e($c[1]) ?></th>
            <?php endforeach; ?>
            <th class="num">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="<?= count($cfg['list']) + 1 ?>" class="empty">Belum ada data.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <?php foreach ($cfg['list'] as $c): ?>
                <td class="<?= ($c[2] ?? '') === 'num' ? 'num' : '' ?>"><?= crud_column_value($r, $c) ?></td>
              <?php endforeach; ?>
              <td class="actions">
                <a class="btn btn--sm" href="<?= e(self_url()) ?>?action=edit&amp;id=<?= (int)$r[$pk] ?>">Ubah</a>
                <?php if (!empty($cfg['can_delete'])): ?>
                  <form method="post" action="<?= e(self_url()) ?>" style="display:inline" data-confirm="Hapus data ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r[$pk] ?>">
                    <button class="btn btn--sm btn--danger" type="submit">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
    require __DIR__ . '/layout-bottom.php';
    exit;
}
