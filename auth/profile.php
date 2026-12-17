<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';

wajibLogin();

$userId = (int) $_SESSION['user_id'];

// Ambil data terbaru user dari database
$stmt = $pdo->prepare("SELECT id, nama, email, nim_nip, role, created_at FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

// Proses Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $formType = $_POST['form_type'] ?? '';

    // 1. Update Biodata (Nama & Email)
    if ($formType === 'update_profile') {
        $nama  = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($nama === '' || $email === '') {
            set_flash('danger', 'Nama dan email wajib diisi.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'Format email tidak valid.');
        } else {
            // Cek apakah email sudah dipakai user lain
            $cek = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
            $cek->execute([':email' => $email, ':id' => $userId]);

            if ($cek->fetch()) {
                set_flash('danger', 'Email tersebut sudah digunakan oleh pengguna lain.');
            } else {
                $upd = $pdo->prepare("UPDATE users SET nama = :nama, email = :email WHERE id = :id");
                $upd->execute([
                    ':nama'  => $nama,
                    ':email' => $email,
                    ':id'    => $userId
                ]);

                $_SESSION['nama']  = $nama;
                $_SESSION['email'] = $email;
                set_flash('success', 'Informasi profil berhasil diperbarui.');
            }
        }
        header('Location: ' . base_url('auth/profile.php'));
        exit;
    }

    // 2a. Kirim OTP Ganti Password ke Email Akun
    if ($formType === 'send_change_password_otp') {
        $sent = createAndSendOtp($pdo, (string) $user['email'], 'change_password', null, (string) $user['nama']);
        if ($sent['ok']) {
            $_SESSION['change_password_otp_sent'] = true;
            if (!empty($sent['dev_otp'])) {
                $_SESSION['change_password_dev_otp'] = $sent['dev_otp'];
                set_flash('warning', 'Mode Lokal (Brevo belum diisi): Kode OTP ganti password Anda adalah ' . $sent['dev_otp']);
            } else {
                set_flash('info', 'Kode OTP 6 digit telah dikirim ke ' . $user['email'] . '.');
            }
        } else {
            set_flash('danger', $sent['error'] ?? 'Gagal mengirim kode OTP.');
        }
        header('Location: ' . base_url('auth/profile.php'));
        exit;
    }

    // 2b. Ganti Password dengan Verifikasi OTP Email
    if ($formType === 'change_password') {
        $otpCode         = trim((string) ($_POST['otp_code'] ?? ''));
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($otpCode === '' || $newPassword === '' || $confirmPassword === '') {
            set_flash('danger', 'Kode OTP dan semua kolom password baru wajib diisi.');
        } elseif (strlen($newPassword) < 6) {
            set_flash('danger', 'Password baru minimal terdiri dari 6 karakter.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('danger', 'Konfirmasi password baru tidak cocok.');
        } else {
            $check = verifyOtpCode($pdo, (string) $user['email'], 'change_password', $otpCode);
            if (!$check['ok']) {
                set_flash('danger', $check['error'] ?? 'Kode OTP tidak valid.');
            } else {
                $hashBaru = password_hash($newPassword, PASSWORD_DEFAULT);
                $updPwd = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
                $updPwd->execute([':password' => $hashBaru, ':id' => $userId]);
                unset($_SESSION['change_password_otp_sent'], $_SESSION['change_password_dev_otp']);
                set_flash('success', 'Password berhasil diubah.');
            }
        }
        header('Location: ' . base_url('auth/profile.php'));
        exit;
    }
}

// Hitung ringkasan aktivitas user & ambil daftar laporan milik user
$totalItems      = 0;
$totalClaims     = 0;
$myItems         = [];
$profileUnread   = 0;
try {
    $qItems = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id = :id");
    $qItems->execute([':id' => $userId]);
    $totalItems = (int) $qItems->fetchColumn();

    $qClaims = $pdo->prepare("SELECT COUNT(*) FROM claims WHERE user_id = :id");
    $qClaims->execute([':id' => $userId]);
    $totalClaims = (int) $qClaims->fetchColumn();

    $qMyItems = $pdo->prepare(
        "SELECT i.id, i.type, i.title, i.status, i.photo, i.created_at,
                l.name AS location_name
         FROM items i
         LEFT JOIN locations l ON l.id = i.location_id
         WHERE i.user_id = :id
         ORDER BY i.created_at DESC
         LIMIT 20"
    );
    $qMyItems->execute([':id' => $userId]);
    $myItems = $qMyItems->fetchAll(PDO::FETCH_ASSOC);

    $qUnread = $pdo->prepare(
        "SELECT COUNT(*)
         FROM claim_messages cm
         JOIN claims c ON c.id = cm.claim_id
         JOIN items i ON i.id = c.item_id
         WHERE c.status = 'approved'
           AND cm.is_read = 0
           AND cm.sender_id != :uid1
           AND (c.user_id = :uid2 OR i.user_id = :uid3)"
    );
    $qUnread->execute([':uid1' => $userId, ':uid2' => $userId, ':uid3' => $userId]);
    $profileUnread = (int) $qUnread->fetchColumn();
} catch (PDOException $e) {
    // Tetap aman jika tabel belum lengkap
}

$myItemStatuses = [
    'open'          => ['Tersedia', 'success'],
    'claim_pending' => ['Menunggu Verifikasi', 'warning'],
    'returned'      => ['Dikembalikan', 'primary'],
    'closed'        => ['Selesai', 'secondary'],
];

$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($user['nama'], 0, 1))
    : strtoupper(substr($user['nama'], 0, 1));

$pageTitle = 'Akun';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Akun</h1>
    <p class="text-muted small mb-0">Kelola profil, pantau klaim barang, dan keamanan kata sandi Anda.</p>
</div>

<div class="row g-4">
    <!-- Kartu Ringkasan Akun + Navigasi Klaim Saya & Logout -->
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-body p-4 d-flex flex-column text-center">
                <div class="mx-auto d-inline-flex align-items-center justify-content-center rounded-circle fw-bold mb-3"
                     style="width: 72px; height: 72px; font-size: 26px; background: linear-gradient(135deg, var(--mist-sky), var(--mist-lavender)); color: var(--mist-ink);">
                    <?= e($initial) ?>
                </div>
                <h2 class="h5 fw-bold mb-1"><?= e($user['nama']) ?></h2>
                <p class="text-muted small mb-2"><?= e($user['email']) ?></p>
                <div class="mb-4">
                    <span class="badge <?= $user['role'] === 'admin' ? 'bg-warning' : 'bg-secondary' ?>">
                        <?= e(ucfirst($user['role'])) ?>
                    </span>
                </div>

                <div class="soft-panel p-3 text-start small d-flex flex-column gap-2 mb-4">
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-muted">NIM / NIP</span>
                        <strong><?= e($user['nim_nip'] ?? '-') ?></strong>
                    </div>
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-muted">Laporan Barang</span>
                        <strong><?= $totalItems ?> item</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-muted">Pengajuan Klaim</span>
                        <strong><?= $totalClaims ?> klaim</strong>
                    </div>
                    <div class="d-flex justify-content-between gap-2">
                        <span class="text-muted">Bergabung</span>
                        <strong><?= !empty($user['created_at']) ? e(date('d M Y', strtotime($user['created_at']))) : '-' ?></strong>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-auto">
                    <a href="<?= e(base_url('claims/pesan.php')) ?>" class="btn btn-primary d-flex align-items-center justify-content-center gap-2">
                        <span>Chat Serah Terima</span>
                        <?php if ($profileUnread > 0): ?>
                            <span class="badge bg-danger"><?= $profileUnread ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= e(base_url('claims/my_claims.php')) ?>" class="btn btn-mist-soft">
                        Klaim Saya
                        <?php if ($totalClaims > 0): ?>
                            <span class="badge bg-primary ms-1"><?= $totalClaims ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-mist-rose">
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Daftar Laporan Saya, Edit Profil & Ganti Password -->
    <div class="col-12 col-lg-8 d-flex flex-column gap-4">
        <!-- Daftar Laporan Barang Saya -->
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-0">Laporan Saya</h2>
                        <p class="text-muted small mb-0">Daftar barang hilang &amp; temuan yang pernah kamu laporkan.</p>
                    </div>
                    <a href="<?= e(base_url('items/create.php')) ?>" class="btn btn-primary btn-sm">+ Lapor Barang</a>
                </div>

                <?php if (empty($myItems)): ?>
                    <div class="soft-panel p-4 text-center text-muted small">
                        Kamu belum membuat laporan barang.
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($myItems as $mi): ?>
                            <?php [$miStatusLabel, $miStatusColor] = $myItemStatuses[$mi['status']] ?? [$mi['status'], 'secondary']; ?>
                            <div class="soft-panel p-3 d-flex flex-wrap align-items-center gap-3">
                                <?php if (!empty($mi['photo'])): ?>
                                    <img src="<?= e(base_url('uploads/' . $mi['photo'])) ?>"
                                         alt="<?= e($mi['title']) ?>"
                                         style="width: 52px; height: 52px; object-fit: cover; border-radius: 0.75rem; flex-shrink: 0;">
                                <?php else: ?>
                                    <div class="d-flex align-items-center justify-content-center text-muted small fw-semibold"
                                         style="width: 52px; height: 52px; border-radius: 0.75rem; background: var(--mist-grey); flex-shrink: 0; font-size: 0.7rem;">
                                        Foto
                                    </div>
                                <?php endif; ?>

                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                        <span class="badge <?= $mi['type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                                            <?= $mi['type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                                        </span>
                                        <span class="badge bg-<?= e($miStatusColor) ?>"><?= e($miStatusLabel) ?></span>
                                    </div>
                                    <div class="fw-semibold text-truncate"><?= e($mi['title']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        <?= e($mi['location_name'] ?? '-') ?> &middot; <?= e(date('d/m/Y', strtotime($mi['created_at']))) ?>
                                    </div>
                                </div>

                                <div class="d-flex gap-2 ms-auto">
                                    <a href="<?= e(base_url('items/detail.php?id=' . (int) $mi['id'])) ?>" class="btn btn-mist-soft btn-sm">Detail</a>
                                    <a href="<?= e(base_url('items/edit.php?id=' . (int) $mi['id'])) ?>" class="btn btn-outline-secondary btn-sm">Edit</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Form 1: Edit Biodata -->
        <div class="card">
            <div class="card-body p-4">
                <h2 class="h6 fw-bold mb-3">Informasi Dasar</h2>
                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <input type="hidden" name="form_type" value="update_profile">

                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label small fw-semibold mb-1">NIM / NIP</label>
                            <input type="text" class="form-control" value="<?= e($user['nim_nip'] ?? '-') ?>" disabled>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="nama" class="form-label small fw-semibold mb-1">Nama Lengkap</label>
                            <input type="text" class="form-control" id="nama" name="nama" value="<?= e($user['nama']) ?>" required>
                        </div>
                        <div class="col-12">
                            <label for="email" class="form-label small fw-semibold mb-1">Alamat Email</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($user['email']) ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm mt-3">Simpan Perubahan</button>
                </form>
            </div>
        </div>

        <!-- Form 2: Ganti Password dengan OTP Email -->
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-1">Ubah Kata Sandi</h2>
                        <p class="text-muted small mb-0">Verifikasi kode OTP ke <strong><?= e($user['email']) ?></strong> sebelum mengubah password.</p>
                    </div>
                    <form method="POST" action="" class="m-0">
                        <?= csrfInput() ?>
                        <input type="hidden" name="form_type" value="send_change_password_otp">
                        <button type="submit" class="btn btn-mist-soft btn-sm">
                            <?= !empty($_SESSION['change_password_otp_sent']) ? 'Kirim Ulang OTP' : 'Kirim Kode OTP' ?>
                        </button>
                    </form>
                </div>

                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <input type="hidden" name="form_type" value="change_password">

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="otp_code" class="form-label small fw-semibold mb-1">Kode OTP Email (6 digit)</label>
                            <input type="text"
                                   class="form-control"
                                   id="otp_code"
                                   name="otp_code"
                                   inputmode="numeric"
                                   pattern="[0-9]{6}"
                                   maxlength="6"
                                   placeholder="Klik 'Kirim Kode OTP' terlebih dahulu"
                                   autocomplete="one-time-code"
                                   required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="new_password" class="form-label small fw-semibold mb-1">Password Baru (Min. 6 karakter)</label>
                            <input type="password" class="form-control" id="new_password" name="new_password" minlength="6" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="confirm_password" class="form-label small fw-semibold mb-1">Konfirmasi Password Baru</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm mt-3">Perbarui Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>