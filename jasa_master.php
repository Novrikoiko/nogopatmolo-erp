<?php
require_once __DIR__ . '/includes/init.php';
require_login();
require_once __DIR__ . '/includes/crud.php';

crud_run([
    'table' => 'jasa_pekerjaan',
    'pk'    => 'id_jasa',
    'title' => 'Jasa',
    'order' => 'nama_jasa',
    'can_create' => true,
    'can_delete' => true,
    'list' => [
        ['id_jasa', 'ID', 'num'],
        ['nama_jasa', 'Nama Jasa'],
        ['satuan', 'Satuan'],
        ['tarif_standar', 'Tarif Standar', 'num', ['fmt' => 'rupiah']],
    ],
    'fields' => [
        ['name' => 'nama_jasa', 'label' => 'Nama Jasa', 'required' => true, 'maxlength' => 100],
        ['name' => 'satuan', 'label' => 'Satuan', 'type' => 'satuan', 'required' => true,
         'list' => SATUAN_JASA, 'hint' => 'Pilih dari daftar, atau "satuan lain" bila belum ada.'],
        ['name' => 'tarif_standar', 'label' => 'Tarif Standar (Rp)', 'type' => 'number', 'required' => true, 'step' => '0.01', 'min' => 0],
    ],
]);
