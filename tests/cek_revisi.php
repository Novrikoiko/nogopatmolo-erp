<?php
// Pemeriksaan mandiri untuk revisi Fase 5: angka desimal dan nomor telepon.
require __DIR__ . '/../includes/helpers.php';

$gagal = 0;
$cek = function (bool $ok, string $pesan) use (&$gagal): void {
    if (!$ok) {
        $gagal++;
        fwrite(STDERR, "GAGAL: $pesan\n");
    }
};

$angka = [
    '1.5' => 1.5, '1,5' => 1.5, '0.25' => 0.25, '1500' => 1500.0,
    '1.500,25' => 1500.25, '1,500.25' => 1500.25, ' 12,75 ' => 12.75,
];
foreach ($angka as $masukan => $harus) {
    $_POST['angka'] = (string)$masukan;
    $hasil = input_num('angka');
    $cek(abs($hasil - $harus) < 0.000001, "input_num('$masukan') = $hasil, harus $harus");
}
$_POST['angka'] = '12abc';
$cek(input_num('angka', -1) === -1.0, 'angka tidak valid harus memakai nilai default');

foreach (['0411-321456', '+62 812-3456-7890', '(0411) 321-456', '081234567890'] as $v) {
    $cek(telepon_valid($v), "telepon '$v' seharusnya valid");
}
foreach (['0812abc45678', '1234', '0812.3456.789', '----12345678'] as $v) {
    $cek(!telepon_valid($v), "telepon '$v' seharusnya ditolak");
}

if ($gagal > 0) {
    fwrite(STDERR, "$gagal pemeriksaan gagal.\n");
    exit(1);
}
echo "OK: " . count($angka) . " format angka, 1 input tidak valid, dan 8 format telepon lolos.\n";
