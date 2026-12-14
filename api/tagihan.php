<?php
/**
 * POST /keuangan/api/tagihan.php
 * Membuat tagihan baru setelah memvalidasi NIM ke SIAKAD via HTTP cURL
 * dan memastikan tidak ada duplikasi kombinasi (nim, periode).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    send_api_error(405, 'Metode HTTP tidak didukung. Gunakan POST.');
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    send_api_error(400, 'Body request JSON wajib diisi.');
}

$input = json_decode($rawBody, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($input)) {
    send_api_error(400, 'Format JSON pada body request tidak valid.');
}

$nimRaw = $input['nim'] ?? null;
$periodeRaw = $input['periode'] ?? null;
$totalTagihanRaw = $input['total_tagihan'] ?? null;

if (!is_string($nimRaw) || trim($nimRaw) === '') {
    send_api_error(400, 'Field nim wajib berupa string tidak kosong.');
}
if (!is_string($periodeRaw) || trim($periodeRaw) === '') {
    send_api_error(400, 'Field periode wajib berupa string tidak kosong.');
}

$nim = trim($nimRaw);
$periode = trim($periodeRaw);

if (mb_strlen($nim, 'UTF-8') > 12) {
    send_api_error(400, 'Field nim maksimal 12 karakter.');
}
if (mb_strlen($periode, 'UTF-8') > 20) {
    send_api_error(400, 'Field periode maksimal 20 karakter.');
}
if (!is_int($totalTagihanRaw) || $totalTagihanRaw <= 0 || $totalTagihanRaw > 4294967295) {
    send_api_error(400, 'Field total_tagihan wajib berupa bilangan bulat positif (> 0).');
}

$totalTagihan = $totalTagihanRaw;

// Validasi keberadaan NIM mahasiswa ke SIAKAD melalui HTTP API (bukan SQL langsung)
$siakad = fetch_siakad_mahasiswa($nim);
if (!$siakad['ok']) {
    send_api_error((int) $siakad['http_status'], (string) ($siakad['error'] ?? 'Validasi SIAKAD gagal.'));
}

try {
    $pdo = get_pdo();

    // Cek duplikasi kombinasi (nim, periode)
    $checkStmt = $pdo->prepare(
        'SELECT id FROM tagihan WHERE nim = :nim AND periode = :periode LIMIT 1'
    );
    $checkStmt->execute([
        ':nim'     => $nim,
        ':periode' => $periode,
    ]);

    if ($checkStmt->fetch() !== false) {
        send_api_error(409, 'Tagihan untuk kombinasi NIM dan periode tersebut sudah ada.');
    }

    // Insert tagihan baru
    $insertStmt = $pdo->prepare(
        'INSERT INTO tagihan (nim, periode, total_tagihan) VALUES (:nim, :periode, :total_tagihan)'
    );
    $insertStmt->execute([
        ':nim'           => $nim,
        ':periode'       => $periode,
        ':total_tagihan' => $totalTagihan,
    ]);

    // Ambil status terbaru langsung dari view v_status_pembayaran
    $statusStmt = $pdo->prepare(
        'SELECT nim, periode, total_tagihan, total_pembayaran, sisa_tagihan, status_pembayaran
         FROM v_status_pembayaran
         WHERE nim = :nim AND periode = :periode
         LIMIT 1'
    );
    $statusStmt->execute([
        ':nim'     => $nim,
        ':periode' => $periode,
    ]);

    $row = $statusStmt->fetch();
    if ($row === false) {
        send_api_error(500, 'Tagihan tersimpan tetapi gagal membaca status pembayaran terbaru.');
    }

    send_json(201, format_status_row($row));
} catch (PDOException $e) {
    // Tangani race condition duplikat UNIQUE(nim, periode)
    if ((string) $e->getCode() === '23000') {
        send_api_error(409, 'Tagihan untuk kombinasi NIM dan periode tersebut sudah ada.');
    }
    error_log('SIKEU api/tagihan.php PDO error: ' . $e->getMessage());
    send_api_error(500, 'Terjadi kesalahan database internal.');
} catch (Throwable $e) {
    error_log('SIKEU api/tagihan.php error: ' . $e->getMessage());
    send_api_error(500, 'Terjadi kesalahan internal pada server.');
}
