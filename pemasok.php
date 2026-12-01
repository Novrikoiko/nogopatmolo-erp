<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_once __DIR__ . '/includes/crud.php';

crud_run([
    'table' => 'pemasok',
    'pk'    => 'id_pemasok',
    'title' => 'Pemasok',
    'order' => 'nama_pemasok',
    'can_create' => true,
    'can_delete' => true,
    'list' => [
        ['id_pemasok', 'ID', 'num'],
        ['nama_pemasok', 'Nama Pemasok'],
        ['alamat', 'Alamat'],
        ['telepon', 'Telepon'],
    ],
    'fields' => [
        ['name' => 'nama_pemasok', 'label' => 'Nama Pemasok', 'required' => true, 'maxlength' => 100],
        ['name' => 'telepon', 'label' => 'Telepon', 'maxlength' => 20],
        ['name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea', 'maxlength' => 200],
    ],
]);
