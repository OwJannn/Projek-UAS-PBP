<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/gemini_service.php';
wajibLogin();

$pageTitle = 'Pencocokan Barang AI';
$userId    = (int) $_SESSION['user_id'];

// Ambil daftar barang yang pernah dilaporkan oleh user yang sedang login
$stmt = $pdo->prepare(
    "SELECT i.id, i.user_id, i.category_id, i.location_id, i.type, i.title, i.description,
            i.photo, i.status, i.created_at,
            c.name AS category_name, l.name AS location_name
     FROM items i
     JOIN categories c ON c.id = i.category_id
     JOIN locations l ON l.id = i.location_id
     WHERE i.user_id = ?
     ORDER BY (i.type = 'lost') DESC, i.created_at DESC"
);
$stmt->execute([$userId]);
$myItems = $stmt->fetchAll();

// Index barang milik user berdasarkan ID untuk validasi kepemilikan
$myItemsById = [];
foreach ($myItems as $row) {
    $myItemsById[(int) $row['id']] = $row;
}

$requestedId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT)
    : filter_input(INPUT_GET, 'item_id', FILTER_VALIDATE_INT);

$selectedItem = null;
if ($requestedId && isset($myItemsById[$requestedId])) {
    $selectedItem = $myItemsById[$requestedId];
} elseif (!empty($myItems)) {
    $selectedItem = $myItems[0];
}

$hasSubmitted   = false;
$matches        = [];
$candidateCount = 0;
$errorMessage   = '';
$geminiReady    = isGeminiConfigured();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $hasSubmitted = true;

    if (!$selectedItem) {
        $errorMessage = 'Barang yang dipilih tidak ditemukan atau bukan milik Anda.';
    } else {
        $oppositeType = ($selectedItem['type'] === 'lost') ? 'found' : 'lost';

        // Ambil kandidat bertipe berlawanan yang masih open (tanpa secret_detail)
        $candStmt = $pdo->prepare(
            "SELECT i.id, i.user_id, i.category_id, i.location_id, i.type, i.title, i.description,
                    i.photo, i.status, i.created_at,
                    c.name AS category_name, l.name AS location_name, u.nama AS reporter_name
             FROM items i
             JOIN categories c ON c.id = i.category_id
             JOIN locations l ON l.id = i.location_id
             JOIN users u ON u.id = i.user_id
             WHERE i.type = ?
               AND i.status = 'open'
               AND i.user_id != ?
             ORDER BY (i.category_id = ?) DESC, (i.location_id = ?) DESC, i.created_at DESC
             LIMIT 20"
        );
        $candStmt->execute([
            $oppositeType,
            $userId,
            (int) $selectedItem['category_id'],
            (int) $selectedItem['location_id'],
        ]);
        $candidates     = $candStmt->fetchAll();
        $candidateCount = count($candidates);

        if ($candidateCount > 0) {
            $aiResult = findBestMatchesWithGemini($selectedItem, $candidates);
            if ($aiResult['ok']) {
                $matches = $aiResult['matches'] ?? [];
            } else {
                $errorMessage = $aiResult['error'] ?? 'Terjadi kesalahan saat mencocokkan barang.';
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Pencocokan Barang AI</h1>
    <p class="text-muted mb-0">
        Cocokkan laporan barang Anda dengan laporan lain menggunakan Google Gemini AI untuk melihat persentase kemiripan dan kandidat terbaik.
    </p>
</div>

<?php if (!$geminiReady): ?>
    <div class="alert alert-warning border-0 shadow-sm mb-4" role="alert">
        <div class="fw-semibold mb-1">API Key Google Gemini belum diisi</div>
        <div class="small">
            Untuk mengaktifkan fitur pencocokan AI:
            <ol class="mb-0 mt-1 ps-3">
                <li>Buat API key gratis di <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio</a>.</li>
                <li>Buka file <code>config/config.php</code> dan ganti nilai <code>GEMINI_API_KEY</code> dengan API key Anda.</li>
            </ol>
        </div>
    </div>
<?php endif; ?>

<?php if (empty($myItems)): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <p class="text-muted mb-3">Anda belum memiliki laporan barang hilang atau ditemukan untuk dicocokkan.</p>
            <a href="<?= e(base_url('items/create.php')) ?>" class="btn btn-primary">Lapor Barang Sekarang</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">Pilih Laporan Anda</h2>
                    <form method="post" action="<?= e(base_url('claims/matching.php')) ?>" id="matchingForm">
                        <?= csrfInput() ?>
                        <div class="mb-3">
                            <label for="item_id" class="form-label">Barang yang ingin dicocokkan</label>
                            <select name="item_id" id="item_id" class="form-select" required>
                                <?php foreach ($myItems as $myItem): ?>
                                    <?php
                                    $typeLabel = $myItem['type'] === 'lost' ? 'Hilang' : 'Ditemukan';
                                    $isSelected = $selectedItem && (int) $selectedItem['id'] === (int) $myItem['id'];
                                    ?>
                                    <option value="<?= (int) $myItem['id'] ?>" <?= $isSelected ? 'selected' : '' ?>>
                                        [<?= e($typeLabel) ?>] <?= e($myItem['title']) ?> (<?= e($myItem['category_name']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                Laporan <strong>Hilang</strong> akan dicocokkan dengan barang <strong>Ditemukan</strong> yang masih tersedia, dan sebaliknya.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100" id="matchSubmitBtn" <?= !$geminiReady ? 'disabled' : '' ?>>
                            Cari Kandidat Cocok dengan AI
                        </button>
                    </form>

                    <?php if ($selectedItem): ?>
                        <hr class="my-4">
                        <div class="small text-muted mb-2">Ringkasan barang terpilih:</div>
                        <div class="p-3 rounded bg-light">
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                <span class="badge <?= $selectedItem['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                    <?= $selectedItem['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                                </span>
                                <span class="badge bg-secondary"><?= e($selectedItem['category_name']) ?></span>
                                <span class="badge bg-light text-dark border"><?= e($selectedItem['location_name']) ?></span>
                            </div>
                            <div class="fw-semibold mb-1"><?= e($selectedItem['title']) ?></div>
                            <p class="small text-muted mb-0">
                                <?= e(mb_strimwidth($selectedItem['description'], 0, 160, '...')) ?>
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <?php if (!$hasSubmitted): ?>
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex flex-column justify-content-center text-center p-4 py-5">
                        <h2 class="h5 fw-bold mb-2">Siap Mencocokkan Barang</h2>
                        <p class="text-muted mb-0">
                            Pilih salah satu laporan Anda di sebelah kiri lalu klik <strong>Cari Kandidat Cocok dengan AI</strong> untuk melihat rekomendasi kandidat terbaik beserta persentase kecocokannya.
                        </p>
                    </div>
                </div>
            <?php elseif ($errorMessage !== ''): ?>
                <div class="alert alert-danger border-0 shadow-sm" role="alert">
                    <?= e($errorMessage) ?>
                </div>
            <?php elseif ($candidateCount === 0): ?>
                <div class="alert alert-info border-0 shadow-sm" role="alert">
                    Belum ada laporan barang bertipe berlawanan yang berstatus tersedia (<code>open</code>) untuk dicocokkan saat ini.
                </div>
            <?php elseif (empty($matches)): ?>
                <div class="alert alert-secondary border-0 shadow-sm" role="alert">
                    AI sudah memeriksa <?= (int) $candidateCount ?> kandidat tersedia, tetapi belum menemukan barang yang cukup cocok dengan laporan Anda.
                </div>
            <?php else: ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Kandidat Paling Cocok</h2>
                    <span class="small text-muted">Menampilkan <?= count($matches) ?> dari <?= (int) $candidateCount ?> kandidat terbuka</span>
                </div>

                <div class="d-flex flex-column gap-3">
                    <?php foreach ($matches as $index => $match): ?>
                        <?php
                        $cand       = $match['item'];
                        $pct        = (int) $match['match_percentage'];
                        $badgeColor = $pct >= 75 ? 'success' : ($pct >= 45 ? 'warning' : 'secondary');
                        $textClass  = $badgeColor === 'warning' ? 'text-dark' : '';
                        ?>
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-3 p-md-4">
                                <div class="d-flex flex-column flex-sm-row gap-3">
                                    <?php if (!empty($cand['photo'])): ?>
                                        <div class="flex-shrink-0">
                                            <img src="<?= e(base_url('uploads/' . $cand['photo'])) ?>"
                                                 alt="<?= e($cand['title']) ?>"
                                                 class="rounded img-fluid"
                                                 style="width: 110px; height: 110px; object-fit: cover;">
                                        </div>
                                    <?php endif; ?>

                                    <div class="flex-grow-1 min-w-0">
                                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <span class="small text-muted fw-semibold">#<?= $index + 1 ?></span>
                                                <h3 class="h6 fw-bold mb-1 d-inline ms-1"><?= e($cand['title']) ?></h3>
                                            </div>
                                            <span class="badge bg-<?= e($badgeColor) ?> <?= e($textClass) ?> fs-6">
                                                <?= $pct ?>% Cocok
                                            </span>
                                        </div>

                                        <div class="progress mb-2" style="height: 8px;" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
                                            <div class="progress-bar bg-<?= e($badgeColor) ?>" style="width: <?= $pct ?>%"></div>
                                        </div>

                                        <div class="d-flex flex-wrap gap-2 mb-2">
                                            <span class="badge <?= $cand['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                                <?= $cand['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                                            </span>
                                            <span class="badge bg-secondary"><?= e($cand['category_name']) ?></span>
                                            <span class="badge bg-light text-dark border"><?= e($cand['location_name']) ?></span>
                                        </div>

                                        <p class="small text-muted mb-2">
                                            <?= e(mb_strimwidth($cand['description'], 0, 150, '...')) ?>
                                        </p>

                                        <?php if ($match['reason'] !== ''): ?>
                                            <div class="small bg-light rounded p-2 mb-2">
                                                <strong>Analisis AI:</strong> <?= e($match['reason']) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($match['matched_aspects'])): ?>
                                            <div class="d-flex flex-wrap gap-1 mb-3">
                                                <?php foreach ($match['matched_aspects'] as $aspect): ?>
                                                    <span class="badge rounded-pill text-bg-light border small"><?= e($aspect) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                            <span class="small text-muted">
                                                Oleh <?= e($cand['reporter_name']) ?> &middot; <?= e(date('d/m/Y', strtotime($cand['created_at']))) ?>
                                            </span>
                                            <a href="<?= e(base_url('items/detail.php?id=' . (int) $cand['id'])) ?>" class="btn btn-outline-primary btn-sm">
                                                <?= $cand['type'] === 'found' ? 'Lihat &amp; Klaim Barang' : 'Lihat Detail' ?>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script>
    (function () {
        var form = document.getElementById('matchingForm');
        var btn = document.getElementById('matchSubmitBtn');
        if (form && btn) {
            form.addEventListener('submit', function () {
                btn.disabled = true;
                btn.textContent = 'Menganalisis dengan Gemini AI...';
            });
        }
    })();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
