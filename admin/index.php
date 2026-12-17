<?php
require_once __DIR__ . '/../includes/init.php';
wajibAdmin();

$pageTitle = 'Dashboard Admin';
$adminHeading = 'Dashboard Admin';

// Ringkasan statistik utama
$stats = [
    'total_items'    => (int) $pdo->query("SELECT COUNT(*) FROM items")->fetchColumn(),
    'open_items'     => (int) $pdo->query("SELECT COUNT(*) FROM items WHERE status = 'open'")->fetchColumn(),
    'pending_claims' => (int) $pdo->query("SELECT COUNT(*) FROM claims WHERE status = 'pending'")->fetchColumn(),
    'returned_items' => (int) $pdo->query("SELECT COUNT(*) FROM items WHERE status = 'returned'")->fetchColumn(),
    'total_users'    => (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
];

// 5 klaim pending terbaru
$pendingClaims = $pdo->query(
    "SELECT c.id, c.created_at, i.id AS item_id, i.title AS item_title, i.type AS item_type,
            u.nama AS claimer_name
     FROM claims c
     JOIN items i ON i.id = c.item_id
     JOIN users u ON u.id = c.user_id
     WHERE c.status = 'pending'
     ORDER BY c.created_at DESC
     LIMIT 5"
)->fetchAll();

// 6 laporan barang terbaru
$recentItems = $pdo->query(
    "SELECT i.id, i.title, i.type, i.status, i.created_at,
            c.name AS category_name, u.nama AS reporter_name
     FROM items i
     JOIN categories c ON c.id = i.category_id
     JOIN users u ON u.id = i.user_id
     ORDER BY i.created_at DESC
     LIMIT 6"
)->fetchAll();

$statusMap = [
    'open'          => ['Tersedia', 'success'],
    'claim_pending' => ['Menunggu Verifikasi', 'warning'],
    'returned'      => ['Dikembalikan', 'primary'],
    'closed'        => ['Ditutup', 'secondary'],
];

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="row g-3 g-md-4 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card stat-card-lavender h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-muted fw-semibold mb-1">Klaim Pending</div>
                <div class="fs-2 fw-bold mb-1"><?= $stats['pending_claims'] ?></div>
                <a href="<?= e(base_url('admin/verify_claims.php')) ?>" class="small fw-semibold text-decoration-none text-nowrap d-inline-block">
                    Tinjau &rarr;
                </a>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card-sky h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-muted fw-semibold mb-1">Laporan Open</div>
                <div class="fs-2 fw-bold mb-1"><?= $stats['open_items'] ?></div>
                <div class="small text-muted">dari <?= $stats['total_items'] ?> barang</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card-mint h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-muted fw-semibold mb-1">Dikembalikan</div>
                <div class="fs-2 fw-bold mb-1"><?= $stats['returned_items'] ?></div>
                <div class="small text-muted">barang selesai</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card stat-card-grey h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-muted fw-semibold mb-1">Pengguna</div>
                <div class="fs-2 fw-bold mb-1"><?= $stats['total_users'] ?></div>
                <a href="<?= e(base_url('admin/manage_users.php')) ?>" class="small fw-semibold text-decoration-none text-nowrap d-inline-block">
                    Kelola &rarr;
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Antrean Verifikasi Klaim</h2>
                    <a href="<?= e(base_url('admin/verify_claims.php')) ?>" class="btn btn-sm btn-mist-soft">Semua</a>
                </div>

                <?php if (empty($pendingClaims)): ?>
                    <div class="soft-panel p-4 text-center text-muted small">
                        Tidak ada klaim yang menunggu verifikasi.
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($pendingClaims as $claim): ?>
                            <div class="soft-panel p-3 d-flex justify-content-between align-items-center gap-2 overflow-hidden">
                                <div class="min-w-0 flex-grow-1">
                                    <div class="fw-semibold text-truncate"><?= e($claim['item_title']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        Oleh <?= e($claim['claimer_name']) ?> &middot;
                                        <?= e(date('d/m H:i', strtotime($claim['created_at']))) ?>
                                    </div>
                                </div>
                                <a href="<?= e(base_url('admin/verify_claims.php#claim-' . (int) $claim['id'])) ?>"
                                   class="btn btn-sm btn-primary flex-shrink-0">
                                    Periksa
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Laporan Barang Terbaru</h2>
                    <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-sm btn-mist-soft">Lihat Semua</a>
                </div>

                <?php if (empty($recentItems)): ?>
                    <div class="soft-panel p-4 text-center text-muted small">
                        Belum ada laporan barang yang masuk.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Barang</th>
                                    <th>Tipe</th>
                                    <th>Status</th>
                                    <th>Pelapor</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentItems as $item): ?>
                                    <?php [$label, $color] = $statusMap[$item['status']] ?? [$item['status'], 'secondary']; ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($item['title']) ?></div>
                                            <div class="small text-muted"><?= e($item['category_name']) ?></div>
                                        </td>
                                        <td>
                                            <span class="badge <?= $item['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                                <?= $item['type'] === 'lost' ? 'Hilang' : 'Temuan' ?>
                                            </span>
                                        </td>
                                        <td><span class="badge bg-<?= e($color) ?>"><?= e($label) ?></span></td>
                                        <td class="small text-muted"><?= e($item['reporter_name']) ?></td>
                                        <td class="text-end">
                                            <a href="<?= e(base_url('items/detail.php?id=' . (int) $item['id'])) ?>"
                                               class="btn btn-sm btn-mist-soft">Detail</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
