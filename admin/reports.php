<?php
require_once __DIR__ . '/../includes/init.php';
wajibAdmin();

$adminId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $reportId = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
    $action   = $_POST['action'] ?? '';
    $note     = trim((string) ($_POST['admin_note'] ?? ''));
    $note     = function_exists('mb_substr') ? mb_substr($note, 0, 1000) : substr($note, 0, 1000);
    $backStatus = $_POST['back_status'] ?? 'open';
    $backType   = $_POST['back_type'] ?? 'all';

    if (!in_array($backStatus, ['open', 'reviewed', 'resolved', 'dismissed', 'all'], true)) {
        $backStatus = 'open';
    }
    if (!in_array($backType, ['all', 'item', 'user'], true)) {
        $backType = 'all';
    }

    $redirectUrl = base_url('admin/reports.php?status=' . $backStatus . '&type=' . $backType);

    if (!$reportId || !in_array($action, ['reviewed', 'resolved', 'dismissed', 'close_item'], true)) {
        set_flash('danger', 'Aksi penanganan laporan tidak valid.');
        header('Location: ' . $redirectUrl);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT id, target_type, target_id FROM reports WHERE id = ? LIMIT 1");
        $stmt->execute([$reportId]);
        $report = $stmt->fetch();

        if (!$report) {
            set_flash('warning', 'Data laporan tidak ditemukan.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        $pdo->beginTransaction();

        if ($action === 'close_item' && $report['target_type'] === 'item') {
            $closeStmt = $pdo->prepare("UPDATE items SET status = 'closed' WHERE id = ?");
            $closeStmt->execute([(int) $report['target_id']]);

            $finalNote = $note !== '' ? $note : 'Postingan ditutup oleh admin berdasarkan laporan pengguna.';
            $upd = $pdo->prepare(
                "UPDATE reports SET status = 'resolved', admin_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?"
            );
            $upd->execute([$finalNote, $adminId, $reportId]);
            set_flash('success', 'Postingan telah ditutup dan laporan ditandai selesai.');
        } else {
            $newStatus = $action === 'close_item' ? 'resolved' : $action;
            $upd = $pdo->prepare(
                "UPDATE reports SET status = ?, admin_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?"
            );
            $upd->execute([$newStatus, $note !== '' ? $note : null, $adminId, $reportId]);
            set_flash('success', 'Status laporan berhasil diperbarui.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Terjadi kesalahan saat memproses laporan.');
    }

    header('Location: ' . $redirectUrl);
    exit;
}

$statusFilter = $_GET['status'] ?? 'open';
$typeFilter   = $_GET['type'] ?? 'all';
if (!in_array($statusFilter, ['open', 'reviewed', 'resolved', 'dismissed', 'all'], true)) {
    $statusFilter = 'open';
}
if (!in_array($typeFilter, ['all', 'item', 'user'], true)) {
    $typeFilter = 'all';
}

$where  = [];
$params = [];
if ($statusFilter !== 'all') {
    $where[]  = 'r.status = ?';
    $params[] = $statusFilter;
}
if ($typeFilter !== 'all') {
    $where[]  = 'r.target_type = ?';
    $params[] = $typeFilter;
}
$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$reports = [];
$queryError = '';
try {
    $sql = "SELECT r.*,
                   rep.nama AS reporter_name, rep.email AS reporter_email,
                   h.nama AS handler_name,
                   i.title AS item_title, i.status AS item_status, i.type AS item_type,
                   tu.nama AS target_user_name, tu.email AS target_user_email, tu.role AS target_user_role
            FROM reports r
            JOIN users rep ON rep.id = r.reporter_id
            LEFT JOIN users h ON h.id = r.handled_by
            LEFT JOIN items i ON r.target_type = 'item' AND i.id = r.target_id
            LEFT JOIN users tu ON r.target_type = 'user' AND tu.id = r.target_id
            $whereSql
            ORDER BY FIELD(r.status, 'open', 'reviewed', 'resolved', 'dismissed'), r.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reports = $stmt->fetchAll();
} catch (PDOException $e) {
    $queryError = 'Tabel reports belum tersedia. Jalankan migrasi database/005_reports_and_support.sql terlebih dahulu.';
}

$statusBadges = [
    'open'      => ['Baru', 'danger'],
    'reviewed'  => ['Ditinjau', 'warning'],
    'resolved'  => ['Selesai', 'success'],
    'dismissed' => ['Diabaikan', 'secondary'],
];

$pageTitle    = 'Laporan Pelanggaran';
$adminHeading = 'Laporan Postingan & Pengguna';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div class="d-flex flex-wrap gap-2">
        <?php
        $statusTabs = [
            'open'      => 'Baru',
            'reviewed'  => 'Ditinjau',
            'resolved'  => 'Selesai',
            'dismissed' => 'Diabaikan',
            'all'       => 'Semua',
        ];
        foreach ($statusTabs as $k => $lbl):
        ?>
            <a href="<?= e(base_url('admin/reports.php?status=' . $k . '&type=' . $typeFilter)) ?>"
               class="btn btn-sm <?= $statusFilter === $k ? 'btn-primary' : 'btn-mist-glass' ?>">
                <?= e($lbl) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php
        $typeTabs = [
            'all'  => 'Semua Tipe',
            'item' => 'Postingan',
            'user' => 'Pengguna',
        ];
        foreach ($typeTabs as $k => $lbl):
        ?>
            <a href="<?= e(base_url('admin/reports.php?status=' . $statusFilter . '&type=' . $k)) ?>"
               class="btn btn-sm <?= $typeFilter === $k ? 'btn-dark' : 'btn-mist-soft' ?>">
                <?= e($lbl) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($queryError !== ''): ?>
    <div class="alert alert-warning"><?= e($queryError) ?></div>
<?php elseif (empty($reports)): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            Tidak ada laporan pelanggaran pada filter ini.
        </div>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($reports as $rep): ?>
            <?php
            $rid = (int) $rep['id'];
            [$sLabel, $sBadge] = $statusBadges[$rep['status']] ?? [$rep['status'], 'secondary'];
            $isItemReport = ($rep['target_type'] === 'item');
            ?>
            <div class="card" id="report-<?= $rid ?>">
                <div class="card-body p-4">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3 mb-3">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="badge bg-<?= e($sBadge) ?>"><?= e($sLabel) ?></span>
                                <span class="badge <?= $isItemReport ? 'bg-info text-dark' : 'bg-dark' ?>">
                                    <?= $isItemReport ? 'Laporan Postingan' : 'Laporan Pengguna' ?>
                                </span>
                                <span class="badge bg-light text-dark border"><?= e($rep['reason']) ?></span>
                            </div>

                            <?php if ($isItemReport): ?>
                                <h2 class="h5 fw-bold mb-1">
                                    <?php if (!empty($rep['item_title'])): ?>
                                        <a href="<?= e(base_url('items/detail.php?id=' . (int) $rep['target_id'])) ?>"
                                           class="text-decoration-none" style="color: inherit;">
                                            <?= e($rep['item_title']) ?>
                                        </a>
                                        <span class="small fw-normal text-muted">(status: <?= e($rep['item_status']) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">Postingan #<?= (int) $rep['target_id'] ?> (sudah dihapus)</span>
                                    <?php endif; ?>
                                </h2>
                            <?php else: ?>
                                <h2 class="h5 fw-bold mb-1">
                                    <?php if (!empty($rep['target_user_name'])): ?>
                                        <?= e($rep['target_user_name']) ?>
                                        <span class="small fw-normal text-muted">(<?= e($rep['target_user_email']) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">Pengguna #<?= (int) $rep['target_id'] ?> (sudah dihapus)</span>
                                    <?php endif; ?>
                                </h2>
                            <?php endif; ?>

                            <div class="small text-muted">
                                Dilaporkan oleh <strong><?= e($rep['reporter_name']) ?></strong> (<?= e($rep['reporter_email']) ?>)
                                &middot; <?= e(date('d/m/Y H:i', strtotime($rep['created_at']))) ?>
                            </div>
                        </div>
                    </div>

                    <div class="soft-panel p-3 mb-3">
                        <div class="small text-muted fw-semibold mb-1">Keterangan Pelapor:</div>
                        <div class="small"><?= nl2br(e($rep['description'])) ?></div>
                    </div>

                    <?php if (!empty($rep['admin_note']) || !empty($rep['handler_name'])): ?>
                        <div class="alert alert-light border small mb-3">
                            <?php if (!empty($rep['admin_note'])): ?>
                                <div><strong>Catatan Admin:</strong> <?= nl2br(e($rep['admin_note'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($rep['handler_name'])): ?>
                                <div class="text-muted mt-1">
                                    Ditangani oleh <?= e($rep['handler_name']) ?>
                                    <?= !empty($rep['handled_at']) ? ' pada ' . e(date('d/m/Y H:i', strtotime($rep['handled_at']))) : '' ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(base_url('admin/reports.php')) ?>" class="d-flex flex-column gap-2">
                        <?= csrfInput() ?>
                        <input type="hidden" name="report_id" value="<?= $rid ?>">
                        <input type="hidden" name="back_status" value="<?= e($statusFilter) ?>">
                        <input type="hidden" name="back_type" value="<?= e($typeFilter) ?>">

                        <input type="text"
                               name="admin_note"
                               class="form-control form-control-sm"
                               maxlength="500"
                               value="<?= e($rep['admin_note'] ?? '') ?>"
                               placeholder="Catatan penanganan admin (opsional)...">

                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($isItemReport && !empty($rep['item_title']) && ($rep['item_status'] ?? '') !== 'closed'): ?>
                                <button type="submit" name="action" value="close_item" class="btn btn-mist-rose btn-sm"
                                        onclick="return confirm('Tutup postingan barang ini dan tandai laporan selesai?');">
                                    Tutup Postingan &amp; Selesai
                                </button>
                            <?php endif; ?>
                            <button type="submit" name="action" value="reviewed" class="btn btn-mist-soft btn-sm">
                                Tandai Ditinjau
                            </button>
                            <button type="submit" name="action" value="resolved" class="btn btn-mist-mint btn-sm">
                                Tandai Selesai
                            </button>
                            <button type="submit" name="action" value="dismissed" class="btn btn-outline-secondary btn-sm">
                                Abaikan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
