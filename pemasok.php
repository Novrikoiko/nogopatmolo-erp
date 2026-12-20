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
        ['name' => 'telepon', 'label' => 'Telepon', 'maxlength' => 20,
         'pattern' => '^(?:\+?[0-9]|\([0-9])[0-9 ()\-]*$', 'validate' => 'telepon_valid',
         'error' => 'Telepon harus 8-15 digit dan hanya boleh berisi angka, spasi, +, tanda hubung, atau tanda kurung.',
         'hint' => 'Contoh: 0411-321456 atau +62 812-3456-7890.'],
        ['name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea', 'maxlength' => 200],
    ],
]);
