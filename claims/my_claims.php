<?php
require_once __DIR__ . '/../includes/init.php';
wajibLogin();

$userId    = (int) $_SESSION['user_id'];
$pageTitle = 'Klaim Saya';

// 1. Klaim yang diajukan oleh user ini (sebagai Pengklaim)
$stmt = $pdo->prepare(
    "SELECT c.id, c.status AS claim_status, c.created_at,
            i.id AS item_id, i.title, i.type,
            reporter.nama AS reporter_name,
            (SELECT COUNT(*) FROM claim_messages cm
             WHERE cm.claim_id = c.id AND cm.sender_id != ? AND cm.is_read = 0) AS unread_count
     FROM claims c
     JOIN items i ON i.id = c.item_id
     JOIN users reporter ON reporter.id = i.user_id
     WHERE c.user_id = ?
     ORDER BY c.created_at DESC"
);
$stmt->execute([$userId, $userId]);
$myClaims = $stmt->fetchAll();

// 2. Klaim masuk pada barang yang dilaporkan oleh user ini (sebagai Pelapor)
$stmtIn = $pdo->prepare(
    "SELECT c.id, c.status AS claim_status, c.created_at,
            i.id AS item_id, i.title, i.type,
            claimer.nama AS claimer_name,
            (SELECT COUNT(*) FROM claim_messages cm
             WHERE cm.claim_id = c.id AND cm.sender_id != ? AND cm.is_read = 0) AS unread_count
     FROM claims c
     JOIN items i ON i.id = c.item_id
     JOIN users claimer ON claimer.id = c.user_id
     WHERE i.user_id = ?
     ORDER BY c.created_at DESC"
);
$stmtIn->execute([$userId, $userId]);
$incomingClaims = $stmtIn->fetchAll();

$statusLabels = [
    'pending'  => ['Menunggu verifikasi', 'warning'],
    'approved' => ['Disetujui', 'success'],
    'rejected' => ['Ditolak', 'danger'],
];

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Klaim &amp; Status Serah Terima</h1>
        <p class="text-muted small mb-0">Pantau klaim yang Anda ajukan maupun klaim masuk pada barang laporan Anda.</p>
    </div>
    <a href="<?= e(base_url('claims/pesan.php')) ?>" class="btn btn-primary btn-sm">
        Buka Kotak Masuk Chat
    </a>
</div>

<h2 class="h6 fw-bold mb-3">Klaim yang Saya Ajukan (<?= count($myClaims) ?>)</h2>

<?php if (empty($myClaims)): ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body text-center py-4">
            <p class="text-muted small mb-3">Anda belum pernah mengajukan klaim barang.</p>
            <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-primary btn-sm">Cari Barang</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <?php foreach ($myClaims as $claim): ?>
            <?php [$label, $badge] = $statusLabels[$claim['claim_status']] ?? ['Status tidak diketahui', 'secondary']; ?>
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                <h3 class="h6 fw-bold mb-0"><?= e($claim['title']) ?></h3>
                                <span class="badge <?= $claim['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                    <?= $claim['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                                </span>
                                <span class="badge bg-<?= e($badge) ?>"><?= e($label) ?></span>
                            </div>
                            <div class="small text-muted">
                                Pelapor: <?= e($claim['reporter_name']) ?> &middot;
                                Dikirim <?= e(date('d/m/Y H:i', strtotime($claim['created_at']))) ?>
                            </div>
                            <?php if ($claim['claim_status'] === 'pending'): ?>
                                <div class="small text-muted mt-1">
                                    <em>Chat serah terima akan otomatis terbuka setelah admin menyetujui klaim ini.</em>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($claim['claim_status'] === 'approved'): ?>
                                <a href="<?= e(base_url('claims/pesan.php?claim_id=' . (int) $claim['id'])) ?>" class="btn btn-primary btn-sm">
                                    Chat Serah Terima
                                    <?php if ((int) ($claim['unread_count'] ?? 0) > 0): ?>
                                        <span class="badge bg-danger ms-1"><?= (int) $claim['unread_count'] ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                            <a href="<?= e(base_url('items/detail.php?id=' . (int) $claim['item_id'])) ?>" class="btn btn-outline-primary btn-sm">Lihat Barang</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2 class="h6 fw-bold mb-3">Klaim Masuk pada Barang Saya (<?= count($incomingClaims) ?>)</h2>

<?php if (empty($incomingClaims)): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4 text-muted small">
            Belum ada klaim yang masuk untuk barang yang Anda laporkan.
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($incomingClaims as $claim): ?>
            <?php [$label, $badge] = $statusLabels[$claim['claim_status']] ?? ['Status tidak diketahui', 'secondary']; ?>
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                <h3 class="h6 fw-bold mb-0"><?= e($claim['title']) ?></h3>
                                <span class="badge bg-<?= e($badge) ?>"><?= e($label) ?></span>
                            </div>
                            <div class="small text-muted">
                                Diklaim oleh <strong><?= e($claim['claimer_name']) ?></strong> &middot;
                                <?= e(date('d/m/Y H:i', strtotime($claim['created_at']))) ?>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($claim['claim_status'] === 'approved'): ?>
                                <a href="<?= e(base_url('claims/pesan.php?claim_id=' . (int) $claim['id'])) ?>" class="btn btn-primary btn-sm">
                                    Chat Serah Terima
                                    <?php if ((int) ($claim['unread_count'] ?? 0) > 0): ?>
                                        <span class="badge bg-danger ms-1"><?= (int) $claim['unread_count'] ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endif; ?>
                            <a href="<?= e(base_url('items/detail.php?id=' . (int) $claim['item_id'])) ?>" class="btn btn-outline-primary btn-sm">Lihat Barang</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
