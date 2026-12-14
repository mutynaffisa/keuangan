<?php
/**
 * Halaman Pencatatan Pembayaran SIKEU.
 * Menyimpan pembayaran ke tabel pembayaran menggunakan transaksi PDO,
 * dengan validasi nominal bilangan bulat positif (> 0) dan <= sisa_tagihan.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

ensure_session();

$errors = [];
$selectedTagihanId = 0;
$inputTanggal = date('Y-m-d');
$inputJumlah = '';

// Ambil pre-seleksi opsional dari query string (mis. klik "Bayar" dari index.php)
$preNim = isset($_GET['nim']) && is_string($_GET['nim']) ? trim($_GET['nim']) : '';
$prePeriode = isset($_GET['periode']) && is_string($_GET['periode']) ? trim($_GET['periode']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!verify_csrf($csrf)) {
        $errors[] = 'Sesi formulir tidak valid atau kedaluwarsa. Silakan muat ulang halaman dan coba lagi.';
    }

    $tagihanIdRaw = $_POST['tagihan_id'] ?? '';
    $tanggalRaw = isset($_POST['tanggal']) && is_string($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
    $jumlahRaw = isset($_POST['jumlah']) && is_string($_POST['jumlah']) ? trim($_POST['jumlah']) : '';

    $selectedTagihanId = filter_var($tagihanIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $inputTanggal = $tanggalRaw !== '' ? $tanggalRaw : date('Y-m-d');
    $inputJumlah = $jumlahRaw;

    if ($selectedTagihanId <= 0) {
        $errors[] = 'Silakan pilih tagihan mahasiswa yang akan dibayar.';
    }

    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $inputTanggal);
    if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $inputTanggal) {
        $errors[] = 'Tanggal pembayaran tidak valid. Gunakan format YYYY-MM-DD.';
    }

    // Validasi nominal wajib bilangan bulat positif (> 0)
    $jumlahInt = null;
    if ($jumlahRaw === '' || !preg_match('/^\d+$/', $jumlahRaw)) {
        $errors[] = 'Nominal pembayaran wajib berupa bilangan bulat positif (tanpa titik, koma, atau huruf).';
    } else {
        $validatedInt = filter_var($jumlahRaw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]);
        if ($validatedInt === false) {
            $errors[] = 'Nominal pembayaran harus bilangan bulat lebih dari 0.';
        } else {
            $jumlahInt = (int) $validatedInt;
        }
    }

    if ($errors === [] && $jumlahInt !== null) {
        try {
            $pdo = get_pdo();
            $pdo->beginTransaction();

            // Kunci baris tagihan agar perhitungan sisa tagihan aman dari race condition
            $lockStmt = $pdo->prepare(
                'SELECT id, nim, periode, total_tagihan FROM tagihan WHERE id = :id FOR UPDATE'
            );
            $lockStmt->execute([':id' => $selectedTagihanId]);
            $tagihanRow = $lockStmt->fetch();

            if ($tagihanRow === false) {
                $pdo->rollBack();
                $errors[] = 'Tagihan yang dipilih tidak ditemukan.';
            } else {
                $paidStmt = $pdo->prepare(
                    'SELECT COALESCE(SUM(jumlah), 0) AS total_bayar FROM pembayaran WHERE tagihan_id = :tagihan_id'
                );
                $paidStmt->execute([':tagihan_id' => $selectedTagihanId]);
                $paidRow = $paidStmt->fetch();

                $totalTagihan = (int) $tagihanRow['total_tagihan'];
                $totalTerbayar = (int) ($paidRow['total_bayar'] ?? 0);
                $sisaTagihan = max(0, $totalTagihan - $totalTerbayar);

                if ($sisaTagihan <= 0) {
                    $pdo->rollBack();
                    $errors[] = 'Tagihan tersebut sudah lunas dan tidak memiliki sisa tagihan.';
                } elseif ($jumlahInt > $sisaTagihan) {
                    $pdo->rollBack();
                    $errors[] = 'Nominal pembayaran (' . format_rupiah($jumlahInt) . ') melebihi sisa tagihan (' . format_rupiah($sisaTagihan) . ').';
                } else {
                    $insertStmt = $pdo->prepare(
                        'INSERT INTO pembayaran (tagihan_id, tanggal, jumlah) VALUES (:tagihan_id, :tanggal, :jumlah)'
                    );
                    $insertStmt->execute([
                        ':tagihan_id' => $selectedTagihanId,
                        ':tanggal'    => $inputTanggal,
                        ':jumlah'     => $jumlahInt,
                    ]);

                    // Baca status terbaru dari view v_status_pembayaran sebelum redirect
                    $statusStmt = $pdo->prepare(
                        'SELECT sisa_tagihan, status_pembayaran
                         FROM v_status_pembayaran
                         WHERE nim = :nim AND periode = :periode
                         LIMIT 1'
                    );
                    $statusStmt->execute([
                        ':nim'     => $tagihanRow['nim'],
                        ':periode' => $tagihanRow['periode'],
                    ]);
                    $updatedStatus = $statusStmt->fetch();

                    $pdo->commit();

                    $statusLabel = $updatedStatus !== false ? (string) $updatedStatus['status_pembayaran'] : 'Tercatat';
                    $sisaBaru = $updatedStatus !== false ? (int) $updatedStatus['sisa_tagihan'] : ($sisaTagihan - $jumlahInt);

                    set_flash(
                        'success',
                        sprintf(
                            'Pembayaran %s untuk NIM %s (%s) berhasil dicatat. Status saat ini: %s (sisa %s).',
                            format_rupiah($jumlahInt),
                            (string) $tagihanRow['nim'],
                            (string) $tagihanRow['periode'],
                            $statusLabel,
                            format_rupiah($sisaBaru)
                        )
                    );

                    header('Location: pembayaran.php?nim=' . urlencode((string) $tagihanRow['nim']) . '&periode=' . urlencode((string) $tagihanRow['periode']));
                    exit;
                }
            }
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('SIKEU pembayaran.php error: ' . $e->getMessage());
            $errors[] = 'Terjadi kesalahan saat menyimpan pembayaran ke database.';
        }
    }
}

$unpaidBills = [];
$recentPayments = [];
$dbError = null;

try {
    $pdo = get_pdo();

    // Ambil tagihan yang masih memiliki sisa_tagihan > 0 / status Belum Lunas dari view v_status_pembayaran
    $billStmt = $pdo->query(
        "SELECT t.id, v.nim, v.periode, v.total_tagihan, v.total_pembayaran, v.sisa_tagihan, v.status_pembayaran
         FROM tagihan t
         INNER JOIN v_status_pembayaran v
             ON v.nim = t.nim AND v.periode = t.periode
         WHERE v.sisa_tagihan > 0 AND v.status_pembayaran = 'Belum Lunas'
         ORDER BY v.periode DESC, v.nim ASC"
    );
    $unpaidBills = $billStmt->fetchAll();

    // Tentukan pilihan awal tagihan jika belum dipilih dari POST
    if ($selectedTagihanId === 0 && $unpaidBills !== []) {
        if ($preNim !== '' && $prePeriode !== '') {
            foreach ($unpaidBills as $bill) {
                if ((string) $bill['nim'] === $preNim && (string) $bill['periode'] === $prePeriode) {
                    $selectedTagihanId = (int) $bill['id'];
                    break;
                }
            }
        }
        if ($selectedTagihanId === 0) {
            $selectedTagihanId = (int) $unpaidBills[0]['id'];
        }
    }

    // Riwayat pembayaran terbaru bergabung dengan v_status_pembayaran agar status langsung terlihat
    $historyStmt = $pdo->query(
        'SELECT p.id, p.tanggal, p.jumlah, t.nim, t.periode, v.sisa_tagihan, v.status_pembayaran
         FROM pembayaran p
         INNER JOIN tagihan t ON t.id = p.tagihan_id
         INNER JOIN v_status_pembayaran v ON v.nim = t.nim AND v.periode = t.periode
         ORDER BY p.id DESC
         LIMIT 8'
    );
    $recentPayments = $historyStmt->fetchAll();
} catch (Throwable $e) {
    error_log('SIKEU pembayaran.php load error: ' . $e->getMessage());
    $dbError = 'Gagal memuat daftar tagihan belum lunas dari database.';
}

render_header('Catat Pembayaran', 'pembayaran');
?>

<div class="page-header">
    <div>
        <span class="page-eyebrow">Transaksi Keuangan</span>
        <h1 class="page-title">Pencatatan Pembayaran</h1>
        <p class="page-subtitle">Pilih tagihan berstatus <strong>Belum Lunas</strong>, lalu masukkan nominal pembayaran dalam bilangan bulat positif.</p>
    </div>
    <div>
        <a href="index.php" class="btn btn-secondary">Kembali ke Daftar Tagihan</a>
    </div>
</div>

<?php if ($dbError !== null): ?>
    <div class="alert alert-error" role="alert">
        <div class="alert-body"><?= e($dbError) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-error" role="alert">
        <div class="alert-body">
            <?php if (count($errors) === 1): ?>
                <?= e($errors[0]) ?>
            <?php else: ?>
                <ul style="margin: 0; padding-left: 18px;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Formulir Pembayaran Tagihan</h2>
                <p class="card-subtitle">Disimpan ke tabel <code>pembayaran</code> menggunakan transaksi PDO.</p>
            </div>
        </div>
        <div class="card-body">
            <?php if ($unpaidBills === []): ?>
                <div class="empty-state" style="padding: 28px 12px;">
                    <h3>Semua Tagihan Sudah Lunas</h3>
                    <p>Tidak ada tagihan dengan <code>sisa_tagihan &gt; 0</code> saat ini.</p>
                    <a href="index.php" class="btn btn-primary">Lihat Daftar Tagihan</a>
                </div>
            <?php else: ?>
                <form method="post" action="pembayaran.php" class="form-stack" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div>
                        <label for="tagihan_id" class="field-label">Pilih Tagihan (NIM &amp; Periode)</label>
                        <select id="tagihan_id" name="tagihan_id" class="form-select" required>
                            <?php foreach ($unpaidBills as $bill): ?>
                                <?php $bid = (int) $bill['id']; ?>
                                <option
                                    value="<?= $bid ?>"
                                    data-total="<?= (int) $bill['total_tagihan'] ?>"
                                    data-paid="<?= (int) $bill['total_pembayaran'] ?>"
                                    data-sisa="<?= (int) $bill['sisa_tagihan'] ?>"
                                    <?= $selectedTagihanId === $bid ? 'selected' : '' ?>
                                >
                                    <?= e($bill['nim']) ?> — <?= e($bill['periode']) ?> (Sisa <?= e(format_rupiah((int) $bill['sisa_tagihan'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="bill-summary-box" aria-live="polite">
                        <div class="bill-stat">
                            <span class="bill-stat-label">Total Tagihan</span>
                            <span id="summary-total-tagihan" class="bill-stat-value">Rp 0</span>
                        </div>
                        <div class="bill-stat">
                            <span class="bill-stat-label">Sudah Terbayar</span>
                            <span id="summary-total-pembayaran" class="bill-stat-value">Rp 0</span>
                        </div>
                        <div class="bill-stat">
                            <span class="bill-stat-label">Sisa Tagihan</span>
                            <span id="summary-sisa-tagihan" class="bill-stat-value is-highlight">Rp 0</span>
                        </div>
                    </div>

                    <div>
                        <label for="jumlah" class="field-label">Nominal Pembayaran (Rp)</label>
                        <input
                            type="number"
                            id="jumlah"
                            name="jumlah"
                            class="form-control"
                            min="1"
                            step="1"
                            inputmode="numeric"
                            placeholder="Contoh: 1000000"
                            value="<?= e($inputJumlah) ?>"
                            required
                        >
                        <div class="quick-fill-row">
                            <span id="max-nominal-hint" class="field-help" style="margin-top: 0;">Masukkan bilangan bulat positif (&gt; 0).</span>
                            <button type="button" id="btn-fill-full" class="chip-btn">Isi Sesuai Sisa Tagihan</button>
                        </div>
                    </div>

                    <div>
                        <label for="tanggal" class="field-label">Tanggal Pembayaran</label>
                        <input
                            type="date"
                            id="tanggal"
                            name="tanggal"
                            class="form-control"
                            value="<?= e($inputTanggal) ?>"
                            required
                        >
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">Simpan Pembayaran</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Riwayat Pembayaran Terbaru</h2>
                <p class="card-subtitle">Status terkini disinkronkan dari <code>v_status_pembayaran</code>.</p>
            </div>
        </div>
        <?php if ($recentPayments === []): ?>
            <div class="empty-state">
                <h3>Belum ada transaksi pembayaran</h3>
                <p>Transaksi yang baru dicatat akan langsung muncul pada daftar ini.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>NIM / Periode</th>
                            <th>Tanggal</th>
                            <th class="text-right">Nominal</th>
                            <th>Status Kini</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPayments as $pay): ?>
                            <?php $isLunas = $pay['status_pembayaran'] === 'Lunas'; ?>
                            <tr>
                                <td>
                                    <span class="nim-code"><?= e($pay['nim']) ?></span>
                                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;"><?= e($pay['periode']) ?></div>
                                </td>
                                <td style="white-space: nowrap; font-size: 13px; color: var(--text-secondary);">
                                    <?= e(format_tanggal_id((string) $pay['tanggal'])) ?>
                                </td>
                                <td class="text-right num"><?= e(format_rupiah((int) $pay['jumlah'])) ?></td>
                                <td>
                                    <span class="status-badge <?= $isLunas ? 'status-lunas' : 'status-belum' ?>">
                                        <?= e($pay['status_pembayaran']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php
render_footer();
