<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_once __DIR__ . '/includes/crud.php';

// Pilihan atasan: semua staf selain dirinya sendiri (dicek saat simpan).
$atasan = ['' => '— tidak ada —'];
foreach (db()->query('SELECT id_staf, nama FROM staf ORDER BY nama') as $s) {
    $atasan[$s['id_staf']] = $s['nama'];
}

crud_run([
    'table' => 'staf',
    'pk'    => 'id_staf',
    'title' => 'Staf',
    'order' => 'nama',
    'can_create' => true,
    'can_delete' => true,
    'list_query' => "SELECT s.*, a.nama AS nama_atasan
                       FROM staf s LEFT JOIN staf a ON a.id_staf = s.id_atasan
                      ORDER BY s.nama",
    'list' => [
        ['id_staf', 'ID', 'num'],
        ['nama', 'Nama'],
        ['jabatan', 'Jabatan'],
        ['divisi', 'Divisi'],
        ['nama_atasan', 'Atasan'],
    ],
    'fields' => [
        ['name' => 'nama', 'label' => 'Nama', 'required' => true, 'maxlength' => 100],
        ['name' => 'jabatan', 'label' => 'Jabatan', 'required' => true, 'maxlength' => 50],
        ['name' => 'divisi', 'label' => 'Divisi', 'required' => true, 'maxlength' => 50],
        ['name' => 'id_atasan', 'label' => 'Atasan Langsung', 'type' => 'select', 'options' => $atasan],
    ],
]);
