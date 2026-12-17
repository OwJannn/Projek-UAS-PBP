<?php
ob_start();
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/chat_upload_helper.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/ai_service.php';

function sendSupportJson(array $payload, int $statusCode = 200): void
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

function getSupportStatusLabel(string $status): string
{
    $map = [
        'ai'            => 'Ditangani CS AI',
        'waiting_admin' => 'Menunggu CS Manusia',
        'admin_active'  => 'Terhubung CS Admin',
        'closed'        => 'Percakapan Ditutup',
    ];
    return $map[$status] ?? $status;
}

function formatSupportMessageRow(array $row, int $currentUserId, bool $viewerIsAdmin): array
{
    $senderType = (string) ($row['sender_type'] ?? 'user');
    $senderId   = isset($row['sender_id']) ? (int) $row['sender_id'] : 0;

    if ($senderType === 'ai') {
        $senderName = 'CS AI (Asisten Virtual)';
        $isMine     = false;
    } elseif ($senderType === 'system') {
        $senderName = 'Sistem';
        $isMine     = false;
    } elseif ($senderType === 'admin') {
        $senderName = !empty($row['sender_name']) ? $row['sender_name'] . ' (CS Admin)' : 'CS Admin';
        $isMine     = $viewerIsAdmin && ($senderId === $currentUserId);
    } else {
        $senderName = !empty($row['sender_name']) ? (string) $row['sender_name'] : 'Pengguna';
        $isMine     = (!$viewerIsAdmin && $senderId === $currentUserId);
    }

    $attachmentUrl = !empty($row['attachment']) ? base_url('uploads/' . ltrim((string) $row['attachment'], '/')) : null;

    return [
        'id'             => (int) $row['id'],
        'sender_type'    => $senderType,
        'sender_name'    => $senderName,
        'is_mine'        => $isMine,
        'message'        => (string) ($row['message'] ?? ''),
        'attachment_url' => $attachmentUrl,
        'time_label'     => date('d/m H:i', strtotime($row['created_at'])),
    ];
}

try {
    if (empty($_SESSION['user_id'])) {
        sendSupportJson(['ok' => false, 'error' => 'Sesi login telah berakhir. Silakan masuk kembali.'], 401);
    }

    $currentUserId = (int) $_SESSION['user_id'];
    $isAdmin       = (($_SESSION['role'] ?? '') === 'admin');
    $method        = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    $ticketId = ($method === 'POST')
        ? filter_input(INPUT_POST, 'ticket_id', FILTER_VALIDATE_INT)
        : filter_input(INPUT_GET, 'ticket_id', FILTER_VALIDATE_INT);

    if (!$ticketId) {
        sendSupportJson(['ok' => false, 'error' => 'ID tiket tidak valid.'], 400);
    }

    // Tutup otomatis jika user tidak membalas selama >= 5 menit setelah balasan CS AI/Admin
    autoCloseIdleSupportTickets($pdo, $ticketId, 300);

    $tStmt = $pdo->prepare(
        "SELECT id, user_id, category, subject, status, rating
         FROM support_tickets
         WHERE id = ?
         LIMIT 1"
    );
    $tStmt->execute([$ticketId]);
    $ticket = $tStmt->fetch();

    if (!$ticket) {
        sendSupportJson(['ok' => false, 'error' => 'Tiket bantuan tidak ditemukan.'], 404);
    }

    $isOwner = ((int) $ticket['user_id'] === $currentUserId);
    if (!$isOwner && !$isAdmin) {
        sendSupportJson(['ok' => false, 'error' => 'Anda tidak memiliki akses ke tiket ini.'], 403);
    }

    // Jika admin membuka tiket miliknya sendiri sebagai user, perlakukan sebagai user; jika tiket orang lain, sebagai admin
    $actingAsAdmin = $isAdmin && !$isOwner;

    if ($method === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string) $token)) {
            sendSupportJson(['ok' => false, 'error' => 'Token CSRF tidak valid. Muat ulang halaman.'], 403);
        }

        $action = trim((string) ($_POST['action'] ?? 'send_message'));

        // --- AKSI: RATING KEPUASAN ---
        if ($action === 'rate') {
            if (!$isOwner || $ticket['status'] !== 'closed') {
                sendSupportJson(['ok' => false, 'error' => 'Rating hanya dapat diberikan oleh pemilik tiket setelah percakapan ditutup.'], 403);
            }
            $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
            if (!$rating || $rating < 1 || $rating > 5) {
                sendSupportJson(['ok' => false, 'error' => 'Pilih rating 1 sampai 5 bintang.'], 422);
            }
            $upd = $pdo->prepare("UPDATE support_tickets SET rating = ? WHERE id = ?");
            $upd->execute([$rating, $ticketId]);
            sendSupportJson(['ok' => true, 'rating' => $rating]);
        }

        // --- AKSI: ESKALASI KE CS MANUSIA (ADMIN) ---
        if ($action === 'escalate') {
            if ($ticket['status'] === 'closed') {
                sendSupportJson(['ok' => false, 'error' => 'Tiket ini sudah ditutup.'], 400);
            }
            if ($ticket['status'] !== 'ai') {
                sendSupportJson(['ok' => true, 'ticket_status' => $ticket['status'], 'status_label' => getSupportStatusLabel($ticket['status']), 'messages' => []]);
            }

            // Wajib sudah mencoba berinteraksi dengan CS AI minimal 1 kali sebelum eskalasi ke admin
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM support_messages WHERE ticket_id = ? AND sender_type = 'user'");
            $cntStmt->execute([$ticketId]);
            if ((int) $cntStmt->fetchColumn() < 1) {
                sendSupportJson(['ok' => false, 'error' => 'Silakan sampaikan kendala Anda ke CS AI terlebih dahulu sebelum beralih ke CS Manusia.'], 400);
            }

            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                "UPDATE support_tickets SET status = 'waiting_admin', escalated_at = NOW(), updated_at = NOW() WHERE id = ?"
            );
            $upd->execute([$ticketId]);

            $sysText = 'Percakapan dialihkan ke CS Manusia (Admin). Mohon tunggu, Admin akan segera bergabung dan membalas pesan Anda.';
            $ins = $pdo->prepare(
                "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message) VALUES (?, 'system', NULL, ?)"
            );
            $ins->execute([$ticketId, $sysText]);
            $sysId = (int) $pdo->lastInsertId();
            $pdo->commit();

            $row = ['id' => $sysId, 'sender_type' => 'system', 'sender_id' => null, 'sender_name' => 'Sistem', 'message' => $sysText, 'created_at' => date('Y-m-d H:i:s')];
            sendSupportJson([
                'ok'            => true,
                'ticket_status' => 'waiting_admin',
                'status_label'  => getSupportStatusLabel('waiting_admin'),
                'messages'      => [formatSupportMessageRow($row, $currentUserId, $actingAsAdmin)],
            ]);
        }

        // --- AKSI: TUTUP TIKET ---
        if ($action === 'close') {
            if ($ticket['status'] === 'closed') {
                sendSupportJson(['ok' => true, 'ticket_status' => 'closed', 'status_label' => getSupportStatusLabel('closed'), 'messages' => []]);
            }

            $pdo->beginTransaction();
            $upd = $pdo->prepare(
                "UPDATE support_tickets SET status = 'closed', closed_by = ?, closed_at = NOW(), updated_at = NOW() WHERE id = ?"
            );
            $upd->execute([$currentUserId, $ticketId]);

            $closerRole = $actingAsAdmin ? 'CS Admin' : 'Pengguna';
            $sysText    = "Percakapan telah ditutup oleh $closerRole. Terima kasih telah menghubungi Layanan CS Lost & Found Kampus.";
            $ins = $pdo->prepare(
                "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message) VALUES (?, 'system', NULL, ?)"
            );
            $ins->execute([$ticketId, $sysText]);
            $sysId = (int) $pdo->lastInsertId();
            $pdo->commit();

            $row = ['id' => $sysId, 'sender_type' => 'system', 'sender_id' => null, 'sender_name' => 'Sistem', 'message' => $sysText, 'created_at' => date('Y-m-d H:i:s')];
            sendSupportJson([
                'ok'            => true,
                'ticket_status' => 'closed',
                'status_label'  => getSupportStatusLabel('closed'),
                'messages'      => [formatSupportMessageRow($row, $currentUserId, $actingAsAdmin)],
            ]);
        }

        // --- AKSI: KIRIM PESAN ---
        if ($ticket['status'] === 'closed') {
            sendSupportJson(['ok' => false, 'error' => 'Percakapan ini sudah ditutup. Buat tiket baru jika masih memerlukan bantuan.'], 400);
        }

        $message = trim((string) ($_POST['message'] ?? ''));
        $len = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
        if ($len > 1000) {
            sendSupportJson(['ok' => false, 'error' => 'Pesan maksimal 1000 karakter.'], 422);
        }

        $attachmentPath = null;
        if (!empty($_FILES['media'])) {
            $uploadRes = handleChatMediaUpload($_FILES['media'], 'support');
            if (!$uploadRes['ok']) {
                sendSupportJson(['ok' => false, 'error' => $uploadRes['error'] ?? 'Gagal mengunggah gambar.'], 422);
            }
            $attachmentPath = $uploadRes['path'] ?? null;
        }

        if ($message === '' && $attachmentPath === null) {
            sendSupportJson(['ok' => false, 'error' => 'Kirim minimal pesan teks atau gambar.'], 422);
        }

        $senderType = $actingAsAdmin ? 'admin' : 'user';
        $ins = $pdo->prepare(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, attachment) VALUES (?, ?, ?, ?, ?)"
        );
        $ins->execute([$ticketId, $senderType, $currentUserId, $message, $attachmentPath]);
        $newMsgId = (int) $pdo->lastInsertId();

        $newStatus = $ticket['status'];
        if ($actingAsAdmin) {
            $newStatus = 'admin_active';
            $upd = $pdo->prepare(
                "UPDATE support_tickets SET status = 'admin_active', assigned_admin_id = ?, updated_at = NOW() WHERE id = ?"
            );
            $upd->execute([$currentUserId, $ticketId]);
        } else {
            $upd = $pdo->prepare("UPDATE support_tickets SET updated_at = NOW() WHERE id = ?");
            $upd->execute([$ticketId]);
        }

        $fetch = $pdo->prepare(
            "SELECT sm.id, sm.sender_type, sm.sender_id, sm.message, sm.attachment, sm.created_at, u.nama AS sender_name
             FROM support_messages sm
             LEFT JOIN users u ON u.id = sm.sender_id
             WHERE sm.id = ? LIMIT 1"
        );
        $fetch->execute([$newMsgId]);
        $sentRow = $fetch->fetch();

        $outMessages  = [];
        $suggestHuman = false;
        if ($sentRow) {
            $outMessages[] = formatSupportMessageRow($sentRow, $currentUserId, $actingAsAdmin);
        }

        // Jika user mengirim pesan saat status masih 'ai', CS AI membalas otomatis
        if (!$actingAsAdmin && $newStatus === 'ai') {
            $histStmt = $pdo->prepare(
                "SELECT sender_type, message FROM support_messages WHERE ticket_id = ? ORDER BY id DESC LIMIT 10"
            );
            $histStmt->execute([$ticketId]);
            $history = array_reverse($histStmt->fetchAll());

            $promptMessage = $message !== '' ? $message : '[Pengguna melampirkan gambar/screenshot bukti]';
            if ($attachmentPath !== null && $message !== '') {
                $promptMessage .= "\n[Catatan sistem: Pengguna juga melampirkan sebuah gambar/screenshot.]";
            }

            $aiRes = generateSupportAiReply($ticket['category'], $ticket['subject'], $history, $promptMessage);
            $suggestHuman = !empty($aiRes['suggest_human']) || ($attachmentPath !== null);

            $aiIns = $pdo->prepare(
                "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message) VALUES (?, 'ai', NULL, ?)"
            );
            $aiIns->execute([$ticketId, $aiRes['reply']]);
            $aiMsgId = (int) $pdo->lastInsertId();

            $aiRow = [
                'id'          => $aiMsgId,
                'sender_type' => 'ai',
                'sender_id'   => null,
                'sender_name' => 'CS AI',
                'message'     => $aiRes['reply'],
                'attachment'  => null,
                'created_at'  => date('Y-m-d H:i:s'),
            ];
            $outMessages[] = formatSupportMessageRow($aiRow, $currentUserId, false);
        }

        sendSupportJson([
            'ok'            => true,
            'ticket_status' => $newStatus,
            'status_label'  => getSupportStatusLabel($newStatus),
            'suggest_human' => $suggestHuman,
            'messages'      => $outMessages,
        ]);
    }

    // GET: ambil pesan baru + status tiket terbaru
    $afterId = filter_input(INPUT_GET, 'after_id', FILTER_VALIDATE_INT);
    if (!$afterId || $afterId < 0) {
        $afterId = 0;
    }

    // Tandai pesan dari pihak lawan sebagai terbaca
    if ($actingAsAdmin) {
        $mark = $pdo->prepare(
            "UPDATE support_messages SET is_read = 1 WHERE ticket_id = ? AND sender_type = 'user' AND is_read = 0"
        );
        $mark->execute([$ticketId]);
    } else {
        $mark = $pdo->prepare(
            "UPDATE support_messages SET is_read = 1 WHERE ticket_id = ? AND sender_type IN ('admin', 'ai') AND is_read = 0"
        );
        $mark->execute([$ticketId]);
    }

    $msgStmt = $pdo->prepare(
        "SELECT sm.id, sm.sender_type, sm.sender_id, sm.message, sm.attachment, sm.created_at, u.nama AS sender_name
         FROM support_messages sm
         LEFT JOIN users u ON u.id = sm.sender_id
         WHERE sm.ticket_id = ? AND sm.id > ?
         ORDER BY sm.id ASC
         LIMIT 100"
    );
    $msgStmt->execute([$ticketId, $afterId]);
    $rows = $msgStmt->fetchAll();

    $messages = [];
    foreach ($rows as $r) {
        $messages[] = formatSupportMessageRow($r, $currentUserId, $actingAsAdmin);
    }

    sendSupportJson([
        'ok'            => true,
        'ticket_status' => $ticket['status'],
        'status_label'  => getSupportStatusLabel($ticket['status']),
        'rating'        => $ticket['rating'] !== null ? (int) $ticket['rating'] : null,
        'messages'      => $messages,
    ]);
} catch (PDOException $e) {
    $msg = ($e->getCode() === '42S02')
        ? 'Tabel CS belum tersedia. Jalankan migrasi database/005_reports_and_support.sql.'
        : 'Terjadi kesalahan database saat memproses layanan CS.';
    sendSupportJson(['ok' => false, 'error' => $msg], 500);
} catch (Throwable $e) {
    sendSupportJson(['ok' => false, 'error' => 'Terjadi kesalahan server pada layanan CS.'], 500);
}
