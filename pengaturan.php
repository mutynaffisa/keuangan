<?php
/**
 * Halaman Konfigurasi SIAKAD & Uji Koneksi SIKEU.
 * Menyimpan URL dasar SIAKAD pada file lokal non-rahasia (config/siakad.json)
 * dan menyediakan pengujian HTTP GET /api/mahasiswa.php?nim=...
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/layout.php';

ensure_session();

$activeSiakadUrl = SIAKAD_BASE_URL;
$formUrl = $activeSiakadUrl;
$testNim = '2301001';
$testResult = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!verify_csrf($csrf)) {
        $errors[] = 'Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman.';
    } else {
        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';

        if ($action === 'save_url') {
            $rawUrl = isset($_POST['siakad_base_url']) && is_string($_POST['siakad_base_url']) ? $_POST['siakad_base_url'] : '';
            $formUrl = trim($rawUrl);
            $saveRes = save_siakad_base_url($rawUrl);
            if ($saveRes['ok'] && isset($saveRes['url'])) {
                set_flash('success', 'URL dasar SIAKAD berhasil diperbarui ke ' . $saveRes['url']);
                header('Location: pengaturan.php');
                exit;
            }
            $errors[] = $saveRes['error'] ?? 'Gagal memperbarui URL dasar SIAKAD.';
        } elseif ($action === 'test_connection') {
            $rawNim = isset($_POST['test_nim']) && is_string($_POST['test_nim']) ? trim($_POST['test_nim']) : '2301001';
            $testNim = $rawNim !== '' ? $rawNim : '2301001';
            if (mb_strlen($testNim, 'UTF-8') > 12) {
                $errors[] = 'NIM uji maksimal 12 karakter.';
            } else {
                $testResult = fetch_siakad_mahasiswa($testNim, $activeSiakadUrl);
            }
        }
    }
}

render_header('Konfigurasi SIAKAD & Uji Koneksi', 'pengaturan');
?>

<div class="page-header">
    <div>
        <span class="page-eyebrow">Integrasi Lintas Sistem</span>
        <h1 class="page-title">Konfigurasi SIAKAD &amp; Uji Koneksi</h1>
        <p class="page-subtitle">Atur alamat dasar layanan SIAKAD (Tim A) dan verifikasi endpoint <code>GET /api/mahasiswa.php</code> sebelum integrasi.</p>
    </div>
    <div>
        <a href="index.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>
</div>

<?php if ($errors !== []): ?>
    <div class="alert alert-error" role="alert">
        <div class="alert-body"><?= e($errors[0]) ?></div>
    </div>
<?php endif; ?>

<div class="grid-two">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">URL Dasar SIAKAD (Tim A)</h2>
                <p class="card-subtitle">Disimpan terpisah tanpa kredensial pada <code>config/siakad.json</code> dan dimuat sebagai <code>SIAKAD_BASE_URL</code>.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="bill-summary-box" style="grid-template-columns: 1fr; margin-bottom: 18px;">
                <div class="bill-stat">
                    <span class="bill-stat-label">URL Dasar SIAKAD Aktif Saat Ini</span>
                    <span class="bill-stat-value" style="font-size: 15px; word-break: break-all;">
                        <code><?= e($activeSiakadUrl) ?></code>
                    </span>
                </div>
            </div>

            <form method="post" action="pengaturan.php" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_url">

                <div>
                    <label for="siakad_base_url" class="field-label">Perbarui URL Dasar SIAKAD</label>
                    <input
                        type="url"
                        id="siakad_base_url"
                        name="siakad_base_url"
                        class="form-control"
                        placeholder="http://localhost/akademik atau http://192.168.1.10/akademik"
                        value="<?= e($formUrl) ?>"
                        maxlength="255"
                        required
                    >
                    <div class="field-help">
                        Jangan sertakan garis miring di akhir atau path <code>/api/mahasiswa.php</code>. Contoh saat uji antarkomputer: <code>http://192.168.1.25/akademik</code>.
                    </div>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">Simpan Konfigurasi SIAKAD</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Uji Koneksi API SIAKAD</h2>
                <p class="card-subtitle">Menjalankan <code>GET {SIAKAD_BASE_URL}/api/mahasiswa.php?nim=...</code> via cURL (timeout 5 detik).</p>
            </div>
        </div>
        <div class="card-body">
            <form method="post" action="pengaturan.php" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="test_connection">

                <div>
                    <label for="test_nim" class="field-label">NIM Uji Koneksi</label>
                    <input
                        type="text"
                        id="test_nim"
                        name="test_nim"
                        class="form-control"
                        value="<?= e($testNim) ?>"
                        maxlength="12"
                        placeholder="2301001"
                        required
                    >
                    <div class="field-help">Default uji standar praktikum: <code>2301001</code>.</div>
                </div>

                <div>
                    <button type="submit" class="btn btn-soft">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        Uji GET /api/mahasiswa.php?nim=<?= e($testNim) ?>
                    </button>
                </div>
            </form>

            <?php if ($testResult !== null): ?>
                <div class="diag-box" aria-live="polite">
                    <div class="diag-row">
                        <?php if ($testResult['ok']): ?>
                            <span class="status-badge status-lunas">Terhubung (HTTP 200)</span>
                        <?php elseif ($testResult['http_status'] === 404): ?>
                            <span class="status-badge status-belum">NIM Tidak Ditemukan (HTTP 404)</span>
                        <?php else: ?>
                            <span class="status-badge status-error">Gagal Terhubung (HTTP <?= e((string) $testResult['http_status']) ?>)</span>
                        <?php endif; ?>
                        <span style="font-size: 12.5px; color: var(--text-muted);">
                            Waktu respons: <strong><?= e((string) $testResult['elapsed_ms']) ?> ms</strong>
                        </span>
                    </div>

                    <div style="font-size: 12.5px; color: var(--text-secondary); word-break: break-all;">
                        Target: <code><?= e($testResult['url']) ?></code>
                    </div>

                    <?php if (!$testResult['ok'] && isset($testResult['error'])): ?>
                        <p style="margin: 10px 0 0; font-size: 13.5px; color: var(--danger-text); font-weight: 500;">
                            <?= e($testResult['error']) ?>
                        </p>
                    <?php endif; ?>

                    <?php
                        $displayBody = '';
                        if (isset($testResult['data'])) {
                            $pretty = json_encode($testResult['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            $displayBody = $pretty !== false ? $pretty : '';
                        } elseif (isset($testResult['raw_body']) && $testResult['raw_body'] !== '') {
                            $displayBody = substr((string) $testResult['raw_body'], 0, 1200);
                        }
                    ?>
                    <?php if ($displayBody !== ''): ?>
                        <pre class="code-block"><?= e($displayBody) ?></pre>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php
render_footer();
