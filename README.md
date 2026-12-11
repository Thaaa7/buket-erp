# Buket ERP — PHP + MySQL (MVC) dengan modul ERP, SCM, CRM, BI, DSS

Aplikasi ERP web MVP untuk UMKM buket bunga, berdasarkan PRD dan diagram **Buket Order-to-Payment Workflow** yang disediakan. Aplikasi dibuat tanpa framework agar mudah dijalankan melalui Laragon/XAMPP dan dapat dikembangkan lebih lanjut.

## Modul yang tersedia

- **Autentikasi & RBAC**: Owner/Admin, Sales/Kasir, Inventory/Gudang, Production/Florist, Purchasing, dan Finance. Sesi idle timeout 30 menit, password memakai `password_hash`, form memakai CSRF token.
- **Master data**: pelanggan, supplier, bahan baku, produk katalog, resep standar/BOM, dan tarif jasa rangkai.
- **Sales & Order**: buket katalog dan Custom Bouquet Builder, kalkulasi harga dari harga jual bahan + tarif rangkai, catatan serta gambar referensi, pilihan DP atau bayar penuh.
- **Finance**: catat pembayaran pending, verifikasi/penolakan pembayaran, pelunasan, pencatatan pengeluaran, pembayaran tagihan supplier, dan pencatatan kas masuk/keluar.
- **Inventory**: stok fisik, reservasi aktif, stok bebas, mutasi, penyesuaian stok oleh Owner/Admin, batch persediaan FIFO.
- **Production & QC**: antrean tiket, mulai/lanjut perakitan, QC gagal dan rework, catat pemakaian aktual serta susut, potong stok fisik dan lepaskan sisa reservasi saat produksi selesai.
- **Purchasing**: Purchase Order, konfirmasi jumlah diterima dan harga batch, stok bertambah saat penerimaan, tagihan supplier dibuat otomatis.
- **Dashboard & reports**: metrik operasional, omzet, estimasi HPP/laba, komposisi katalog vs kustom, waste rate, ekspor CSV, dan cetak/simpan PDF melalui dialog print browser.
- **Audit log**: aksi penting seperti pesanan, verifikasi pembayaran, penyesuaian stok, pembelian, produksi, dan biaya dicatat.

## Struktur folder (MVC klasik)

```
buket-erp/
├── index.php                 Front controller: semua request masuk lewat sini
├── config/config.php         Koneksi database & pengaturan aplikasi
├── app/
│   ├── Core/                 Router, Database, Auth, bootstrap, helpers
│   ├── Controllers/          Menerima aksi form (POST) dan menyiapkan data halaman
│   ├── Models/               Logika bisnis & query: Order, Inventory, Purchasing,
│   │                         Finance, Scm, Crm, Bi, Dss
│   └── Views/
│       ├── layouts/          Kerangka halaman (sidebar, topbar)
│       ├── auth/             Login
│       ├── erp/              Dashboard, pesanan, produksi, finance, laporan
│       ├── scm/              Perencanaan restock, stok, bahan, produk, pembelian, supplier
│       ├── crm/              Segmentasi RFM & follow-up, data pelanggan
│       ├── bi/               Business Intelligence
│       ├── dss/              Decision Support System
│       └── admin/            Pengguna & pengaturan
├── database/
│   ├── buket_erp_full.sql    Instalasi baru (schema + data demo)
│   └── migrations/           Perubahan tabel untuk database yang sudah ada
├── public/assets/            CSS & JS
├── storage/uploads/          Gambar referensi pesanan
└── tests/selfcheck.php       Uji rumus SCM/CRM/DSS: `php tests/selfcheck.php`
```

Alur request: `index.php` → `Router` → `Controller` → `Model` → `View`.

## Konsep sistem informasi yang diterapkan

| Konsep | Di mana | Isi |
|---|---|---|
| **ERP** | Semua modul saling terhubung dalam satu database | Pesanan → reservasi stok → verifikasi Finance → tiket produksi → potong stok FIFO → kas masuk |
| **SCM** | Menu *Perencanaan Restock* | Reorder point (pemakaian harian × lead time + stok minimum), saran jumlah beli, barang dalam PO, kinerja pemasok (fill rate, lead time, utang), umur batch bunga segar |
| **CRM** | Menu *Segmen & Follow-up* | Segmentasi RFM (Champion, Setia, Baru, Potensial, Berisiko Hilang, Pasif, Prospek), profil pelanggan, riwayat pesanan, bunga favorit, catatan interaksi & jadwal follow-up |
| **BI** | Menu *Business Intelligence* | KPI periode (nilai pesanan, kas masuk, margin kotor, susut, repeat order), tren 6 bulan, produk terlaris, biaya bahan terbesar, komposisi status pesanan |
| **DSS** | Menu *Rekomendasi Keputusan* | Rekomendasi berbasis aturan: bahan yang harus dibeli & anggarannya, harga produk (target margin 40%), bunga yang menua, pelanggan yang perlu dihubungi |

## Kapan stok berkurang

1. **Pesanan dibuat** → *stok bebas* langsung berkurang (bahan direservasi untuk pesanan itu).
2. **Pembayaran awal ditolak / pesanan dibatalkan** → reservasi dilepas, stok bebas kembali.
3. **Produksi selesai** → *stok fisik* berkurang sesuai pemakaian aktual + susut (FIFO).

Lihat kolom *Direservasi* dan *Stok bebas* di menu Stok & Mutasi.

## Memperbarui database yang sudah ada

Tidak perlu impor ulang. Saat aplikasi dibuka, tabel baru `customer_interactions` dibuat otomatis dari `database/migrations/` tanpa menghapus data. Jika koneksi gagal, aplikasi menampilkan penyebab dan cara memperbaikinya (database belum diimpor, password salah, MySQL belum jalan, atau `pdo_mysql` nonaktif).

## Kebutuhan

- PHP 8.1 atau lebih baru, dengan ekstensi `pdo_mysql` dan `fileinfo` aktif.
- MySQL 8.0+ atau MariaDB 10.5+.
- Apache (disarankan Laragon atau XAMPP).

## Instalasi menggunakan Laragon (Windows)

1. Ekstrak folder `buket-erp` ke `C:\laragon\www\buket-erp`.
2. Jalankan **Apache** dan **MySQL** dari Laragon.
3. Buka `http://localhost/phpmyadmin`.
4. Pilih tab **Import**, lalu impor `database/buket_erp_full.sql` satu kali. Alternatifnya, impor `database/schema.sql` kemudian `database/seed.sql`.
   - File setup membuat database `buket_erp`, seluruh tabel, akun demo, dan contoh master data.
   - **Peringatan:** file setup menghapus dan membuat ulang tabel aplikasi; jangan impor ulang pada database aktif yang datanya ingin dipertahankan.
5. Buka `config/config.php`. Konfigurasi default menggunakan `127.0.0.1:3306`, database `buket_erp`, user `root`, dan password kosong. Ubah sesuai konfigurasi MySQL lokalmu.
6. Pastikan ekstensi `pdo_mysql` aktif di PHP Laragon. Kamu bisa mengeceknya lewat `php -m` di terminal Laragon.
7. Akses `http://localhost/buket-erp/`.

## Menjalankan tanpa Apache: `php artisan serve`

Proyek ini bukan Laravel, tetapi menyediakan perintah `artisan` sederhana yang menjalankan server bawaan PHP:

```
cd C:\laragon\www\buket-erp
php artisan serve
```

Buka `http://127.0.0.1:8000`. Opsi: `--host=0.0.0.0` (agar bisa diakses dari HP di jaringan yang sama) dan `--port=8080`. Jika port sedang dipakai, port berikutnya dipilih otomatis. MySQL tetap harus berjalan (Start All di Laragon). Jalankan dari *Terminal* Laragon agar perintah `php` dikenali.

`server.php` menggantikan aturan `.htaccess` saat memakai server ini: hanya `public/` dan gambar di `storage/uploads/` yang bisa diakses langsung; `config/`, `database/`, `app/`, dan `tests/` ditolak.

## Akun demo

| Role | Email | Password |
|---|---|---|
| Owner / Admin | `admin@buket.local` | `Admin123!` |
| Sales / Kasir | `sales@buket.local` | `Sales123!` |
| Inventory / Gudang | `inventory@buket.local` | `Inventory123!` |
| Production / Florist | `production@buket.local` | `Production123!` |
| Purchasing | `purchasing@buket.local` | `Purchasing123!` |
| Finance | `finance@buket.local` | `Finance123!` |

Semua akun di atas hanya untuk demo. Buat akun personal dan ganti kata sandi sebelum dipakai pada data operasional nyata.

## Alur untuk menguji integrasi

1. Login sebagai **Sales** atau **Admin** dan buat pelanggan/produk bila diperlukan.
2. Buat pesanan katalog (produk harus memiliki BOM) atau custom; pilih DP atau bayar penuh.
3. Cek menu Stok & Mutasi: stok bebas bahan sudah berkurang. Login sebagai **Finance** dan verifikasi pembayaran; sistem membuat tiket produksi.
4. Login sebagai **Production**. Mulai perakitan; tandai QC gagal untuk menguji rework, atau isi pemakaian aktual/susut untuk menyelesaikan tiket.
5. Setelah produksi selesai, cek Inventory: stok fisik dipotong berdasarkan pemakaian, batch FIFO terpakai, dan reservasi dilepas. Pesanan berstatus siap.
6. Bila awalnya DP, catat pelunasan dari detail pesanan dan verifikasi sebagai Finance. Baru setelah status lunas, Sales dapat menandai buket sudah diserahkan.
7. Login sebagai **Purchasing**, buat PO dan buka detail PO untuk konfirmasi penerimaan. Stok bertambah, batch FIFO ditambahkan, serta tagihan supplier dibuat.
8. Di Finance, bayar tagihan supplier/catat biaya operasional dan periksa dashboard/report.

## Kebijakan penting yang diterapkan

- Bahan dicek berdasarkan **stok fisik − reservasi aktif**.
- Reservasi berjalan saat pesanan dibuat; pembayaran awal yang ditolak membatalkan pesanan dan melepas reservasi.
- Untuk pesanan kustom, DP minimal 50% sesuai risiko yang dijelaskan di PRD.
- Pembayaran pelanggan hanya menjadi kas masuk setelah diverifikasi Finance.
- Pesanan DP tidak bisa diserahkan sampai seluruh tagihan diverifikasi lunas.
- Pesanan dapat dibatalkan hanya sebelum produksi dimulai; reservasi dilepas. Jika sudah ada pembayaran terverifikasi, sistem membuat transaksi refund pending untuk diproses Finance.
- Produksi mencatat pemakaian aktual dan bahan susut; saldo persediaan memakai batch FIFO.
- Dashboard/report bersifat baca-saja.

## Catatan lingkup MVP

Versi ini merupakan starter yang bisa dijalankan lokal dan sudah memiliki integrasi database end-to-end untuk alur utama. Belum termasuk payment gateway otomatis, storefront pelanggan publik, pelacakan kurir GPS, notifikasi realtime/websocket, pembatasan pengembalian DP berdasarkan kebijakan dinamis, cetak invoice formal, dan automated test suite. Untuk produksi nyata, disarankan menambah HTTPS, backup database, kebijakan refund yang dapat dikonfigurasi, pengujian konkurensi di MySQL, serta audit keamanan.
