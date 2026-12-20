# Nogopatmolo ERP

Dokumentasi singkat: proses bisnis, fitur CRUD, dan cara menjalankan aplikasi.

Aplikasi web untuk mencatat reparasi kapal sekaligus menghitung **Harga Pokok
Produksi (HPP)** dan menerbitkan tagihannya. Dibangun dengan PHP polos + PDO
PostgreSQL, tanpa framework dan tanpa Composer.

---

## 1. Proses Bisnis Utama

Sistem mengelola satu rantai kerja dari permintaan customer sampai penagihan:

```
Permintaan Customer -> Repair List (RAB) -> Persetujuan -> Pemakaian Material & Jasa
                                                                        |
                                                    HPP (berversi) <----+
                                                          |
                                              Finalisasi HPP oleh Manajer
                                                          |
                                                    Invoice -> Pembayaran
```

Rantai tersebut dipecah menjadi **dua proses inti**.

### Proses 1 - Permintaan Reparasi sampai Repair List Disetujui (hulu)

| Langkah | Aktor | Aktivitas |
|---|---|---|
| 1 | Marketing | Menerima permintaan perbaikan kapal dari customer |
| 2 | Sistem | Mencatat status awal proyek ke riwayat status |
| 3 | Marketing | Menyusun repair list beserta nomor RAB |
| 4 | Marketing | Merinci kebutuhan tiap item (material atau jasa) |
| 5 | **Manajer** | Menyetujui atau menolak repair list |
| 6 | Marketing | Mencatat pekerjaan tambahan yang muncul di tengah proyek |

Pekerjaan yang baru diketahui setelah kapal masuk dock dicatat sebagai
**repair list tambahan** beserta alasannya, tidak dicampur ke RAB awal. Dengan
begitu perubahan lingkup pekerjaan dapat dipertanggungjawabkan ke customer.

### Proses 2 - Pengadaan, Pemakaian, sampai HPP dan Penagihan (hilir)

| Langkah | Aktor | Aktivitas |
|---|---|---|
| 1 | Gudang | Mengajukan pembelian material ke pemasok |
| 2 | **Manajer** | Menyetujui pembelian |
| 3 | Gudang | Menerima barang - **stok bertambah** |
| 4 | Gudang | Mengeluarkan material untuk repair list - **stok berkurang** |
| 5 | Gudang | Mencatat pemakaian jasa per proyek |
| 6 | Akuntan | Menghitung HPP sebagai versi baru berstatus Draft |
| 7 | **Manajer** | Memfinalkan HPP |
| 8 | Akuntan | Menerbitkan invoice atas HPP yang sudah Final |
| 9 | Akuntan | Menandai pembayaran |

**Rumus HPP:**

- Total material = jumlah (jumlah keluar x harga saat barang keluar) dari seluruh barang keluar proyek
- Total jasa = jumlah (volume x tarif aktual) dari pemakaian jasa proyek
- Total HPP = total material + total jasa

Harga yang dipakai adalah harga pada saat barang keluar, bukan harga katalog
saat ini. Tujuannya agar HPP proyek lama tidak berubah ketika harga material naik.

### Pemisahan Tugas

Satu orang tidak boleh mengendalikan seluruh rantai dari permintaan sampai tagihan.

| Aktivitas | Marketing | Manajer | Akuntan | Gudang |
|---|:--:|:--:|:--:|:--:|
| Buat proyek & repair list | ya | - | - | - |
| Setujui / tolak repair list | - | **ya** | - | - |
| Buat pembelian | - | - | - | ya |
| Setujui / batalkan pembelian | - | **ya** | - | - |
| Terima barang / barang keluar | - | - | - | ya |
| Catat pemakaian jasa | - | - | - | ya |
| Hitung HPP (Draft) | - | - | ya | - |
| Finalkan HPP | - | **ya** | - | - |
| Terbitkan invoice | - | - | ya | - |

---

## 2. Fitur CRUD yang Diimplementasikan

Keterangan: C = Create, R = Read, U = Update, D = Delete.

| Modul | C | R | U | D | Catatan |
|---|:-:|:-:|:-:|:-:|---|
| Customer | ya | ya | ya | ya | Email wajib unik |
| Pemasok | ya | ya | ya | ya | Ditolak bila masih dipakai pembelian |
| Material | ya | ya | ya | ya | Satuan dipilih dari daftar; total stok gabungan semua lokasi |
| Jasa | ya | ya | ya | ya | Tarif standar sebagai acuan |
| Staf | ya | ya | ya | ya | Atasan dipilih dari staf lain (relasi rekursif) |
| Proyek | ya | ya | ya | ya | Perubahan status otomatis menulis riwayat |
| Repair List | ya | ya | ya | ya | Tipe utama (nomor RAB) atau tambahan (alasan) |
| Detail Repair List | ya | ya | ya | ya | Satu baris hanya material ATAU jasa |
| Pembelian | ya | ya | ya | ya | Total nominal selalu dihitung dari detail |
| Detail Pembelian | ya | ya | ya | ya | Terkunci setelah status Diterima |
| Pemakaian Jasa | ya | ya | ya | ya | Tarif terisi otomatis dari tarif standar |
| Persediaan | ya | ya | - | - | Hanya penyetelan nilai stok per material + lokasi |
| HPP | ya | ya | - | - | Hanya hitung versi baru dan finalkan |
| Invoice | ya | ya | ya | ya | Hanya boleh merujuk HPP berstatus Final |
| Laporan MO / Cek Sistem | - | ya | - | - | Baca saja |

### Operasi bisnis (mengubah lebih dari satu tabel sekaligus)

| Operasi | Tabel yang tersentuh | Jaminan |
|---|---|---|
| Terima Barang | transaksi_barang, barang_masuk, persediaan, material, pembelian | Satu transaksi DB; tidak bisa diterima dua kali |
| Barang Keluar | transaksi_barang, barang_keluar, persediaan | Baris stok dikunci; dibatasi sisa permintaan |
| Hitung HPP | hpp | Versi baru, tidak menimpa versi lama |
| Finalkan HPP | hpp | Hitung ulang dari data terkini; versi lain turun ke Draft |
| Setujui Repair List | repair_list | Hanya manajer; butuh minimal satu item |
| Setujui Pembelian | pembelian | Hanya manajer; penyetuju diambil dari akun yang login |

### Aturan yang dijaga sistem

- Satu baris rincian hanya material **atau** jasa (CHECK + validasi form)
- Stok tidak boleh negatif; pengeluaran dibatasi sisa permintaan
- Hanya satu HPP Final per proyek
- Invoice hanya dari HPP Final
- Mengubah isi repair list/pembelian membatalkan persetujuan sebelumnya
- Barang hanya diterima setelah pembelian disetujui manajer
- Transisi status proyek tidak boleh melompat (Berjalan butuh RAB disetujui, Ditagih butuh invoice)
- Data yang masih dirujuk tabel lain tidak bisa dihapus
- Setiap form POST memakai token CSRF
- Nomor telepon customer dan pemasok wajib 8-15 digit; hanya angka, spasi, `+`,
  tanda hubung, dan tanda kurung yang diterima
- Jumlah dan nominal menerima angka desimal (koma atau titik), disimpan hingga
  dua angka di belakang koma, dan tidak dibulatkan diam-diam saat ditampilkan

---

## 3. Cara Menjalankan Aplikasi

### Prasyarat

| Kebutuhan | Versi |
|---|---|
| PHP | 8.1 atau lebih baru, dengan ekstensi `pdo_pgsql` |
| PostgreSQL | 13 atau lebih baru |
| Browser | Chrome / Edge / Firefox modern |

Cek ekstensi PHP:

```
php -m | findstr pgsql
```

Harus muncul `pdo_pgsql` dan `pgsql`.

### Langkah 1 - Ambil kode

```
git clone https://github.com/Novrikoiko/nogopatmolo-erp.git
cd nogopatmolo-erp
```

### Langkah 2 - Konfigurasi database

Password PostgreSQL tidak disimpan di repo. Buat file konfigurasi lokal dari template:

```
copy config\db.local.example.php config\db.local.php
```

Buka `config/db.local.php`, isi password PostgreSQL Anda:

```php
const DB_PASS = 'password-anda';
```

File `config/db.local.php` tidak ikut ter-commit (sudah ada di `.gitignore`).

Bila PostgreSQL Anda memakai user atau port berbeda, ubah juga `DB_USER`,
`DB_PORT`, dan `DB_HOST` di `config/db.php`.

### Langkah 3 - Buat database dan jalankan skema

```
set PGPASSWORD=password-anda
psql -U postgres -c "CREATE DATABASE nogopatmolo_data;"
```

Lalu jalankan keempat file SQL **berurutan**:

```
psql -U postgres -d nogopatmolo_data -f sql/00_skema.sql
psql -U postgres -d nogopatmolo_data -f sql/01_auth.sql
psql -U postgres -d nogopatmolo_data -f sql/02_seed.sql
psql -U postgres -d nogopatmolo_data -f sql/03_perbaikan_data.sql
```

| File | Isi |
|---|---|
| `00_skema.sql` | 20 tabel hasil perancangan fisik + seluruh constraint |
| `01_auth.sql` | Tabel `pengguna` untuk autentikasi |
| `02_seed.sql` | Data contoh (customer, material, proyek, HPP, invoice) |
| `03_perbaikan_data.sql` | Perbaikan nilai data contoh |

`02_seed.sql` diawali `TRUNCATE`, jadi menjalankannya ulang akan mengosongkan
data transaksi lalu mengisi ulang data contoh.

### Langkah 4 - Jalankan server

```
php -S localhost:8000 -t .
```

Buka <http://localhost:8000> di browser.

**Alternatif XAMPP:** taruh folder proyek di `C:\xampp\htdocs\`, nyalakan
Apache, ubah `BASE_URL` di `config/db.php` menjadi `'/nama-folder/'`, lalu buka
`http://localhost/nama-folder/`.

### Langkah 5 - Masuk

Semua akun demo memakai password **`nogopatmolo`**.

| Username | Peran | Bisa mengakses |
|---|---|---|
| `marketing` | Marketing | Proyek, Repair List, Master Data, Laporan |
| `manajer` | Manajer | Semua modul + persetujuan |
| `akuntan` | Akuntan | HPP, Invoice, Pembelian, Pemakaian Jasa |
| `gudang` | Gudang | Pembelian, Gudang, Pemakaian Jasa |

### Langkah 6 - Verifikasi

Buka menu **Cek Sistem**. Halaman ini memeriksa koneksi, kelengkapan tabel,
akun, dan konsistensi data (stok negatif, HPP ganda, invoice atas HPP Draft,
kesesuaian angka HPP dengan transaksi). Semua baris harus berstatus **OK**.

Untuk memeriksa revisi Fase 5 (format angka desimal dan validasi telepon), jalankan:

```
php tests/cek_revisi.php
```

### Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `could not find driver` | Ekstensi `pdo_pgsql` belum aktif | Aktifkan di `php.ini`: hapus `;` pada `extension=pdo_pgsql` dan `extension=pgsql`, lalu restart server |
| `password authentication failed` | `DB_PASS` salah | Periksa `config/db.local.php` |
| `database "nogopatmolo_data" does not exist` | Database belum dibuat | Ulangi Langkah 3 |
| `relation "proyek" does not exist` | `00_skema.sql` belum dijalankan | Jalankan berurutan dari `00_skema.sql` |
| Halaman tanpa CSS | `BASE_URL` tidak sesuai | Sesuaikan di `config/db.php` |
| Login selalu gagal | Tabel `pengguna` kosong | Jalankan `01_auth.sql` lalu `02_seed.sql` |

---

## Struktur Folder

```
config/          koneksi database (db.php, db.local.php)
includes/        bootstrap, auth, RBAC, helper, layout
assets/css/      tema antarmuka
sql/             skema dan data (00 s.d. 03)
*.php            satu file per modul aplikasi
```

## Batasan

- `barang_masuk` dan `barang_keluar` ber-PK tunggal `id_transaksi`, sehingga satu
  transaksi hanya memuat satu item. Satu surat jalan berisi banyak item butuh
  perubahan PK menjadi komposit.
- Tidak ada trigger database; konsistensi stok ditegakkan oleh kode aplikasi.
- Belum ada fitur pengembalian stok.
- Belum ada pencarian, filter, dan pagination pada tabel.
