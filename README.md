# SIKEU — Sistem Keuangan Kampus (Tim B)

Aplikasi web PHP 8 native dan MariaDB untuk pengelolaan tagihan serta status pembayaran mahasiswa pada lingkungan XAMPP. Komunikasi lintas sistem ke layanan SIAKAD (Tim A) dilakukan sepenuhnya melalui HTTP REST API (cURL), tanpa koneksi SQL langsung ke `db_akademik`.

---

## 1. Struktur Folder & Arsitektur

```text
keuangan/
├── index.php                  # Halaman daftar tagihan & status pembayaran (dari v_status_pembayaran)
├── pembayaran.php             # Formulir pencatatan pembayaran (transaksi PDO) & riwayat terbaru
├── pengaturan.php             # Konfigurasi URL dasar SIAKAD & uji koneksi API SIAKAD
├── api/
│   ├── status.php             # Endpoint GET /keuangan/api/status.php (JSON / XML)
│   └── tagihan.php            # Endpoint POST /keuangan/api/tagihan.php (validasi SIAKAD + insert)
├── assets/
│   ├── css/style.css          # Tema Bright Azure / Sky Blue (#F8FAFC, #0284C7 / #0EA5E9)
│   └── js/app.js              # Pembaruan ringkasan tagihan dinamis & auto-dismiss notifikasi
├── config/
│   ├── .htaccess              # Menolak akses HTTP langsung ke file konfigurasi
│   ├── config.php             # Konfigurasi PDO lokal, display_errors=0, SIAKAD_BASE_URL, DEFAULT_PERIODE
│   ├── config.example.php     # Template konfigurasi aman tanpa kredensial/rahasia
│   └── siakad.json            # Penyimpanan lokal non-rahasia untuk URL dasar SIAKAD
├── database/
│   └── db_keuangan.sql        # Skema referensi resmi (tabel tagihan, pembayaran, view v_status_pembayaran)
└── includes/
    ├── .htaccess              # Menolak akses HTTP langsung ke file helper internal
    ├── db.php                 # Singleton koneksi PDO ke db_keuangan (prepared statements)
    ├── helpers.php            # Sanitasi XSS, format Rupiah, CSRF, flash, response JSON/XML, klien cURL SIAKAD
    └── layout.php             # Header, navigasi, toast/alert, dan footer bersama
```

### Alur Kerja Tiap Komponen
- **`config/config.php` & `includes/db.php`**: Menetapkan `display_errors = 0`, konstanta koneksi lokal `db_keuangan` (`127.0.0.1`), `DEFAULT_PERIODE` (`2026-2027-GENAP`), serta membaca `SIAKAD_BASE_URL` dari `config/siakad.json` (default `http://localhost/akademik`). Koneksi PDO menggunakan `ATTR_ERRMODE => ERRMODE_EXCEPTION` dan `ATTR_EMULATE_PREPARES => false`.
- **`index.php`**: Membaca ringkasan metrik dan daftar baris langsung dari view `v_status_pembayaran` dengan filter pencarian `nim`/`periode` dan status (`Semua`, `Lunas`, `Belum Lunas`).
- **`pembayaran.php`**: Menampilkan tagihan yang masih memiliki `sisa_tagihan > 0`. Saat disubmit, server memvalidasi CSRF token, tanggal (`Y-m-d`), serta nominal bilangan bulat positif (`> 0` dan `<= sisa_tagihan`), mengunci baris tagihan (`SELECT ... FOR UPDATE`), menyimpan ke tabel `pembayaran` dalam transaksi PDO, lalu mengarahkan ulang dengan ringkasan status terbaru dari `v_status_pembayaran`.
- **`pengaturan.php`**: Menampilkan `SIAKAD_BASE_URL` aktif, menyimpan perubahan URL SIAKAD ke `config/siakad.json` (validasi skema `http`/`https`), dan menjalankan uji koneksi server-side `GET {SIAKAD_BASE_URL}/api/mahasiswa.php?nim=2301001`.
- **`api/status.php`**: Menerima `GET` dengan parameter wajib `nim` dan `periode`. Mengembalikan status HTTP `200` dalam format JSON (default) atau XML (`format=xml` dengan root `<pembayaran>`). Semua error (`400`, `404`, `405`, `500`) selalu dikembalikan dalam JSON `{"error": "..."}`.
- **`api/tagihan.php`**: Menerima `POST` body JSON (`nim`, `periode`, `total_tagihan` integer `> 0`), memvalidasi NIM ke SIAKAD lewat `GET {SIAKAD_BASE_URL}/api/mahasiswa.php?nim=...` (timeout 5 detik), menolak duplikasi `(nim, periode)` dengan `409`, menyimpan tagihan baru, dan mengembalikan HTTP `201` dengan objek status dari `v_status_pembayaran`.

---

## 2. Mengaktifkan Ekstensi `pdo_mysql` dan `curl` di XAMPP

1. Buka **XAMPP Control Panel**, klik **Config** pada baris Apache lalu pilih **`PHP (php.ini)`** (biasanya berada di `C:\xampp\php\php.ini`).
2. Cari dan pastikan kedua baris berikut **tidak diawali tanda titik koma (`;`)**:
   ```ini
   extension=curl
   extension=pdo_mysql
   ```
3. Simpan file `php.ini`, lalu **Stop** dan **Start** ulang Apache di XAMPP Control Panel.
4. Verifikasi melalui terminal/PowerShell:
   ```powershell
   C:\xampp\php\php.exe -m | Select-String -Pattern "pdo_mysql|curl"
   ```

---

## 3. Contoh Konfigurasi (Tanpa Rahasia)

Template tersedia di `config/config.example.php`:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_keuangan');
define('DB_USER', 'YOUR_DB_USER');
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_CHARSET', 'utf8mb4');

define('SIAKAD_BASE_URL', 'http://localhost/akademik');
define('DEFAULT_PERIODE', '2026-2027-GENAP');
define('SIAKAD_TIMEOUT', 5);
```

Saat uji integrasi antarkomputer dengan Tim A, cukup ubah URL dasar SIAKAD melalui halaman **`pengaturan.php`** (misalnya `http://192.168.1.10/akademik`), tanpa perlu mengubah kode PHP atau menyentuh kredensial database.

---

## 4. Langkah Persiapan & Uji Lokal

### A. Impor Database
Pastikan MariaDB/MySQL di XAMPP berjalan, lalu impor `database/db_keuangan.sql` lewat phpMyAdmin atau CLI:
```powershell
Get-Content .\database\db_keuangan.sql -Raw | C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root
```

### B. Akses Antarmuka Web
Letakkan folder `keuangan/` di `htdocs` Apache aktif (contoh: `http://localhost/keuangan/`):
- **Dashboard Tagihan**: `http://localhost/keuangan/index.php`
- **Catat Pembayaran**: `http://localhost/keuangan/pembayaran.php`
- **Konfigurasi SIAKAD**: `http://localhost/keuangan/pengaturan.php`

### C. Skenario Uji Postman / `curl` (Sesuai Kontrak Modul)

1. **Cek Status Pembayaran (JSON — HTTP `200`)**
   - `GET http://localhost/keuangan/api/status.php?nim=2301001&periode=2026-2027-GENAP`
   - Ekspektasi:
     ```json
     {"nim":"2301001","periode":"2026-2027-GENAP","total_tagihan":2500000,"total_pembayaran":2500000,"sisa_tagihan":0,"status_pembayaran":"Lunas"}
     ```

2. **Cek Status Pembayaran (XML — HTTP `200`)**
   - `GET http://localhost/keuangan/api/status.php?nim=2301002&periode=2026-2027-GENAP&format=xml`
   - Ekspektasi `Content-Type: application/xml; charset=utf-8` dengan root `<pembayaran>`.

3. **Parameter Kurang / Data Tidak Ditemukan (`400` / `404` / `405`)**
   - `GET .../api/status.php?nim=2301001` → HTTP `400` JSON `{"error":"..."}`
   - `GET .../api/status.php?nim=9999999&periode=2026-2027-GENAP` → HTTP `404` JSON `{"error":"..."}`
   - `POST .../api/status.php` → HTTP `405` JSON `{"error":"..."}`

4. **Buat Tagihan Baru dengan Validasi SIAKAD**
   - `POST http://localhost/keuangan/api/tagihan.php`
   - Header: `Content-Type: application/json`
   - Body:
     ```json
     {
       "nim": "2301005",
       "periode": "2026-2027-GENAP",
       "total_tagihan": 2500000
     }
     ```
   - Skenario respons:
     - **SIAKAD aktif & NIM valid (belum ada tagihan periode ini)** → HTTP `201` dengan objek status pembayaran baru.
     - **Kombinasi `(nim, periode)` sudah ada** → HTTP `409`.
     - **NIM tidak ditemukan di SIAKAD (`404`)** → HTTP `404`.
     - **SIAKAD mati / timeout / HTTP 5xx** → HTTP `503`.
     - **Input JSON salah / `total_tagihan <= 0`** → HTTP `400`.
