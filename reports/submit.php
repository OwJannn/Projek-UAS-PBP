<?php
require_once __DIR__ . '/../includes/init.php';
wajibLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('index.php'));
    exit;
}

verifyCsrfToken();

$currentUserId = (int) $_SESSION['user_id'];
$targetType    = $_POST['target_type'] ?? '';
$targetId      = filter_input(INPUT_POST, 'target_id', FILTER_VALIDATE_INT);
$reason        = trim((string) ($_POST['reason'] ?? ''));
$description   = trim((string) ($_POST['description'] ?? ''));
$redirectTo    = trim((string) ($_POST['redirect_to'] ?? ''));

// Validasi redirect agar tetap di internal aplikasi (cegah open redirect)
$safeRedirect = base_url('index.php');
if ($redirectTo !== '' && preg_match('#^(items/detail\.php\?id=\d+|claims/pesan\.php\?claim_id=\d+|items/index\.php)$#', $redirectTo)) {
    $safeRedirect = base_url($redirectTo);
}

if (!in_array($targetType, ['item', 'user'], true) || !$targetId) {
    set_flash('danger', 'Target laporan tidak valid.');
    header('Location: ' . $safeRedirect);
    exit;
}

if ($reason === '' || $description === '') {
    set_flash('danger', 'Alasan dan keterangan laporan wajib diisi.');
    header('Location: ' . $safeRedirect);
    exit;
}

$reason      = function_exists('mb_substr') ? mb_substr($reason, 0, 100) : substr($reason, 0, 100);
$description = function_exists('mb_substr') ? mb_substr($description, 0, 1000) : substr($description, 0, 1000);

try {
    if ($targetType === 'item') {
        $stmt = $pdo->prepare("SELECT id, user_id FROM items WHERE id = ? LIMIT 1");
        $stmt->execute([$targetId]);
        $item = $stmt->fetch();

        if (!$item) {
            set_flash('danger', 'Postingan yang dilaporkan tidak ditemukan.');
            header('Location: ' . $safeRedirect);
            exit;
        }
        if ((int) $item['user_id'] === $currentUserId) {
            set_flash('warning', 'Anda tidak dapat melaporkan postingan milik sendiri.');
            header('Location: ' . $safeRedirect);
            exit;
        }
    } else {
        if ($targetId === $currentUserId) {
            set_flash('warning', 'Anda tidak dapat melaporkan akun sendiri.');
            header('Location: ' . $safeRedirect);
            exit;
        }
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$targetId]);
        if (!$stmt->fetch()) {
            set_flash('danger', 'Pengguna yang dilaporkan tidak ditemukan.');
            header('Location: ' . $safeRedirect);
            exit;
        }
    }

    // Cegah duplikat laporan open oleh user yang sama pada target yang sama
    $dup = $pdo->prepare(
        "SELECT id FROM reports
         WHERE reporter_id = ? AND target_type = ? AND target_id = ? AND status = 'open'
         LIMIT 1"
    );
    $dup->execute([$currentUserId, $targetType, $targetId]);
    if ($dup->fetch()) {
        set_flash('info', 'Laporan Anda sebelumnya masih dalam peninjauan admin.');
        header('Location: ' . $safeRedirect);
        exit;
    }

    $ins = $pdo->prepare(
        "INSERT INTO reports (reporter_id, target_type, target_id, reason, description, status)
         VALUES (?, ?, ?, ?, ?, 'open')"
    );
    $ins->execute([$currentUserId, $targetType, $targetId, $reason, $description]);

    set_flash('success', 'Laporan berhasil dikirim dan akan segera ditinjau oleh admin.');
} catch (PDOException $e) {
    set_flash('danger', 'Gagal mengirim laporan. Pastikan tabel reports sudah dimigrasi.');
}

header('Location: ' . $safeRedirect);
exit;
