<?php
/**
 * GET /keuangan/api/status.php
 * Mengembalikan status pembayaran mahasiswa berdasarkan nim dan periode dari view v_status_pembayaran.
 * Mendukung respons JSON (default) dan XML (format=xml). Error selalu berformat JSON.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    send_api_error(405, 'Metode HTTP tidak didukung. Gunakan GET.');
}

$nim = isset($_GET['nim']) && is_string($_GET['nim']) ? trim($_GET['nim']) : '';
$periode = isset($_GET['periode']) && is_string($_GET['periode']) ? trim($_GET['periode']) : '';
$format = isset($_GET['format']) && is_string($_GET['format']) ? strtolower(trim($_GET['format'])) : 'json';

if ($nim === '' || $periode === '') {
    send_api_error(400, 'Parameter nim dan periode wajib diisi.');
}

if ($format !== '' && !in_array($format, ['json', 'xml'], true)) {
    send_api_error(400, 'Parameter format tidak valid. Gunakan json atau xml.');
}

try {
    $pdo = get_pdo();
    $stmt = $pdo->prepare(
        'SELECT nim, periode, total_tagihan, total_pembayaran, sisa_tagihan, status_pembayaran
         FROM v_status_pembayaran
         WHERE nim = :nim AND periode = :periode
         LIMIT 1'
    );
    $stmt->execute([
        ':nim'     => $nim,
        ':periode' => $periode,
    ]);

    $row = $stmt->fetch();
    if ($row === false) {
        send_api_error(404, 'Data tagihan untuk NIM dan periode tersebut tidak ditemukan.');
    }

    $data = format_status_row($row);

    if ($format === 'xml') {
        send_pembayaran_xml(200, $data);
    }

    send_json(200, $data);
} catch (Throwable $e) {
    error_log('SIKEU api/status.php error: ' . $e->getMessage());
    send_api_error(500, 'Terjadi kesalahan internal pada server.');
}
