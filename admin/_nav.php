<?php
// Navigasi internal antar halaman Admin.
$adminScript = basename($_SERVER['SCRIPT_NAME'] ?? '');

$pendingClaimCount = 0;
try {
    $pendingClaimCount = (int) $pdo->query("SELECT COUNT(*) FROM claims WHERE status = 'pending'")->fetchColumn();
} catch (PDOException $e) {
    $pendingClaimCount = 0;
}
?>
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-4">
    <h1 class="h3 fw-bold mb-0"><?= e($adminHeading ?? 'Panel Admin') ?></h1>
    <nav class="admin-subnav" aria-label="Menu Admin">
        <a class="nav-link <?= $adminScript === 'index.php' ? 'active' : '' ?>"
           href="<?= e(base_url('admin/index.php')) ?>">
            Dashboard
        </a>
        <a class="nav-link <?= $adminScript === 'verify_claims.php' ? 'active' : '' ?>"
           href="<?= e(base_url('admin/verify_claims.php')) ?>">
            Verifikasi Klaim
            <?php if ($pendingClaimCount > 0): ?>
                <span class="badge bg-warning ms-1"><?= $pendingClaimCount ?></span>
            <?php endif; ?>
        </a>
        <a class="nav-link <?= $adminScript === 'manage_users.php' ? 'active' : '' ?>"
           href="<?= e(base_url('admin/manage_users.php')) ?>">
            Kelola Pengguna
        </a>
        <a class="nav-link <?= $adminScript === 'logs.php' ? 'active' : '' ?>"
           href="<?= e(base_url('admin/logs.php')) ?>">
            Log Klaim
        </a>
    </nav>
</div>
