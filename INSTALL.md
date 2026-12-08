# Panduan Instalasi Lengkap — MDI Jurnal & Warehouse System

Dokumen ini berisi panduan instalasi aplikasi dari awal (fresh install) menggunakan konfigurasi standar **`.env`** (tanpa `.env.development`), lengkap dengan pembuatan database, migrasi, seeder, autentikasi 2FA, hingga pengaturan master awal.

---

## 1. Prasyarat Sistem (Prerequisites)

Pastikan perangkat atau server telah terpasang:

- **PHP** `>= 8.2` beserta ekstensi: `pdo_mysql`, `mbstring`, `xml`, `ctype`, `json`, `zip`, `gd`, `bcmath`, `fileinfo`, `openssl`
- **Composer** `>= 2.x`
- **Node.js** `>= 22.12` atau `24 LTS` beserta **NPM**
- **MySQL** `>= 8.0` atau **MariaDB** `>= 10.6` (dapat menggunakan Laragon di Windows atau MySQL Server di Linux/macOS)

---

## 2. Clone & Masuk ke Direktori Proyek

```bash
git clone <url-repository-anda> mdi-jurnal-app
cd mdi-jurnal-app
```

Jika proyek sudah berada di folder Laragon:

```powershell
cd C:\laragon\www\mdi-jurnal-app
```

---

## 3. Instalasi Dependensi Backend & Frontend

Jalankan instalasi paket PHP (Laravel) dan JavaScript (Vue 3 + Vite):

```bash
composer install
npm install
```

> **Catatan:** Jika muncul peringatan *peer dependency* saat `npm install`, jalankan:
> ```bash
> npm install --legacy-peer-deps
> ```

---

## 4. Buat Database MySQL

Pastikan layanan MySQL sedang berjalan, lalu buat database kosong baru (misalnya `mdi_jurnal`):

```sql
CREATE DATABASE mdi_jurnal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## 5. Konfigurasi File `.env`

1. Salin file `.env.example` menjadi `.env`:

   **Windows (PowerShell / CMD):**
   ```powershell
   copy .env.example .env
   ```

   **Linux / macOS:**
   ```bash
   cp .env.example .env
   ```

2. Buat `APP_KEY` aplikasi Laravel:

   ```bash
   php artisan key:generate
   ```

3. Buka file `.env` dan sesuaikan pengaturan berikut:

   ```dotenv
   APP_NAME="MDI Jurnal App"
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://127.0.0.1:8000

   # Domain sesi Sanctum & CORS (samakan host dengan APP_URL yang dibuka di browser)
   SANCTUM_STATEFUL_DOMAINS=127.0.0.1:8000,localhost:8000,127.0.0.1:5173,localhost:5173
   CORS_ALLOWED_ORIGINS=http://127.0.0.1:8000,http://localhost:8000,http://127.0.0.1:5173,http://localhost:5173

   # Koneksi Database MySQL
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=mdi_jurnal
   DB_USERNAME=root
   DB_PASSWORD=

   # Bootstrap Akun SuperAdmin Pertama (WAJIB diisi sebelum menjalankan db:seed)
   # Password wajib minimal 16 karakter dan tidak boleh bernilai "password"
   BOOTSTRAP_ADMIN_EMAIL=admin@perusahaan.com
   BOOTSTRAP_ADMIN_PASSWORD=AdminKuatMinimal16Karakter!

   # Daftar email yang diizinkan mengakses Dashboard (pisahkan dengan koma jika > 1 akun)
   INTERNAL_ALLOWED_EMAILS=admin@perusahaan.com

   # Konfigurasi Pengiriman Kode OTP 2FA Login
   # Gunakan "log" untuk lokal (kode OTP tertulis di storage/logs/laravel.log)
   # Gunakan "smtp" untuk server produksi agar OTP dikirim ke email asli
   MAIL_MAILER=log
   MAIL_FROM_ADDRESS="no-reply@perusahaan.com"
   MAIL_FROM_NAME="${APP_NAME}"
   ```

> **Penting:**
> - Gunakan satu alamat host secara konsisten di browser (misalnya selalu `http://127.0.0.1:8000`, jangan dicampur dengan `http://localhost:8000`) agar cookie sesi Sanctum dan token CSRF berjalan lancar.
> - `INTERNAL_ALLOWED_EMAILS` **harus tetap dipertahankan** di `.env`. Setiap pengguna yang ingin login ke dashboard wajib terdaftar emailnya pada variabel ini.

---

## 6. Menjalankan Migrasi Database & Seeder

### 6.1. Jalankan Seluruh Migrasi Tabel

```bash
php artisan migrate
```

Perintah ini akan membuat seluruh skema tabel (pengguna, hak akses, produk, kategori, gudang, stok, penjualan, pembelian, proyek investasi/instalasi, RAB & progres instalasi, garansi, RMA, peminjaman, akuntansi, pembayaran, pajak, hingga CMS).

Untuk database lama yang sudah memiliki pengajuan dana proyek, jalankan setelah migrasi:

```bash
php artisan projects:sync-request-expenses
```

Perintah ini membuat satu expense berstatus **Belum Dibayar** untuk setiap pengajuan dana aktif yang belum terhubung. Aman dijalankan ulang tanpa membuat duplikat. Pengajuan baru, baik manual maupun impor Excel, otomatis membuat expense. Pembayaran dilakukan dari halaman Expenses; pembatalan pengajuan dari proyek ikut membatalkan expense yang belum dibayar.

Pengajuan dana pada tab **Pengajuan Dana** di RAB project dapat diproses melalui
**Expenses** atau **Purchase Request**. Pilihan berlaku untuk pengajuan manual dan
impor Excel. Jalur Purchase Request memerlukan quantity, lalu supplier dilengkapi
di detail Purchases untuk memproses PR menjadi PO dan membuat tagihan belum dibayar.
Jalur ini tidak membuat expense kedua untuk pengajuan yang sama.

Untuk pengajuan yang sudah masuk Expenses, centang biaya belum dibayar lalu pilih
**Ajukan Purchase Request**. Setiap pengajuan yang memiliki quantity menjadi satu
PR terhubung ke project asal. Expense awal tetap ada dengan status dibatalkan
sebagai jejak perpindahan jalur; proses ini tidak mencatat pembayaran.

Bagian **History transaksi invoice / project** di detail project menampilkan
penerimaan pelanggan dan seluruh biaya/pembelian terkait, termasuk item, quantity,
penerima/supplier, pajak, rekening, dan referensi pembayaran gabungan. Ringkasan
kas hanya menghitung pembayaran berstatus lunas; pengajuan yang belum dibayar
ditampilkan terpisah. Nomor invoice penjualan asal tetap dipertahankan.

Pengiriman material project baru muncul setelah aktivitas **Pembelian material
aktual / Actual material purchase** disimpan pada tab aktivitas RAB, termasuk
hasil impor Excel. Quantity pengiriman mengikuti catatan pembelian aktual,
bukan quantity pengajuan dana atau seluruh volume rencana RAB. Setelah itu,
proses kirim/terima barang dilanjutkan dari menu Pengiriman. Satu catatan
pembelian menghasilkan satu dokumen yang dapat digabung dengan pengiriman lain.

### 6.2. Jalankan Seeder Utama (Akun SuperAdmin & Konten Dasar CMS)

```bash
php artisan db:seed
```

Perintah `db:seed` akan:
1. Membuat akun **SuperAdmin** pertama sesuai `BOOTSTRAP_ADMIN_EMAIL` dan `BOOTSTRAP_ADMIN_PASSWORD` di `.env`.
2. Mengisi konten awal halaman publik/CMS (`CarouselSlideSeeder`, `SolutionSeeder`, `ProjectSeeder`, `ManagedServicesProjectSeeder`, `ContactInfoSeeder`).

### 6.3. Jalankan Seeder Gudang Utama & Data Master (Direkomendasikan)

Agar aplikasi langsung memiliki **Gudang Utama (`WH-001`)** bertanda *Default* untuk transaksi stok & pengiriman, jalankan:

```bash
php artisan db:seed --class=WarehouseSeeder
```

*(Opsional)* Jika Anda juga ingin mengisi data awal katalog kategori, merek, produk, dan template halaman website:

```bash
php artisan db:seed --class=CategorySeeder
php artisan db:seed --class=BrandSeeder
php artisan db:seed --class=SubCategorySeeder
php artisan db:seed --class=ProductsSeeder
php artisan db:seed --class=PublicProductSeeder
php artisan db:seed --class=PageBuilderSeeder
```

### 6.4. Bersihkan Password Bootstrap dari `.env`

Setelah `php artisan db:seed` selesai membuat akun admin, kosongkan baris `BOOTSTRAP_ADMIN_PASSWORD` di `.env` demi keamanan (tetap biarkan `INTERNAL_ALLOWED_EMAILS` terisi):

```dotenv
BOOTSTRAP_ADMIN_EMAIL=
BOOTSTRAP_ADMIN_PASSWORD=
INTERNAL_ALLOWED_EMAILS=admin@perusahaan.com
```

---

## 7. Buat Symbolic Link Storage

Agar gambar produk, kop dokumen, dan aset publik dapat diakses oleh browser:

```bash
php artisan storage:link
```

*(Untuk server Linux, pastikan folder `storage` dan `bootstrap/cache` memiliki izin tulis: `chmod -R 775 storage bootstrap/cache`).*

---

## 8. Menjalankan Aplikasi

### Opsi A — Mode Pengembangan (Local Development)

Buka **2 terminal** secara bersamaan di direktori proyek:

**Terminal 1 (Backend Laravel):**
```bash
php artisan serve --host=127.0.0.1 --port=8000
```

**Terminal 2 (Frontend Vite HMR):**
```bash
npm run dev
```

Lalu buka browser ke: **`http://127.0.0.1:8000/login`**

---

### Opsi B — Mode Produksi (Production)

Untuk server produksi (tanpa menjalankan `npm run dev`):

```bash
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Pastikan pada `.env` produksi:
- `APP_ENV=production`
- `APP_DEBUG=false`
- `MAIL_MAILER=smtp` beserta kredensial SMTP aktif untuk pengiriman OTP 2FA.

---

## 9. Login Pertama & Pengaturan Master Awal

1. **Login & Verifikasi Kode 2FA (OTP 6 Digit):**
   - Buka `http://127.0.0.1:8000/login`, masukkan email dan password admin yang tadi dibuat.
   - Jika `MAIL_MAILER=log`, buka file `storage/logs/laravel.log` bagian paling bawah untuk melihat kode OTP 6 digit yang dikirimkan, lalu masukkan ke halaman verifikasi 2FA.

2. **Lengkapi Data Master Operasional di Dashboard:**
   - **Warehouses (Gudang):** Pastikan minimal ada 1 gudang berstatus **Default** (otomatis tersedia jika sudah menjalankan `WarehouseSeeder`).
   - **Tax Rates (Master Pajak):** Buka menu pajak untuk menambahkan tarif aktif sesuai kebutuhan perusahaan, misalnya:
     - Nama: `PPN`, Kode: `ppn`, Tarif: `11` (%)
     - Nama: `PPh 23`, Kode: `pph23`, Tarif: `2` (%)
   - **Sales People (Tim Sales):** Tambahkan minimal 1 nama sales berstatus **Active** agar form pembuatan Penjualan & Proyek dapat digunakan.
   - **Users (Penambahan Pengguna Baru):** Setiap kali menambahkan akun staf/admin baru di menu Users, tambahkan juga alamat emailnya ke `INTERNAL_ALLOWED_EMAILS` di `.env` (dipisahkan koma), lalu jalankan `php artisan config:clear`.

---

## 10. Troubleshooting Umum

| Kendala | Penyebab & Solusi |
| :--- | :--- |
| **`RuntimeException: Set BOOTSTRAP_ADMIN_EMAIL and a BOOTSTRAP_ADMIN_PASSWORD of at least 16 characters...`** | Isi `BOOTSTRAP_ADMIN_EMAIL` dengan format email valid dan `BOOTSTRAP_ADMIN_PASSWORD` minimal **16 karakter** di `.env`, lalu jalankan `php artisan config:clear` sebelum `php artisan db:seed`. |
| **Gagal login / Error `403 Akun ini tidak diizinkan mengakses dashboard`** | Email akun belum terdaftar di `INTERNAL_ALLOWED_EMAILS` pada `.env`. Tambahkan email ke `INTERNAL_ALLOWED_EMAILS`, lalu jalankan `php artisan config:clear`. |
| **Error `419 Page Expired` / CSRF Token Mismatch saat login** | Pastikan URL yang dibuka di browser sama persis dengan `APP_URL` (mis. `http://127.0.0.1:8000`) dan tercantum di `SANCTUM_STATEFUL_DOMAINS`, lalu jalankan `php artisan config:clear`. |
| **`Error: Port 5173 is already in use` saat `npm run dev`** | Sudah ada proses Vite lain yang sedang berjalan di terminal/latar belakang. Hentikan proses Vite sebelumnya terlebih dahulu sebelum menjalankan `npm run dev`. |
| **Menjalankan Pengujian Otomatis (PHPUnit)** | Jalankan `php vendor/bin/phpunit` (otomatis memakai SQLite `:memory:` sehingga tidak menyentuh data MySQL Anda). |
