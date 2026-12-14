<?php
/**
 * Konfigurasi terpusat aplikasi SIKEU (Sistem Keuangan - Tim B).
 */

declare(strict_types=1);

// Matikan tampilan error mentah / stack trace ke layar pengguna
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

// Zona waktu standar Indonesia Barat
date_default_timezone_set('Asia/Jakarta');

// Kredensial koneksi PDO lokal ke db_keuangan (default XAMPP)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_keuangan');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Default periode simulasi
define('DEFAULT_PERIODE', '2026-2027-GENAP');

// Timeout komunikasi HTTP ke SIAKAD (detik)
define('SIAKAD_TIMEOUT', 5);

// File penyimpanan non-rahasia untuk URL SIAKAD yang dapat diubah melalui pengaturan.php
define('SIAKAD_SETTINGS_FILE', __DIR__ . '/siakad.json');

$defaultSiakadUrl = 'http://localhost/akademik';
$siakadBaseUrl = $defaultSiakadUrl;

if (is_file(SIAKAD_SETTINGS_FILE) && is_readable(SIAKAD_SETTINGS_FILE)) {
    $rawSettings = file_get_contents(SIAKAD_SETTINGS_FILE);
    if ($rawSettings !== false) {
        $decodedSettings = json_decode($rawSettings, true);
        if (is_array($decodedSettings) && isset($decodedSettings['siakad_base_url']) && is_string($decodedSettings['siakad_base_url'])) {
            $candidate = rtrim(trim($decodedSettings['siakad_base_url']), '/');
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_URL) !== false) {
                $scheme = strtolower((string) parse_url($candidate, PHP_URL_SCHEME));
                if (in_array($scheme, ['http', 'https'], true)) {
                    $siakadBaseUrl = $candidate;
                }
            }
        }
    }
}

// Konstanta konfigurasi URL dasar SIAKAD (mudah diubah ke http://<IP_A>/akademik)
define('SIAKAD_BASE_URL', $siakadBaseUrl);