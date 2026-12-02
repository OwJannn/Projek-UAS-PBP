<?php
$isLoggedIn  = !empty($_SESSION['user_id']);
$isAdmin     = ($isLoggedIn && ($_SESSION['role'] ?? '') === 'admin');
$userName    = $_SESSION['nama'] ?? $_SESSION['user_name'] ?? 'Pengguna';
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$hasProfile  = file_exists(__DIR__ . '/../auth/profile.php');
?>
<nav class="navbar navbar-expand-lg serene-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(base_url('index.php')) ?>">
            <span class="brand-dot" aria-hidden="true"></span>
            <span>Lost &amp; Found</span>
        </a>
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?= str_ends_with($currentPath, '/index.php') && !str_contains($currentPath, '/items/') && !str_contains($currentPath, '/admin/') ? 'active' : '' ?>" href="<?= e(base_url('index.php')) ?>">Beranda</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= str_contains($currentPath, '/items/index.php') ? 'active' : '' ?>" href="<?= e(base_url('items/index.php')) ?>">Daftar Barang</a>
                </li>
                <?php if ($isLoggedIn): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentPath, '/items/create.php') ? 'active' : '' ?>" href="<?= e(base_url('items/create.php')) ?>">Lapor Barang</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= str_contains($currentPath, '/claims/') ? 'active' : '' ?>" href="<?= e(base_url('claims/my_claims.php')) ?>">Klaim Saya</a>
                    </li>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                    <li class="nav-item">
                        <a class="nav-link nav-link-admin <?= str_contains($currentPath, '/admin/') ? 'active' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">Panel Admin</a>
                    </li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                <?php if ($isLoggedIn): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle user-pill" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= e($userName) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-sm serene-dropdown">
                            <?php if ($hasProfile): ?>
                                <li><a class="dropdown-item" href="<?= e(base_url('auth/profile.php')) ?>">Profil</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item text-danger" href="<?= e(base_url('auth/logout.php')) ?>">Logout</a></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= e(base_url('auth/login.php')) ?>">Login</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary btn-sm px-3" href="<?= e(base_url('auth/register.php')) ?>">Daftar</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
