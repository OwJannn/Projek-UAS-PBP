<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../support/helpers.php';
wajibAdmin();

autoCloseIdleSupportTickets($pdo, null, 300);

$filter = $_GET['status'] ?? 'waiting_admin';
$allowed = ['waiting_admin', 'admin_active', 'ai', 'closed', 'all'];
if (!in_array($filter, $allowed, true)) {
    $filter = 'waiting_admin';
}

$whereSql = ($filter === 'all') ? '' : 'WHERE st.status = ?';
$tickets  = [];
$queryError = '';

try {
    $sql = "SELECT st.*,
                   u.nama AS user_name, u.email AS user_email,
                   adm.nama AS admin_name,
                   (SELECT sm.message FROM support_messages sm WHERE sm.ticket_id = st.id ORDER BY sm.id DESC LIMIT 1) AS last_message,
                   (SELECT COUNT(*) FROM support_messages sm WHERE sm.ticket_id = st.id AND sm.sender_type = 'user' AND sm.is_read = 0) AS unread_count
            FROM support_tickets st
            JOIN users u ON u.id = st.user_id
            LEFT JOIN users adm ON adm.id = st.assigned_admin_id
            $whereSql
            ORDER BY FIELD(st.status, 'waiting_admin', 'admin_active', 'ai', 'closed'), st.updated_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($filter === 'all' ? [] : [$filter]);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $queryError = 'Tabel CS belum tersedia. Jalankan migrasi database/005_reports_and_support.sql terlebih dahulu.';
}

$statusBadges = [
    'waiting_admin' => ['Menunggu CS Admin', 'danger'],
    'admin_active'  => ['Sedang Ditangani', 'success'],
    'ai'            => ['Ditangani CS AI', 'info text-dark'],
    'closed'        => ['Ditutup', 'secondary'],
];

$pageTitle    = 'Antrean CS Bantuan';
$adminHeading = 'Customer Service (CS Manusia)';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="d-flex flex-wrap gap-2 mb-4">
    <?php
    $tabs = [
        'waiting_admin' => 'Menunggu Admin',
        'admin_active'  => 'Sedang Ditangani',
        'ai'            => 'Ditangani AI',
        'closed'        => 'Ditutup',
        'all'           => 'Semua',
    ];
    foreach ($tabs as $k => $lbl):
    ?>
        <a href="<?= e(base_url('admin/support.php?status=' . $k)) ?>"
           class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-mist-glass' ?>">
            <?= e($lbl) ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($queryError !== ''): ?>
    <div class="alert alert-warning"><?= e($queryError) ?></div>
<?php elseif (empty($tickets)): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            Tidak ada tiket CS pada filter ini.
        </div>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($tickets as $t): ?>
            <?php
            [$sLabel, $sBadge] = $statusBadges[$t['status']] ?? [$t['status'], 'secondary'];
            $tCode  = '#CS-' . str_pad((string) $t['id'], 4, '0', STR_PAD_LEFT);
            $unread = (int) ($t['unread_count'] ?? 0);
            ?>
            <div class="card">
                <div class="card-body p-3 p-md-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div class="min-w-0">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="badge bg-light text-dark border"><?= e($tCode) ?></span>
                            <span class="badge bg-<?= e($sBadge) ?>"><?= e($sLabel) ?></span>
                            <span class="badge bg-secondary-subtle text-dark"><?= e($t['category']) ?></span>
                            <?php if ($unread > 0): ?>
                                <span class="badge rounded-pill bg-danger"><?= $unread ?> pesan baru</span>
                            <?php endif; ?>
                            <?php if (!empty($t['rating'])): ?>
                                <span class="small text-warning fw-semibold"><?= str_repeat('★', (int) $t['rating']) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2 class="h6 fw-bold mb-1"><?= e($t['subject']) ?></h2>
                        <div class="small text-muted mb-1">
                            Pengguna: <strong><?= e($t['user_name']) ?></strong> (<?= e($t['user_email']) ?>)
                            &middot; Diperbarui <?= e(date('d/m/Y H:i', strtotime($t['updated_at']))) ?>
                        </div>
                        <?php if (!empty($t['last_message'])): ?>
                            <div class="small text-muted text-truncate" style="max-width: 600px;">
                                <?= e(function_exists('mb_strimwidth') ? mb_strimwidth($t['last_message'], 0, 110, '...') : substr($t['last_message'], 0, 110)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="flex-shrink-0">
                        <a href="<?= e(base_url('support/index.php?ticket_id=' . (int) $t['id'])) ?>"
                           class="btn <?= $t['status'] === 'waiting_admin' ? 'btn-primary' : 'btn-mist-soft' ?> btn-sm">
                            <?= $t['status'] === 'closed' ? 'Lihat Riwayat' : 'Buka & Balas Chat' ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
