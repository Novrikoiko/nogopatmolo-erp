-- =====================================================================
-- 02_seed.sql — Data contoh untuk demo & pengujian 9 Mission Objective
-- Jalankan setelah 01_auth.sql
--   psql -U postgres -d nogopatmolo_data -f sql/02_seed.sql
-- Aman dijalankan ulang: diawali TRUNCATE ... RESTART IDENTITY CASCADE.
-- =====================================================================

BEGIN;

TRUNCATE TABLE public.invoice,
               public.hpp,
               public.pemakaian_jasa,
               public.barang_keluar,
               public.barang_masuk,
               public.transaksi_barang,
               public.detail_pembelian,
               public.pembelian,
               public.detail_repair_list,
               public.repair_list_tambahan,
               public.repair_list_utama,
               public.repair_list,
               public.riwayat_status_proyek,
               public.proyek,
               public.persediaan,
               public.jasa_pekerjaan,
               public.material,
               public.pemasok,
               public.customer,
               public.pengguna,
               public.staf
        RESTART IDENTITY CASCADE;

-- ---------------------------------------------------------------------
-- staf (id_atasan menunjuk staf lain → urutan insert penting)
-- ---------------------------------------------------------------------
INSERT INTO public.staf (id_staf, nama, jabatan, divisi, id_atasan) VALUES
 (1, 'Ir. Bambang Suherman',   'Direktur Utama',      'Manajemen',  NULL),
 (2, 'Hendra Wijaya',          'Manajer Operasional', 'Manajemen',  1),
 (3, 'Siti Rahmawati',         'Staf Marketing',      'Marketing',  2),
 (4, 'Andi Prasetyo',          'Akuntan',             'Keuangan',   2),
 (5, 'Joko Santoso',           'Staf Gudang',         'Logistik',   2),
 (6, 'Nurul Hidayah',          'Staf Marketing',      'Marketing',  2);

-- ---------------------------------------------------------------------
-- customer
-- ---------------------------------------------------------------------
INSERT INTO public.customer (id_customer, nama_customer, alamat, telepon, email) VALUES
 (1, 'PT Samudera Nusantara',   'Jl. Pelabuhan No. 12, Makassar',      '0411-321456', 'ops@samuderanusa.co.id'),
 (2, 'PT Bahari Jaya Shipping', 'Jl. Yos Sudarso No. 88, Surabaya',    '031-7788990', 'fleet@baharijaya.co.id'),
 (3, 'CV Armada Timur',         'Jl. Dermaga Raya No. 5, Bitung',      '0438-221100', 'admin@armadatimur.co.id'),
 (4, 'PT Karya Laut Mandiri',   'Jl. Raya Pelabuhan No. 40, Semarang', '024-6654321', 'proc@karyalaut.co.id'),
 (5, 'Koperasi Nelayan Makassar','Jl. Paotere No. 3, Makassar',        '0411-998877', 'koperasi.paotere@gmail.com');

-- ---------------------------------------------------------------------
-- pemasok
-- ---------------------------------------------------------------------
INSERT INTO public.pemasok (id_pemasok, nama_pemasok, alamat, telepon) VALUES
 (1, 'PT Baja Perkasa',      'Kawasan Industri Makassar Blok A5', '0411-445566'),
 (2, 'CV Cat Marine',        'Jl. Industri Kecil No. 21, Surabaya','031-3344556'),
 (3, 'Toko Teknik Bahari',   'Jl. Nusantara No. 77, Makassar',    '0411-223344');

-- ---------------------------------------------------------------------
-- material
-- ---------------------------------------------------------------------
INSERT INTO public.material (id_material, nama_material, satuan, harga_satuan_terkini) VALUES
 (1,  'Plat Baja 10mm',        'kg',    18000.00),
 (2,  'Pipa Seamless 2 inci',  'batang',250000.00),
 (3,  'Cat Anti Fouling',      'liter', 185000.00),
 (4,  'Elektroda Las',         'kg',    32000.00),
 (5,  'Baut Stainless M12',    'pcs',   8500.00),
 (6,  'Packing Gasket',        'pcs',   45000.00),
 (7,  'Zinc Anode',            'pcs',   320000.00),
 (8,  'Thinner',               'liter', 28000.00),
 (9,  'Kawat Las MIG',         'roll',  210000.00),
 (10, 'Sealant Marine',        'tube',  62000.00);

-- ---------------------------------------------------------------------
-- jasa_pekerjaan
-- ---------------------------------------------------------------------
INSERT INTO public.jasa_pekerjaan (id_jasa, nama_jasa, satuan, tarif_standar) VALUES
 (1, 'Sandblasting',              'm2',    85000.00),
 (2, 'Pengecatan Dasar',          'm2',    45000.00),
 (3, 'Pengelasan Lambung',        'meter', 275000.00),
 (4, 'Bongkar Pasang Propeller',  'unit',  3500000.00),
 (5, 'Inspeksi BKI',              'kali',  2500000.00),
 (6, 'Perbaikan Sistem Pipa',     'titik', 450000.00);

-- ---------------------------------------------------------------------
-- persediaan (3 baris sengaja di bawah 10 untuk MO-5)
-- ---------------------------------------------------------------------
INSERT INTO public.persediaan (id_material, kode_lokasi, jumlah_stok) VALUES
 (1,  'A-01', 240.00),
 (2,  'A-02', 35.00),
 (3,  'B-01', 8.00),
 (4,  'B-02', 120.00),
 (5,  'C-01', 450.00),
 (6,  'C-02', 6.00),
 (7,  'C-03', 24.00),
 (8,  'D-01', 60.00),
 (9,  'D-02', 15.00),
 (10, 'D-03', 4.00);

-- ---------------------------------------------------------------------
-- proyek
-- ---------------------------------------------------------------------
INSERT INTO public.proyek (id_proyek, nama_kapal, lokasi_dock, tgl_permintaan, status_proyek, id_customer, id_staf_marketing) VALUES
 (1, 'KM Sinar Jaya',    'Dock A', '2026-01-10', 'Berjalan', 1, 3),
 (2, 'KM Bahari Indah',  'Dock B', '2026-02-05', 'Berjalan', 2, 3),
 (3, 'KM Armada 7',      'Dock C', '2026-03-01', 'Diminta',  3, 6),
 (4, 'KM Karya Laut 2',  'Dock A', '2025-11-20', 'Ditagih',  4, 6);

-- ---------------------------------------------------------------------
-- riwayat_status_proyek
-- ---------------------------------------------------------------------
INSERT INTO public.riwayat_status_proyek (id_proyek, no_urut, status_baru, tgl_perubahan) VALUES
 (1, 1, 'Diminta',  '2026-01-10 08:15:00'),
 (1, 2, 'Berjalan', '2026-01-12 09:00:00'),
 (2, 1, 'Diminta',  '2026-02-05 10:30:00'),
 (2, 2, 'Berjalan', '2026-02-08 08:45:00'),
 (3, 1, 'Diminta',  '2026-03-01 13:20:00'),
 (4, 1, 'Diminta',  '2025-11-20 09:10:00'),
 (4, 2, 'Berjalan', '2025-11-22 08:00:00'),
 (4, 3, 'Selesai',  '2025-12-01 16:40:00'),
 (4, 4, 'Ditagih',  '2025-12-05 10:05:00');

-- ---------------------------------------------------------------------
-- repair_list + turunannya
-- ---------------------------------------------------------------------
INSERT INTO public.repair_list (id_repair_list, tgl_dibuat, status_persetujuan, id_proyek) VALUES
 (1, '2026-01-11', 'Disetujui', 1),
 (2, '2026-02-06', 'Disetujui', 2),
 (3, '2026-03-02', 'Menunggu',  3),
 (4, '2025-11-21', 'Disetujui', 4);

INSERT INTO public.repair_list_utama (id_repair_list, nomor_rab) VALUES
 (1, 'RAB/2026/001'),
 (2, 'RAB/2026/002'),
 (4, 'RAB/2025/014');

INSERT INTO public.repair_list_tambahan (id_repair_list, no_tambahan, alasan_tambahan) VALUES
 (2, 1, 'Penambahan area lambung yang keropos setelah sandblasting');

INSERT INTO public.detail_repair_list (id_repair_list, no_item, jenis_item, jumlah_diminta, id_material, id_jasa) VALUES
 (1, 1, 'Material', 120.00, 1, NULL),
 (1, 2, 'Material',   4.00, 2, NULL),
 (1, 3, 'Material',  10.00, 3, NULL),
 (1, 4, 'Jasa',      40.00, NULL, 1),
 (1, 5, 'Jasa',      40.00, NULL, 2),
 (2, 1, 'Material',  60.00, 1, NULL),
 (2, 2, 'Material',   6.00, 3, NULL),
 (2, 3, 'Jasa',      25.00, NULL, 3),
 (2, 4, 'Material',   2.00, 7, NULL),
 (3, 1, 'Material',  30.00, 1, NULL),
 (3, 2, 'Jasa',      20.00, NULL, 1),
 (4, 1, 'Material',  80.00, 1, NULL),
 (4, 2, 'Material',   3.00, 2, NULL),
 (4, 3, 'Jasa',       1.00, NULL, 4),
 (4, 4, 'Jasa',       1.00, NULL, 5);

-- ---------------------------------------------------------------------
-- pembelian + detail
-- ---------------------------------------------------------------------
INSERT INTO public.pembelian (id_pembelian, tgl_pembelian, total_nominal, status_pembelian, id_pemasok, id_repair_list, id_staf_pemohon, id_staf_penyetuju) VALUES
 (1, '2026-01-12', 3160000.00, 'Diterima',  1, 1, 5, 2),
 (2, '2026-02-08', 1110000.00, 'Disetujui', 2, 2, 5, 2),
 (3, '2026-03-02',  850000.00, 'Diajukan',  3, 3, 5, NULL);

INSERT INTO public.detail_pembelian (id_pembelian, no_item, jumlah, harga_satuan, id_material) VALUES
 (1, 1, 120.00, 18000.00, 1),
 (1, 2,   4.00, 250000.00, 2),
 (2, 1,   6.00, 185000.00, 3),
 (3, 1, 100.00, 8500.00, 5);

-- ---------------------------------------------------------------------
-- transaksi_barang + barang_masuk / barang_keluar
-- ---------------------------------------------------------------------
INSERT INTO public.transaksi_barang (id_transaksi, tgl_transaksi, jumlah, harga_satuan_tercatat, id_material, id_staf_input, id_staf_penyetuju) VALUES
 (1, '2026-01-15 09:00:00', 120.00, 18000.00,  1, 5, 2),
 (2, '2026-01-15 09:05:00',   4.00, 250000.00, 2, 5, 2),
 (3, '2026-01-20 10:00:00', 100.00, 18000.00,  1, 5, 2),
 (4, '2026-01-22 14:30:00',   3.00, 250000.00, 2, 5, 2),
 (5, '2026-02-12 08:20:00',  50.00, 18000.00,  1, 5, 2),
 (6, '2025-11-25 11:10:00',  70.00, 18000.00,  1, 5, 2);

-- barang masuk (dari pembelian 1)
INSERT INTO public.barang_masuk (id_transaksi, no_hpb, id_pembelian) VALUES
 (1, 'HPB/2026/001', 1),
 (2, 'HPB/2026/002', 1);

-- barang keluar (untuk item repair list)
INSERT INTO public.barang_keluar (id_transaksi, no_form_pb, id_repair_list, no_item) VALUES
 (3, 'PB/2026/001', 1, 1),
 (4, 'PB/2026/002', 1, 2),
 (5, 'PB/2026/003', 2, 1),
 (6, 'PB/2025/010', 4, 1);

-- ---------------------------------------------------------------------
-- pemakaian_jasa
-- ---------------------------------------------------------------------
INSERT INTO public.pemakaian_jasa (id_proyek, no_urut, volume, tarif_aktual, tgl_pekerjaan, id_jasa) VALUES
 (1, 1, 40.00, 85000.00,  '2026-01-25', 1),
 (1, 2, 40.00, 45000.00,  '2026-01-28', 2),
 (2, 1, 25.00, 275000.00, '2026-02-15', 3),
 (4, 1,  1.00, 3500000.00,'2025-11-28', 4),
 (4, 2,  1.00, 2500000.00,'2025-11-30', 5);

-- ---------------------------------------------------------------------
-- hpp  (material & jasa konsisten dengan transaksi di atas)
--   proyek 1 : 2.550.000 + 5.200.000 = 7.750.000
--   proyek 2 :   900.000 + 6.875.000 = 7.775.000
--   proyek 4 : 1.260.000 + 6.000.000 = 7.260.000
-- ---------------------------------------------------------------------
INSERT INTO public.hpp (id_proyek, versi, tgl_hitung, total_material, total_jasa, total_hpp, status_hpp, id_staf_akuntan) VALUES
 (1, 1, '2026-02-01 09:00:00', 2550000.00, 5200000.00, 7750000.00, 'Final', 4),
 (2, 1, '2026-03-01 09:00:00',  900000.00, 6875000.00, 7775000.00, 'Draft', 4),
 (2, 2, '2026-03-03 10:30:00',  900000.00, 6875000.00, 7775000.00, 'Final', 4),
 (4, 1, '2025-12-02 08:00:00', 1260000.00, 6000000.00, 7260000.00, 'Final', 4);

-- ---------------------------------------------------------------------
-- invoice
-- ---------------------------------------------------------------------
INSERT INTO public.invoice (no_invoice, jenis_invoice, tgl_terbit, nominal, status_bayar, id_proyek, versi_hpp) VALUES
 ('INV/2026/001', 'DP',        '2026-02-01', 3875000.00, 'Lunas',       1, 1),
 ('INV/2026/002', 'Pelunasan', '2026-03-01', 3875000.00, 'Belum Bayar', 1, 1),
 ('INV/2026/003', 'Termin',    '2026-03-05', 3000000.00, 'Sebagian',    2, 2),
 ('INV/2025/010', 'Pelunasan', '2025-12-05', 7260000.00, 'Lunas',       4, 1);

-- ---------------------------------------------------------------------
-- pengguna  (password semua: nogopatmolo)
-- ---------------------------------------------------------------------
INSERT INTO public.pengguna (id_pengguna, id_staf, username, password_hash, role, aktif) VALUES
 (1, 3, 'marketing', '$2y$12$cbXScXRVBTXuIkq5r4Byie9w/Hxzhd7fYkVTOy6SZhSwh8qiCempu', 'marketing', true),
 (2, 4, 'akuntan',   '$2y$12$cbXScXRVBTXuIkq5r4Byie9w/Hxzhd7fYkVTOy6SZhSwh8qiCempu', 'akuntan',   true),
 (3, 5, 'gudang',    '$2y$12$cbXScXRVBTXuIkq5r4Byie9w/Hxzhd7fYkVTOy6SZhSwh8qiCempu', 'gudang',    true),
 (4, 2, 'manajer',   '$2y$12$cbXScXRVBTXuIkq5r4Byie9w/Hxzhd7fYkVTOy6SZhSwh8qiCempu', 'manajer',   true);

-- ---------------------------------------------------------------------
-- sinkronkan sequence setelah insert id eksplisit
-- ---------------------------------------------------------------------
SELECT setval('public.staf_id_staf_seq',                  (SELECT MAX(id_staf) FROM public.staf));
SELECT setval('public.customer_id_customer_seq',          (SELECT MAX(id_customer) FROM public.customer));
SELECT setval('public.pemasok_id_pemasok_seq',            (SELECT MAX(id_pemasok) FROM public.pemasok));
SELECT setval('public.material_id_material_seq',          (SELECT MAX(id_material) FROM public.material));
SELECT setval('public.jasa_pekerjaan_id_jasa_seq',        (SELECT MAX(id_jasa) FROM public.jasa_pekerjaan));
SELECT setval('public.proyek_id_proyek_seq',              (SELECT MAX(id_proyek) FROM public.proyek));
SELECT setval('public.repair_list_id_repair_list_seq',    (SELECT MAX(id_repair_list) FROM public.repair_list));
SELECT setval('public.pembelian_id_pembelian_seq',        (SELECT MAX(id_pembelian) FROM public.pembelian));
SELECT setval('public.transaksi_barang_id_transaksi_seq', (SELECT MAX(id_transaksi) FROM public.transaksi_barang));
SELECT setval('public.pengguna_id_pengguna_seq',          (SELECT MAX(id_pengguna) FROM public.pengguna));

COMMIT;
