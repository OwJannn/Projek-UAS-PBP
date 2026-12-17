<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/upload_helper.php';
require_once __DIR__ . '/../includes/location_helper.php';
wajibLogin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    die('ID barang tidak valid.');
}

$stmt = $pdo->prepare(
    'SELECT i.*, l.name AS location_name
     FROM items i
     JOIN locations l ON l.id = i.location_id
     WHERE i.id = ?'
);
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) {
    http_response_code(404);
    die('Data barang tidak ditemukan.');
}

// Cek otorisasi: hanya pemilik postingan atau admin yang boleh mengubah
$isOwnerOrAdmin = ((int) $item['user_id'] === (int) $_SESSION['user_id'])
    || (($_SESSION['role'] ?? '') === 'admin');
if (!$isOwnerOrAdmin) {
    http_response_code(403);
    die('Akses ditolak: Anda tidak berhak mengubah postingan ini.');
}

// Ambil master kategori dan 2 pertanyaan verifikasi barang ini
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

$vqStmt = $pdo->prepare(
    'SELECT id, question, answer FROM verification_questions WHERE item_id = ? ORDER BY id ASC'
);
$vqStmt->execute([$id]);
$existingQuestions = $vqStmt->fetchAll();

$pageTitle = 'Edit Barang';
$errors    = [];

// Nilai awal pertanyaan verifikasi untuk tampilan form
$questions = [];
$answers   = [];
for ($i = 0; $i < 2; $i++) {
    $questions[$i] = $existingQuestions[$i]['question'] ?? '';
    $answers[$i]   = $existingQuestions[$i]['answer'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $title        = trim($_POST['title'] ?? '');
    $type         = $_POST['type'] ?? '';
    $status       = $_POST['status'] ?? '';
    $categoryId   = filter_input(INPUT_POST, 'category_id', FILTER_VALIDATE_INT);
    $locationName = normalizeLocationName((string) ($_POST['location_name'] ?? ''));
    $description  = trim($_POST['description'] ?? '');
    $secretDetail = trim($_POST['secret_detail'] ?? '');
    $removePhoto  = !empty($_POST['remove_photo']);
    $questions    = is_array($_POST['questions'] ?? null) ? $_POST['questions'] : [];
    $answers      = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];

    $allowedStatus = ['open', 'claim_pending', 'returned', 'closed'];

    // Validasi sisi server
    if ($title === '' || mb_strlen($title) > 150) {
        $errors[] = 'Judul barang wajib diisi (maksimal 150 karakter).';
    }
    if (!in_array($type, ['lost', 'found'], true)) {
        $errors[] = 'Tipe laporan tidak valid.';
    }
    if (!in_array($status, $allowedStatus, true)) {
        $errors[] = 'Status barang tidak valid.';
    }
    if (!$categoryId) {
        $errors[] = 'Kategori wajib dipilih.';
    }
    if ($locationName === '' || mb_strlen($locationName) > 100) {
        $errors[] = 'Lokasi wajib diisi (maksimal 100 karakter).';
    }
    [$latitude, $longitude] = parseMapCoordinates($_POST['latitude'] ?? '', $_POST['longitude'] ?? '', $errors);
    $incidentDate = parseIncidentDateTime($_POST['incident_date'] ?? '', $errors);
    if ($description === '') {
        $errors[] = 'Deskripsi publik wajib diisi.';
    }

    for ($i = 0; $i < 2; $i++) {
        $qVal = is_string($questions[$i] ?? null) ? trim($questions[$i]) : '';
        $aVal = is_string($answers[$i] ?? null) ? trim($answers[$i]) : '';
        if ($qVal === '' || mb_strlen($qVal) > 255) {
            $errors[] = 'Pertanyaan verifikasi ' . ($i + 1) . ' wajib diisi (maksimal 255 karakter).';
        }
        if ($aVal === '' || mb_strlen($aVal) > 255) {
            $errors[] = 'Jawaban rahasia ' . ($i + 1) . ' wajib diisi (maksimal 255 karakter).';
        }
    }

    // Pastikan kategori benar-benar ada di database
    if (empty($errors)) {
        $cekCat = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $cekCat->execute([$categoryId]);
        if (!$cekCat->fetch()) {
            $errors[] = 'Kategori tidak ditemukan.';
        }
    }

    // Proses ganti foto atau hapus foto lama
    $newPhoto     = $item['photo'];
    $hasNewUpload = isset($_FILES['photo']['error']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE;
    if (empty($errors)) {
        if ($hasNewUpload) {
            $upload = uploadItemPhoto($_FILES['photo'], __DIR__ . '/../uploads');
            if (!$upload['ok']) {
                $errors[] = $upload['error'];
            } else {
                $newPhoto = $upload['filename'];
            }
        } elseif ($removePhoto) {
            $newPhoto = null;
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            $locationId = resolveLocationId($pdo, $locationName);

            $upd = $pdo->prepare(
                'UPDATE items
                 SET category_id = ?, location_id = ?, latitude = ?, longitude = ?, type = ?, title = ?,
                     description = ?, incident_date = ?, secret_detail = ?, photo = ?, status = ?
                 WHERE id = ?'
            );
            $upd->execute([
                $categoryId,
                $locationId,
                $latitude,
                $longitude,
                $type,
                $title,
                $description,
                $incidentDate,
                $secretDetail !== '' ? $secretDetail : null,
                $newPhoto,
                $status,
                $id,
            ]);

            // Update 2 pertanyaan verifikasi (atau INSERT jika barang lama belum punya)
            $updQ = $pdo->prepare(
                'UPDATE verification_questions SET question = ?, answer = ? WHERE id = ? AND item_id = ?'
            );
            $insQ = $pdo->prepare(
                'INSERT INTO verification_questions (item_id, question, answer) VALUES (?, ?, ?)'
            );
            for ($i = 0; $i < 2; $i++) {
                $qText = trim((string) $questions[$i]);
                $aText = trim((string) $answers[$i]);
                if (isset($existingQuestions[$i]['id'])) {
                    $updQ->execute([$qText, $aText, (int) $existingQuestions[$i]['id'], $id]);
                } else {
                    $insQ->execute([$id, $qText, $aText]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($hasNewUpload && $newPhoto !== $item['photo']) {
                deleteItemPhoto($newPhoto, __DIR__ . '/../uploads');
            }
            throw $e;
        }

        // Hapus foto lama setelah database berhasil diperbarui
        if (($hasNewUpload || $removePhoto) && !empty($item['photo']) && $item['photo'] !== $newPhoto) {
            deleteItemPhoto($item['photo'], __DIR__ . '/../uploads');
        }

        set_flash('success', 'Data barang berhasil diperbarui.');
        header('Location: ' . base_url('items/detail.php?id=' . $id));
        exit;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-1">Edit Postingan Barang</h1>
                <p class="text-muted small mb-4">Perbarui detail laporan, status barang, pertanyaan verifikasi, atau foto.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" enctype="multipart/form-data">
                    <?= csrfInput() ?>

                    <div class="mb-3">
                        <label class="form-label">Judul Barang <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" maxlength="150"
                               value="<?= e($_POST['title'] ?? $item['title']) ?>" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Tipe Laporan <span class="text-danger">*</span></label>
                            <?php $curType = $_POST['type'] ?? $item['type']; ?>
                            <select name="type" class="form-select" required>
                                <option value="lost" <?= $curType === 'lost' ? 'selected' : '' ?>>Barang Hilang</option>
                                <option value="found" <?= $curType === 'found' ? 'selected' : '' ?>>Barang Ditemukan</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status Barang <span class="text-danger">*</span></label>
                            <?php $curStatus = $_POST['status'] ?? $item['status']; ?>
                            <select name="status" class="form-select" required>
                                <option value="open" <?= $curStatus === 'open' ? 'selected' : '' ?>>Tersedia (Open)</option>
                                <option value="claim_pending" <?= $curStatus === 'claim_pending' ? 'selected' : '' ?>>Menunggu Verifikasi</option>
                                <option value="returned" <?= $curStatus === 'returned' ? 'selected' : '' ?>>Dikembalikan</option>
                                <option value="closed" <?= $curStatus === 'closed' ? 'selected' : '' ?>>Ditutup</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Kategori <span class="text-danger">*</span></label>
                            <?php $curCat = (string) ($_POST['category_id'] ?? $item['category_id']); ?>
                            <select name="category_id" class="form-select" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>" <?= $curCat === (string) $cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Lokasi Kejadian <span class="text-danger">*</span></label>
                            <input type="text" name="location_name" class="form-control" maxlength="100"
                                   placeholder="Contoh: Perpustakaan Lt. 2 / Parkiran Gedung A"
                                   value="<?= e($_POST['location_name'] ?? $item['location_name']) ?>" required>
                        </div>
                    </div>

                    <?php
                    $mapLat = $_POST['latitude'] ?? $item['latitude'];
                    $mapLng = $_POST['longitude'] ?? $item['longitude'];
                    include __DIR__ . '/../includes/components/location_map_picker.php';
                    ?>

                    <?php
                    $defaultIncidentVal = '';
                    if (isset($_POST['incident_date'])) {
                        $defaultIncidentVal = (string) $_POST['incident_date'];
                    } elseif (!empty($item['incident_date'])) {
                        $tsInc = strtotime((string) $item['incident_date']);
                        if ($tsInc !== false) {
                            $defaultIncidentVal = date('Y-m-d\TH:i', $tsInc);
                        }
                    }
                    ?>
                    <div class="mb-3">
                        <label for="inputIncidentDate" class="form-label">Tanggal &amp; Waktu Kejadian (Opsional)</label>
                        <input type="datetime-local" id="inputIncidentDate" name="incident_date" class="form-control"
                               value="<?= e($defaultIncidentVal) ?>">
                        <div class="form-text">Perkiraan kapan barang hilang atau ditemukan.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Deskripsi Publik <span class="text-danger">*</span></label>
                        <textarea name="description" rows="3" class="form-control" required><?= e($_POST['description'] ?? $item['description']) ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Detail Rahasia (Khusus Verifikasi)</label>
                        <textarea name="secret_detail" rows="2" class="form-control"><?= e($_POST['secret_detail'] ?? ($item['secret_detail'] ?? '')) ?></textarea>
                    </div>

                    <div class="soft-panel p-3 p-md-4 mb-4">
                        <h2 class="h6 fw-bold mb-1">Pertanyaan Verifikasi</h2>
                        <p class="small text-muted mb-3">Pertanyaan tampil di halaman barang, sedangkan jawaban rahasia hanya dilihat admin saat verifikasi.</p>
                        <?php for ($i = 0; $i < 2; $i++): ?>
                            <div class="<?= $i === 0 ? 'mb-3' : '' ?>">
                                <label class="form-label">Pertanyaan <?= $i + 1 ?> <span class="text-danger">*</span></label>
                                <input type="text" name="questions[<?= $i ?>]" class="form-control" maxlength="255"
                                       value="<?= e($questions[$i] ?? '') ?>" required>
                                <label class="form-label mt-2">Jawaban Rahasia <?= $i + 1 ?> <span class="text-danger">*</span></label>
                                <input type="text" name="answers[<?= $i ?>]" class="form-control" maxlength="255"
                                       value="<?= e($answers[$i] ?? '') ?>" required>
                            </div>
                        <?php endfor; ?>
                    </div>

                    <?php
                    $existingPhoto = $item['photo'] ?? null;
                    $photoLabel    = 'Ganti Foto Barang (Opsional, JPG/PNG/WEBP maks 2MB)';
                    include __DIR__ . '/../includes/components/photo_upload_preview.php';
                    ?>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        <a href="<?= e(base_url('items/detail.php?id=' . (int) $item['id'])) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
