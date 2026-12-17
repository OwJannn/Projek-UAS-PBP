<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';

$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$item = null;

if ($itemId) {
    $stmt = $pdo->prepare(
        "SELECT i.id, i.user_id, i.type, i.title, i.description, i.incident_date, i.photo, i.status, i.created_at,
                i.latitude, i.longitude,
                c.name AS category_name, l.name AS location_name, u.nama AS reporter_name
         FROM items i
         JOIN categories c ON c.id = i.category_id
         JOIN locations l ON l.id = i.location_id
         JOIN users u ON u.id = i.user_id
         WHERE i.id = ?"
    );
    $stmt->execute([$itemId]);
    $item = $stmt->fetch();
}

if (!$item) {
    http_response_code(404);
    $pageTitle = 'Barang tidak ditemukan';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="alert alert-warning">Barang yang dicari tidak ditemukan.</div>
    <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-outline-primary">Kembali ke daftar barang</a>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id, question FROM verification_questions WHERE item_id = ? ORDER BY id"
);
$stmt->execute([$itemId]);
$questions = $stmt->fetchAll();
$errors = [];
$answers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajibLogin();
    verifyCsrfToken();

    if ($item['status'] !== 'open') {
        $errors[] = 'Barang ini tidak lagi tersedia untuk diklaim.';
    } elseif ((int) $item['user_id'] === (int) $_SESSION['user_id']) {
        $errors[] = 'Anda tidak dapat mengklaim barang sendiri.';
    } elseif (empty($questions)) {
        $errors[] = 'Pertanyaan verifikasi untuk barang ini belum tersedia.';
    }

    $claimAnswers = [];
    foreach ($questions as $question) {
        $answer = $answers[$question['id']] ?? '';
        $answer = is_string($answer) ? trim($answer) : '';
        if ($answer === '') {
            $errors[] = 'Semua pertanyaan harus dijawab.';
            break;
        }
        $claimAnswers[(int) $question['id']] = $answer;
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO claims (item_id, user_id, status) VALUES (?, ?, 'pending')"
            );
            $stmt->execute([$itemId, $_SESSION['user_id']]);
            $claimId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO claim_answers (claim_id, question_id, answer) VALUES (?, ?, ?)"
            );
            foreach ($claimAnswers as $questionId => $answer) {
                $stmt->execute([$claimId, $questionId, $answer]);
            }

            $stmt = $pdo->prepare(
                "UPDATE items SET status = 'claim_pending' WHERE id = ? AND status = 'open'"
            );
            $stmt->execute([$itemId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Barang ini tidak lagi tersedia untuk diklaim.');
            }

            $pdo->commit();

            // Kirim notifikasi email otomatis ke pelapor barang
            try {
                $repStmt = $pdo->prepare("SELECT nama, email FROM users WHERE id = ? LIMIT 1");
                $repStmt->execute([(int) $item['user_id']]);
                $reporter = $repStmt->fetch();
                if ($reporter && !empty($reporter['email'])) {
                    $claimerName = $_SESSION['nama'] ?? 'Pengguna';
                    $safeTitle   = htmlspecialchars((string) $item['title'], ENT_QUOTES, 'UTF-8');
                    $safeClaimer = htmlspecialchars((string) $claimerName, ENT_QUOTES, 'UTF-8');
                    sendNotificationEmail(
                        (string) $reporter['email'],
                        (string) $reporter['nama'],
                        'Klaim Baru Masuk: ' . (string) $item['title'],
                        'Ada Klaim Baru untuk Laporan Barangmu',
                        '<p style="margin:0 0 10px;"><strong>' . $safeClaimer . '</strong> baru saja mengajukan klaim untuk barang <strong>' . $safeTitle . '</strong>.</p>'
                        . '<p style="margin:0;">Klaim saat ini sedang menunggu verifikasi dari admin. Kamu akan mendapat notifikasi lagi setelah klaim disetujui.</p>',
                        'Lihat Detail Barang',
                        public_url('items/detail.php?id=' . (int) $itemId)
                    );
                }
            } catch (Throwable $mailEx) {
                // Abaikan error email
            }

            set_flash('success', 'Klaim berhasil dikirim dan menunggu verifikasi.');
            header('Location: ' . base_url('claims/my_claims.php'));
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

$pageTitle = $item['title'];
$statuses = [
    'open' => ['Tersedia', 'success'],
    'claim_pending' => ['Menunggu verifikasi', 'warning'],
    'returned' => ['Dikembalikan', 'primary'],
    'closed' => ['Ditutup', 'secondary'],
];
[$statusLabel, $statusColor] = $statuses[$item['status']] ?? [$item['status'], 'secondary'];
include __DIR__ . '/../includes/header.php';
$isLoggedIn     = !empty($_SESSION['user_id']);
$isOwnerOrAdmin = $isLoggedIn && (
    ((int) $item['user_id'] === (int) $_SESSION['user_id'])
    || (($_SESSION['role'] ?? '') === 'admin')
);

$approvedClaim = null;
$canAccessApprovedChat = false;
if ($isLoggedIn) {
    $acStmt = $pdo->prepare(
        "SELECT id, user_id FROM claims WHERE item_id = ? AND status = 'approved' ORDER BY id DESC LIMIT 1"
    );
    $acStmt->execute([$itemId]);
    $approvedClaim = $acStmt->fetch() ?: null;
    if ($approvedClaim) {
        $canAccessApprovedChat = $isOwnerOrAdmin || ((int) $approvedClaim['user_id'] === (int) $_SESSION['user_id']);
    }
}

?>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm">
            <?php if (!empty($item['photo'])): ?>
                <?php $detailPhotoUrl = base_url('uploads/' . $item['photo']); ?>
                <div class="position-relative">
                    <img src="<?= e($detailPhotoUrl) ?>"
                         class="card-img-top item-card-img"
                         alt="<?= e($item['title']) ?>"
                         style="cursor: zoom-in;"
                         data-photo-preview="<?= e($detailPhotoUrl) ?>"
                         data-photo-title="<?= e($item['title']) ?>"
                         title="Klik untuk lihat foto penuh">
                    <button type="button"
                            class="btn btn-mist-glass btn-sm position-absolute bottom-0 end-0 m-2 shadow-sm"
                            data-photo-preview="<?= e($detailPhotoUrl) ?>"
                            data-photo-title="<?= e($item['title']) ?>">
                        Lihat Foto Penuh
                    </button>
                </div>
            <?php endif; ?>
            <div class="card-body p-4">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge <?= $item['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                        <?= $item['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                    </span>
                    <span class="badge bg-secondary"><?= e($item['category_name']) ?></span>
                    <span class="badge bg-<?= e($statusColor) ?>"><?= e($statusLabel) ?></span>
                </div>
                <h1 class="h3 fw-bold"><?= e($item['title']) ?></h1>
                <p class="text-muted small">
                    <?= e($item['location_name']) ?> &middot;
                    Dilaporkan oleh <?= e($item['reporter_name']) ?> pada
                    <?= e(date('d/m/Y', strtotime($item['created_at']))) ?>
                    <?php if (!empty($item['incident_date'])): ?>
                        <br><strong>Waktu Kejadian:</strong> <?= e(format_datetime_id($item['incident_date'])) ?>
                    <?php endif; ?>
                </p>
                <p class="mb-0"><?= nl2br(e($item['description'])) ?></p>
                <?php if ($item['latitude'] !== null && $item['longitude'] !== null): ?>
                    <?php
                    $itemLat = (float) $item['latitude'];
                    $itemLng = (float) $item['longitude'];
                    $gmapsUrl = 'https://www.google.com/maps?q=' . rawurlencode($itemLat . ',' . $itemLng);
                    ?>
                    <div class="soft-panel p-3 mt-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <h2 class="h6 fw-bold mb-0">Titik Lokasi di Peta</h2>
                            <a href="<?= e($gmapsUrl) ?>" target="_blank" rel="noopener noreferrer"
                               class="btn btn-mist-glass btn-sm">
                                Buka di Google Maps
                            </a>
                        </div>
                        <div id="detailLocationMap" style="height: 240px; border-radius: 0.9rem; z-index: 1;"></div>
                        <div class="small text-muted mt-2">
                            Koordinat: <?= e(number_format($itemLat, 6, '.', '')) ?>, <?= e(number_format($itemLng, 6, '.', '')) ?>
                        </div>
                    </div>
                <?php endif; ?>
                <hr class="my-4 opacity-25">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button"
                            class="btn btn-mist-mint btn-sm d-inline-flex align-items-center gap-1"
                            data-bs-toggle="modal"
                            data-bs-target="#autoShareCardModal">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        <span>Bagikan Kartu</span>
                    </button>
                    <?php if ($isLoggedIn && (int) $item['user_id'] !== (int) $_SESSION['user_id']): ?>
                        <button type="button"
                                class="btn btn-mist-rose btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#reportItemModal">
                            Laporkan Postingan
                        </button>
                        <button type="button"
                                class="btn btn-outline-danger btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#reportUserModal">
                            Laporkan Pelapor
                        </button>
                    <?php endif; ?>
                    <?php if ($isOwnerOrAdmin): ?>
                        <a href="<?= e(base_url('items/edit.php?id=' . (int) $item['id'])) ?>"
                        class="btn btn-mist-soft btn-sm">
                            Edit Barang
                        </a>
                        <form method="POST" action="<?= e(base_url('items/delete.php')) ?>"
                            onsubmit="return confirm('Yakin ingin menghapus postingan barang ini?');"
                            class="m-0">
                            <?= csrfInput() ?>
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <button type="submit" class="btn btn-mist-rose btn-sm">Hapus</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-link px-0 mt-2">
            &larr; Kembali ke daftar barang
        </a>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold">Klaim barang ini</h2>
                <p class="small text-muted">Jawab pertanyaan verifikasi. Klaim akan menunggu pemeriksaan.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <?php foreach (array_unique($errors) as $error): ?>
                            <div><?= e($error) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canAccessApprovedChat && $approvedClaim): ?>
                    <div class="alert alert-success mb-0">
                        <div class="fw-semibold mb-1">Klaim telah disetujui</div>
                        <p class="small mb-3">Silakan gunakan ruang chat untuk koordinasi waktu dan lokasi serah terima barang.</p>
                        <a href="<?= e(base_url('claims/pesan.php?claim_id=' . (int) $approvedClaim['id'])) ?>" class="btn btn-primary btn-sm w-100">
                            Buka Chat Serah Terima
                        </a>
                    </div>
                <?php elseif ($item['status'] === 'claim_pending'): ?>
                    <div class="alert alert-warning mb-0">
                        <div class="fw-semibold mb-1">Menunggu Verifikasi Admin</div>
                        <div class="small">Klaim untuk barang ini sedang diperiksa admin. Setelah disetujui, ruang <strong>Chat Serah Terima</strong> akan otomatis terbuka untuk pelapor dan pengklaim.</div>
                    </div>
                <?php elseif ($item['status'] !== 'open'): ?>
                    <div class="alert alert-secondary mb-0">Barang ini sudah tidak tersedia untuk diklaim.</div>
                <?php elseif (!empty($_SESSION['user_id']) && (int) $item['user_id'] === (int) $_SESSION['user_id']): ?>
                    <div class="alert alert-info mb-0">Ini adalah laporan yang Anda buat.</div>
                <?php elseif (empty($_SESSION['user_id'])): ?>
                    <a href="<?= e(base_url('auth/login.php')) ?>" class="btn btn-primary">Login untuk mengklaim</a>
                <?php elseif (empty($questions)): ?>
                    <div class="alert alert-warning mb-0">Pertanyaan verifikasi belum tersedia.</div>
                <?php else: ?>
                    <form method="post" action="<?= e(base_url('items/detail.php?id=' . (int) $item['id'])) ?>">
                        <?= csrfInput() ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="mb-3">
                                <label for="answer-<?= (int) $question['id'] ?>" class="form-label">
                                    <?= $index + 1 ?>. <?= e($question['question']) ?>
                                </label>
                                <textarea id="answer-<?= (int) $question['id'] ?>"
                                          name="answers[<?= (int) $question['id'] ?>]"
                                          rows="2" maxlength="1000" class="form-control" required><?= e($answers[$question['id']] ?? '') ?></textarea>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-primary w-100">Kirim Klaim</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$shareCardItem      = $item;
$shareModalAutoOpen = !empty($_SESSION['auto_share_item_id'])
    && (int) $_SESSION['auto_share_item_id'] === (int) $item['id'];
if ($shareModalAutoOpen) {
    unset($_SESSION['auto_share_item_id']);
}
include __DIR__ . '/../includes/components/share_card_modal.php';
?>

<?php if ($isLoggedIn && (int) $item['user_id'] !== (int) $_SESSION['user_id']): ?>
<!-- Modal Report Postingan -->
<div class="modal fade" id="reportItemModal" tabindex="-1" aria-labelledby="reportItemModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e(base_url('reports/submit.php')) ?>" class="modal-content">
            <?= csrfInput() ?>
            <input type="hidden" name="target_type" value="item">
            <input type="hidden" name="target_id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="redirect_to" value="<?= e('items/detail.php?id=' . (int) $item['id']) ?>">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="reportItemModalLabel">Laporkan Postingan</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Laporkan jika postingan <strong><?= e($item['title']) ?></strong> mencurigakan atau melanggar aturan kampus.</p>
                <div class="mb-3">
                    <label for="reportItemReason" class="form-label small fw-semibold">Alasan Laporan</label>
                    <select id="reportItemReason" name="reason" class="form-select form-select-sm" required>
                        <option value="">-- Pilih alasan --</option>
                        <option value="Postingan palsu / hoaks">Postingan palsu / hoaks</option>
                        <option value="Spam atau duplikat">Spam atau duplikat</option>
                        <option value="Foto atau konten tidak pantas">Foto atau konten tidak pantas</option>
                        <option value="Indikasi penipuan / minta tebusan">Indikasi penipuan / minta tebusan</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label for="reportItemDesc" class="form-label small fw-semibold">Keterangan Tambahan</label>
                    <textarea id="reportItemDesc" name="description" rows="3" maxlength="1000" class="form-control form-control-sm" placeholder="Jelaskan detail masalah pada postingan ini..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-mist-soft btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm">Kirim Laporan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Report Pelapor -->
<div class="modal fade" id="reportUserModal" tabindex="-1" aria-labelledby="reportUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e(base_url('reports/submit.php')) ?>" class="modal-content">
            <?= csrfInput() ?>
            <input type="hidden" name="target_type" value="user">
            <input type="hidden" name="target_id" value="<?= (int) $item['user_id'] ?>">
            <input type="hidden" name="redirect_to" value="<?= e('items/detail.php?id=' . (int) $item['id']) ?>">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="reportUserModalLabel">Laporkan Pengguna</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Anda akan melaporkan akun <strong><?= e($item['reporter_name']) ?></strong> ke admin.</p>
                <div class="mb-3">
                    <label for="reportUserReason" class="form-label small fw-semibold">Alasan Laporan</label>
                    <select id="reportUserReason" name="reason" class="form-select form-select-sm" required>
                        <option value="">-- Pilih alasan --</option>
                        <option value="Penipuan / meminta uang tebusan">Penipuan / meminta uang tebusan</option>
                        <option value="Akun palsu / penyalahgunaan identitas">Akun palsu / penyalahgunaan identitas</option>
                        <option value="Perilaku tidak pantas / pelecehan">Perilaku tidak pantas / pelecehan</option>
                        <option value="Spam postingan berulang">Spam postingan berulang</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label for="reportUserDesc" class="form-label small fw-semibold">Keterangan Tambahan</label>
                    <textarea id="reportUserDesc" name="description" rows="3" maxlength="1000" class="form-control form-control-sm" placeholder="Jelaskan kronologi atau bukti pelanggaran..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-mist-soft btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm">Kirim Laporan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($item['latitude'] !== null && $item['longitude'] !== null): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    var mapEl = document.getElementById('detailLocationMap');
    if (!mapEl || typeof L === 'undefined') return;
    var lat = <?= json_encode((float) $item['latitude']) ?>;
    var lng = <?= json_encode((float) $item['longitude']) ?>;
    var label = <?= json_encode((string) $item['location_name']) ?>;

    var map = L.map(mapEl).setView([lat, lng], 17);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var popupNode = document.createElement('span');
    popupNode.textContent = label;
    L.marker([lat, lng]).addTo(map).bindPopup(popupNode).openPopup();
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/components/photo_lightbox_modal.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
