<?php
$isLoggedIn  = !empty($_SESSION['user_id']);
$isAdmin     = ($isLoggedIn && ($_SESSION['role'] ?? '') === 'admin');
$userName    = $_SESSION['nama'] ?? $_SESSION['user_name'] ?? 'Pengguna';
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';

$isHome      = (substr($currentPath, -10) === '/index.php'
                && strpos($currentPath, '/items/') === false
                && strpos($currentPath, '/admin/') === false
                && strpos($currentPath, '/auth/') === false
                && strpos($currentPath, '/claims/') === false);
$isItems     = (strpos($currentPath, '/items/index.php') !== false || strpos($currentPath, '/items/detail.php') !== false || strpos($currentPath, '/claims/matching.php') !== false);
$isCreate    = (strpos($currentPath, '/items/create.php') !== false);
$isAccount   = (strpos($currentPath, '/auth/profile.php') !== false);
$isMyClaims  = (strpos($currentPath, '/claims/my_claims.php') !== false || strpos($currentPath, '/claims/pesan.php') !== false);
$isSupport   = (strpos($currentPath, '/support/') !== false);
$isAdminPage = (strpos($currentPath, '/admin/') !== false);
$isLogin     = (strpos($currentPath, '/auth/login.php') !== false);
$isRegister  = (strpos($currentPath, '/auth/register.php') !== false);

$unreadChatCount = 0;
if ($isLoggedIn && isset($pdo)) {
    try {
        $ucStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM claim_messages cm
             JOIN claims c ON c.id = cm.claim_id
             JOIN items i ON i.id = c.item_id
             WHERE c.status = 'approved'
               AND cm.is_read = 0
               AND cm.sender_id != ?
               AND (c.user_id = ? OR i.user_id = ?)"
        );
        $uid = (int) $_SESSION['user_id'];
        $ucStmt->execute([$uid, $uid, $uid]);
        $unreadChatCount = (int) $ucStmt->fetchColumn();
    } catch (Throwable $e) {
        $unreadChatCount = 0;
    }
}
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
            <a class="sidebar-link <?= $isMyClaims ? 'active' : '' ?>" href="<?= e(base_url('claims/pesan.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span>Chat Serah Terima</span>
                <?php if ($unreadChatCount > 0): ?>
                    <span class="badge bg-danger ms-auto"><?= $unreadChatCount ?></span>
                <?php endif; ?>
            </a>
            <a class="sidebar-link <?= $isSupport ? 'active' : '' ?>" href="<?= e(base_url('support/index.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span>Bantuan CS</span>
            </a>
            <a class="sidebar-link <?= $isAccount ? 'active' : '' ?>" href="<?= e(base_url('auth/profile.php')) ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.5 3.6-6 8-6s8 2.5 8 6"/></svg>
                <span>Akun</span>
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
            <a href="<?= e(base_url('auth/profile.php')) ?>" class="soft-panel p-3 d-block text-decoration-none" style="color: inherit;">
                <div class="small text-muted">Masuk sebagai</div>
                <div class="fw-semibold text-truncate"><?= e($userName) ?></div>
            </a>
        <?php else: ?>
            <div class="d-grid gap-2">
                <a class="btn btn-primary btn-sm" href="<?= e(base_url('auth/login.php')) ?>">Masuk</a>
                <a class="btn btn-mist-soft btn-sm" href="<?= e(base_url('auth/register.php')) ?>">Daftar Akun</a>
            </div>
        <?php endif; ?>
    </div>
</aside>

<!-- Bottom Navigation Bar Mobile (< 992px, tanpa dropdown) -->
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

        <a class="bottom-nav-item position-relative <?= $isMyClaims ? 'active' : '' ?>" href="<?= e(base_url('claims/pesan.php')) ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <span>Chat</span>
            <?php if ($unreadChatCount > 0): ?>
                <span class="nav-unread-badge" aria-label="<?= $unreadChatCount ?> pesan belum dibaca"><?= $unreadChatCount > 99 ? '99+' : $unreadChatCount ?></span>
            <?php endif; ?>
        </a>

        <?php if ($isAdmin): ?>
            <a class="bottom-nav-item <?= $isAdminPage ? 'active' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6l7-3z"/></svg>
                <span>Admin</span>
            </a>
        <?php endif; ?>

        <a class="bottom-nav-item <?= $isAccount ? 'active' : '' ?>" href="<?= e(base_url('auth/profile.php')) ?>">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.5 3.6-6 8-6s8 2.5 8 6"/></svg>
            <span>Akun</span>
        </a>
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
