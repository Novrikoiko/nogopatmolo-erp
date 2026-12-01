<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_once __DIR__ . '/includes/crud.php';

crud_run([
    'table' => 'material',
    'pk'    => 'id_material',
    'title' => 'Material',
    'order' => 'nama_material',
    'can_create' => true,
    'can_delete' => true,
    'list_query' => "SELECT m.*, COALESCE(SUM(ps.jumlah_stok),0) AS total_stok
                       FROM material m LEFT JOIN persediaan ps ON ps.id_material = m.id_material
                      GROUP BY m.id_material ORDER BY m.nama_material",
    'list' => [
        ['id_material', 'ID', 'num'],
        ['nama_material', 'Nama Material'],
        ['satuan', 'Satuan'],
        ['harga_satuan_terkini', 'Harga Satuan', 'num', ['fmt' => 'rupiah']],
        ['total_stok', 'Total Stok', 'num', ['fmt' => fn($v) => (float)$v]],
    ],
    'fields' => [
        ['name' => 'nama_material', 'label' => 'Nama Material', 'required' => true, 'maxlength' => 100],
        ['name' => 'satuan', 'label' => 'Satuan', 'type' => 'satuan', 'required' => true,
         'list' => SATUAN_MATERIAL, 'hint' => 'Pilih dari daftar, atau "satuan lain" bila belum ada.'],
        ['name' => 'harga_satuan_terkini', 'label' => 'Harga Satuan Terkini (Rp)', 'type' => 'number', 'required' => true, 'step' => '0.01', 'min' => 0],
    ],
]);
