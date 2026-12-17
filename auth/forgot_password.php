<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';

if (isset($_SESSION['user_id'])) {
    header('Location: ' . base_url('index.php'));
    exit;
}

if (isset($_GET['reset'])) {
    unset($_SESSION['pending_reset_email']);
    header('Location: ' . base_url('auth/forgot_password.php'));
    exit;
}

$errors  = [];
$infoMsg = '';
$devOtp  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'send_otp') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Masukkan alamat email yang valid.';
        } else {
            $stmt = $pdo->prepare("SELECT id, nama FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $errors[] = 'Email tidak terdaftar di sistem.';
            } else {
                $sent = createAndSendOtp($pdo, $email, 'reset_password', null, (string) $user['nama']);
                if ($sent['ok']) {
                    $_SESSION['pending_reset_email'] = $email;
                    $infoMsg = "Kode OTP 6 digit telah dikirim ke {$email}.";
                    $devOtp  = $sent['dev_otp'] ?? null;
                } else {
                    $errors[] = $sent['error'] ?? 'Gagal mengirim kode OTP.';
                }
            }
        }
    } elseif ($action === 'resend_otp') {
        $email = (string) ($_SESSION['pending_reset_email'] ?? '');
        if ($email === '') {
            $errors[] = 'Sesi reset password berakhir. Silakan masukkan email kembali.';
        } else {
            $stmt = $pdo->prepare("SELECT nama FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $nama = (string) ($stmt->fetchColumn() ?: '');
            $sent = createAndSendOtp($pdo, $email, 'reset_password', null, $nama);
            if ($sent['ok']) {
                $infoMsg = "Kode OTP baru telah dikirim ke {$email}.";
                $devOtp  = $sent['dev_otp'] ?? null;
            } else {
                $errors[] = $sent['error'] ?? 'Gagal mengirim ulang kode OTP.';
            }
        }
    } elseif ($action === 'verify_reset') {
        $email       = (string) ($_SESSION['pending_reset_email'] ?? '');
        $otpCode     = trim((string) ($_POST['otp_code'] ?? ''));
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if ($email === '') {
            $errors[] = 'Sesi reset password berakhir. Silakan masukkan email kembali.';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'Password baru minimal 6 karakter.';
        } elseif ($newPassword !== $confirmPass) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        } else {
            $check = verifyOtpCode($pdo, $email, 'reset_password', $otpCode);
            if (!$check['ok']) {
                $errors[] = $check['error'] ?? 'Kode OTP tidak valid.';
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd  = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
                $upd->execute([$hash, $email]);

                unset($_SESSION['pending_reset_email']);
                set_flash('success', 'Password berhasil direset. Silakan masuk dengan password baru.');
                header('Location: ' . base_url('auth/login.php'));
                exit;
            }
        }
    }
}

$pendingEmail = (string) ($_SESSION['pending_reset_email'] ?? '');
$isOtpStep    = ($pendingEmail !== '');

$pageTitle = 'Lupa Password';
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center my-auto w-100 mx-0">
    <div class="col-12 col-sm-9 col-md-6 col-lg-5 col-xl-4 px-0">
        <div class="card">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    <h1 class="h4 fw-bold mb-1"><?= $isOtpStep ? 'Reset Password' : 'Lupa Password' ?></h1>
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

                <?php if ($infoMsg !== ''): ?>
                    <div class="alert alert-info small py-2 mb-3"><?= e($infoMsg) ?></div>
                <?php endif; ?>

                <?php if ($devOtp !== null): ?>
                    <div class="alert alert-warning small py-2 mb-3">
                        <strong>Mode Lokal (Brevo belum diisi):</strong> Kode OTP Anda adalah <code><?= e($devOtp) ?></code>
                    </div>
                <?php endif; ?>

                <?php if ($isOtpStep): ?>
                    <p class="small text-muted text-center mb-3">
                        Kode OTP dikirim ke <strong><?= e($pendingEmail) ?></strong>.
                    </p>

                    <form method="POST" action="">
                        <?= csrfInput() ?>
                        <input type="hidden" name="action" value="verify_reset">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Kode OTP (6 digit)</label>
                            <input type="text"
                                   name="otp_code"
                                   class="form-control text-center fw-bold"
                                   style="letter-spacing: 0.35em; font-size: 1.15rem;"
                                   inputmode="numeric"
                                   pattern="[0-9]{6}"
                                   maxlength="6"
                                   placeholder="000000"
                                   autocomplete="one-time-code"
                                   required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Password Baru (Min. 6 karakter)</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Konfirmasi Password Baru</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Simpan Password Baru</button>
                    </form>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <form method="POST" action="" class="m-0">
                            <?= csrfInput() ?>
                            <input type="hidden" name="action" value="resend_otp">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Kirim ulang OTP</button>
                        </form>
                        <a href="forgot_password.php?reset=1" class="small text-muted text-decoration-none">Ganti email</a>
                    </div>
                <?php else: ?>
                    <p class="small text-muted text-center mb-3">
                        Masukkan email akunmu untuk menerima kode OTP reset password.
                    </p>
                    <form method="POST" action="">
                        <?= csrfInput() ?>
                        <input type="hidden" name="action" value="send_otp">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Email Terdaftar</label>
                            <input type="email" name="email" class="form-control" placeholder="nama@kampus.ac.id" value="<?= e($_POST['email'] ?? '') ?>" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Kirim Kode OTP</button>
                    </form>
                <?php endif; ?>

                <p class="text-center text-muted mt-3 mb-0 small">
                    <a href="login.php" class="fw-semibold text-decoration-none">&larr; Kembali ke halaman masuk</a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
