<?php
/**
 * Layout HTML bersama (header, navigasi topbar, flash toast, footer) untuk SIKEU.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Merender pembuka dokumen HTML dan navbar aplikasi.
 */
function render_header(string $pageTitle, string $activeNav): void
{
    $flash = get_flash();
    $navItems = [
        'index' => [
            'href'  => 'index.php',
            'label' => 'Daftar Tagihan',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10M7 12h10M7 16h6"/></svg>',
        ],
        'pembayaran' => [
            'href'  => 'pembayaran.php',
            'label' => 'Catat Pembayaran',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>',
        ],
        'pengaturan' => [
            'href'  => 'pengaturan.php',
            'label' => 'Konfigurasi SIAKAD',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.08a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.08a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.08a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
        ],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — SIKEU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2L3 7v6c0 5.25 3.84 9.74 9 11 5.16-1.26 9-5.75 9-11V7l-9-5z"/>
                        <path d="M9 12l2 2 4-4"/>
                    </svg>
                </span>
                <span class="brand-text">
                    <strong>SIKEU</strong>
                    <small>Sistem Keuangan · Tim B</small>
                </span>
            </a>

            <nav class="nav-links" aria-label="Navigasi Utama">
                <?php foreach ($navItems as $key => $item): ?>
                    <a href="<?= e($item['href']) ?>"
                       class="nav-link<?= $activeNav === $key ? ' is-active' : '' ?>">
                        <span class="nav-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="topbar-badge" title="URL Dasar SIAKAD Aktif">
                <span class="dot"></span>
                <span class="badge-label">SIAKAD:</span>
                <code><?= e(SIAKAD_BASE_URL) ?></code>
            </div>
        </div>
    </header>

    <main class="container page-content">
        <?php if ($flash !== null && $flash['message'] !== ''): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert" data-auto-dismiss="6500">
                <div class="alert-icon" aria-hidden="true">
                    <?php if ($flash['type'] === 'success'): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <?php elseif ($flash['type'] === 'error'): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <?php endif; ?>
                </div>
                <div class="alert-body"><?= e($flash['message']) ?></div>
                <button type="button" class="alert-close" aria-label="Tutup notifikasi">&times;</button>
            </div>
        <?php endif; ?>
    <?php
}

/**
 * Merender penutup dokumen HTML dan footer.
 */
function render_footer(): void
{
    ?>
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <span>SIKEU — Layanan Keuangan Kampus (Tim B) · Periode Default: <strong><?= e(DEFAULT_PERIODE) ?></strong></span>
            <span>Integrasi Lintas Sistem via HTTP REST API · MariaDB <code>db_keuangan</code></span>
        </div>
    </footer>

    <script src="assets/js/app.js"></script>
</body>
</html>
    <?php
}
