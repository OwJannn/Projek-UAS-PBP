<?php
// Layanan OTP Email (Brevo REST API via cURL HTTPS — kompatibel dengan InfinityFree & localhost)

if (file_exists(__DIR__ . '/../config/config.php')) {
    require_once __DIR__ . '/../config/config.php';
}

function authConfigValue(string $constName, string $default = ''): string
{
    if (defined($constName)) {
        $val = trim((string) constant($constName));
        if ($val !== '' && strpos($val, 'MASUKKAN_') !== 0) {
            return $val;
        }
    }
    return $default;
}

function isLocalEnvironment(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;
}

function sendEmailViaBrevo(string $toEmail, string $toName, string $subject, string $htmlContent): array
{
    $apiKey    = authConfigValue('BREVO_API_KEY');
    $fromEmail = authConfigValue('MAIL_FROM_EMAIL');
    $fromName  = authConfigValue('MAIL_FROM_NAME', 'Lost & Found Kampus');

    if ($apiKey === '' || $fromEmail === '') {
        return [
            'ok'       => false,
            'dev_mode' => true,
            'error'    => 'Konfigurasi BREVO_API_KEY / MAIL_FROM_EMAIL belum diisi di config/config.php.',
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok'       => false,
            'dev_mode' => false,
            'error'    => 'Ekstensi cURL PHP tidak aktif di server.',
        ];
    }

    $body = [
        'sender'      => [
            'name'  => $fromName,
            'email' => $fromEmail,
        ],
        'to'          => [
            [
                'email' => $toEmail,
                'name'  => $toName !== '' ? $toName : $toEmail,
            ],
        ],
        'subject'     => $subject,
        'htmlContent' => $htmlContent,
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($body),
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlErr !== '') {
        return [
            'ok'       => false,
            'dev_mode' => false,
            'error'    => 'Gagal terhubung ke layanan email. Coba lagi beberapa saat.',
        ];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $errDetail = '';
        $decoded   = json_decode((string) $response, true);
        if (is_array($decoded) && !empty($decoded['message'])) {
            $errDetail = ' (' . $decoded['message'] . ')';
        }
        return [
            'ok'       => false,
            'dev_mode' => false,
            'error'    => 'Gagal mengirim email OTP (kode ' . $httpCode . ')' . $errDetail . '.',
        ];
    }

    return ['ok' => true, 'dev_mode' => false, 'error' => null];
}

function buildOtpEmailHtml(string $otpCode, string $purposeLabel, string $recipientName): string
{
    $safeName  = htmlspecialchars($recipientName !== '' ? $recipientName : 'Pengguna', ENT_QUOTES, 'UTF-8');
    $safeLabel = htmlspecialchars($purposeLabel, ENT_QUOTES, 'UTF-8');
    $safeCode  = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F5F7FB;font-family:Segoe UI,Arial,sans-serif;color:#3E4362;">'
        . '<div style="max-width:460px;margin:0 auto;background:#FFFFFF;border-radius:16px;padding:28px;box-shadow:0 8px 24px rgba(62,67,98,0.08);">'
        . '<div style="font-size:18px;font-weight:700;margin-bottom:6px;color:#3E4362;">Lost &amp; Found Kampus</div>'
        . '<div style="font-size:13px;color:#6C7393;margin-bottom:20px;">Universitas Negeri Surabaya</div>'
        . '<p style="margin:0 0 12px;font-size:14px;">Halo <strong>' . $safeName . '</strong>,</p>'
        . '<p style="margin:0 0 18px;font-size:14px;line-height:1.6;">Berikut kode OTP untuk <strong>' . $safeLabel . '</strong>:</p>'
        . '<div style="text-align:center;background:#EEF4FF;border-radius:12px;padding:16px;margin-bottom:18px;">'
        . '<span style="font-size:28px;font-weight:700;letter-spacing:8px;color:#2C4D8F;">' . $safeCode . '</span>'
        . '</div>'
        . '<p style="margin:0 0 8px;font-size:13px;color:#6C7393;">Kode berlaku selama <strong>10 menit</strong>. Jangan bagikan kode ini kepada siapa pun.</p>'
        . '<p style="margin:0;font-size:12px;color:#939AB3;">Jika Anda tidak meminta kode ini, abaikan saja email ini.</p>'
        . '</div></body></html>';
}

function createAndSendOtp(PDO $pdo, string $email, string $purpose, ?array $payload = null, string $recipientName = ''): array
{
    $email = strtolower(trim($email));

    $purposeMap = [
        'register'        => ['Verifikasi Pendaftaran Akun', 'Kode OTP Pendaftaran - Lost & Found Kampus'],
        'reset_password'  => ['Reset Password Akun', 'Kode OTP Reset Password - Lost & Found Kampus'],
        'change_password' => ['Konfirmasi Ganti Password', 'Kode OTP Ganti Password - Lost & Found Kampus'],
    ];

    if (!isset($purposeMap[$purpose])) {
        return ['ok' => false, 'error' => 'Jenis OTP tidak valid.'];
    }

    try {
        // Rate limit: tunggu 60 detik sebelum kirim ulang untuk email + purpose yang sama
        $recentStmt = $pdo->prepare(
            "SELECT created_at FROM email_otps
             WHERE email = ? AND purpose = ?
             ORDER BY id DESC LIMIT 1"
        );
        $recentStmt->execute([$email, $purpose]);
        $lastCreated = $recentStmt->fetchColumn();
        if ($lastCreated) {
            $elapsed = time() - strtotime((string) $lastCreated);
            if ($elapsed >= 0 && $elapsed < 60) {
                $wait = 60 - $elapsed;
                return [
                    'ok'    => false,
                    'error' => "Tunggu {$wait} detik sebelum meminta kode OTP baru.",
                ];
            }
        }

        // Hanguskan OTP lama yang belum dipakai untuk email + purpose ini
        $pdo->prepare(
            "UPDATE email_otps SET used_at = NOW()
             WHERE email = ? AND purpose = ? AND used_at IS NULL"
        )->execute([$email, $purpose]);

        $otpCode   = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $codeHash  = password_hash($otpCode, PASSWORD_DEFAULT);
        $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 menit
        $jsonData  = $payload !== null ? json_encode($payload) : null;

        $insert = $pdo->prepare(
            "INSERT INTO email_otps (email, purpose, code_hash, payload, expires_at)
             VALUES (?, ?, ?, ?, ?)"
        );
        $insert->execute([$email, $purpose, $codeHash, $jsonData, $expiresAt]);
        $otpRowId = (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        return [
            'ok'    => false,
            'error' => 'Tabel email_otps belum tersedia. Import database/005_auth_otp_google.sql terlebih dahulu.',
        ];
    }

    [$purposeLabel, $subject] = $purposeMap[$purpose];
    $html = buildOtpEmailHtml($otpCode, $purposeLabel, $recipientName);
    $mail = sendEmailViaBrevo($email, $recipientName, $subject, $html);

    if ($mail['ok']) {
        return ['ok' => true, 'dev_otp' => null, 'error' => null];
    }

    // Fallback khusus localhost jika BREVO_API_KEY belum diisi agar tetap bisa dites lokal
    if (!empty($mail['dev_mode']) && isLocalEnvironment()) {
        return ['ok' => true, 'dev_otp' => $otpCode, 'error' => null];
    }

    // Hapus baris OTP jika gagal kirim email di production
    $pdo->prepare("DELETE FROM email_otps WHERE id = ?")->execute([$otpRowId]);

    return [
        'ok'    => false,
        'error' => $mail['error'] ?: 'Gagal mengirim email OTP.',
    ];
}

function verifyOtpCode(PDO $pdo, string $email, string $purpose, string $inputCode): array
{
    $email     = strtolower(trim($email));
    $inputCode = preg_replace('/\D+/', '', $inputCode);

    if (strlen($inputCode) !== 6) {
        return ['ok' => false, 'payload' => null, 'error' => 'Kode OTP harus terdiri dari 6 digit angka.'];
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT id, code_hash, payload, attempts, expires_at
             FROM email_otps
             WHERE email = ? AND purpose = ? AND used_at IS NULL
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([$email, $purpose]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return ['ok' => false, 'payload' => null, 'error' => 'Tabel email_otps belum tersedia.'];
    }

    if (!$row) {
        return ['ok' => false, 'payload' => null, 'error' => 'Kode OTP tidak ditemukan atau sudah digunakan. Silakan minta kode baru.'];
    }

    if (strtotime((string) $row['expires_at']) < time()) {
        $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([(int) $row['id']]);
        return ['ok' => false, 'payload' => null, 'error' => 'Kode OTP sudah kedaluwarsa. Silakan kirim ulang kode baru.'];
    }

    if ((int) $row['attempts'] >= 5) {
        $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([(int) $row['id']]);
        return ['ok' => false, 'payload' => null, 'error' => 'Terlalu banyak percobaan salah. Silakan minta kode OTP baru.'];
    }

    if (!password_verify($inputCode, (string) $row['code_hash'])) {
        $newAttempts = (int) $row['attempts'] + 1;
        $pdo->prepare("UPDATE email_otps SET attempts = ? WHERE id = ?")->execute([$newAttempts, (int) $row['id']]);
        $sisa = max(0, 5 - $newAttempts);
        return [
            'ok'      => false,
            'payload' => null,
            'error'   => $sisa > 0
                ? "Kode OTP salah. Sisa percobaan: {$sisa}."
                : 'Kode OTP salah dan sudah diblokir. Silakan minta kode baru.',
        ];
    }

    $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([(int) $row['id']]);

    $payload = null;
    if (!empty($row['payload'])) {
        $decoded = json_decode((string) $row['payload'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }

    return ['ok' => true, 'payload' => $payload, 'error' => null];
}

function sendNotificationEmail(
    string $toEmail,
    string $toName,
    string $subject,
    string $heading,
    string $messageHtml,
    ?string $ctaLabel = null,
    ?string $ctaUrl = null
): void {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return;
    }

    $safeName    = htmlspecialchars($toName !== '' ? $toName : 'Pengguna', ENT_QUOTES, 'UTF-8');
    $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');

    $ctaBlock = '';
    if ($ctaLabel && $ctaUrl) {
        $safeCtaLabel = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');
        $safeCtaUrl   = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
        $ctaBlock     = '<div style="margin:20px 0 8px;">'
            . '<a href="' . $safeCtaUrl . '" style="display:inline-block;background:#4E7AD1;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:14px;padding:11px 22px;border-radius:999px;">'
            . $safeCtaLabel . '</a></div>';
    }

    $html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F5F7FB;font-family:Segoe UI,Arial,sans-serif;color:#3E4362;">'
        . '<div style="max-width:480px;margin:0 auto;background:#FFFFFF;border-radius:16px;padding:28px;box-shadow:0 8px 24px rgba(62,67,98,0.08);">'
        . '<div style="font-size:18px;font-weight:700;margin-bottom:4px;color:#3E4362;">Lost &amp; Found Kampus</div>'
        . '<div style="font-size:12px;color:#6C7393;margin-bottom:18px;">Universitas Negeri Surabaya</div>'
        . '<h2 style="margin:0 0 12px;font-size:16px;color:#252C48;">' . $safeHeading . '</h2>'
        . '<p style="margin:0 0 12px;font-size:14px;">Halo <strong>' . $safeName . '</strong>,</p>'
        . '<div style="font-size:14px;line-height:1.65;color:#3E4362;">' . $messageHtml . '</div>'
        . $ctaBlock
        . '<p style="margin:18px 0 0;font-size:12px;color:#939AB3;">Email otomatis dari sistem Lost &amp; Found Kampus.</p>'
        . '</div></body></html>';

    try {
        sendEmailViaBrevo($toEmail, $toName, $subject, $html);
    } catch (Throwable $e) {
        // Jangan gagalkan alur utama jika layanan email sedang bermasalah
    }
}
