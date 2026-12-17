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

$errors  = [];
$infoMsg = '';
$devOtp  = null;

if (isset($_GET['reset'])) {
    unset($_SESSION['pending_register']);
    header('Location: ' . base_url('auth/register.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'send_otp') {
        $nama       = trim($_POST['nama'] ?? '');
        $email      = strtolower(trim($_POST['email'] ?? ''));
        $nim_nip    = trim($_POST['nim_nip'] ?? '');
        $password   = $_POST['password'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        if ($nama === '' || $email === '' || $password === '') {
            $errors[] = "Nama, email, dan password wajib diisi.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Format email tidak valid.";
        } elseif (strlen($password) < 6) {
            $errors[] = "Password minimal 6 karakter.";
        } elseif ($password !== $konfirmasi) {
            $errors[] = "Konfirmasi password tidak cocok.";
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = "Email sudah terdaftar. Silakan gunakan email lain atau login.";
            }
        }

        if (empty($errors)) {
            $payload = [
                'nama'          => $nama,
                'nim_nip'       => $nim_nip === '' ? null : $nim_nip,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ];
            $sent = createAndSendOtp($pdo, $email, 'register', $payload, $nama);
            if ($sent['ok']) {
                $_SESSION['pending_register'] = [
                    'email'   => $email,
                    'nama'    => $nama,
                    'payload' => $payload,
                ];
                $infoMsg = "Kode OTP 6 digit telah dikirim ke {$email}.";
                $devOtp  = $sent['dev_otp'] ?? null;
            } else {
                $errors[] = $sent['error'] ?? 'Gagal mengirim kode OTP.';
            }
        }
    } elseif ($action === 'resend_otp') {
        $pending = $_SESSION['pending_register'] ?? null;
        if (!is_array($pending) || empty($pending['email']) || empty($pending['payload'])) {
            $errors[] = "Sesi pendaftaran tidak ditemukan. Silakan isi form kembali.";
        } else {
            $sent = createAndSendOtp(
                $pdo,
                (string) $pending['email'],
                'register',
                $pending['payload'],
                (string) ($pending['nama'] ?? '')
            );
            if ($sent['ok']) {
                $infoMsg = "Kode OTP baru telah dikirim ke {$pending['email']}.";
                $devOtp  = $sent['dev_otp'] ?? null;
            } else {
                $errors[] = $sent['error'] ?? 'Gagal mengirim ulang kode OTP.';
            }
        }
    } elseif ($action === 'verify_otp') {
        $pending = $_SESSION['pending_register'] ?? null;
        $otpCode = trim((string) ($_POST['otp_code'] ?? ''));

        if (!is_array($pending) || empty($pending['email'])) {
            $errors[] = "Sesi pendaftaran sudah berakhir. Silakan daftar ulang.";
        } else {
            $email = (string) $pending['email'];
            $check = verifyOtpCode($pdo, $email, 'register', $otpCode);
            if (!$check['ok']) {
                $errors[] = $check['error'] ?? 'Verifikasi OTP gagal.';
            } else {
                $data = is_array($check['payload']) ? $check['payload'] : ($pending['payload'] ?? []);
                $cek  = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $cek->execute([$email]);
                if ($cek->fetch()) {
                    unset($_SESSION['pending_register']);
                    set_flash('info', 'Email sudah terdaftar. Silakan langsung login.');
                    header('Location: ' . base_url('auth/login.php'));
                    exit;
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO users (nama, email, nim_nip, password, role) VALUES (?, ?, ?, ?, 'user')"
                );
                $stmt->execute([
                    (string) ($data['nama'] ?? 'Pengguna'),
                    $email,
                    $data['nim_nip'] ?? null,
                    (string) ($data['password_hash'] ?? ''),
                ]);

                unset($_SESSION['pending_register']);
                set_flash('success', 'Email terverifikasi! Akun berhasil dibuat, silakan login.');
                header('Location: ' . base_url('auth/login.php'));
                exit;
            }
        }
    }
}

$pendingReg = $_SESSION['pending_register'] ?? null;
$isOtpStep  = is_array($pendingReg) && !empty($pendingReg['email']);

$pageTitle = 'Daftar Akun';
include __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center my-auto w-100 mx-0">
    <div class="col-12 px-0" style="max-width: 448px;">
        <div class="card">
            <div class="card-body p-4">
                <div class="text-center mb-3">
                    <h1 class="h4 fw-bold mb-1"><?= $isOtpStep ? 'Verifikasi Email' : 'Daftar Akun' ?></h1>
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
                        Masukkan 6 digit kode OTP yang dikirim ke <strong><?= e($pendingReg['email']) ?></strong>.
                    </p>

                    <form method="POST" action="">
                        <?= csrfInput() ?>
                        <input type="hidden" name="action" value="verify_otp">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Kode OTP (6 digit)</label>
                            <input type="text"
                                   name="otp_code"
                                   class="form-control text-center fw-bold"
                                   style="letter-spacing: 0.35em; font-size: 1.2rem;"
                                   inputmode="numeric"
                                   pattern="[0-9]{6}"
                                   maxlength="6"
                                   placeholder="000000"
                                   autocomplete="one-time-code"
                                   required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Verifikasi &amp; Buat Akun</button>
                    </form>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <form method="POST" action="" class="m-0">
                            <?= csrfInput() ?>
                            <input type="hidden" name="action" value="resend_otp">
                            <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none">Kirim ulang OTP</button>
                        </form>
                        <a href="register.php?reset=1" class="small text-muted text-decoration-none">Ganti email</a>
                    </div>
                <?php else: ?>
                    <form method="POST" action="">
                        <?= csrfInput() ?>
                        <input type="hidden" name="action" value="send_otp">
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
                        <button type="submit" class="btn btn-primary w-100 mt-3">Kirim Kode OTP</button>
                    </form>

                    <?php
                    $googleBtnText = 'signup_with';
                    include __DIR__ . '/../includes/components/google_signin_button.php';
                    ?>

                    <p class="text-center text-muted mt-3 mb-0 small">
                        Sudah punya akun? <a href="login.php" class="fw-semibold text-decoration-none">Login di sini</a>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
