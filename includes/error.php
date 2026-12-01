<?php
/**
 * Halaman error sederhana yang tetap memakai tema aplikasi.
 * Dipanggil dari require_role() dan halaman lain saat akses ditolak.
 */
function abort_page(int $code, string $judul, string $pesan): never
{
    http_response_code($code);

    $u = function_exists('current_user') ? current_user() : null;
    ?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> · <?= defined('APP_NAME') ? APP_NAME : 'ERP Reparasi Kapal' ?></title>
<link rel="stylesheet" href="<?= function_exists('url') ? url('assets/css/app.css') : '/assets/css/app.css' ?>">
<script>
  try {
    var t = localStorage.getItem('theme');
    if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t;
  } catch (e) {}
</script>
</head>
<body>
<div class="login-wrap">
  <div class="login-card" style="text-align:center">
    <div style="font-size:44px;font-weight:800;letter-spacing:-.03em;color:var(--accent-text);line-height:1">
      <?= $code ?>
    </div>
    <h2 style="margin-top:10px"><?= e($judul) ?></h2>
    <p class="sub" style="margin-top:8px"><?= e($pesan) ?></p>

    <?php if ($u): ?>
      <div class="login-hint" style="text-align:left">
        Masuk sebagai <strong><?= e($u['nama']) ?></strong>
        (<code><?= e($u['role']) ?></code>).
        Halaman ini memerlukan peran yang berbeda.
      </div>
    <?php endif; ?>

    <div style="display:flex;gap:8px;margin-top:18px">
      <a class="btn" style="flex:1" href="<?= function_exists('url') ? url('dashboard.php') : '/dashboard.php' ?>">Dashboard</a>
      <a class="btn" style="flex:1" href="<?= function_exists('url') ? url('logout.php') : '/logout.php' ?>">Keluar</a>
    </div>
  </div>
</div>
</body>
</html>
    <?php
    exit;
}
