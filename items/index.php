<?php
require_once __DIR__ . '/../includes/init.php';

$pageTitle  = 'Daftar Barang';
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

// Ambil parameter pencarian & filter dari query string (GET)
$keyword        = trim($_GET['q'] ?? '');
$type           = $_GET['type'] ?? '';
$categoryId     = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT);
$locationFilter = trim($_GET['location'] ?? '');
$status         = $_GET['status'] ?? '';

$where  = [];
$params = [];

if ($keyword !== '') {
    $where[]  = '(i.title LIKE ? OR i.description LIKE ? OR l.name LIKE ?)';
    $like     = '%' . $keyword . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if (in_array($type, ['lost', 'found'], true)) {
    $where[]  = 'i.type = ?';
    $params[] = $type;
}
if ($categoryId) {
    $where[]  = 'i.category_id = ?';
    $params[] = $categoryId;
}
if ($locationFilter !== '') {
    $where[]  = 'l.name LIKE ?';
    $params[] = '%' . $locationFilter . '%';
}
$allowedStatus = ['open', 'claim_pending', 'returned', 'closed'];
if (in_array($status, $allowedStatus, true)) {
    $where[]  = 'i.status = ?';
    $params[] = $status;
}

// Sengaja TIDAK memilih kolom secret_detail agar rahasia tidak bocor ke publik
$sql = 'SELECT i.id, i.user_id, i.type, i.title, i.description, i.incident_date, i.photo, i.status, i.created_at,
               i.latitude, i.longitude,
               c.name AS category_name, l.name AS location_name, u.nama AS reporter_name
        FROM items i
        JOIN categories c ON i.category_id = c.id
        JOIN locations l ON i.location_id = l.id
        JOIN users u ON i.user_id = u.id';

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY i.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

$itemStatuses = [
    'open'          => ['Tersedia', 'success'],
    'claim_pending' => ['Menunggu verifikasi', 'warning'],
    'returned'      => ['Dikembalikan', 'primary'],
    'closed'        => ['Ditutup', 'secondary'],
];

$hasActiveFilter = ($keyword !== '' || $type !== '' || $categoryId || $locationFilter !== '' || $status !== '');
$isLoggedIn      = !empty($_SESSION['user_id']);
$isAdmin         = ($isLoggedIn && (($_SESSION['role'] ?? '') === 'admin'));

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Daftar Barang Hilang &amp; Ditemukan</h1>
        <p class="text-muted small mb-0">
            Menampilkan <strong><?= count($items) ?></strong> laporan barang di lingkungan kampus.
        </p>
    </div>
    <?php if ($isLoggedIn): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(base_url('claims/matching.php')) ?>" class="btn btn-mist-soft">Pencocokan AI</a>
            <a href="<?= e(base_url('items/create.php')) ?>" class="btn btn-primary">+ Lapor Barang</a>
        </div>
    <?php endif; ?>
</div>

<!-- Form Pencarian & Filter Responsive -->
<form method="GET" action="" class="card mb-4">
    <div class="card-body p-3 p-md-4">
        <div class="row g-2">
            <div class="col-12 col-lg-4">
                <input type="text" name="q" class="form-control"
                       placeholder="Cari judul atau ciri barang..."
                       value="<?= e($keyword) ?>">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <select name="type" class="form-select">
                    <option value="">Semua Tipe</option>
                    <option value="lost" <?= $type === 'lost' ? 'selected' : '' ?>>Hilang</option>
                    <option value="found" <?= $type === 'found' ? 'selected' : '' ?>>Ditemukan</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <select name="category_id" class="form-select">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= (int) $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <input type="text" name="location" class="form-control"
                       placeholder="Filter lokasi..."
                       value="<?= e($locationFilter) ?>">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <select name="status" class="form-select">
                    <option value="">Semua Status</option>
                    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Tersedia</option>
                    <option value="claim_pending" <?= $status === 'claim_pending' ? 'selected' : '' ?>>Menunggu verifikasi</option>
                    <option value="returned" <?= $status === 'returned' ? 'selected' : '' ?>>Dikembalikan</option>
                    <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Ditutup</option>
                </select>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
            <?php if ($hasActiveFilter): ?>
                <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<!-- Grid Kartu Barang Responsive (Serene Mist) -->
<?php if (empty($items)): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            Tidak ada laporan barang yang cocok dengan pencarian atau filter saat ini.
        </div>
    </div>
<?php else: ?>
    <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
        <?php foreach ($items as $item): ?>
            <?php
            [$statusLabel, $statusColor] = $itemStatuses[$item['status']] ?? [$item['status'], 'secondary'];
            $canEdit = $isLoggedIn && ($isAdmin || (int) $item['user_id'] === (int) $_SESSION['user_id']);
            ?>
            <div class="col">
                <div class="card h-100 card-hover">
                    <?php if (!empty($item['photo'])): ?>
                        <?php
                        $cardPhotoUrl  = base_url('uploads/' . $item['photo']);
                        $cardDetailUrl = base_url('items/detail.php?id=' . (int) $item['id']);
                        ?>
                        <div class="position-relative">
                            <img src="<?= e($cardPhotoUrl) ?>"
                                 class="card-img-top item-card-img img-fluid"
                                 alt="<?= e($item['title']) ?>"
                                 style="cursor: zoom-in;"
                                 data-photo-preview="<?= e($cardPhotoUrl) ?>"
                                 data-photo-title="<?= e($item['title']) ?>"
                                 data-photo-detail-url="<?= e($cardDetailUrl) ?>"
                                 title="Klik untuk preview foto penuh">
                            <button type="button"
                                    class="btn btn-mist-glass btn-sm position-absolute bottom-0 end-0 m-2 py-1 px-2 shadow-sm"
                                    style="font-size: 0.75rem;"
                                    data-photo-preview="<?= e($cardPhotoUrl) ?>"
                                    data-photo-title="<?= e($item['title']) ?>"
                                    data-photo-detail-url="<?= e($cardDetailUrl) ?>">
                                Preview Foto
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="item-card-img item-placeholder d-flex align-items-center justify-content-center">
                            Tanpa Foto
                        </div>
                    <?php endif; ?>

                    <div class="card-body p-4 d-flex flex-column">
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <span class="badge <?= $item['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                <?= $item['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                            </span>
                            <span class="badge bg-<?= e($statusColor) ?>"><?= e($statusLabel) ?></span>
                            <?php if ($item['latitude'] !== null && $item['longitude'] !== null): ?>
                                <span class="badge bg-secondary">Peta</span>
                            <?php endif; ?>
                        </div>

                        <h2 class="h5 fw-bold card-title mb-2 text-break"><?= e($item['title']) ?></h2>
                        <p class="card-text text-muted small flex-grow-1 mb-3">
                            <?= e(mb_strimwidth($item['description'] ?? '', 0, 100, '...')) ?>
                        </p>

                        <div class="small text-muted mb-3">
                            <div><?= e($item['category_name']) ?> &middot; <?= e($item['location_name']) ?></div>
                            <?php if (!empty($item['incident_date'])): ?>
                                <div>Kejadian: <?= e(format_datetime_id($item['incident_date'])) ?></div>
                            <?php endif; ?>
                            <div>Oleh <?= e($item['reporter_name']) ?> &middot; <?= e(date('d/m/Y', strtotime($item['created_at']))) ?></div>
                        </div>

                        <div class="d-flex gap-2 mt-auto">
                            <a href="<?= e(base_url('items/detail.php?id=' . (int) $item['id'])) ?>"
                               class="btn btn-mist-soft btn-sm flex-grow-1">
                                Lihat Detail
                            </a>
                            <?php if ($canEdit): ?>
                                <a href="<?= e(base_url('items/edit.php?id=' . (int) $item['id'])) ?>"
                                   class="btn btn-outline-secondary btn-sm">
                                    Edit
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/components/photo_lightbox_modal.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
