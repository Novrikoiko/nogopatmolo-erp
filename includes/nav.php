<?php
/**
 * Peta menu + izin akses. Satu-satunya sumber kebenaran.
 * Sidebar dan tombol lintas-halaman membaca daftar ini, jadi tidak mungkin
 * ada tautan ke halaman yang akan menolak role tersebut.
 *
 * Format: [file, label, ikon, role yang boleh]. 'manajer' selalu boleh.
 */
function nav_groups(): array
{
    return [
        'Dashboard' => [
            ['dashboard.php', 'Dashboard', 'grid', []],
        ],
        'Penjualan' => [
            ['proyek.php',      'Proyek',      'ship',      ['marketing', 'akuntan']],
            ['repair_list.php', 'Repair List', 'clipboard', ['marketing', 'akuntan', 'gudang']],
        ],
        'Pengadaan' => [
            ['pembelian.php', 'Pembelian',      'cart',   ['gudang', 'akuntan']],
            ['gudang.php',    'Gudang',         'box',    ['gudang']],
            ['jasa.php',      'Pemakaian Jasa', 'wrench', ['gudang', 'akuntan']],
        ],
        'Keuangan' => [
            ['hpp.php',     'HPP',     'calc',    ['akuntan']],
            ['invoice.php', 'Invoice', 'receipt', ['akuntan']],
        ],
        'Master Data' => [
            ['customer.php',   'Customer', 'users',  []],
            ['pemasok.php',    'Pemasok',  'truck',  []],
            ['material.php',   'Material', 'layers', []],
            ['jasa_master.php','Jasa',     'wrench', []],
            ['staf.php',       'Staf',     'id',     []],
        ],
        'Laporan' => [
            ['laporan.php', 'Laporan MO', 'chart',  []],
            ['cek.php',     'Cek Sistem', 'search', []],
        ],
    ];
}

/** Role yang boleh membuka sebuah halaman, atau null bila tidak terdaftar. */
function nav_roles(string $file): ?array
{
    foreach (nav_groups() as $links) {
        foreach ($links as [$f, , , $roles]) {
            if ($f === $file) return $roles;
        }
    }
    return null;
}

/** Boleh membuka halaman ini? Dipakai untuk menyembunyikan tautan. */
function can_open(string $file): bool
{
    $roles = nav_roles($file);
    if ($roles === null || $roles === []) return true;   // [] = semua role
    return can(...$roles);
}
