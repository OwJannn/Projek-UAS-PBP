<?php
// Helper tambahan untuk layout & flash message (melengkapi auth_check.php dan csrf.php milik Anggota A).

function base_url(string $path = ''): string
{
    $base = '';
    if (!empty($_SERVER['SCRIPT_NAME'])) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        if (preg_match('#^(.+?)/(auth|items|claims|admin|reports|support)(/.*)?$#', $dir, $m)) {
            $base = $m[1];
        } elseif (
            preg_match('#^(/[^/]+)$#', $dir)
            && !empty($_SERVER['DOCUMENT_ROOT'])
            && file_exists(rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . $dir . '/includes/init.php')
        ) {
            $base = $dir;
        }
    }

    $path = ltrim($path, '/');
    return $path === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $path;
}

if (!defined('PUBLIC_SITE_URL')) {
    define('PUBLIC_SITE_URL', 'https://lostandfound.rf.gd');
}

function public_url(string $path = ''): string
{
    $root = rtrim(PUBLIC_SITE_URL, '/');
    $path = ltrim($path, '/');
    return $path === '' ? $root . '/' : $root . '/' . $path;
}

function public_host(): string
{
    return (string) (parse_url(PUBLIC_SITE_URL, PHP_URL_HOST) ?: 'lostandfound.rf.gd');
}

function absolute_url(string $path = ''): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . base_url($path);
}

function format_tanggal_id(?string $datetime): string
{
    $ts = $datetime ? strtotime($datetime) : time();
    if ($ts === false) {
        $ts = time();
    }
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('d', $ts) . ' ' . ($months[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function format_datetime_id(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '-';
    }
    return format_tanggal_id($datetime) . ', ' . date('H:i', $ts);
}

/**
 * Validasi input datetime-local (YYYY-MM-DDTHH:MM) dari form create/edit barang.
 * Return: 'Y-m-d H:i:s' atau null jika kosong/tidak valid.
 */
function parseIncidentDateTime(?string $raw, array &$errors): ?string
{
    $val = trim((string) ($raw ?? ''));
    if ($val === '') {
        return null;
    }

    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
        $dt = DateTime::createFromFormat($fmt, $val);
        if ($dt && $dt->format($fmt) === $val) {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    $errors[] = 'Format tanggal & waktu kejadian tidak valid.';
    return null;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}
