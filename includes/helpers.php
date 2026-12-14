<?php
/**
 * Kumpulan fungsi utilitas bersama untuk UI web dan REST API SIKEU.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/**
 * Escape string untuk output HTML yang aman dari XSS.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Format angka ke format mata uang Rupiah yang rapi (contoh: Rp 2.500.000).
 */
function format_rupiah(int|float|string $amount): string
{
    $number = (int) $amount;
    return 'Rp ' . number_format($number, 0, ',', '.');
}

/**
 * Format tanggal YYYY-MM-DD menjadi format Indonesia ringkas.
 */
function format_tanggal_id(string $dateStr): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $dateStr);
    if ($dt === false) {
        return $dateStr;
    }

    $bulan = [
        1  => 'Jan', 2  => 'Feb', 3  => 'Mar', 4  => 'Apr',
        5  => 'Mei', 6  => 'Jun', 7  => 'Jul', 8  => 'Agu',
        9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $m = (int) $dt->format('n');
    return $dt->format('d') . ' ' . ($bulan[$m] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

/**
 * Memastikan PHP session aktif untuk CSRF token dan flash message.
 */
function ensure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ]);
    }
}

/**
 * Menghasilkan atau mengambil CSRF token sesi saat ini.
 */
function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['sikeu_csrf_token']) || !is_string($_SESSION['sikeu_csrf_token'])) {
        $_SESSION['sikeu_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['sikeu_csrf_token'];
}

/**
 * Memverifikasi CSRF token dari form POST.
 */
function verify_csrf(?string $token): bool
{
    ensure_session();
    if (!is_string($token) || $token === '' || empty($_SESSION['sikeu_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['sikeu_csrf_token'], $token);
}

/**
 * Menyimpan notifikasi flash satu kali baca di session.
 */
function set_flash(string $type, string $message): void
{
    ensure_session();
    $_SESSION['sikeu_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil lalu menghapus notifikasi flash dari session.
 *
 * @return array{type: string, message: string}|null
 */
function get_flash(): ?array
{
    ensure_session();
    if (!isset($_SESSION['sikeu_flash']) || !is_array($_SESSION['sikeu_flash'])) {
        return null;
    }
    $flash = $_SESSION['sikeu_flash'];
    unset($_SESSION['sikeu_flash']);
    return [
        'type'    => (string) ($flash['type'] ?? 'info'),
        'message' => (string) ($flash['message'] ?? ''),
    ];
}

/**
 * Menormalkan satu baris hasil view v_status_pembayaran agar field angka bertipe integer.
 *
 * @param array<string, mixed> $row
 * @return array{
 *     nim: string,
 *     periode: string,
 *     total_tagihan: int,
 *     total_pembayaran: int,
 *     sisa_tagihan: int,
 *     status_pembayaran: string
 * }
 */
function format_status_row(array $row): array
{
    return [
        'nim'               => (string) $row['nim'],
        'periode'           => (string) $row['periode'],
        'total_tagihan'     => (int) $row['total_tagihan'],
        'total_pembayaran'  => (int) $row['total_pembayaran'],
        'sisa_tagihan'      => (int) $row['sisa_tagihan'],
        'status_pembayaran' => (string) $row['status_pembayaran'],
    ];
}

/**
 * Mengirim respons JSON dengan status HTTP tertentu dan menghentikan eksekusi.
 */
function send_json(int $statusCode, mixed $payload): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Mengirim respons error API standar berformat {"error": "pesan singkat"}.
 */
function send_api_error(int $statusCode, string $message): never
{
    send_json($statusCode, ['error' => $message]);
}

/**
 * Mengirim respons XML status pembayaran dengan root <pembayaran>.
 *
 * @param array{
 *     nim: string,
 *     periode: string,
 *     total_tagihan: int,
 *     total_pembayaran: int,
 *     sisa_tagihan: int,
 *     status_pembayaran: string
 * } $data
 */
function send_pembayaran_xml(int $statusCode, array $data): never
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;

    $root = $dom->createElement('pembayaran');
    $dom->appendChild($root);

    $fields = [
        'nim'               => (string) $data['nim'],
        'periode'           => (string) $data['periode'],
        'total_tagihan'     => (string) (int) $data['total_tagihan'],
        'total_pembayaran'  => (string) (int) $data['total_pembayaran'],
        'sisa_tagihan'      => (string) (int) $data['sisa_tagihan'],
        'status_pembayaran' => (string) $data['status_pembayaran'],
    ];

    foreach ($fields as $key => $value) {
        $el = $dom->createElement($key);
        $el->appendChild($dom->createTextNode($value));
        $root->appendChild($el);
    }

    http_response_code($statusCode);
    header('Content-Type: application/xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $dom->saveXML();
    exit;
}

/**
 * Memvalidasi NIM ke layanan SIAKAD melalui HTTP GET /api/mahasiswa.php?nim=...
 *
 * @return array{
 *     ok: bool,
 *     http_status: int,
 *     upstream_status: int,
 *     error?: string,
 *     data?: array<string, mixed>,
 *     raw_body?: string,
 *     url: string,
 *     elapsed_ms: int
 * }
 */
function fetch_siakad_mahasiswa(string $nim, ?string $baseUrl = null): array
{
    $cleanBase = rtrim(trim($baseUrl ?? SIAKAD_BASE_URL), '/');
    $targetUrl = $cleanBase . '/api/mahasiswa.php?nim=' . urlencode($nim);

    if (!function_exists('curl_init')) {
        return [
            'ok'              => false,
            'http_status'     => 503,
            'upstream_status' => 0,
            'error'           => 'Ekstensi cURL PHP belum diaktifkan di server.',
            'url'             => $targetUrl,
            'elapsed_ms'      => 0,
        ];
    }

    $start = hrtime(true);
    $ch = curl_init($targetUrl);
    if ($ch === false) {
        return [
            'ok'              => false,
            'http_status'     => 503,
            'upstream_status' => 0,
            'error'           => 'Gagal menginisialisasi koneksi ke SIAKAD.',
            'url'             => $targetUrl,
            'elapsed_ms'      => 0,
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => SIAKAD_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => SIAKAD_TIMEOUT,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);

    $body = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $curlErrMsg = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $elapsedMs = (int) round((hrtime(true) - $start) / 1_000_000);
    $rawBody = is_string($body) ? $body : '';

    if ($curlErrNo !== 0 || $httpCode === 0 || $httpCode >= 500) {
        if ($curlErrNo !== 0) {
            error_log('SIKEU SIAKAD cURL error (' . $curlErrNo . '): ' . $curlErrMsg);
        }
        return [
            'ok'              => false,
            'http_status'     => 503,
            'upstream_status' => $httpCode,
            'error'           => 'Layanan SIAKAD tidak dapat dihubungi atau sedang bermasalah.',
            'raw_body'        => $rawBody,
            'url'             => $targetUrl,
            'elapsed_ms'      => $elapsedMs,
        ];
    }

    if ($httpCode === 404) {
        return [
            'ok'              => false,
            'http_status'     => 404,
            'upstream_status' => 404,
            'error'           => 'NIM tidak ditemukan pada layanan SIAKAD.',
            'raw_body'        => $rawBody,
            'url'             => $targetUrl,
            'elapsed_ms'      => $elapsedMs,
        ];
    }

    if ($httpCode !== 200) {
        return [
            'ok'              => false,
            'http_status'     => 503,
            'upstream_status' => $httpCode,
            'error'           => 'Layanan SIAKAD mengembalikan respons tidak valid (HTTP ' . $httpCode . ').',
            'raw_body'        => $rawBody,
            'url'             => $targetUrl,
            'elapsed_ms'      => $elapsedMs,
        ];
    }

    $decoded = json_decode($rawBody, true);
    if (
        json_last_error() !== JSON_ERROR_NONE
        || !is_array($decoded)
        || !isset($decoded['nim'])
        || (string) $decoded['nim'] !== $nim
    ) {
        return [
            'ok'              => false,
            'http_status'     => 503,
            'upstream_status' => $httpCode,
            'error'           => 'Format respons JSON dari SIAKAD tidak sesuai kontrak.',
            'raw_body'        => $rawBody,
            'url'             => $targetUrl,
            'elapsed_ms'      => $elapsedMs,
        ];
    }

    return [
        'ok'              => true,
        'http_status'     => 200,
        'upstream_status' => 200,
        'data'            => $decoded,
        'raw_body'        => $rawBody,
        'url'             => $targetUrl,
        'elapsed_ms'      => $elapsedMs,
    ];
}

/**
 * Validasi dan simpan URL dasar SIAKAD ke file konfigurasi lokal non-rahasia.
 *
 * @return array{ok: bool, url?: string, error?: string}
 */
function save_siakad_base_url(string $rawUrl): array
{
    $clean = rtrim(trim($rawUrl), '/');
    if ($clean === '' || strlen($clean) > 255) {
        return ['ok' => false, 'error' => 'URL dasar SIAKAD wajib diisi (maksimal 255 karakter).'];
    }

    if (filter_var($clean, FILTER_VALIDATE_URL) === false) {
        return ['ok' => false, 'error' => 'Format URL SIAKAD tidak valid. Contoh: http://localhost/akademik'];
    }

    $parts = parse_url($clean);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = (string) ($parts['host'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return ['ok' => false, 'error' => 'URL SIAKAD harus menggunakan protokol http:// atau https:// dengan host yang valid.'];
    }

    $payload = json_encode(['siakad_base_url' => $clean], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return ['ok' => false, 'error' => 'Gagal memproses konfigurasi URL SIAKAD.'];
    }

    $written = @file_put_contents(SIAKAD_SETTINGS_FILE, $payload . PHP_EOL, LOCK_EX);
    if ($written === false) {
        return ['ok' => false, 'error' => 'Gagal menyimpan konfigurasi ke file lokal. Periksa izin tulis folder config/.'];
    }

    return ['ok' => true, 'url' => $clean];
}
