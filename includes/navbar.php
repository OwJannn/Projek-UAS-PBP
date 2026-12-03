<?php
$isLoggedIn  = !empty($_SESSION['user_id']);
$isAdmin     = ($isLoggedIn && ($_SESSION['role'] ?? '') === 'admin');
$userName    = $_SESSION['nama'] ?? $_SESSION['user_name'] ?? 'Pengguna';
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$hasProfile  = file_exists(__DIR__ . '/../auth/profile.php');

$isHome   = (substr($currentPath, -10) === '/index.php'
             && strpos($currentPath, '/items/') === false
             && strpos($currentPath, '/admin/') === false
             && strpos($currentPath, '/auth/') === false
             && strpos($currentPath, '/claims/') === false);
$isItems  = (strpos($currentPath, '/items/index.php') !== false || strpos($currentPath, '/items/detail.php') !== false);
$isCreate = (strpos($currentPath, '/items/create.php') !== false);
$isClaims = (strpos($currentPath, '/claims/my_claims.php') !== false);
$isMatching = (strpos($currentPath, '/claims/matching.php') !== false);
$isAdminPage = (strpos($currentPath, '/admin/') !== false);
$isLogin  = (strpos($currentPath, '/auth/login.php') !== false);
$isRegister = (strpos($currentPath, '/auth/register.php') !== false);
?>

<!-- Sidebar Desktop (>= 992px, default hidden) -->
<aside class="serene-sidebar d-none d-lg-flex flex-column" aria-label="Navigasi Utama">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <span class="small fw-semibold text-muted ps-2">Menu</span>
        <button type="button" id="sidebarCloseBtn" class="sidebar-hide-btn" aria-label="Tutup sidebar" title="Tutup sidebar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        </button>
    </div>

    <nav class="nav flex-column gap-1 flex-grow-1">
        <a class="sidebar-link <?= $isHome ? 'active' : '' ?>" href="<?= e(base_url('index.php')) ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg>
            <span>Beranda</span>
        </a>
        <a class="sidebar-link <?= $isItems ? 'active' : '' ?>" href="<?= e(base_url('items/index.php')) ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="7" height="7" rx="1.5"/><rect x="14" y="4" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>Daftar Barang</span>
        </a>
        <?php if ($isLoggedIn): ?>
            <a class="sidebar-link <?= $isCreate ? 'active' : '' ?>" href="<?= e(base_url('items/create.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
                <span>Lapor Barang</span>
            </a>
            <a class="sidebar-link <?= $isClaims ? 'active' : '' ?>" href="<?= e(base_url('claims/my_claims.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                <span>Klaim Saya</span>
            </a>
            <a class="sidebar-link <?= $isMatching ? 'active' : '' ?>" href="<?= e(base_url('claims/matching.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.35-4.35"/><path d="M11 8v6M8 11h6"/></svg>
                <span>Pencocokan AI</span>
            </a>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
            <a class="sidebar-link sidebar-link-admin <?= $isAdminPage ? 'active' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6l7-3z"/></svg>
                <span>Panel Admin</span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer mt-auto pt-3">
        <?php if ($isLoggedIn): ?>
            <div class="soft-panel p-3 mb-2">
                <div class="small text-muted">Masuk sebagai</div>
                <div class="fw-semibold text-truncate"><?= e($userName) ?></div>
            </div>
            <div class="d-flex flex-column gap-1">
                <?php if ($hasProfile): ?>
                    <a class="sidebar-link" href="<?= e(base_url('auth/profile.php')) ?>">Profil</a>
                <?php endif; ?>
                <a class="sidebar-link text-danger" href="<?= e(base_url('auth/logout.php')) ?>">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span>Logout</span>
                </a>
            </div>
        <?php else: ?>
            <div class="d-grid gap-2">
                <a class="btn btn-primary btn-sm" href="<?= e(base_url('auth/login.php')) ?>">Masuk</a>
                <a class="btn btn-mist-soft btn-sm" href="<?= e(base_url('auth/register.php')) ?>">Daftar Akun</a>
            </div>
        <?php endif; ?>
    </div>
</aside>

<!-- Bottom Navigation Bar Mobile (< 992px) -->
<nav class="serene-bottom-nav d-lg-none" aria-label="Navigasi Mobile">
    <a class="bottom-nav-item <?= $isHome ? 'active' : '' ?>" href="<?= e(base_url('index.php')) ?>">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg>
        <span>Beranda</span>
    </a>

    <a class="bottom-nav-item <?= $isItems ? 'active' : '' ?>" href="<?= e(base_url('items/index.php')) ?>">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="7" height="7" rx="1.5"/><rect x="14" y="4" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
        <span>Barang</span>
    </a>

    <?php if ($isLoggedIn): ?>
        <a class="bottom-nav-item <?= $isCreate ? 'active' : '' ?>" href="<?= e(base_url('items/create.php')) ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
            <span>Lapor</span>
        </a>

        <?php if ($isAdmin): ?>
            <a class="bottom-nav-item <?= $isAdminPage ? 'active' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6l7-3z"/></svg>
                <span>Admin</span>
            </a>
        <?php else: ?>
            <a class="bottom-nav-item <?= $isClaims ? 'active' : '' ?>" href="<?= e(base_url('claims/my_claims.php')) ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                <span>Klaim</span>
            </a>
        <?php endif; ?>

        <div class="dropup bottom-nav-slot">
            <button type="button" class="bottom-nav-item w-100 border-0 bg-transparent" data-bs-toggle="dropdown" aria-expanded="false">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.5 3.6-6 8-6s8 2.5 8 6"/></svg>
                <span>Akun</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 serene-dropdown mb-2">
                <li class="px-3 py-1 small fw-semibold text-truncate" style="max-width: 180px;"><?= e($userName) ?></li>
                <li><hr class="dropdown-divider my-1"></li>
                <?php if ($isAdmin): ?>
                    <li><a class="dropdown-item" href="<?= e(base_url('claims/my_claims.php')) ?>">Klaim Saya</a></li>
                <?php endif; ?>
                <li><a class="dropdown-item" href="<?= e(base_url('claims/matching.php')) ?>">Pencocokan AI</a></li>
                <?php if ($hasProfile): ?>
                    <li><a class="dropdown-item" href="<?= e(base_url('auth/profile.php')) ?>">Profil</a></li>
                <?php endif; ?>
                <li><a class="dropdown-item text-danger" href="<?= e(base_url('auth/logout.php')) ?>">Logout</a></li>
            </ul>
        </div>
    <?php else: ?>
        <a class="bottom-nav-item <?= $isLogin ? 'active' : '' ?>" href="<?= e(base_url('auth/login.php')) ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg>
            <span>Masuk</span>
        </a>
        <a class="bottom-nav-item <?= $isRegister ? 'active' : '' ?>" href="<?= e(base_url('auth/register.php')) ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="10" cy="8" r="4"/><path d="M2 20c0-3.5 3.6-6 8-6"/><path d="M19 14v6M16 17h6"/></svg>
            <span>Daftar</span>
        </a>
    <?php endif; ?>
</nav>
