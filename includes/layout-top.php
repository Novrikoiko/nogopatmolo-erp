<?php
// Layout pembuka. Set $page_title dan (opsional) $page_subtitle sebelum include.
$u = current_user();
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');

// Sidebar mengikuti peta izin; grup kosong tidak ditampilkan.
$nav = [];
foreach (nav_groups() as $group => $links) {
    $visible = array_values(array_filter($links, fn($l) => can_open($l[0])));
    if ($visible) $nav[$group] = $visible;
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title ?? 'Dashboard') ?> · <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= url('assets/css/app.css') ?>">
<script>
  // Terapkan tema tersimpan sebelum paint supaya tidak berkedip.
  try {
    var t = new URLSearchParams(location.search).get('theme') || localStorage.getItem('theme');
    if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t;
  } catch (e) {}
</script>
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand__mark">N</div>
      <div>
        <div class="brand__name">Reparasi Kapal</div>
        <div class="brand__sub">ERP Reparasi Kapal</div>
      </div>
    </div>

    <?php foreach ($nav as $group => $links): ?>
      <div class="nav-group nav">
        <div class="nav-label"><?= e($group) ?></div>
        <?php foreach ($links as [$file, $label, $icon]): ?>
          <a href="<?= url($file) ?>" class="<?= $current === $file ? 'is-active' : '' ?>">
            <span class="ico"><?= icon($icon) ?></span>
            <?= e($label) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>

    <div class="sidebar__foot">
      <div class="who">
        <div class="who__avatar"><?= e(mb_strtoupper(mb_substr($u['nama'] ?? '?', 0, 1))) ?></div>
        <div>
          <div class="who__name"><?= e($u['nama'] ?? '') ?></div>
          <div class="who__role"><?= e($u['role'] ?? '') ?></div>
        </div>
      </div>
      <a class="btn btn--ghost btn--sm" href="<?= url('logout.php') ?>" style="width:100%;margin-top:8px">Keluar</a>
    </div>
  </aside>

  <main class="main">
    <header class="topbar">
      <h1><?= e($page_title ?? 'Dashboard') ?></h1>
      <div class="topbar__spacer"></div>
      <span class="topbar__meta"><?= date('l, d M Y') ?></span>
      <button class="btn btn--ghost btn--sm" type="button" id="theme-toggle" title="Ganti tema">Tema</button>
    </header>

    <div class="content">
      <?php foreach (take_flash() as $f): ?>
        <div class="alert alert--<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
      <?php endforeach; ?>
