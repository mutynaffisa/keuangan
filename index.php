<?php
/**
 * Halaman Utama SIKEU: Daftar Tagihan & Status Pembayaran
 * Mengambil ringkasan metrik dan data tagihan langsung dari view v_status_pembayaran.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : 'Semua';
$allowedStatuses = ['Semua', 'Lunas', 'Belum Lunas'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'Semua';
}

$metrics = [
    'total_tagihan'    => 0,
    'total_pembayaran' => 0,
    'sisa_tagihan'     => 0,
    'jumlah_data'      => 0,
    'jumlah_lunas'     => 0,
    'jumlah_belum'     => 0,
];
$rows = [];
$dbError = null;

try {
    $pdo = get_pdo();

    // Ringkasan metrik global dari view v_status_pembayaran
    $metricStmt = $pdo->query(
        "SELECT
            COALESCE(SUM(total_tagihan), 0) AS total_tagihan,
            COALESCE(SUM(total_pembayaran), 0) AS total_pembayaran,
            COALESCE(SUM(sisa_tagihan), 0) AS sisa_tagihan,
            COUNT(*) AS jumlah_data,
            SUM(CASE WHEN status_pembayaran = 'Lunas' THEN 1 ELSE 0 END) AS jumlah_lunas,
            SUM(CASE WHEN status_pembayaran = 'Belum Lunas' THEN 1 ELSE 0 END) AS jumlah_belum
         FROM v_status_pembayaran"
    );
    $metricRow = $metricStmt->fetch();
    if ($metricRow !== false) {
        $metrics = [
            'total_tagihan'    => (int) $metricRow['total_tagihan'],
            'total_pembayaran' => (int) $metricRow['total_pembayaran'],
            'sisa_tagihan'     => (int) $metricRow['sisa_tagihan'],
            'jumlah_data'      => (int) $metricRow['jumlah_data'],
            'jumlah_lunas'     => (int) ($metricRow['jumlah_lunas'] ?? 0),
            'jumlah_belum'     => (int) ($metricRow['jumlah_belum'] ?? 0),
        ];
    }

    // Query daftar tagihan dengan filter pencarian NIM/periode dan status pembayaran
    $conditions = [];
    $params = [];

    if ($search !== '') {
        $conditions[] = '(nim LIKE :q_nim OR periode LIKE :q_periode)';
        $like = '%' . $search . '%';
        $params[':q_nim'] = $like;
        $params[':q_periode'] = $like;
    }

    if ($statusFilter !== 'Semua') {
        $conditions[] = 'status_pembayaran = :status';
        $params[':status'] = $statusFilter;
    }

    $sql = 'SELECT nim, periode, total_tagihan, total_pembayaran, sisa_tagihan, status_pembayaran
            FROM v_status_pembayaran';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY periode DESC, nim ASC';

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $rows = $listStmt->fetchAll();
} catch (Throwable $e) {
    error_log('SIKEU index.php error: ' . $e->getMessage());
    $dbError = 'ERROR ASLI: ' . $e->getMessage();
}

render_header('Daftar Tagihan & Status Pembayaran', 'index');
?>

<div class="page-header">
    <div>
        <span class="page-eyebrow">Dashboard Keuangan</span>
        <h1 class="page-title">Daftar Tagihan &amp; Status Pembayaran</h1>
        <p class="page-subtitle">Pantau kewajiban UKT/tagihan mahasiswa secara real-time dari view <code>v_status_pembayaran</code>.</p>
    </div>
    <div>
        <a href="pembayaran.php" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Catat Pembayaran
        </a>
    </div>
</div>

<?php if ($dbError !== null): ?>
    <div class="alert alert-error" role="alert">
        <div class="alert-body"><?= e($dbError) ?></div>
    </div>
<?php endif; ?>

<section class="metrics-grid" aria-label="Ringkasan Keuangan">
    <div class="metric-card is-accent">
        <div class="metric-top">
            <span class="metric-label">Total Tagihan</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
            </span>
        </div>
        <div class="metric-value"><?= e(format_rupiah($metrics['total_tagihan'])) ?></div>
        <div class="metric-hint">Akumulasi seluruh tagihan terdaftar</div>
    </div>

    <div class="metric-card">
        <div class="metric-top">
            <span class="metric-label">Total Terbayar</span>
            <span class="metric-icon is-green" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
        </div>
        <div class="metric-value"><?= e(format_rupiah($metrics['total_pembayaran'])) ?></div>
        <div class="metric-hint"><?= e((string) $metrics['jumlah_lunas']) ?> tagihan berstatus Lunas</div>
    </div>

    <div class="metric-card">
        <div class="metric-top">
            <span class="metric-label">Sisa Tagihan</span>
            <span class="metric-icon is-amber" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </span>
        </div>
        <div class="metric-value"><?= e(format_rupiah($metrics['sisa_tagihan'])) ?></div>
        <div class="metric-hint"><?= e((string) $metrics['jumlah_belum']) ?> tagihan Belum Lunas</div>
    </div>

    <div class="metric-card">
        <div class="metric-top">
            <span class="metric-label">Jumlah Data</span>
            <span class="metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </span>
        </div>
        <div class="metric-value"><?= e((string) $metrics['jumlah_data']) ?> Tagihan</div>
        <div class="metric-hint">Menampilkan <?= e((string) count($rows)) ?> baris sesuai filter</div>
    </div>
</section>

<section class="card">
    <div class="toolbar">
        <form method="get" action="index.php" class="filter-form">
            <div class="input-group">
                <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input
                    type="text"
                    name="q"
                    class="form-control"
                    placeholder="Cari NIM atau periode (mis. 2301001)..."
                    value="<?= e($search) ?>"
                    maxlength="40"
                >
            </div>

            <select name="status" class="form-select filter-select" aria-label="Filter status pembayaran">
                <?php foreach ($allowedStatuses as $opt): ?>
                    <option value="<?= e($opt) ?>"<?= $statusFilter === $opt ? ' selected' : '' ?>>
                        Status: <?= e($opt) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary">Terapkan</button>

            <?php if ($search !== '' || $statusFilter !== 'Semua'): ?>
                <a href="index.php" class="btn btn-secondary">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($rows === []): ?>
        <div class="empty-state">
            <h3>Tidak ada data tagihan yang cocok</h3>
            <p>Ubah kata kunci pencarian atau pilih status "Semua" untuk menampilkan seluruh tagihan.</p>
            <a href="index.php" class="btn btn-soft">Tampilkan Semua Data</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Periode</th>
                        <th class="text-right">Total Tagihan</th>
                        <th class="text-right">Total Terbayar</th>
                        <th class="text-right">Sisa Tagihan</th>
                        <th>Progres</th>
                        <th>Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                            $total = (int) $row['total_tagihan'];
                            $paid = (int) $row['total_pembayaran'];
                            $sisa = (int) $row['sisa_tagihan'];
                            $isLunas = $row['status_pembayaran'] === 'Lunas';
                            $pct = $total > 0 ? (int) min(100, round(($paid / $total) * 100)) : 0;
                        ?>
                        <tr>
                            <td><span class="nim-code"><?= e($row['nim']) ?></span></td>
                            <td><?= e($row['periode']) ?></td>
                            <td class="text-right num"><?= e(format_rupiah($total)) ?></td>
                            <td class="text-right num"><?= e(format_rupiah($paid)) ?></td>
                            <td class="text-right num"><?= e(format_rupiah($sisa)) ?></td>
                            <td>
                                <div class="progress-wrap">
                                    <div class="progress-track">
                                        <div class="progress-fill<?= $isLunas ? ' is-done' : '' ?>" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="progress-meta"><?= $pct ?>% terbayar</span>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?= $isLunas ? 'status-lunas' : 'status-belum' ?>">
                                    <?= e($row['status_pembayaran']) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if (!$isLunas): ?>
                                    <a href="pembayaran.php?nim=<?= e(urlencode((string) $row['nim'])) ?>&periode=<?= e(urlencode((string) $row['periode'])) ?>"
                                       class="btn btn-soft btn-sm">
                                        Bayar
                                    </a>
                                <?php else: ?>
                                    <a href="api/status.php?nim=<?= e(urlencode((string) $row['nim'])) ?>&periode=<?= e(urlencode((string) $row['periode'])) ?>"
                                       target="_blank"
                                       rel="noopener"
                                       class="btn btn-secondary btn-sm">
                                        JSON
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php
render_footer();
