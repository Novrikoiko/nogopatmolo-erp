<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_once __DIR__ . '/includes/crud.php';

crud_run([
    'table' => 'customer',
    'pk'    => 'id_customer',
    'title' => 'Customer',
    'order' => 'nama_customer',
    'can_create' => true,
    'can_delete' => true,
    'list' => [
        ['id_customer', 'ID', 'num'],
        ['nama_customer', 'Nama Customer'],
        ['alamat', 'Alamat'],
        ['telepon', 'Telepon'],
        ['email', 'Email'],
    ],
    'fields' => [
        ['name' => 'nama_customer', 'label' => 'Nama Customer', 'required' => true, 'maxlength' => 100],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'maxlength' => 100, 'hint' => 'Harus unik.'],
        ['name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea', 'maxlength' => 200],
        ['name' => 'telepon', 'label' => 'Telepon', 'maxlength' => 20,
         'pattern' => '^(?:\+?[0-9]|\([0-9])[0-9 ()\-]*$', 'validate' => 'telepon_valid',
         'error' => 'Telepon harus 8-15 digit dan hanya boleh berisi angka, spasi, +, tanda hubung, atau tanda kurung.',
         'hint' => 'Contoh: 0411-321456 atau +62 812-3456-7890.'],
    ],
]);
