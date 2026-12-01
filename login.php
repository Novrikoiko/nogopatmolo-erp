<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(url('dashboard.php'));
}

$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $error = attempt_login(input('username', ''), $_POST['password'] ?? '');
    if ($error === null) {
        $to = $_SESSION['redirect_after_login'] ?? '/dashboard.php';
        unset($_SESSION['redirect_after_login']);
        redirect($to);
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
<script>
  try {
    var t = localStorage.getItem('theme');
    if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t;
  } catch (e) {}
</script>
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="brand">
      <div class="brand__mark">N</div>
      <div>
        <div class="brand__name">Reparasi Kapal</div>
        <div class="brand__sub">ERP Reparasi Kapal</div>
      </div>
    </div>

    <h2>Masuk ke sistem</h2>
    <p class="sub">Sistem penentuan Harga Pokok Produksi (HPP) reparasi kapal.</p>

    <?php if ($error): ?>
      <div class="alert alert--error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" required autofocus
               value="<?= e(input('username', '')) ?>">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required>
      </div>
      <button class="btn btn--primary" type="submit">Masuk</button>
    </form>

    <div class="login-hint">
      Akun demo (password sama: <code>nogopatmolo</code>)<br>
      <code>marketing</code> · <code>akuntan</code> · <code>gudang</code> · <code>manajer</code>
    </div>
  </div>
</div>
</body>
</html>
