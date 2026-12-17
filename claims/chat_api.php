<?php
require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesi login telah berakhir. Silakan masuk kembali.']);
    exit;
}

$currentUserId = (int) $_SESSION['user_id'];
$isAdmin       = (($_SESSION['role'] ?? '') === 'admin');

$claimId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? filter_input(INPUT_POST, 'claim_id', FILTER_VALIDATE_INT)
    : filter_input(INPUT_GET, 'claim_id', FILTER_VALIDATE_INT);

if (!$claimId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ID klaim tidak valid.']);
    exit;
}

// Ambil data klaim beserta pemilik barang untuk cek otorisasi
$stmt = $pdo->prepare(
    "SELECT c.id, c.item_id, c.user_id AS claimer_id, c.status,
            i.user_id AS reporter_id
     FROM claims c
     JOIN items i ON i.id = c.item_id
     WHERE c.id = ?
     LIMIT 1"
);
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Data klaim tidak ditemukan.']);
    exit;
}

$isClaimer  = ((int) $claim['claimer_id'] === $currentUserId);
$isReporter = ((int) $claim['reporter_id'] === $currentUserId);

if (!$isClaimer && !$isReporter && !$isAdmin) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Anda tidak memiliki akses ke ruang chat ini.']);
    exit;
}

if ($claim['status'] !== 'approved') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Chat serah terima hanya aktif untuk klaim yang sudah disetujui.']);
    exit;
}

function formatChatMessageRow(array $row, array $claim, int $currentUserId): array
{
    $senderId = (int) $row['sender_id'];
    if ($senderId === (int) $claim['reporter_id']) {
        $roleLabel = 'Pelapor';
    } elseif ($senderId === (int) $claim['claimer_id']) {
        $roleLabel = 'Pengklaim';
    } elseif (($row['sender_role'] ?? '') === 'admin') {
        $roleLabel = 'Admin';
    } else {
        $roleLabel = 'Pengguna';
    }

    return [
        'id'                => (int) $row['id'],
        'sender_id'         => $senderId,
        'sender_name'       => (string) $row['sender_name'],
        'sender_role_label' => $roleLabel,
        'is_mine'           => ($senderId === $currentUserId),
        'message'           => (string) $row['message'],
        'time_label'        => date('d/m H:i', strtotime($row['created_at'])),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token CSRF tidak valid. Muat ulang halaman.']);
        exit;
    }

    $rawMessage = $_POST['message'] ?? '';
    $message    = is_string($rawMessage) ? trim($rawMessage) : '';

    if ($message === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Pesan tidak boleh kosong.']);
        exit;
    }

    $length = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
    if ($length > 1000) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Pesan maksimal 1000 karakter.']);
        exit;
    }

    $ins = $pdo->prepare(
        "INSERT INTO claim_messages (claim_id, sender_id, message) VALUES (?, ?, ?)"
    );
    $ins->execute([$claimId, $currentUserId, $message]);
    $newId = (int) $pdo->lastInsertId();

    $fetch = $pdo->prepare(
        "SELECT cm.id, cm.sender_id, cm.message, cm.created_at,
                u.nama AS sender_name, u.role AS sender_role
         FROM claim_messages cm
         JOIN users u ON u.id = cm.sender_id
         WHERE cm.id = ?
         LIMIT 1"
    );
    $fetch->execute([$newId]);
    $row = $fetch->fetch();

    echo json_encode([
        'ok'      => true,
        'message' => $row ? formatChatMessageRow($row, $claim, $currentUserId) : null,
    ]);
    exit;
}

// GET: ambil pesan setelah after_id & tandai pesan lawan bicara sebagai terbaca
$afterId = filter_input(INPUT_GET, 'after_id', FILTER_VALIDATE_INT);
if (!$afterId || $afterId < 0) {
    $afterId = 0;
}

$markRead = $pdo->prepare(
    "UPDATE claim_messages
     SET is_read = 1
     WHERE claim_id = ? AND sender_id != ? AND is_read = 0"
);
$markRead->execute([$claimId, $currentUserId]);

$stmt = $pdo->prepare(
    "SELECT cm.id, cm.sender_id, cm.message, cm.created_at,
            u.nama AS sender_name, u.role AS sender_role
     FROM claim_messages cm
     JOIN users u ON u.id = cm.sender_id
     WHERE cm.claim_id = ? AND cm.id > ?
     ORDER BY cm.id ASC
     LIMIT 100"
);
$stmt->execute([$claimId, $afterId]);
$rows = $stmt->fetchAll();

$messages = [];
foreach ($rows as $row) {
    $messages[] = formatChatMessageRow($row, $claim, $currentUserId);
}

echo json_encode([
    'ok'       => true,
    'messages' => $messages,
]);
