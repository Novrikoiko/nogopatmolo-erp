# Nogopatmolo ERP

Aplikasi web pencatatan reparasi kapal sekaligus penentuan **Harga Pokok Produksi
(HPP)** dan penerbitan tagihannya. PHP polos + PDO PostgreSQL, tanpa framework
dan tanpa Composer.

```
Permintaan Customer -> Repair List (RAB) -> Persetujuan -> Pemakaian Material & Jasa
    -> HPP (berversi) -> Finalisasi -> Invoice
```

## Fitur

- **Master data** - customer, pemasok, material, jasa, staf
- **Transaksi** - proyek, repair list (utama & tambahan), pembelian, gudang, pemakaian jasa
- **Keuangan** - HPP ber-versi, finalisasi oleh manajer, invoice DP/Termin/Pelunasan
- **Laporan** - 9 query Mission Objective + halaman Cek Sistem
- **Hak akses** - 4 peran: marketing, manajer, akuntan, gudang

## Mulai cepat

```bash
git clone https://github.com/Novrikoiko/nogopatmolo-erp.git
cd nogopatmolo-erp
copy config\db.local.example.php config\db.local.php   # isi password PostgreSQL

set PGPASSWORD=password-anda
psql -U postgres -c "CREATE DATABASE nogopatmolo_data;"
psql -U postgres -d nogopatmolo_data -f sql/00_skema.sql
psql -U postgres -d nogopatmolo_data -f sql/01_auth.sql
psql -U postgres -d nogopatmolo_data -f sql/02_seed.sql
psql -U postgres -d nogopatmolo_data -f sql/03_perbaikan_data.sql

php -S localhost:8000 -t .
```

Buka <http://localhost:8000>. Akun demo: `manajer`, `marketing`, `akuntan`,
`gudang` - password semuanya `nogopatmolo`.

Panduan lengkap (prasyarat, langkah rinci, troubleshooting): **[DOKUMENTASI.md](DOKUMENTASI.md)**

## Struktur

```
config/          koneksi database
includes/        bootstrap, auth, RBAC, helper, layout
assets/css/      tema antarmuka
sql/             00_skema, 01_auth, 02_seed, 03_perbaikan_data
*.php            satu file per modul
```

## Aturan bisnis yang dijaga kode

- Persetujuan repair list dan pembelian hanya oleh manajer; finalisasi HPP juga
  oleh manajer. Staf penyetuju diambil dari akun yang menekan tombol.
- Mengubah isi repair list/pembelian membatalkan persetujuan sebelumnya.
- Barang hanya diterima setelah pembelian disetujui.
- Pengeluaran barang dibatasi sisa permintaan; item yang sisanya habis hilang
  dari pilihan.
- Hanya satu HPP Final per proyek; invoice hanya boleh merujuk HPP Final.
- Stok hanya berubah lewat penerimaan dan pengeluaran barang, masing-masing dalam
  satu transaksi database dengan penguncian baris.
- Semua form POST memakai token CSRF; seluruh output di-escape.
- Nomor telepon customer dan pemasok wajib 8-15 digit; hanya angka, spasi, `+`,
  tanda hubung, dan tanda kurung yang diterima.
- Jumlah dan nominal menerima angka desimal (koma atau titik), disimpan hingga
  dua angka di belakang koma, dan tidak dibulatkan diam-diam saat ditampilkan.

## Batasan

- `barang_masuk` dan `barang_keluar` ber-PK tunggal `id_transaksi` - satu transaksi
  satu item. Surat jalan multi-item butuh PK komposit.
- Tidak ada trigger database; konsistensi stok bergantung pada kode PHP.
- Belum ada fitur pengembalian stok.
- Belum ada pencarian, filter, dan pagination.
