<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';
wajibAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $claimId = filter_input(INPUT_POST, 'claim_id', FILTER_VALIDATE_INT);
    $action  = $_POST['action'] ?? '';
    $redirectFilter = $_POST['filter'] ?? 'pending';
    $allowedFilters = ['pending', 'approved', 'rejected', 'all'];
    if (!in_array($redirectFilter, $allowedFilters, true)) {
        $redirectFilter = 'pending';
    }

    if (!$claimId || !in_array($action, ['approve', 'reject'], true)) {
        set_flash('danger', 'Permintaan verifikasi tidak valid.');
        header('Location: ' . base_url('admin/verify_claims.php?status=' . $redirectFilter));
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT id, item_id, user_id, status FROM claims WHERE id = ? FOR UPDATE");
        $stmt->execute([$claimId]);
        $claim = $stmt->fetch();

        if (!$claim || $claim['status'] !== 'pending') {
            $pdo->rollBack();
            set_flash('warning', 'Klaim ini sudah pernah diproses sebelumnya.');
            header('Location: ' . base_url('admin/verify_claims.php?status=' . $redirectFilter));
            exit;
        }

        if ($action === 'approve') {
            $stmt = $pdo->prepare(
                "UPDATE claims SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?"
            );
            $stmt->execute([$_SESSION['user_id'], $claimId]);

            // Tolak klaim pending lain pada barang yang sama jika ada
            $stmt = $pdo->prepare(
                "UPDATE claims SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW()
                 WHERE item_id = ? AND id != ? AND status = 'pending'"
            );
            $stmt->execute([$_SESSION['user_id'], $claim['item_id'], $claimId]);

            $stmt = $pdo->prepare("UPDATE items SET status = 'returned' WHERE id = ?");
            $stmt->execute([$claim['item_id']]);

            catatLogKlaim($pdo, (int) $claim['user_id'], (int) $claim['item_id'], 'berhasil');

            set_flash('success', 'Klaim disetujui. Status barang sekarang menjadi Dikembalikan.');
        } else {
            $stmt = $pdo->prepare(
                "UPDATE claims SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?"
            );
            $stmt->execute([$_SESSION['user_id'], $claimId]);

            $stmt = $pdo->prepare(
                "UPDATE items SET status = 'open' WHERE id = ? AND status = 'claim_pending'"
            );
            $stmt->execute([$claim['item_id']]);

            catatLogKlaim($pdo, (int) $claim['user_id'], (int) $claim['item_id'], 'gagal');

            set_flash('info', 'Klaim ditolak. Barang dibuka kembali untuk klaim lain.');
        }

        $pdo->commit();

        // Kirim notifikasi email otomatis ke pengklaim (dan pelapor jika disetujui)
        try {
            $infoStmt = $pdo->prepare(
                "SELECT i.title AS item_title,
                        claimer.nama AS claimer_name, claimer.email AS claimer_email,
                        reporter.nama AS reporter_name, reporter.email AS reporter_email
                 FROM claims c
                 JOIN items i ON i.id = c.item_id
                 JOIN users claimer ON claimer.id = c.user_id
                 JOIN users reporter ON reporter.id = i.user_id
                 WHERE c.id = ? LIMIT 1"
            );
            $infoStmt->execute([$claimId]);
            $mailInfo = $infoStmt->fetch();
            if ($mailInfo) {
                $safeTitle = htmlspecialchars((string) $mailInfo['item_title'], ENT_QUOTES, 'UTF-8');
                $chatLink  = public_url('claims/pesan.php?claim_id=' . (int) $claimId);

                if ($action === 'approve') {
                    sendNotificationEmail(
                        (string) $mailInfo['claimer_email'],
                        (string) $mailInfo['claimer_name'],
                        'Klaim Disetujui: ' . (string) $mailInfo['item_title'],
                        'Klaim Barangmu Disetujui Admin',
                        '<p style="margin:0 0 10px;">Klaim kamu untuk barang <strong>' . $safeTitle . '</strong> telah <strong>disetujui</strong> oleh admin.</p>'
                        . '<p style="margin:0;">Silakan buka Chat Serah Terima untuk janjian waktu dan lokasi penyerahan barang bersama pelapor.</p>',
                        'Buka Chat Serah Terima',
                        $chatLink
                    );
                    sendNotificationEmail(
                        (string) $mailInfo['reporter_email'],
                        (string) $mailInfo['reporter_name'],
                        'Klaim Disetujui: ' . (string) $mailInfo['item_title'],
                        'Klaim Laporan Barangmu Disetujui',
                        '<p style="margin:0 0 10px;">Klaim dari <strong>' . htmlspecialchars((string) $mailInfo['claimer_name'], ENT_QUOTES, 'UTF-8') . '</strong> untuk barang <strong>' . $safeTitle . '</strong> telah diverifikasi &amp; disetujui admin.</p>'
                        . '<p style="margin:0;">Silakan buka Chat Serah Terima untuk mengatur penyerahan barang.</p>',
                        'Buka Chat Serah Terima',
                        $chatLink
                    );
                } else {
                    sendNotificationEmail(
                        (string) $mailInfo['claimer_email'],
                        (string) $mailInfo['claimer_name'],
                        'Status Klaim: ' . (string) $mailInfo['item_title'],
                        'Klaim Belum Dapat Disetujui',
                        '<p style="margin:0 0 10px;">Mohon maaf, klaim kamu untuk barang <strong>' . $safeTitle . '</strong> belum dapat disetujui karena jawaban verifikasi belum sesuai.</p>'
                        . '<p style="margin:0;">Kamu bisa melihat riwayat klaim atau mencari laporan barang lain yang sesuai.</p>',
                        'Lihat Klaim Saya',
                        public_url('claims/my_claims.php')
                    );
                }
            }
        } catch (Throwable $mailEx) {
            // Abaikan error email
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Terjadi kesalahan saat memproses verifikasi klaim.');
    }

    header('Location: ' . base_url('admin/verify_claims.php?status=' . $redirectFilter));
    exit;
}

$filter = $_GET['status'] ?? 'pending';
$allowedFilters = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'pending';
}

$whereSql = $filter === 'all' ? '' : 'WHERE c.status = ?';
$sql = "SELECT c.id, c.item_id, c.user_id, c.status AS claim_status, c.created_at, c.reviewed_at,
               i.title AS item_title, i.type AS item_type, i.status AS item_status,
               i.secret_detail, i.photo,
               cat.name AS category_name, loc.name AS location_name,
               claimer.nama AS claimer_name, claimer.email AS claimer_email, claimer.nim_nip AS claimer_nim,
               reporter.nama AS reporter_name,
               reviewer.nama AS reviewer_name
        FROM claims c
        JOIN items i ON i.id = c.item_id
        JOIN categories cat ON cat.id = i.category_id
        JOIN locations loc ON loc.id = i.location_id
        JOIN users claimer ON claimer.id = c.user_id
        JOIN users reporter ON reporter.id = i.user_id
        LEFT JOIN users reviewer ON reviewer.id = c.reviewed_by
        $whereSql
        ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected'), c.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($filter === 'all' ? [] : [$filter]);
$claims = $stmt->fetchAll();

// Ambil seluruh jawaban & kunci pertanyaan untuk klaim yang tampil sekaligus
$answersByClaim = [];
if (!empty($claims)) {
    $claimIds = array_map(static fn($c) => (int) $c['id'], $claims);
    $placeholders = implode(',', array_fill(0, count($claimIds), '?'));
    $ansStmt = $pdo->prepare(
        "SELECT ca.claim_id, ca.answer AS user_answer,
                vq.question, vq.answer AS expected_answer
         FROM claim_answers ca
         JOIN verification_questions vq ON vq.id = ca.question_id
         WHERE ca.claim_id IN ($placeholders)
         ORDER BY vq.id ASC"
    );
    $ansStmt->execute($claimIds);
    foreach ($ansStmt->fetchAll() as $row) {
        $answersByClaim[(int) $row['claim_id']][] = $row;
    }
}

$claimBadges = [
    'pending'  => ['Menunggu Verifikasi', 'warning'],
    'approved' => ['Disetujui', 'success'],
    'rejected' => ['Ditolak', 'danger'],
];

$pageTitle = 'Verifikasi Klaim';
$adminHeading = 'Verifikasi Klaim';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="d-flex flex-wrap gap-2 mb-4">
    <?php
    $tabs = [
        'pending'  => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'all'      => 'Semua',
    ];
    foreach ($tabs as $key => $label):
    ?>
        <a href="<?= e(base_url('admin/verify_claims.php?status=' . $key)) ?>"
           class="btn btn-sm <?= $filter === $key ? 'btn-primary' : 'btn-mist-glass' ?>">
            <?= e($label) ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if (empty($claims)): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            Tidak ada data klaim pada filter ini.
        </div>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-4">
        <?php foreach ($claims as $claim): ?>
            <?php
            $cid = (int) $claim['id'];
            [$cLabel, $cBadge] = $claimBadges[$claim['claim_status']] ?? [$claim['claim_status'], 'secondary'];
            $qaList = $answersByClaim[$cid] ?? [];
            ?>
            <div class="card" id="claim-<?= $cid ?>">
                <div class="card-body p-4">
                    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3 mb-3">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <span class="badge bg-<?= e($cBadge) ?>"><?= e($cLabel) ?></span>
                                <span class="badge <?= $claim['item_type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                    <?= $claim['item_type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                                </span>
                                <span class="badge bg-secondary"><?= e($claim['category_name']) ?></span>
                            </div>
                            <h2 class="h5 fw-bold mb-1">
                                <a href="<?= e(base_url('items/detail.php?id=' . (int) $claim['item_id'])) ?>"
                                   class="text-decoration-none" style="color: inherit;">
                                    <?= e($claim['item_title']) ?>
                                </a>
                            </h2>
                            <div class="small text-muted">
                                Lokasi: <?= e($claim['location_name']) ?> &middot;
                                Pelapor: <?= e($claim['reporter_name']) ?>
                            </div>
                        </div>

                        <div class="soft-panel px-3 py-2 small">
                            <div class="fw-semibold">Pengklaim: <?= e($claim['claimer_name']) ?></div>
                            <div class="text-muted">
                                <?= e($claim['claimer_email']) ?>
                                <?php if (!empty($claim['claimer_nim'])): ?>
                                    &middot; <?= e($claim['claimer_nim']) ?>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted">Dikirim <?= e(date('d/m/Y H:i', strtotime($claim['created_at']))) ?></div>
                        </div>
                    </div>

                    <?php if (!empty($claim['secret_detail'])): ?>
                        <div class="alert alert-info py-2 px-3 small mb-3">
                            <strong>Detail Rahasia Pelapor (Khusus Admin):</strong>
                            <?= e($claim['secret_detail']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="row g-3 mb-3">
                        <?php if (empty($qaList)): ?>
                            <div class="col-12">
                                <div class="soft-panel p-3 small text-muted">Tidak ada rincian jawaban pertanyaan.</div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($qaList as $idx => $qa): ?>
                                <div class="col-12 col-md-6">
                                    <div class="soft-panel p-3 h-100">
                                        <div class="small fw-semibold mb-2">
                                            <?= $idx + 1 ?>. <?= e($qa['question']) ?>
                                        </div>
                                        <div class="small mb-1">
                                            <span class="text-muted">Jawaban Pengklaim:</span>
                                            <span class="fw-semibold"><?= e($qa['user_answer']) ?></span>
                                        </div>
                                        <div class="small">
                                            <span class="text-muted">Kunci Pelapor:</span>
                                            <span class="fw-semibold"><?= e($qa['expected_answer']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($claim['claim_status'] === 'pending'): ?>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="<?= e(base_url('admin/verify_claims.php')) ?>">
                                <?= csrfInput() ?>
                                <input type="hidden" name="claim_id" value="<?= $cid ?>">
                                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn btn-mist-mint btn-sm"
                                        onclick="return confirm('Setujui klaim ini? Status barang akan berubah menjadi Dikembalikan.');">
                                    Setujui Klaim
                                </button>
                            </form>
                            <form method="POST" action="<?= e(base_url('admin/verify_claims.php')) ?>">
                                <?= csrfInput() ?>
                                <input type="hidden" name="claim_id" value="<?= $cid ?>">
                                <input type="hidden" name="filter" value="<?= e($filter) ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn btn-mist-rose btn-sm"
                                        onclick="return confirm('Tolak klaim ini? Barang akan dibuka kembali.');">
                                    Tolak Klaim
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="small text-muted">
                                <?php if (!empty($claim['reviewer_name'])): ?>
                                    Diverifikasi oleh <strong><?= e($claim['reviewer_name']) ?></strong>
                                    <?php if (!empty($claim['reviewed_at'])): ?>
                                        pada <?= e(date('d/m/Y H:i', strtotime($claim['reviewed_at']))) ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($claim['claim_status'] === 'approved'): ?>
                                <a href="<?= e(base_url('claims/pesan.php?claim_id=' . $cid)) ?>" class="btn btn-mist-soft btn-sm">
                                    Buka Chat Serah Terima
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
