<?php
require_once __DIR__ . '/includes/init.php';

$pageTitle = 'Beranda';
$fullBleedHero = true;
$items = [];
$dbReady = true;

try {
    $stmt = $pdo->prepare(
        "SELECT i.id, i.type, i.title, i.description, i.photo, i.status, i.created_at,
                c.name AS category_name, l.name AS location_name
         FROM items i
         LEFT JOIN categories c ON i.category_id = c.id
         LEFT JOIN locations l ON i.location_id = l.id
         WHERE i.status = ?
         ORDER BY i.created_at DESC
         LIMIT 6"
    );
    $stmt->execute(['open']);
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    $dbReady = false;
}

include __DIR__ . '/includes/header.php';
?>

<section class="hero-full" style="--hero-bg: url('<?= e(base_url('assets/rektoratunesa.jpg')) ?>');">
    <div class="hero-flash-slot">
        <?php include __DIR__ . '/includes/components/alert.php'; ?>
    </div>

    <div class="hero-full-inner container-xl">
        <p class="hero-eyebrow mb-3">Universitas Negeri Surabaya</p>
        <h1 class="hero-title mb-3">Temukan Kembali Barangmu<br class="d-none d-sm-inline"> dengan Lebih Tenang</h1>
        <p class="hero-subtitle mb-4">
            Portal resmi pelaporan barang hilang dan temuan di area kampus — dengan alur verifikasi klaim yang jelas, aman, dan mudah dipantau.
        </p>
        <div class="hero-actions d-flex flex-wrap justify-content-center gap-2 gap-sm-3">
            <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-hero-primary">
                Cari Barang
            </a>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="<?= e(base_url('items/create.php')) ?>" class="btn btn-hero-ghost">
                    + Lapor Barang
                </a>
                <a href="<?= e(base_url('claims/matching.php')) ?>" class="btn btn-hero-ghost">
                    Pencocokan AI
                </a>
            <?php else: ?>
                <a href="<?= e(base_url('auth/register.php')) ?>" class="btn btn-hero-ghost">
                    Daftar Akun
                </a>
            <?php endif; ?>
        </div>
    </div>

    <a href="#laporan-terbaru" class="hero-scroll-cue" aria-label="Gulir ke laporan terbaru">
        <span>Laporan Terbaru</span>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
    </a>
</section>

<main id="laporan-terbaru" class="serene-main container-xl flex-grow-1 d-flex flex-column pt-4 pt-md-5">

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="h4 fw-bold mb-1">Laporan Terbaru</h2>
        <p class="text-muted small mb-0">Barang berstatus terbuka yang menunggu pemilik atau penemu.</p>
    </div>
    <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-sm btn-mist-soft">Lihat Semua</a>
</div>

<?php if (!$dbReady): ?>
    <div class="alert alert-info">
        Database belum berisi tabel <code>items</code>. Silakan import file SQL di folder <code>database/</code> terlebih dahulu.
    </div>
<?php elseif (empty($items)): ?>
    <div class="card">
        <div class="card-body text-center py-5">
            <p class="text-muted mb-3">Belum ada laporan barang berstatus <strong>open</strong> saat ini.</p>
            <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="<?= e(base_url('items/create.php')) ?>" class="btn btn-primary btn-sm">Buat Laporan Pertama</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="row row-cols-2 row-cols-md-2 row-cols-lg-3 g-3 g-md-4">
        <?php foreach ($items as $item): ?>
            <div class="col">
                <div class="card h-100 card-hover">
                    <?php if (!empty($item['photo'])): ?>
                        <img src="<?= e(base_url('uploads/' . $item['photo'])) ?>"
                             class="card-img-top item-card-img img-fluid"
                             alt="<?= e($item['title']) ?>">
                    <?php else: ?>
                        <div class="item-card-img item-placeholder d-flex align-items-center justify-content-center">
                            Tanpa Foto
                        </div>
                    <?php endif; ?>
                    <div class="card-body p-3 p-md-4 d-flex flex-column">
                        <div class="d-flex flex-wrap gap-1 gap-md-2 mb-2 mb-md-3">
                            <?php if ($item['type'] === 'lost'): ?>
                                <span class="badge bg-danger">Hilang</span>
                            <?php else: ?>
                                <span class="badge bg-success">Ditemukan</span>
                            <?php endif; ?>
                            <?php if (!empty($item['category_name'])): ?>
                                <span class="badge bg-secondary d-none d-sm-inline-block"><?= e($item['category_name']) ?></span>
                            <?php endif; ?>
                        </div>
                        <h3 class="h6 h5-md fw-bold card-title mb-2"><?= e($item['title']) ?></h3>
                        <p class="card-text text-muted small item-card-desc flex-grow-1 mb-3">
                            <?= e(mb_strimwidth($item['description'] ?? '', 0, 100, '...')) ?>
                        </p>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-1 mt-auto">
                            <span class="small text-muted text-truncate" style="max-width: 100%;"><?= e($item['location_name'] ?? '-') ?></span>
                            <a href="<?= e(base_url('items/detail.php?id=' . (int)$item['id'])) ?>" class="btn btn-mist-soft btn-sm">
                                Detail
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
