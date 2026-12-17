<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

verifyCsrfToken();

$googleClientId = authConfigValue('GOOGLE_CLIENT_ID');
if ($googleClientId === '') {
    set_flash('warning', 'Login Google belum dikonfigurasi. Isi GOOGLE_CLIENT_ID di config/config.php terlebih dahulu.');
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

$idToken = trim((string) ($_POST['credential'] ?? ''));
if ($idToken === '') {
    set_flash('danger', 'Token login Google tidak ditemukan. Silakan coba lagi.');
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

if (!function_exists('curl_init')) {
    set_flash('danger', 'Ekstensi cURL PHP tidak aktif di server.');
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

// Verifikasi ID Token ke endpoint resmi Google
$ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
]);
$response = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$tokenInfo = is_string($response) ? json_decode($response, true) : null;
if ($httpCode !== 200 || !is_array($tokenInfo)) {
    set_flash('danger', 'Verifikasi akun Google gagal. Silakan coba lagi.');
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

$aud           = (string) ($tokenInfo['aud'] ?? '');
$email         = strtolower(trim((string) ($tokenInfo['email'] ?? '')));
$emailVerified = ($tokenInfo['email_verified'] ?? '') === 'true' || ($tokenInfo['email_verified'] ?? false) === true;
$namaGoogle    = trim((string) ($tokenInfo['name'] ?? ''));

if ($aud !== $googleClientId || !$emailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('danger', 'Akun Google tidak valid atau email belum terverifikasi.');
    header('Location: ' . base_url('auth/login.php'));
    exit;
}

if ($namaGoogle === '') {
    $namaGoogle = strstr($email, '@', true) ?: 'Pengguna Google';
}
$namaGoogle = mb_substr($namaGoogle, 0, 100);

// Cari akun berdasarkan email; jika belum ada, otomatis daftarkan
$stmt = $pdo->prepare("SELECT id, nama, email, role FROM users WHERE email = ? LIMIT 1");
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $randomPassHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $insert = $pdo->prepare(
        "INSERT INTO users (nama, email, nim_nip, password, role) VALUES (?, ?, NULL, ?, 'user')"
    );
    $insert->execute([$namaGoogle, $email, $randomPassHash]);
    $newUserId = (int) $pdo->lastInsertId();

    $user = [
        'id'    => $newUserId,
        'nama'  => $namaGoogle,
        'email' => $email,
        'role'  => 'user',
    ];
    set_flash('success', 'Akun berhasil dibuat dan masuk dengan Google.');
} else {
    set_flash('success', 'Berhasil masuk dengan Google.');
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['nama']    = (string) $user['nama'];
$_SESSION['email']   = (string) $user['email'];
$_SESSION['role']    = (string) $user['role'];

if ($user['role'] === 'admin') {
    header('Location: ' . base_url('admin/index.php'));
} else {
    header('Location: ' . base_url('index.php'));
}
exit;
