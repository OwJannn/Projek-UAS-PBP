<?php
require_once '../config/db.php';
require_once '../includes/csrf.php';
require_once '../includes/auth_check.php';
require_once '../includes/functions.php';
require_once '../includes/otp_service.php';

if (isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = "Email dan password wajib diisi.";
    } else {
        $stmt = $pdo->prepare("SELECT id, nama, password, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Mencegah serangan session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] === 'admin') {
                header("Location: ../admin/index.php");
            } else {
                header("Location: ../index.php");
            }
            exit;
        } else {
            $error = "Email atau password salah.";
        }
    }
}
$pageTitle = 'Login';
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center my-auto w-100 mx-0">
    <div class="col-12 col-sm-9 col-md-6 col-lg-5 col-xl-4 px-0">
        <div class="card">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    <h1 class="h4 fw-bold mb-1">Masuk</h1>
                    <p class="text-muted small mb-0">Lost &amp; Found Kampus</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger small py-2"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrfInput() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Email</label>
                        <input type="email" name="email" class="form-control" placeholder="nama@kampus.ac.id" value="<?= e($_POST['email'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Password</label>
                            <a href="forgot_password.php" class="small text-decoration-none">Lupa password?</a>
                        </div>
                        <input type="password" name="password" class="form-control" placeholder="Masukkan password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-1">Masuk</button>
                </form>

                <?php
                $googleBtnText = 'signin_with';
                include __DIR__ . '/../includes/components/google_signin_button.php';
                ?>

                <p class="text-center text-muted mt-3 mb-0 small">
                    Belum punya akun? <a href="register.php" class="fw-semibold text-decoration-none">Daftar sekarang</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>