# Nogopatmolo ERP

Sistem penentuan Harga Pokok Produksi (HPP) reparasi kapal PT Nogopatmolo.
PHP polos + PDO PostgreSQL, tanpa framework dan tanpa Composer.

## Menjalankan

```
C:\xampp\php\php.exe -S localhost:8000 -t D:\APP\VSCODE\nogopatmolo-erp
```

Buka <http://localhost:8000>. Diarahkan ke halaman login.

Halaman **Cek Sistem** (`cek.php`) memeriksa koneksi, kelengkapan tabel, akun,
dan konsistensi data (stok negatif, HPP ganda, invoice atas HPP Draft,
kesesuaian angka HPP dengan transaksi). Jalankan setelah setup.

Akun demo (password semua `nogopatmolo`):

| Username    | Role      | Menu yang muncul                                              |
|-------------|-----------|---------------------------------------------------------------|
| `manajer`   | manajer   | semua modul                                                   |
| `marketing` | marketing | Dashboard, Proyek, Repair List, Master Data, Laporan          |
| `akuntan`   | akuntan   | + Pembelian, Pemakaian Jasa, HPP, Invoice                     |
| `gudang`    | gudang    | Dashboard, Repair List, Pembelian, Gudang, Pemakaian Jasa, Master Data, Laporan |

## Setup database

Butuh database `nogopatmolo_data` di `localhost:5432`. Skema 20 tabel Fase 3
sudah ada; file di `sql/` hanya menambah tabel login dan data contoh.

```
set PGPASSWORD=<password postgres>
psql -U postgres -d nogopatmolo_data -f sql/01_auth.sql
psql -U postgres -d nogopatmolo_data -f sql/02_seed.sql
psql -U postgres -d nogopatmolo_data -f sql/03_perbaikan_data.sql
```

`02_seed.sql` diawali `TRUNCATE`, jadi menjalankannya ulang mengosongkan data
transaksi lalu mengisi ulang data contoh.

## Kredensial database

Password PostgreSQL **tidak disimpan di repo**. Konfigurasi koneksi dipisah:

| File | Isi | Masuk repo? |
|---|---|---|
| `config/db.php` | host, port, nama database, user | ya |
| `config/db.local.php` | password (`DB_PASS`) | **tidak** (di-gitignore) |
| `config/db.local.example.php` | template password | ya |

Langkah pertama setelah clone:

```
copy config\db.local.example.php config\db.local.php
```

Lalu isi `DB_PASS` di `config/db.local.php` dengan password PostgreSQL Anda.

## Struktur

```
config/db.php          koneksi PDO (satu instance per request)
config/db.local.php    password database (tidak di-commit)
includes/init.php      bootstrap: session, helper, auth, peta izin, ikon
includes/helpers.php   e(), rupiah(), tanggal(), CSRF, flash, redirect
includes/error.php     halaman 403/404 bertema aplikasi
includes/auth.php      login, require_login(), require_role()
includes/nav.php       peta menu + izin per role (sumber tunggal)
includes/opsi.php      daftar satuan + penomoran otomatis
includes/crud.php      mesin CRUD untuk tabel master
includes/layout-*.php  sidebar + topbar + tema
pages                  satu file per modul (lihat daftar di bawah)
sql/                   01_auth.sql, 02_seed.sql, 03_perbaikan_data.sql
laporan/               LAPORAN-DEMO.md/.docx, gambar/, video/
```

Modul: `dashboard` · `proyek` · `repair_list` · `pembelian` · `gudang` ·
`jasa` · `hpp` · `invoice` · `customer` · `pemasok` · `material` ·
`jasa_master` · `staf` · `laporan` · `cek`

## Demo & laporan

Folder `laporan/` berisi bahan presentasi yang dibuat dari aplikasi yang benar-benar
berjalan (bukan mockup):

| Berkas | Isi |
|---|---|
| `laporan/LAPORAN-DEMO.md` | Naskah lengkap + gambar tersemat |
| `laporan/LAPORAN-DEMO.docx` | Versi dokumen untuk dikumpulkan (16 halaman) |
| `laporan/gambar/` | 16 screenshot asli aplikasi |
| `laporan/video/demo-nogopatmolo.mp4` | Slideshow 68 detik, 1920×1080 |

Alur demo: marketing buat proyek → manajer setujui RAB → gudang keluar barang →
akuntan hitung HPP → manajer finalkan → akuntan terbitkan invoice → manajer
periksa laporan.

## Kalau ditaruh di XAMPP/htdocs

Ubah satu baris di `config/db.php`:

```php
const BASE_URL = '/nogopatmolo-erp/';
```

Lalu akses <http://localhost/nogopatmolo-erp/>. Tidak ada file lain yang perlu
diubah, karena semua tautan lewat `url()` di `includes/url.php`.

## Aturan bisnis yang dijaga di kode

- **Persetujuan bukan bagian dari form edit.** Status persetujuan hanya berubah
  lewat aksi terkunci: repair list (Setujui/Tolak) dan pembelian (Setujui/Batalkan)
  oleh manajer, finalisasi HPP oleh manajer. Staf penyetuju diambil dari akun yang
  menekan tombol, bukan dipilih dari dropdown.
- **Mengubah isi membatalkan persetujuan.** Edit item/header repair list → status
  kembali `Menunggu`. Edit item/header pembelian → kembali `Diajukan` dan
  penyetuju dikosongkan.
- **Barang hanya diterima setelah disetujui.** `receive` menolak pembelian
  berstatus `Diajukan`. Header pembelian terkunci setelah `Diterima`/`Dibatalkan`,
  supaya stok tidak bisa masuk dua kali lewat status yang direset.
- **Transisi status proyek divalidasi**: tidak boleh melompat, `Berjalan` butuh
  minimal satu repair list disetujui, `Ditagih` butuh minimal satu invoice.
- **Nomor otomatis.** RAB, invoice, dan form PB mengambil nomor urut berikutnya
  dari tahun berjalan. Field dibiarkan kosong = pakai nomor otomatis; masih boleh
  diketik manual, dan duplikat ditolak dengan pesan yang jelas.
- **Satuan berdaftar.** Satuan material/jasa dipilih dari daftar di
  `includes/opsi.php`, dengan opsi "satuan lain" untuk nilai di luar daftar.
- **Menu dan tombol mengikuti peta izin** di `includes/nav.php`. Sidebar, kartu
  dashboard, dan tombol lintas-halaman semuanya membaca peta itu, jadi tidak ada
  tautan ke halaman yang akan menolak role tersebut. Menambah modul = tambah satu
  baris di `nav_groups()`, bukan mengedit banyak file.
- **Pengeluaran barang dibatasi sisa permintaan.** Sisa = `jumlah_diminta` dikurangi
  total yang sudah keluar untuk item itu. Item yang sisanya 0 hilang dari dropdown
  Barang Keluar. Tanpa batas ini, over-issue ikut menggelembungkan HPP karena HPP
  memakai `harga_satuan_tercatat`.
- **Mencabut persetujuan tidak mengembalikan stok.** Manajer tetap boleh menolak RAB
  yang sudah punya barang keluar, tapi mendapat peringatan di halaman detail dan di
  pesan konfirmasi. Tidak ada fitur pengembalian stok.
- **Stok** hanya berubah lewat dua jalur: `Terima Barang` (pembelian → stok naik)
  dan `Barang Keluar` (repair list → stok turun). Keduanya memakai transaksi DB
  dan `SELECT ... FOR UPDATE`, jadi stok tidak bisa minus walau dua orang
  menekan bersamaan.
- `barang_masuk.no_hpb` UNIQUE, jadi nomornya diberi akhiran `-01`, `-02`, …
  per item pembelian.
- **Invoice** hanya bisa dibuat dari HPP berstatus `Final`.
- **Finalisasi HPP** menghitung ulang dari data transaksi terkini, lalu
  menurunkan versi lain proyek yang sama menjadi `Draft` (satu Final aktif).
- Setiap perubahan `status_proyek` dicatat ke `riwayat_status_proyek`.
- Semua form POST memakai token CSRF; semua output di-escape dengan `e()`.

## Batasan skema (dari desain Fase 3, bukan bug aplikasi)

- `barang_masuk` dan `barang_keluar` ber-PK `id_transaksi` saja, sehingga
  **satu transaksi = satu item**. Satu surat jalan berisi banyak item butuh
  perubahan PK (tambah `no_item`).
- Tidak ada trigger di database. Konsistensi stok bergantung pada kode PHP,
  jadi insert langsung lewat `psql` tidak akan memperbarui `persediaan`.
