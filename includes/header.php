<?php
$pageTitle     = $pageTitle ?? 'Lost & Found Kampus';
$fullBleedHero = !empty($fullBleedHero);
$cssVersion    = @filemtime(__DIR__ . '/../assets/css/style.css') ?: '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - Lost &amp; Found Kampus</title>
    <link rel="icon" type="image/png" href="<?= e(base_url('assets/favicon.png')) ?>?v=<?= e((string) (@filemtime(__DIR__ . '/../assets/favicon.png') ?: '1')) ?>">
    <link rel="apple-touch-icon" href="<?= e(base_url('assets/logo.png')) ?>?v=<?= e((string) (@filemtime(__DIR__ . '/../assets/logo.png') ?: '1')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>?v=<?= e((string) $cssVersion) ?>">
</head>
<body class="serene-body<?= $fullBleedHero ? ' has-full-hero' : '' ?>">
    <script>
        if (localStorage.getItem('sereneSidebarOpen') === '1') {
            document.body.classList.add('sidebar-open');
        }
    </script>
    <?php include __DIR__ . '/navbar.php'; ?>
    <div class="serene-shell d-flex flex-column min-vh-100">
        <div class="serene-topbar-wrap container-xl px-3 pt-3">
            <header class="serene-topbar d-flex justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="sidebarToggleBtn" class="topbar-menu-btn d-none d-lg-inline-flex" aria-label="Buka atau tutup menu sidebar" title="Menu">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
                    </button>
                    <a class="text-decoration-none d-flex align-items-center gap-2 topbar-brand" href="<?= e(base_url('index.php')) ?>">
                        <img src="<?= e(base_url('assets/logo.png')) ?>?v=<?= e((string) (@filemtime(__DIR__ . '/../assets/logo.png') ?: '1')) ?>" alt="Logo Lost &amp; Found" width="32" height="32" class="topbar-logo flex-shrink-0" style="object-fit: contain;">
                        <span>Lost &amp; Found</span>
                    </a>
                </div>

                <?php if (!empty($_SESSION['user_id'])): ?>
                    <?php
                    $topUserName = $_SESSION['nama'] ?? $_SESSION['user_name'] ?? 'Pengguna';
                    $topInitial  = function_exists('mb_substr')
                        ? mb_strtoupper(mb_substr($topUserName, 0, 1))
                        : strtoupper(substr($topUserName, 0, 1));
                    ?>
                    <div class="d-flex align-items-center gap-2">
                        <a href="<?= e(base_url('support/index.php')) ?>"
                           class="btn btn-mist-glass btn-sm shadow-sm d-inline-flex align-items-center gap-1"
                           title="Pusat Bantuan & CS"
                           aria-label="Pusat Bantuan dan CS">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <span class="d-none d-sm-inline">CS</span>
                        </a>
                        <a href="<?= e(base_url('claims/pesan.php')) ?>"
                           class="btn btn-mist-glass btn-sm shadow-sm d-inline-flex align-items-center gap-1 position-relative"
                           title="Kotak Masuk Chat Serah Terima"
                           aria-label="Kotak Masuk Chat">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span class="d-none d-sm-inline">Chat</span>
                            <?php if (!empty($unreadChatCount)): ?>
                                <span class="badge rounded-pill bg-danger" style="font-size: 0.68rem;"><?= (int) $unreadChatCount ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="<?= e(base_url('auth/profile.php')) ?>"
                           class="btn btn-mist-glass btn-sm shadow-sm d-inline-flex align-items-center gap-2"
                           title="Halaman Akun">
                            <span class="user-avatar-dot" aria-hidden="true"><?= e($topInitial) ?></span>
                            <span class="text-truncate d-none d-sm-inline" style="max-width: 130px;"><?= e($topUserName) ?></span>
                        </a>
                    </div>
                <?php else: ?>
                    <a href="<?= e(base_url('auth/login.php')) ?>" class="btn btn-mist-glass btn-sm shadow-sm">Masuk</a>
                <?php endif; ?>
            </header>
        </div>

        <?php if (!$fullBleedHero): ?>
        <main class="serene-main container-xl flex-grow-1 d-flex flex-column">
            <?php include __DIR__ . '/components/alert.php'; ?>
        <?php endif; ?>
