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
        ['name' => 'telepon', 'label' => 'Telepon', 'maxlength' => 20],
    ],
]);
