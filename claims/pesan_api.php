<?php
ob_start();
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/chat_upload_helper.php';

function sendChatJson(array $payload, int $statusCode = 200): void
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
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

    $attachmentUrl = !empty($row['attachment']) ? base_url('uploads/' . ltrim((string) $row['attachment'], '/')) : null;
    $hasLocation   = isset($row['latitude'], $row['longitude']) && $row['latitude'] !== null && $row['longitude'] !== null;

    return [
        'id'                => (int) $row['id'],
        'sender_id'         => $senderId,
        'sender_name'       => (string) $row['sender_name'],
        'sender_role_label' => $roleLabel,
        'is_mine'           => ($senderId === $currentUserId),
        'message'           => (string) ($row['message'] ?? ''),
        'attachment_url'    => $attachmentUrl,
        'latitude'          => $hasLocation ? (float) $row['latitude'] : null,
        'longitude'         => $hasLocation ? (float) $row['longitude'] : null,
        'location_label'    => $hasLocation ? (string) ($row['location_label'] ?? 'Lokasi Terkini') : null,
        'time_label'        => date('d/m H:i', strtotime($row['created_at'])),
    ];
}

try {
    if (empty($_SESSION['user_id'])) {
        sendChatJson(['ok' => false, 'error' => 'Sesi login telah berakhir. Silakan masuk kembali.'], 401);
    }

    $currentUserId = (int) $_SESSION['user_id'];
    $isAdmin       = (($_SESSION['role'] ?? '') === 'admin');
    $method        = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    $claimId = ($method === 'POST')
        ? filter_input(INPUT_POST, 'claim_id', FILTER_VALIDATE_INT)
        : filter_input(INPUT_GET, 'claim_id', FILTER_VALIDATE_INT);

    if (!$claimId) {
        sendChatJson(['ok' => false, 'error' => 'ID klaim tidak valid.'], 400);
    }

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
        sendChatJson(['ok' => false, 'error' => 'Data klaim tidak ditemukan.'], 404);
    }

    $isClaimer  = ((int) $claim['claimer_id'] === $currentUserId);
    $isReporter = ((int) $claim['reporter_id'] === $currentUserId);

    if (!$isClaimer && !$isReporter && !$isAdmin) {
        sendChatJson(['ok' => false, 'error' => 'Anda tidak memiliki akses ke ruang chat ini.'], 403);
    }

    if ($claim['status'] !== 'approved') {
        sendChatJson([
            'ok'    => false,
            'error' => 'Chat serah terima hanya aktif untuk klaim yang sudah disetujui admin.',
        ], 403);
    }

    if ($method === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $token)) {
            sendChatJson(['ok' => false, 'error' => 'Sesi form kedaluwarsa (CSRF). Silakan muat ulang halaman.'], 403);
        }

        $rawMessage = $_POST['message'] ?? '';
        $message    = is_string($rawMessage) ? trim($rawMessage) : '';

        $length = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
        if ($length > 1000) {
            sendChatJson(['ok' => false, 'error' => 'Pesan maksimal 1000 karakter.'], 422);
        }

        // Validasi opsional koordinat shareloc
        $lat = null;
        $lng = null;
        $locLabel = null;
        if (isset($_POST['latitude'], $_POST['longitude']) && $_POST['latitude'] !== '' && $_POST['longitude'] !== '') {
            $parsedLat = filter_var($_POST['latitude'], FILTER_VALIDATE_FLOAT);
            $parsedLng = filter_var($_POST['longitude'], FILTER_VALIDATE_FLOAT);
            if ($parsedLat === false || $parsedLng === false || $parsedLat < -90 || $parsedLat > 90 || $parsedLng < -180 || $parsedLng > 180) {
                sendChatJson(['ok' => false, 'error' => 'Koordinat lokasi tidak valid.'], 422);
            }
            $lat = round($parsedLat, 7);
            $lng = round($parsedLng, 7);
            $rawLbl = trim((string) ($_POST['location_label'] ?? ''));
            $locLabel = $rawLbl !== ''
                ? (function_exists('mb_substr') ? mb_substr($rawLbl, 0, 150) : substr($rawLbl, 0, 150))
                : 'Lokasi Serah Terima';
        }

        // Validasi opsional lampiran foto/media
        $attachmentPath = null;
        if (!empty($_FILES['media'])) {
            $uploadRes = handleChatMediaUpload($_FILES['media'], 'chat');
            if (!$uploadRes['ok']) {
                sendChatJson(['ok' => false, 'error' => $uploadRes['error'] ?? 'Gagal mengunggah media.'], 422);
            }
            $attachmentPath = $uploadRes['path'] ?? null;
        }

        if ($message === '' && $attachmentPath === null && ($lat === null || $lng === null)) {
            sendChatJson(['ok' => false, 'error' => 'Kirim minimal pesan teks, foto, atau lokasi.'], 422);
        }

        $ins = $pdo->prepare(
            "INSERT INTO claim_messages (claim_id, sender_id, message, attachment, latitude, longitude, location_label)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$claimId, $currentUserId, $message, $attachmentPath, $lat, $lng, $locLabel]);
        $newId = (int) $pdo->lastInsertId();

        $fetch = $pdo->prepare(
            "SELECT cm.id, cm.sender_id, cm.message, cm.attachment, cm.latitude, cm.longitude, cm.location_label, cm.created_at,
                    u.nama AS sender_name, u.role AS sender_role
             FROM claim_messages cm
             JOIN users u ON u.id = cm.sender_id
             WHERE cm.id = ?
             LIMIT 1"
        );
        $fetch->execute([$newId]);
        $row = $fetch->fetch();

        sendChatJson([
            'ok'      => true,
            'message' => $row ? formatChatMessageRow($row, $claim, $currentUserId) : null,
        ]);
    }

    // GET: ambil pesan baru & tandai pesan lawan bicara sebagai terbaca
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
        "SELECT cm.id, cm.sender_id, cm.message, cm.attachment, cm.latitude, cm.longitude, cm.location_label, cm.created_at,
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

    sendChatJson([
        'ok'       => true,
        'messages' => $messages,
    ]);
} catch (PDOException $e) {
    $msg = ($e->getCode() === '42S02' || $e->getCode() === '42S22')
        ? 'Struktur tabel chat belum terbaru. Jalankan migrasi database/007_chat_media_and_shareloc.sql terlebih dahulu.'
        : 'Terjadi kesalahan database saat memproses chat.';
    sendChatJson(['ok' => false, 'error' => $msg], 500);
} catch (Throwable $e) {
    sendChatJson(['ok' => false, 'error' => 'Terjadi kesalahan server saat memproses chat.'], 500);
}
