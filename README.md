# Buket ERP — PHP + PostgreSQL/Supabase (MVC) dengan modul ERP, SCM, CRM, BI, DSS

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

## Kebutuhan

- PHP 8.1 atau lebih baru dengan ekstensi `pdo_pgsql`, `pgsql`, dan `fileinfo` aktif (Laragon: Menu → PHP → Extensions).
- Database PostgreSQL di **Supabase** (paket gratis cukup).
- **ngrok** untuk membuka aplikasi ke internet.

## 1. Siapkan database di Supabase

1. Daftar di https://supabase.com → **New project**. Pilih region **Southeast Asia (Singapore)** dan catat **Database Password**.
2. Setelah project siap, buka **SQL Editor** → **New query**, tempel seluruh isi `database/buket_erp_full.sql`, lalu klik **Run**.
   - File ini membuat semua tabel, akun demo, dan data contoh.
   - **Peringatan:** file ini menghapus lalu membuat ulang tabel Buket ERP. Jangan jalankan lagi jika datanya ingin dipertahankan.
3. Klik tombol **Connect** di bagian atas dashboard → pilih **Session pooler**. Gunakan Session pooler (port 5432), bukan *Direct connection*: koneksi langsung Supabase hanya lewat IPv6, sedangkan Session pooler bisa lewat IPv4 dan mendukung prepared statement.

## 2. Hubungkan aplikasi

1. Salin `config/config.local.example.php` menjadi `config/config.local.php`.
2. Isi dari connection string Session pooler, misalnya
   `postgresql://postgres.abcdefghij:[PASSWORD]@aws-1-ap-southeast-1.pooler.supabase.com:5432/postgres`:
   - `db_host` = `aws-1-ap-southeast-1.pooler.supabase.com`
   - `db_user` = `postgres.abcdefghij`
   - `db_pass` = password database
3. `config/config.local.php` masuk `.gitignore`, jadi password tidak ikut ter-push ke GitHub.
4. Aktifkan ekstensi `pdo_pgsql` dan `pgsql` di Laragon, lalu jalankan `php artisan serve` dan buka `http://127.0.0.1:8000`.

Jika koneksi gagal, aplikasi menampilkan penyebab dan cara memperbaikinya (ekstensi belum aktif, password/username salah, host salah, atau tabel belum dibuat). Tabel modul CRM dibuat otomatis dari `database/migrations/` bila belum ada.

## 3. Buka ke internet dengan ngrok

1. Daftar di https://ngrok.com lalu salin **authtoken** dari dashboard ngrok.
2. Instal dan daftarkan token (Command Prompt):
   ```
   winget install ngrok -s msstore
   ngrok config add-authtoken TOKEN-KAMU
   ```
3. Jalankan aplikasi di satu jendela terminal, lalu ngrok di jendela kedua:
   ```
   php artisan serve
   ngrok http 8000
   ```
4. Bagikan alamat `https://….ngrok-free.app` yang muncul di baris **Forwarding**. Alamat ini berubah setiap kali ngrok dijalankan ulang (paket gratis). Aplikasi hanya bisa diakses selama kedua terminal tetap terbuka dan laptop menyala.

**Penting sebelum dibagikan:** alamat ngrok bisa dibuka siapa saja. Ganti kata sandi semua akun demo di menu **Pengguna** (login sebagai admin), karena kata sandi demo tercantum di README publik.

## Hosting di Railway (online terus tanpa laptop)

1. Push kode ke GitHub (repo ini sudah berisi `Dockerfile` yang dipakai Railway).
2. Di https://railway.com: **New Project → Deploy from GitHub repo →** pilih `buket-erp`.
3. Di service tersebut, buka **Variables** dan isi:
   ```
   BUKET_DB_HOST=aws-0-ap-northeast-2.pooler.supabase.com
   BUKET_DB_PORT=5432
   BUKET_DB_NAME=postgres
   BUKET_DB_USER=postgres.PROJECT-REF
   BUKET_DB_PASS=password-database-supabase
   BUKET_DB_SSLMODE=require
   ```
4. **Settings → Networking → Generate Domain** untuk mendapat alamat `https://….up.railway.app`.

Catatan: gambar referensi pesanan yang diunggah disimpan di disk container dan hilang saat redeploy; gunakan Railway Volume di `/app/storage/uploads` bila perlu disimpan permanen.

## Menjalankan tanpa Apache: `php artisan serve`

Proyek ini bukan Laravel, tetapi menyediakan perintah `artisan` sederhana yang menjalankan server bawaan PHP:

```
cd C:\laragon\www\buket-erp
php artisan serve
```

Buka `http://127.0.0.1:8000`. Opsi: `--host=0.0.0.0` (agar bisa diakses dari HP di jaringan yang sama) dan `--port=8080`. Jika port sedang dipakai, port berikutnya dipilih otomatis. Jalankan dari *Terminal* Laragon agar perintah `php` dikenali.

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
