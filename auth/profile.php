<?php
require_once __DIR__ . '/../includes/init.php';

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

    // 2. Ganti Password
    if ($formType === 'change_password') {
        $oldPassword     = $_POST['old_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            set_flash('danger', 'Semua kolom password wajib diisi.');
        } elseif (strlen($newPassword) < 6) {
            set_flash('danger', 'Password baru minimal terdiri dari 6 karakter.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('danger', 'Konfirmasi password baru tidak cocok.');
        } else {
            $pwdStmt = $pdo->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
            $pwdStmt->execute([':id' => $userId]);
            $hashLama = $pwdStmt->fetchColumn();

            if (!$hashLama || !password_verify($oldPassword, $hashLama)) {
                set_flash('danger', 'Password lama yang Anda masukkan salah.');
            } else {
                $hashBaru = password_hash($newPassword, PASSWORD_DEFAULT);
                $updPwd = $pdo->prepare("UPDATE users SET password = :password WHERE id = :id");
                $updPwd->execute([':password' => $hashBaru, ':id' => $userId]);
                set_flash('success', 'Password berhasil diubah.');
            }
        }
        header('Location: ' . base_url('auth/profile.php'));
        exit;
    }
}

// Hitung ringkasan aktivitas user dari tabel items & claims
$totalItems  = 0;
$totalClaims = 0;
try {
    $qItems = $pdo->prepare("SELECT COUNT(*) FROM items WHERE user_id = :id");
    $qItems->execute([':id' => $userId]);
    $totalItems = (int) $qItems->fetchColumn();

    $qClaims = $pdo->prepare("SELECT COUNT(*) FROM claims WHERE user_id = :id");
    $qClaims->execute([':id' => $userId]);
    $totalClaims = (int) $qClaims->fetchColumn();
} catch (PDOException $e) {
    // Tetap aman jika kolom relasi berbeda
}

$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($user['nama'], 0, 1))
    : strtoupper(substr($user['nama'], 0, 1));

$pageTitle = 'Profil Saya';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="py-3">
    <div class="mb-4">
        <h2 class="h4 mb-1">Profil Pengguna</h2>
        <p class="text-muted small mb-0">Kelola informasi akun dan keamanan kata sandi Anda.</p>
    </div>

    <div class="row g-4">
        <!-- Kartu Ringkasan Akun -->
        <div class="col-lg-4">
            <div class="soft-panel p-4 text-center h-100">
                <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center mb-3 fw-bold" style="width: 72px; height: 72px; font-size: 28px;">
                    <?= e($initial) ?>
                </div>
                <h5 class="mb-1"><?= e($user['nama']) ?></h5>
                <p class="text-muted small mb-2"><?= e($user['email']) ?></p>
                <span class="badge <?= $user['role'] === 'admin' ? 'bg-warning text-dark' : 'bg-secondary' ?> mb-3">
                    <?= strtoupper(e($user['role'])) ?>
                </span>

                <hr>
                <div class="text-start small d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">NIM / NIP</span>
                        <strong><?= e($user['nim_nip'] ?? '-') ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Laporan Barang</span>
                        <strong><?= $totalItems ?> item</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Pengajuan Klaim</span>
                        <strong><?= $totalClaims ?> klaim</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Bergabung Sejak</span>
                        <strong><?= !empty($user['created_at']) ? date('d M Y', strtotime($user['created_at'])) : '-' ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Edit Profil & Ganti Password -->
        <div class="col-lg-8 d-flex flex-column gap-4">
            <!-- Form 1: Edit Biodata -->
            <div class="soft-panel p-4">
                <h5 class="h6 fw-bold mb-3">Informasi Dasar</h5>
                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <input type="hidden" name="form_type" value="update_profile">

                    <div class="mb-3">
                        <label class="form-label small text-muted">NIM / NIP (Tidak dapat diubah)</label>
                        <input type="text" class="form-control" value="<?= e($user['nim_nip'] ?? '') ?>" disabled>
                    </div>

                    <div class="mb-3">
                        <label for="nama" class="form-label">Nama Lengkap</label>
                        <input type="text" class="form-control" id="nama" name="nama" value="<?= e($user['nama']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Alamat Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e($user['email']) ?>" required>
                    </div>

                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </form>
            </div>

            <!-- Form 2: Ganti Password -->
            <div class="soft-panel p-4">
                <h5 class="h6 fw-bold mb-3">Ubah Kata Sandi</h5>
                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <input type="hidden" name="form_type" value="change_password">

                    <div class="mb-3">
                        <label for="old_password" class="form-label">Password Lama</label>
                        <input type="password" class="form-control" id="old_password" name="old_password" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">Password Baru (Minimal 6 karakter)</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="6" required>
                    </div>

                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required>
                    </div>

                    <button type="submit" class="btn btn-outline-danger">Perbarui Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>