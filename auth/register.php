<?php
require_once '../config/db.php';
require_once '../includes/csrf.php';
require_once '../includes/auth_check.php';
require_once '../includes/functions.php';

// Jika sudah login, tidak perlu daftar lagi
if (isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $nim_nip = trim($_POST['nim_nip'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    // Validasi sisi server
    if ($nama === '' || $email === '' || $password === '') {
        $errors[] = "Nama, email, dan password wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    } elseif (strlen($password) < 6) {
        $errors[] = "Password minimal 6 karakter.";
    } elseif ($password !== $konfirmasi) {
        $errors[] = "Konfirmasi password tidak cocok.";
    }

    // Cek apakah email sudah terdaftar (Prepared Statement)
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = "Email sudah terdaftar. Silakan gunakan email lain atau login.";
        }
    }

    // Simpan data user baru ke database
    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $nimValue = ($nim_nip === '') ? null : $nim_nip;

        $stmt = $pdo->prepare("INSERT INTO users (nama, email, nim_nip, password, role) VALUES (?, ?, ?, ?, 'user')");
        $stmt->execute([$nama, $email, $nimValue, $hashedPassword]);

        $success = "Registrasi berhasil! Silakan login menggunakan akun barumu.";
    }
}
$pageTitle = 'Daftar Akun';
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center my-auto w-100 mx-0">
    <div class="col-12 col-sm-10 col-md-8 col-lg-6 col-xl-5 px-0">
        <div class="card">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    <h1 class="h4 fw-bold mb-1">Daftar Akun</h1>
                    <p class="text-muted small mb-0">Lost &amp; Found Kampus</p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 mb-3">
                        <ul class="mb-0 ps-3 small">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success small py-2 mb-3">
                        <?= e($success) ?> <a href="login.php" class="fw-bold text-decoration-none">Login di sini</a>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <div class="row g-3">
                        <div class="col-12 col-sm-7">
                            <label class="form-label small fw-semibold mb-1">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control" placeholder="Nama lengkap" value="<?= e($_POST['nama'] ?? '') ?>" required>
                        </div>
                        <div class="col-12 col-sm-5">
                            <label class="form-label small fw-semibold mb-1">NIM / NIP</label>
                            <input type="text" name="nim_nip" class="form-control" placeholder="Opsional" value="<?= e($_POST['nim_nip'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold mb-1">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" placeholder="nama@kampus.ac.id" value="<?= e($_POST['email'] ?? '') ?>" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label small fw-semibold mb-1">Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="form-control" placeholder="Min. 6 karakter" minlength="6" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label small fw-semibold mb-1">Konfirmasi <span class="text-danger">*</span></label>
                            <input type="password" name="konfirmasi_password" class="form-control" placeholder="Ulangi password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-3">Daftar</button>
                </form>
                <p class="text-center text-muted mt-3 mb-0 small">
                    Sudah punya akun? <a href="login.php" class="fw-semibold text-decoration-none">Login di sini</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>