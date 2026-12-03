<?php
require_once __DIR__ . '/../includes/init.php';

wajibAdmin();

$logs = [];
$queryError = '';
try {
    $sql = "SELECT cl.*, 
                   u.nama AS nama_user, 
                   u.nim_nip, 
                   u.role AS role_user,
                   i.title AS nama_barang
            FROM claim_logs cl
            LEFT JOIN users u ON cl.user_id = u.id
            LEFT JOIN items i ON cl.item_id = i.id
            ORDER BY cl.waktu_percobaan DESC";
    $stmt = $pdo->query($sql);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $queryError = "Gagal memuat log aktivitas: " . $e->getMessage();
}

$pageTitle = 'Log Percobaan Klaim';
$adminHeading = 'Log Percobaan Klaim';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="h4 mb-1">Audit Trail &amp; Log Percobaan Klaim</h2>
            <p class="text-muted small mb-0">Riwayat percobaan pengajuan serta verifikasi klaim barang oleh pengguna.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-secondary">Total: <?= count($logs) ?> log</span>
            <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-mist-soft btn-sm">Kembali ke Panel Admin</a>
        </div>
    </div>

    <?php if ($queryError !== ''): ?>
        <div class="alert alert-danger"><?= e($queryError) ?></div>
    <?php endif; ?>

    <div class="soft-panel p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Waktu Percobaan</th>
                        <th>Pengguna (NIM/NIP)</th>
                        <th>Barang</th>
                        <th class="pe-3">Status Percobaan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">Belum ada riwayat percobaan klaim yang tercatat.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <?php
                            $status = strtolower((string)($log['status_percobaan'] ?? ''));
                            $badgeClass = 'bg-secondary';
                            if (strpos($status, 'berhasil') !== false || strpos($status, 'disetujui') !== false || strpos($status, 'approved') !== false) {
                                $badgeClass = 'bg-success';
                            } elseif (strpos($status, 'gagal') !== false || strpos($status, 'ditolak') !== false || strpos($status, 'rejected') !== false) {
                                $badgeClass = 'bg-danger';
                            } elseif (strpos($status, 'menunggu') !== false || strpos($status, 'pending') !== false) {
                                $badgeClass = 'bg-warning text-dark';
                            }
                            ?>
                            <tr>
                                <td class="ps-3 small text-muted"><?= e($log['waktu_percobaan'] ?? '-') ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($log['nama_user'] ?? 'User #' . ($log['user_id'] ?? '-')) ?></div>
                                    <div class="small text-muted"><?= e($log['nim_nip'] ?? '-') ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($log['nama_barang'])): ?>
                                        <span class="fw-medium"><?= e($log['nama_barang']) ?></span>
                                        <span class="text-muted small">(#<?= e((string)$log['item_id']) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">Item #<?= e((string)($log['item_id'] ?? '-')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3">
                                    <span class="badge <?= $badgeClass ?>"><?= e($log['status_percobaan'] ?? '-') ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>