<?php
$pageTitle = $pageTitle ?? 'Lost & Found Kampus';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - Lost &amp; Found Kampus</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="serene-body">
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
                    <a class="text-decoration-none d-flex align-items-center topbar-brand" href="<?= e(base_url('index.php')) ?>">
                        <span>Lost &amp; Found</span>
                    </a>
                </div>

                <?php if (!empty($_SESSION['user_id'])): ?>
                    <?php
                    $topUserName   = $_SESSION['nama'] ?? $_SESSION['user_name'] ?? 'Pengguna';
                    $topIsAdmin    = (($_SESSION['role'] ?? '') === 'admin');
                    $topHasProfile = file_exists(__DIR__ . '/../auth/profile.php');
                    $topInitial    = function_exists('mb_substr')
                        ? mb_strtoupper(mb_substr($topUserName, 0, 1))
                        : strtoupper(substr($topUserName, 0, 1));
                    ?>
                    <div class="dropdown">
                        <button type="button"
                                class="btn btn-mist-glass btn-sm dropdown-toggle shadow-sm d-inline-flex align-items-center gap-2"
                                data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="user-avatar-dot" aria-hidden="true"><?= e($topInitial) ?></span>
                            <span class="text-truncate" style="max-width: 130px;"><?= e($topUserName) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end border-0 serene-dropdown mt-2">
                            <?php if ($topIsAdmin): ?>
                                <li><a class="dropdown-item" href="<?= e(base_url('admin/index.php')) ?>">Panel Admin</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item" href="<?= e(base_url('claims/my_claims.php')) ?>">Klaim Saya</a></li>
                            <?php if ($topHasProfile): ?>
                                <li><a class="dropdown-item" href="<?= e(base_url('auth/profile.php')) ?>">Profil</a></li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li><a class="dropdown-item text-danger" href="<?= e(base_url('auth/logout.php')) ?>">Logout</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="<?= e(base_url('auth/login.php')) ?>" class="btn btn-mist-glass btn-sm shadow-sm">Masuk</a>
                <?php endif; ?>
            </header>
        </div>

        <main class="serene-main container-xl flex-grow-1 d-flex flex-column">
            <?php include __DIR__ . '/components/alert.php'; ?>
