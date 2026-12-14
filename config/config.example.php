<?php
/**
 * Contoh konfigurasi aplikasi SIKEU (tanpa kredensial/rahasia).
 * Salin file ini menjadi config.php dan sesuaikan nilai konfigurasi lokal Anda.
 */

declare(strict_types=1);

// Nonaktifkan tampilan error mentah ke pengguna
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

// Konfigurasi koneksi MariaDB / MySQL lokal (db_keuangan)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_keuangan');
define('DB_USER', 'YOUR_DB_USER');
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_CHARSET', 'utf8mb4');

// URL dasar SIAKAD (Tim A) — ganti dengan IP laptop Tim A saat uji antarkomputer
define('SIAKAD_BASE_URL', 'http://localhost/akademik');

// Periode akademik simulasi default
define('DEFAULT_PERIODE', '2026-2027-GENAP');

// Timeout koneksi HTTP ke SIAKAD (detik)
define('SIAKAD_TIMEOUT', 5);
