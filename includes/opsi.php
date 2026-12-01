<?php
/**
 * Daftar pilihan & penomoran otomatis.
 * Satu tempat untuk semua modul, supaya format nomor dan satuan konsisten.
 */

const SATUAN_MATERIAL = [
    'pcs', 'kg', 'liter', 'meter', 'batang', 'roll', 'tube', 'set', 'lembar', 'sak',
];

const SATUAN_JASA = [
    'm2', 'm3', 'meter', 'titik', 'unit', 'kali', 'hari', 'jam', 'paket',
];

/** Daftar satuan sesuai jenis katalog. */
function satuan_list(string $jenis): array
{
    return $jenis === 'jasa' ? SATUAN_JASA : SATUAN_MATERIAL;
}

/**
 * Nomor urut berikutnya untuk pola seperti 'RAB/2026/' → 'RAB/2026/004'.
 *
 * Membaca semua nomor yang berawalan sama, mengambil angka terbesar, lalu +1.
 * Nomor yang tidak berakhiran angka (mis. 'jkjh8uhkjhu') diabaikan, jadi data
 * lama yang berantakan tidak merusak urutan.
 *
 * $tabel dan $kolom hanya diisi nama tetap dari kode, bukan dari input user.
 */
function nomor_berikut(string $tabel, string $kolom, string $prefix, int $pad = 3): string
{
    $st = db()->prepare("SELECT $kolom AS n FROM $tabel WHERE $kolom LIKE ?");
    $st->execute([$prefix . '%']);

    $max = 0;
    foreach ($st as $r) {
        $tail = substr((string)$r['n'], strlen($prefix));
        if ($tail !== '' && ctype_digit($tail)) {
            $max = max($max, (int)$tail);
        }
    }
    return $prefix . str_pad((string)($max + 1), $pad, '0', STR_PAD_LEFT);
}

/** Nomor RAB berikutnya untuk tahun berjalan. */
function nomor_rab_berikut(): string
{
    return nomor_berikut('repair_list_utama', 'nomor_rab', 'RAB/' . date('Y') . '/');
}

/** Nomor invoice berikutnya untuk tahun berjalan. */
function nomor_invoice_berikut(): string
{
    return nomor_berikut('invoice', 'no_invoice', 'INV/' . date('Y') . '/');
}

/** Nomor form pengeluaran barang berikutnya. */
function nomor_form_pb_berikut(): string
{
    return nomor_berikut('barang_keluar', 'no_form_pb', 'PB/' . date('Y') . '/');
}
