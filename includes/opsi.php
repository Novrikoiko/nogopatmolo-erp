<?php
const SATUAN_MATERIAL = [
    'pcs', 'kg', 'liter', 'meter', 'batang', 'roll', 'tube', 'set', 'lembar', 'sak',
];

const SATUAN_JASA = [
    'm2', 'm3', 'meter', 'titik', 'unit', 'kali', 'hari', 'jam', 'paket',
];

function satuan_list(string $jenis): array
{
    return $jenis === 'jasa' ? SATUAN_JASA : SATUAN_MATERIAL;
}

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

function nomor_rab_berikut(): string
{
    return nomor_berikut('repair_list_utama', 'nomor_rab', 'RAB/' . date('Y') . '/');
}

function nomor_invoice_berikut(): string
{
    return nomor_berikut('invoice', 'no_invoice', 'INV/' . date('Y') . '/');
}

function nomor_form_pb_berikut(): string
{
    return nomor_berikut('barang_keluar', 'no_form_pb', 'PB/' . date('Y') . '/');
}
