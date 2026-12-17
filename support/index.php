<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/ai_rules.php';
wajibLogin();

$currentUserId = (int) $_SESSION['user_id'];
$isAdmin       = (($_SESSION['role'] ?? '') === 'admin');
$categories    = ['Klaim & Verifikasi', 'Serah Terima', 'Laporan & Pelanggaran', 'Akun & Login', 'Lainnya'];

// Proses pembuatan tiket baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_ticket') {
    verifyCsrfToken();

    $category = trim((string) ($_POST['category'] ?? 'Lainnya'));
    if (!in_array($category, $categories, true)) {
        $category = 'Lainnya';
    }
    $subject = trim((string) ($_POST['subject'] ?? ''));
    if ($subject === '') {
        $subject = 'Bantuan ' . $category;
    }
    $subject = function_exists('mb_substr') ? mb_substr($subject, 0, 150) : substr($subject, 0, 150);

    try {
        $pdo->beginTransaction();

        $ins = $pdo->prepare(
            "INSERT INTO support_tickets (user_id, category, subject, status) VALUES (?, ?, ?, 'ai')"
        );
        $ins->execute([$currentUserId, $category, $subject]);
        $newTicketId = (int) $pdo->lastInsertId();

        $userName = $_SESSION['nama'] ?? 'Pengguna';
        $welcome  = "Halo $userName! Saya Asisten Virtual CS Lost & Found Kampus.\n"
            . "Silakan ceritakan kendala Anda terkait \"$subject\" ($category) secara detail agar saya bisa langsung membantu mencarikan solusinya.";

        $mIns = $pdo->prepare(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, is_read)
             VALUES (?, 'ai', NULL, ?, 1)"
        );
        $mIns->execute([$newTicketId, $welcome]);

        $pdo->commit();
        header('Location: ' . base_url('support/index.php?ticket_id=' . $newTicketId));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal membuat tiket bantuan. Pastikan tabel CS sudah dimigrasi.');
        header('Location: ' . base_url('support/index.php'));
        exit;
    }
}

$ticketId = filter_input(INPUT_GET, 'ticket_id', FILTER_VALIDATE_INT);

// =========================================================================
// MODE 1: PUSAT BANTUAN & DAFTAR TIKET CS (tanpa ?ticket_id)
// =========================================================================
if (!$ticketId) {
    $pageTitle = 'Pusat Bantuan & CS';
    $tickets   = [];
    $dbReady   = true;

    try {
        autoCloseIdleSupportTickets($pdo, null, 300);
        $stmt = $pdo->prepare(
            "SELECT st.*,
                    (SELECT sm.message FROM support_messages sm WHERE sm.ticket_id = st.id ORDER BY sm.id DESC LIMIT 1) AS last_message,
                    (SELECT COUNT(*) FROM support_messages sm WHERE sm.ticket_id = st.id AND sm.sender_type IN ('admin','ai') AND sm.is_read = 0) AS unread_count
             FROM support_tickets st
             WHERE st.user_id = ?
             ORDER BY FIELD(st.status, 'admin_active', 'waiting_admin', 'ai', 'closed'), st.updated_at DESC"
        );
        $stmt->execute([$currentUserId]);
        $tickets = $stmt->fetchAll();
    } catch (PDOException $e) {
        $dbReady = false;
    }

    $statusMap = [
        'ai'            => ['Ditangani CS AI', 'info text-dark'],
        'waiting_admin' => ['Menunggu CS Admin', 'warning text-dark'],
        'admin_active'  => ['Terhubung CS Admin', 'success'],
        'closed'        => ['Ditutup', 'secondary'],
    ];

    include __DIR__ . '/../includes/header.php';
    ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Pusat Bantuan &amp; CS</h1>
            <p class="text-muted small mb-0">Chat dengan CS AI terlebih dahulu, dan alihkan ke CS Manusia (Admin) kapan saja jika belum terselesaikan.</p>
        </div>
        <?php if ($isAdmin): ?>
            <a href="<?= e(base_url('admin/support.php')) ?>" class="btn btn-mist-soft btn-sm">Buka Panel CS Admin &rarr;</a>
        <?php endif; ?>
    </div>

    <?php if (!$dbReady): ?>
        <div class="alert alert-warning">
            Tabel CS belum tersedia. Jalankan migrasi <code>database/005_reports_and_support.sql</code> terlebih dahulu.
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-12 col-lg-5">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-1">Mulai Percakapan Baru</h2>
                        <p class="small text-muted mb-3">Anda akan langsung disambut oleh CS AI berdasarkan panduan resmi kampus.</p>

                        <form method="POST" action="<?= e(base_url('support/index.php')) ?>">
                            <?= csrfInput() ?>
                            <input type="hidden" name="action" value="create_ticket">
                            <div class="mb-3">
                                <label for="csCategory" class="form-label small fw-semibold">Topik Bantuan</label>
                                <select id="csCategory" name="category" class="form-select" required>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="csSubject" class="form-label small fw-semibold">Ringkasan Kendala</label>
                                <input type="text"
                                       id="csSubject"
                                       name="subject"
                                       maxlength="150"
                                       class="form-control"
                                       placeholder="Contoh: Klaim saya belum diverifikasi / butuh bantuan serah terima"
                                       required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Mulai Chat dengan CS AI</button>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h3 class="h6 fw-bold mb-2">Aturan &amp; Kebijakan Layanan</h3>
                        <ul class="small text-muted ps-3 mb-0 d-flex flex-column gap-1">
                            <?php foreach (getSupportPublicPolicies() as $pol): ?>
                                <li><?= e($pol) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-7">
                <h2 class="h6 fw-bold mb-3">Riwayat Tiket Bantuan Anda (<?= count($tickets) ?>)</h2>
                <?php if (empty($tickets)): ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center py-5 text-muted small">
                            Belum ada percakapan CS. Buat tiket baru di samping untuk mulai bertanya ke CS AI.
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($tickets as $t): ?>
                            <?php [$sLabel, $sBadge] = $statusMap[$t['status']] ?? [$t['status'], 'secondary']; ?>
                            <a href="<?= e(base_url('support/index.php?ticket_id=' . (int) $t['id'])) ?>"
                               class="card border-0 shadow-sm text-decoration-none"
                               style="color: inherit;">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <span class="badge bg-light text-dark border">#CS-<?= str_pad((string) $t['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                            <span class="badge bg-<?= e($sBadge) ?>"><?= e($sLabel) ?></span>
                                            <span class="badge bg-secondary-subtle text-dark"><?= e($t['category']) ?></span>
                                        </div>
                                        <span class="small text-muted flex-shrink-0"><?= e(date('d/m H:i', strtotime($t['updated_at']))) ?></span>
                                    </div>
                                    <div class="fw-bold mb-1"><?= e($t['subject']) ?></div>
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <div class="small text-muted text-truncate">
                                            <?= e(function_exists('mb_strimwidth') ? mb_strimwidth((string) ($t['last_message'] ?? ''), 0, 80, '...') : substr((string) ($t['last_message'] ?? ''), 0, 80)) ?>
                                        </div>
                                        <?php if ((int) ($t['unread_count'] ?? 0) > 0): ?>
                                            <span class="badge rounded-pill bg-danger flex-shrink-0"><?= (int) $t['unread_count'] ?> baru</span>
                                        <?php elseif (!empty($t['rating'])): ?>
                                            <span class="small text-warning flex-shrink-0"><?= str_repeat('★', (int) $t['rating']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// =========================================================================
// MODE 2: RUANG CHAT CS FULL-SCREEN (?ticket_id=X)
// =========================================================================
autoCloseIdleSupportTickets($pdo, $ticketId, 300);

$tStmt = $pdo->prepare(
    "SELECT st.*, u.nama AS user_name, u.email AS user_email
     FROM support_tickets st
     JOIN users u ON u.id = st.user_id
     WHERE st.id = ?
     LIMIT 1"
);
$tStmt->execute([$ticketId]);
$ticket = $tStmt->fetch();

if (!$ticket) {
    http_response_code(404);
    $pageTitle = 'Tiket Tidak Ditemukan';
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-warning">Tiket bantuan tidak ditemukan.</div>';
    echo '<a href="' . e(base_url('support/index.php')) . '" class="btn btn-mist-soft btn-sm">Kembali ke Pusat Bantuan</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$isOwner       = ((int) $ticket['user_id'] === $currentUserId);
$actingAsAdmin = $isAdmin && !$isOwner;

if (!$isOwner && !$isAdmin) {
    http_response_code(403);
    $pageTitle = 'Akses Ditolak';
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-danger">Anda tidak memiliki akses ke tiket ini.</div>';
    echo '<a href="' . e(base_url('support/index.php')) . '" class="btn btn-mist-soft btn-sm">Kembali</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Tandai terbaca & ambil riwayat pesan
if ($actingAsAdmin) {
    $pdo->prepare("UPDATE support_messages SET is_read = 1 WHERE ticket_id = ? AND sender_type = 'user' AND is_read = 0")
        ->execute([$ticketId]);
} else {
    $pdo->prepare("UPDATE support_messages SET is_read = 1 WHERE ticket_id = ? AND sender_type IN ('admin','ai') AND is_read = 0")
        ->execute([$ticketId]);
}

$mStmt = $pdo->prepare(
    "SELECT sm.id, sm.sender_type, sm.sender_id, sm.message, sm.attachment, sm.created_at, u.nama AS sender_name
     FROM support_messages sm
     LEFT JOIN users u ON u.id = sm.sender_id
     WHERE sm.ticket_id = ?
     ORDER BY sm.id ASC
     LIMIT 250"
);
$mStmt->execute([$ticketId]);
$initialMessages = $mStmt->fetchAll();

// Hitung jumlah pesan yang sudah dikirim user di tiket ini
$userMsgCount = 0;
foreach ($initialMessages as $im) {
    if (($im['sender_type'] ?? '') === 'user') {
        $userMsgCount++;
    }
}
// Tombol eskalasi hanya muncul jika user sudah minimal 2x chat dengan CS AI
$canShowEscalateInitial = ($ticket['status'] === 'ai' && $userMsgCount >= 2);

$ticketCode = '#CS-' . str_pad((string) $ticket['id'], 4, '0', STR_PAD_LEFT);
$backUrl    = $actingAsAdmin ? base_url('admin/support.php') : base_url('support/index.php');
$statusLabels = [
    'ai'            => 'Ditangani CS AI',
    'waiting_admin' => 'Menunggu CS Manusia',
    'admin_active'  => 'Terhubung CS Admin',
    'closed'        => 'Percakapan Ditutup',
];
$curStatusLabel = $statusLabels[$ticket['status']] ?? $ticket['status'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($ticketCode) ?> - Layanan CS Lost &amp; Found</title>
    <link rel="icon" type="image/png" href="<?= e(base_url('assets/favicon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        :root {
            --mist-sky: #B9D8FF;
            --mist-lavender: #D8C5FF;
            --mist-mint: #D8F8E7;
            --mist-grey: #E6E9F0;
            --mist-ink: #3E4362;
            --mist-muted: #6C7393;
            --mist-canvas: #F5F7FB;
            --mist-accent: #4E7AD1;
            --mist-accent-hover: #3D66BA;
        }
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--mist-canvas);
            background-image:
                radial-gradient(at 0% 0%, rgba(185, 216, 255, 0.35) 0px, transparent 50%),
                radial-gradient(at 100% 10%, rgba(216, 197, 255, 0.30) 0px, transparent 45%),
                radial-gradient(at 15% 90%, rgba(216, 248, 231, 0.35) 0px, transparent 45%);
            color: var(--mist-ink);
            -webkit-font-smoothing: antialiased;
        }
        .cs-app {
            display: flex;
            flex-direction: column;
            height: 100vh;
            height: 100dvh;
            width: 100%;
            max-width: 780px;
            margin: 0 auto;
            background: rgba(248, 250, 254, 0.92);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            box-shadow: 0 18px 40px -12px rgba(62, 67, 98, 0.14);
            overflow: hidden;
        }
        @media (min-width: 768px) {
            body { padding: 1rem; }
            .cs-app {
                height: calc(100vh - 2rem);
                height: calc(100dvh - 2rem);
                border-radius: 1.5rem;
            }
        }
        .cs-topbar {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            padding: 0.75rem 1rem;
            background: rgba(255, 255, 255, 0.92);
            box-shadow: 0 4px 16px -10px rgba(62, 67, 98, 0.10);
            z-index: 10;
        }
        .cs-back-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 0.85rem;
            background: var(--mist-canvas);
            color: var(--mist-ink);
            text-decoration: none;
            flex-shrink: 0;
            transition: background 0.18s ease;
        }
        .cs-back-btn:hover { background: rgba(185, 216, 255, 0.55); color: var(--mist-ink); }
        .cs-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--mist-sky), var(--mist-mint));
            color: var(--mist-ink);
            font-weight: 700;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .btn-cs-close {
            background-color: #FCDFE4;
            color: #8C2D3E;
            border: none;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.76rem;
            padding: 0.35rem 0.85rem;
            transition: background-color 0.18s ease;
        }
        .btn-cs-close:hover { background-color: #F8C6CF; color: #722130; }
        .cs-ticket-bar {
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.86);
            box-shadow: 0 8px 20px -14px rgba(62, 67, 98, 0.12);
            padding: 0.5rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            font-size: 0.78rem;
            z-index: 9;
        }
        .cs-messages {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 1rem 1rem 1.1rem;
            -webkit-overflow-scrolling: touch;
        }
        .cs-bubble-row {
            display: flex;
            flex-direction: column;
            margin-bottom: 0.7rem;
        }
        .cs-bubble-row.is-mine { align-items: flex-end; }
        .cs-bubble-row.is-other { align-items: flex-start; }
        .cs-bubble-row.is-system { align-items: center; }
        .cs-bubble {
            width: fit-content;
            max-width: 78%;
            padding: 0.58rem 0.9rem;
            border-radius: 1.15rem;
            font-size: 0.9rem;
            line-height: 1.45;
            word-break: break-word;
        }
        .cs-text {
            white-space: pre-wrap;
        }
        .cs-bubble-row.is-mine .cs-bubble {
            background: var(--mist-accent);
            color: #ffffff;
            border-bottom-right-radius: 0.35rem;
            box-shadow: 0 6px 16px -8px rgba(78, 122, 209, 0.45);
        }
        .cs-bubble-row.is-other .cs-bubble {
            background: #ffffff;
            color: var(--mist-ink);
            border: none;
            border-bottom-left-radius: 0.35rem;
            box-shadow: 0 6px 18px -10px rgba(62, 67, 98, 0.14);
        }
        .cs-bubble-row.is-ai .cs-bubble {
            background: rgba(216, 248, 231, 0.68);
            color: #1F5B42;
            border: none;
            box-shadow: 0 6px 18px -10px rgba(31, 91, 66, 0.14);
        }
        .cs-bubble-row.is-system .cs-bubble {
            max-width: 92%;
            background: rgba(185, 216, 255, 0.30);
            color: var(--mist-ink);
            font-size: 0.76rem;
            text-align: center;
            border-radius: 0.9rem;
            padding: 0.45rem 0.85rem;
        }
        .cs-bubble-row.is-sending .cs-bubble { opacity: 0.7; }
        .cs-meta {
            font-size: 0.7rem;
            color: var(--mist-muted);
            margin-top: 0.22rem;
            padding: 0 0.25rem;
        }
        .cs-escalate-bar {
            flex-shrink: 0;
            background: rgba(216, 197, 255, 0.30);
            color: var(--mist-ink);
            padding: 0.5rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            font-size: 0.78rem;
        }
        .cs-composer {
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 -6px 20px -14px rgba(62, 67, 98, 0.14);
            padding: 0.55rem 0.9rem calc(0.65rem + env(safe-area-inset-bottom, 0px));
        }
        .cs-input-row {
            display: flex;
            align-items: flex-end;
            gap: 0.55rem;
        }
        .cs-textarea {
            flex: 1 1 auto;
            resize: none;
            border: 2px solid transparent;
            border-radius: 1.25rem;
            padding: 0.55rem 0.95rem;
            font-size: 0.9rem;
            line-height: 1.35;
            max-height: 96px;
            overflow-y: auto;
            background: #F0F3F8;
            color: var(--mist-ink);
            outline: none;
            transition: background 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .cs-textarea:focus {
            background: #ffffff;
            border-color: var(--mist-sky);
            box-shadow: 0 0 0 4px rgba(185, 216, 255, 0.35);
        }
        .cs-send-btn {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            border: none;
            background: var(--mist-accent);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 8px 18px -8px rgba(78, 122, 209, 0.55);
            transition: background 0.18s ease, opacity 0.18s ease, transform 0.15s ease;
        }
        .cs-send-btn:hover { background: var(--mist-accent-hover); transform: translateY(-1px); }
        .cs-send-btn:disabled { opacity: 0.55; }
        .cs-attach-btn {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: none;
            background: #F0F3F8;
            color: var(--mist-ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .cs-attach-btn:hover { background: var(--mist-sky); color: var(--mist-accent-hover); }
        .cs-media-preview {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.4rem 0.6rem;
            margin-bottom: 0.45rem;
            background: #F4F7FC;
            border-radius: 0.85rem;
            font-size: 0.78rem;
        }
        .cs-media-preview img {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }
        .cs-media-img {
            display: block;
            max-width: 220px;
            max-height: 240px;
            width: 100%;
            border-radius: 10px;
            object-fit: cover;
            cursor: pointer;
        }
        /* Overlay Lightbox Media dengan Bingkai & Tombol X */
        .media-lightbox {
            position: fixed;
            inset: 0;
            z-index: 2050;
            background: rgba(15, 23, 42, 0.72);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        .media-lightbox.is-open { display: flex; }
        .media-lightbox-frame {
            position: relative;
            background: #ffffff;
            padding: 2.55rem 0.65rem 0.65rem;
            border-radius: 1.1rem;
            box-shadow: 0 24px 60px -12px rgba(15, 23, 42, 0.45);
            max-width: min(92vw, 760px);
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .media-lightbox-close {
            position: absolute;
            top: 0.45rem;
            right: 0.55rem;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: none;
            background: #F0F3F8;
            color: var(--mist-ink);
            font-size: 1.15rem;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .media-lightbox-close:hover { background: #FCDFE4; color: #8C2D3E; }
        .media-lightbox-img {
            display: block;
            max-width: 100%;
            max-height: calc(88vh - 3.3rem);
            border-radius: 0.7rem;
            object-fit: contain;
        }
        .star-btn {
            border: none;
            background: transparent;
            font-size: 1.5rem;
            color: #cbd5e1;
            cursor: pointer;
            padding: 0 0.15rem;
        }
        .star-btn.active, .star-btn:hover { color: #f59e0b; }
    </style>
</head>
<body>
    <div class="cs-app">
        <!-- 1. Topbar Static -->
        <header class="cs-topbar">
            <a href="<?= e($backUrl) ?>" class="cs-back-btn" aria-label="Kembali">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
            </a>
            <div class="cs-avatar" aria-hidden="true"><?= $actingAsAdmin ? 'USR' : 'CS' ?></div>
            <div class="flex-grow-1 min-w-0">
                <div class="fw-bold text-truncate" style="font-size: 0.93rem; line-height: 1.2;">
                    <?= $actingAsAdmin ? e($ticket['user_name']) : 'Layanan CS Lost & Found' ?>
                </div>
                <div class="small text-muted" style="font-size: 0.74rem;">
                    <span id="csStatusLabel"><?= e($curStatusLabel) ?></span>
                </div>
            </div>
            <?php if ($ticket['status'] !== 'closed'): ?>
                <button type="button" id="csCloseBtn" class="btn-cs-close">
                    Tutup Tiket
                </button>
            <?php endif; ?>
        </header>

        <!-- 2. Info Tiket Tipis Static -->
        <div class="cs-ticket-bar">
            <div class="text-truncate">
                <span class="badge bg-light text-dark border me-1"><?= e($ticketCode) ?></span>
                <strong><?= e($ticket['subject']) ?></strong>
                <span class="text-muted ms-1">(<?= e($ticket['category']) ?>)</span>
            </div>
            <?php if ($ticket['status'] !== 'closed'): ?>
                <span class="text-muted flex-shrink-0 d-none d-sm-inline" style="font-size: 0.72rem;">Auto-tutup 5 mnt idle</span>
            <?php endif; ?>
        </div>

        <!-- 3. Area Percakapan (Scrollable) -->
        <main id="csMessages" class="cs-messages" aria-live="polite">
            <?php foreach ($initialMessages as $m): ?>
                <?php
                $st = $m['sender_type'];
                if ($st === 'system') {
                    $rowClass = 'is-system';
                } elseif ($st === 'ai') {
                    $rowClass = 'is-other is-ai';
                } elseif ($st === 'admin') {
                    $rowClass = ($actingAsAdmin && (int) $m['sender_id'] === $currentUserId) ? 'is-mine' : 'is-other';
                } else {
                    $rowClass = (!$actingAsAdmin && (int) $m['sender_id'] === $currentUserId) ? 'is-mine' : 'is-other';
                }
                ?>
                <div class="cs-bubble-row <?= $rowClass ?>" data-msg-id="<?= (int) $m['id'] ?>">
                    <div class="cs-bubble">
                        <?php if (!empty($m['attachment'])): ?>
                            <a href="<?= e(base_url('uploads/' . $m['attachment'])) ?>" class="d-block js-media-lightbox <?= trim((string) $m['message']) !== '' ? 'mb-2' : '' ?>">
                                <img src="<?= e(base_url('uploads/' . $m['attachment'])) ?>" alt="Lampiran gambar" class="cs-media-img">
                            </a>
                        <?php endif; ?>
                        <?php if (trim((string) $m['message']) !== ''): ?>
                            <div class="cs-text"><?= e($m['message']) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($st !== 'system'): ?>
                        <div class="cs-meta">
                            <?php
                            if ($st === 'ai') {
                                echo 'CS AI (Asisten Virtual)';
                            } elseif ($st === 'admin') {
                                echo ($actingAsAdmin && (int) $m['sender_id'] === $currentUserId) ? 'Anda (CS Admin)' : e(($m['sender_name'] ?: 'CS') . ' (CS Admin)');
                            } else {
                                echo (!$actingAsAdmin && (int) $m['sender_id'] === $currentUserId) ? 'Anda' : e($m['sender_name'] ?: 'Pengguna');
                            }
                            ?>
                            &middot; <?= e(date('d/m H:i', strtotime($m['created_at']))) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </main>

        <!-- 4. Bar Eskalasi ke CS Manusia (muncul hanya setelah user mencoba chat CS AI dulu) -->
        <?php if (!$actingAsAdmin): ?>
            <div id="csEscalateBar" class="cs-escalate-bar <?= $canShowEscalateInitial ? '' : 'd-none' ?>">
                <span class="text-dark">Masalah belum terselesaikan oleh CS AI?</span>
                <button type="button" id="csEscalateBtn" class="btn btn-warning btn-sm py-1 px-2 fw-semibold" style="font-size: 0.75rem;">
                    Chat CS Manusia (Admin)
                </button>
            </div>
        <?php endif; ?>

        <!-- 5. Composer / Penutupan + Rating -->
        <footer class="cs-composer">
            <div id="csErrorAlert" class="alert alert-danger py-1 px-2 small d-none mb-2"></div>

            <div id="csClosedPanel" class="<?= $ticket['status'] === 'closed' ? '' : 'd-none' ?> text-center py-1">
                <div class="small text-muted mb-2">Percakapan ini telah ditutup.</div>
                <?php if (!$actingAsAdmin): ?>
                    <div id="csRatingBox" class="<?= $ticket['rating'] !== null ? 'd-none' : '' ?> mb-2">
                        <div class="small fw-semibold mb-1">Bagaimana pengalaman layanan CS kami?</div>
                        <div id="csStars">
                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                <button type="button" class="star-btn js-rate-star" data-star="<?= $s ?>" aria-label="Beri <?= $s ?> bintang">&#9733;</button>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div id="csRatingDone" class="small text-success fw-semibold <?= $ticket['rating'] !== null ? '' : 'd-none' ?> mb-2">
                        Terima kasih atas penilaian Anda (<?= (int) ($ticket['rating'] ?? 0) ?>/5 ★)
                    </div>
                    <a href="<?= e(base_url('support/index.php')) ?>" class="btn btn-primary btn-sm">Buat Tiket Bantuan Baru</a>
                <?php endif; ?>
            </div>

            <div id="csMediaPreview" class="cs-media-preview d-none">
                <img id="csMediaThumb" src="" alt="Pratinjau gambar">
                <div class="flex-grow-1 min-w-0">
                    <div id="csMediaName" class="fw-semibold text-truncate"></div>
                    <div class="text-muted" style="font-size: 0.7rem;">Siap dikirim (opsional tambah keterangan)</div>
                </div>
                <button type="button" id="csMediaClear" class="btn-close" aria-label="Batal pilih gambar"></button>
            </div>

            <form id="csForm" method="post" action="<?= e(base_url('support/api.php')) ?>" enctype="multipart/form-data" class="cs-input-row <?= $ticket['status'] === 'closed' ? 'd-none' : '' ?>">
                <?= csrfInput() ?>
                <input type="hidden" name="ticket_id" value="<?= (int) $ticketId ?>">
                <input type="file" id="csMediaInput" name="media" accept="image/jpeg,image/png,image/webp" class="d-none">
                <button type="button" id="csMediaBtn" class="cs-attach-btn" title="Kirim Gambar / Screenshot" aria-label="Kirim Gambar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                </button>
                <textarea id="csInput"
                          name="message"
                          rows="1"
                          maxlength="1000"
                          class="cs-textarea"
                          placeholder="<?= $actingAsAdmin ? 'Tulis balasan sebagai CS Admin...' : 'Tulis pertanyaan atau kendala Anda...' ?>"></textarea>
                <button type="submit" id="csSendBtn" class="cs-send-btn" aria-label="Kirim">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                </button>
            </form>
        </footer>
    </div>

    <div id="csMediaLightbox" class="media-lightbox" role="dialog" aria-modal="true" aria-label="Pratinjau gambar">
        <div class="media-lightbox-frame">
            <button type="button" id="csMediaLightboxClose" class="media-lightbox-close" aria-label="Tutup">&times;</button>
            <img id="csMediaLightboxImg" src="" alt="Pratinjau gambar" class="media-lightbox-img">
        </div>
    </div>

<script>
(function () {
    var box          = document.getElementById('csMessages');
    var form         = document.getElementById('csForm');
    var input        = document.getElementById('csInput');
    var sendBtn      = document.getElementById('csSendBtn');
    var errAlert     = document.getElementById('csErrorAlert');
    var statusLabel  = document.getElementById('csStatusLabel');
    var escalateBar  = document.getElementById('csEscalateBar');
    var escalateBtn  = document.getElementById('csEscalateBtn');
    var closeBtn     = document.getElementById('csCloseBtn');
    var closedPanel  = document.getElementById('csClosedPanel');
    var ratingBox    = document.getElementById('csRatingBox');
    var ratingDone   = document.getElementById('csRatingDone');
    var mediaInput   = document.getElementById('csMediaInput');
    var mediaBtn     = document.getElementById('csMediaBtn');
    var mediaPreview = document.getElementById('csMediaPreview');
    var mediaThumb   = document.getElementById('csMediaThumb');
    var mediaName    = document.getElementById('csMediaName');
    var mediaClear   = document.getElementById('csMediaClear');

    var ticketId        = <?= (int) $ticketId ?>;
    var ticketStatus    = <?= json_encode($ticket['status']) ?>;
    var csrfToken       = <?= json_encode(generateCsrfToken()) ?>;
    var apiUrl          = <?= json_encode(base_url('support/api.php')) ?>;
    var lastMsgId       = <?= !empty($initialMessages) ? (int) end($initialMessages)['id'] : 0 ?>;
    var userMsgCount    = <?= (int) $userMsgCount ?>;
    var escalateUnlocked = <?= $canShowEscalateInitial ? 'true' : 'false' ?>;
    var isFetching      = false;
    var pollTimer       = null;
    var selectedFile    = null;
    var previewObjUrl   = null;

    function clearSelectedMedia() {
        selectedFile = null;
        if (mediaInput) mediaInput.value = '';
        if (previewObjUrl) {
            URL.revokeObjectURL(previewObjUrl);
            previewObjUrl = null;
        }
        if (mediaPreview) mediaPreview.classList.add('d-none');
    }

    function scrollToBottom() {
        box.scrollTop = box.scrollHeight;
    }

    function autoResize() {
        input.style.height = 'auto';
        input.style.height = Math.min(input.scrollHeight, 96) + 'px';
    }

    function showError(msg) {
        if (!msg) {
            errAlert.classList.add('d-none');
            errAlert.textContent = '';
            return;
        }
        errAlert.textContent = msg;
        errAlert.classList.remove('d-none');
    }

    function applyStatusUI(newStatus, newLabel) {
        if (newStatus) ticketStatus = newStatus;
        if (newLabel && statusLabel) statusLabel.textContent = newLabel;

        if (escalateBar) {
            escalateBar.classList.toggle('d-none', !(ticketStatus === 'ai' && escalateUnlocked));
        }
        if (ticketStatus === 'closed') {
            if (form) form.classList.add('d-none');
            if (closeBtn) closeBtn.classList.add('d-none');
            if (closedPanel) closedPanel.classList.remove('d-none');
        }
    }

    function buildRow(msg, isTemp) {
        var row = document.createElement('div');
        var cls = 'cs-bubble-row ';
        if (msg.sender_type === 'system') {
            cls += 'is-system';
        } else if (msg.is_mine) {
            cls += 'is-mine';
        } else if (msg.sender_type === 'ai') {
            cls += 'is-other is-ai';
        } else {
            cls += 'is-other';
        }
        if (isTemp) cls += ' is-sending';
        row.className = cls;
        if (!isTemp && msg.id) row.setAttribute('data-msg-id', String(msg.id));

        var bubble = document.createElement('div');
        bubble.className = 'cs-bubble';
        if (msg.attachment_url) {
            var aImg = document.createElement('a');
            aImg.href = msg.attachment_url;
            aImg.className = 'd-block js-media-lightbox' + (msg.message ? ' mb-2' : '');
            var img = document.createElement('img');
            img.src = msg.attachment_url;
            img.alt = 'Lampiran gambar';
            img.className = 'cs-media-img';
            aImg.appendChild(img);
            bubble.appendChild(aImg);
        }
        if (msg.message) {
            var txtDiv = document.createElement('div');
            txtDiv.className = 'cs-text';
            txtDiv.textContent = msg.message;
            bubble.appendChild(txtDiv);
        }
        row.appendChild(bubble);

        if (msg.sender_type !== 'system') {
            var meta = document.createElement('div');
            meta.className = 'cs-meta';
            if (isTemp) {
                meta.textContent = 'Anda · Mengirim...';
            } else {
                var who = msg.is_mine ? 'Anda' : msg.sender_name;
                meta.textContent = who + ' · ' + msg.time_label + (msg.is_mine ? ' ✓' : '');
            }
            row.appendChild(meta);
        }
        return row;
    }

    function appendMessage(msg) {
        if (!msg || !msg.id) return;
        if (box.querySelector('[data-msg-id="' + msg.id + '"]')) return;

        var nearBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 120;
        box.appendChild(buildRow(msg, false));
        if (msg.id > lastMsgId) lastMsgId = msg.id;
        if (msg.is_mine || nearBottom) scrollToBottom();
    }

    function parseJsonResponse(res) {
        return res.text().then(function (raw) {
            var data = null;
            try { data = JSON.parse(raw); } catch (e) {
                throw new Error('Respons server tidak valid (HTTP ' + res.status + ').');
            }
            if (!res.ok || !data || !data.ok) {
                throw new Error((data && data.error) ? data.error : ('Gagal memproses (HTTP ' + res.status + ').'));
            }
            return data;
        });
    }

    function postAction(paramsObj) {
        var body = new URLSearchParams();
        body.append('csrf_token', csrfToken);
        body.append('ticket_id', String(ticketId));
        Object.keys(paramsObj).forEach(function (k) {
            body.append(k, String(paramsObj[k]));
        });
        return fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            body: body.toString()
        }).then(parseJsonResponse);
    }

    function schedulePoll() {
        if (pollTimer) clearTimeout(pollTimer);
        if (document.hidden || ticketStatus === 'closed') return;
        pollTimer = setTimeout(fetchUpdates, 1500);
    }

    function fetchUpdates() {
        if (isFetching || document.hidden || ticketStatus === 'closed') {
            schedulePoll();
            return;
        }
        isFetching = true;
        fetch(apiUrl + '?ticket_id=' + encodeURIComponent(ticketId) + '&after_id=' + encodeURIComponent(lastMsgId), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
        .then(parseJsonResponse)
        .then(function (data) {
            if (data.ticket_status) applyStatusUI(data.ticket_status, data.status_label);
            if (Array.isArray(data.messages)) data.messages.forEach(appendMessage);
        })
        .catch(function () {})
        .finally(function () {
            isFetching = false;
            schedulePoll();
        });
    }

    function sendMessage() {
        if (ticketStatus === 'closed') return;
        var text = input.value.trim();
        var file = selectedFile;
        if (!text && !file) return;

        showError('');
        var tempUrl = file ? URL.createObjectURL(file) : null;
        var tempRow = buildRow({ is_mine: true, sender_type: 'user', message: text, attachment_url: tempUrl }, true);
        box.appendChild(tempRow);

        var typingRow = null;
        if (ticketStatus === 'ai') {
            typingRow = document.createElement('div');
            typingRow.className = 'cs-bubble-row is-other is-ai is-sending';
            typingRow.innerHTML = '<div class="cs-bubble">CS AI sedang mengetik...</div>';
            box.appendChild(typingRow);
        }
        scrollToBottom();

        input.value = '';
        autoResize();
        if (file) clearSelectedMedia();
        sendBtn.disabled = true;

        var fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('ticket_id', String(ticketId));
        fd.append('action', 'send_message');
        fd.append('message', text);
        if (file) fd.append('media', file);

        fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            body: fd
        })
        .then(parseJsonResponse)
        .then(function (data) {
            if (tempUrl) URL.revokeObjectURL(tempUrl);
            if (typingRow && typingRow.parentNode) typingRow.remove();
            if (data.ticket_status) applyStatusUI(data.ticket_status, data.status_label);
            if (Array.isArray(data.messages) && data.messages.length > 0) {
                if (tempRow.parentNode) {
                    var first = buildRow(data.messages[0], false);
                    tempRow.parentNode.replaceChild(first, tempRow);
                    if (data.messages[0].id > lastMsgId) lastMsgId = data.messages[0].id;
                    for (var i = 1; i < data.messages.length; i++) {
                        appendMessage(data.messages[i]);
                    }
                } else {
                    data.messages.forEach(appendMessage);
                }
            }
            userMsgCount += 1;
            if (ticketStatus === 'ai' && (data.suggest_human || userMsgCount >= 2)) {
                escalateUnlocked = true;
                if (escalateBar) {
                    escalateBar.classList.remove('d-none');
                    escalateBar.style.background = '#fef3c7';
                }
            }
            scrollToBottom();
        })
        .catch(function (err) {
            if (tempUrl) URL.revokeObjectURL(tempUrl);
            if (typingRow && typingRow.parentNode) typingRow.remove();
            if (tempRow.parentNode) tempRow.remove();
            if (text && !input.value.trim()) {
                input.value = text;
                autoResize();
            }
            showError(err && err.message ? err.message : 'Gagal mengirim pesan.');
        })
        .finally(function () {
            sendBtn.disabled = false;
        });
    }

    if (mediaBtn && mediaInput) {
        mediaBtn.addEventListener('click', function () { mediaInput.click(); });
        mediaInput.addEventListener('change', function () {
            var f = mediaInput.files && mediaInput.files[0];
            if (!f) { clearSelectedMedia(); return; }
            if (f.size > 5 * 1024 * 1024) {
                showError('Ukuran gambar maksimal 5 MB.');
                clearSelectedMedia();
                return;
            }
            showError('');
            selectedFile = f;
            if (previewObjUrl) URL.revokeObjectURL(previewObjUrl);
            previewObjUrl = URL.createObjectURL(f);
            mediaThumb.src = previewObjUrl;
            mediaName.textContent = f.name;
            mediaPreview.classList.remove('d-none');
            input.focus();
        });
    }
    if (mediaClear) {
        mediaClear.addEventListener('click', clearSelectedMedia);
    }

    if (escalateBtn) {
        escalateBtn.addEventListener('click', function () {
            if (!confirm('Alihkan percakapan ini ke CS Manusia (Admin)?')) return;
            escalateBtn.disabled = true;
            showError('');
            postAction({ action: 'escalate' })
            .then(function (data) {
                applyStatusUI(data.ticket_status, data.status_label);
                if (Array.isArray(data.messages)) data.messages.forEach(appendMessage);
                scrollToBottom();
            })
            .catch(function (err) {
                showError(err && err.message ? err.message : 'Gagal mengalihkan ke CS Admin.');
                escalateBtn.disabled = false;
            });
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            if (!confirm('Tutup percakapan CS ini? Setelah ditutup, pesan baru tidak bisa dikirim.')) return;
            closeBtn.disabled = true;
            showError('');
            postAction({ action: 'close' })
            .then(function (data) {
                applyStatusUI(data.ticket_status, data.status_label);
                if (Array.isArray(data.messages)) data.messages.forEach(appendMessage);
                scrollToBottom();
            })
            .catch(function (err) {
                showError(err && err.message ? err.message : 'Gagal menutup tiket.');
                closeBtn.disabled = false;
            });
        });
    }

    document.querySelectorAll('.js-rate-star').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var val = parseInt(btn.getAttribute('data-star'), 10);
            postAction({ action: 'rate', rating: val })
            .then(function (data) {
                if (ratingBox) ratingBox.classList.add('d-none');
                if (ratingDone) {
                    ratingDone.textContent = 'Terima kasih atas penilaian Anda (' + data.rating + '/5 ★)';
                    ratingDone.classList.remove('d-none');
                }
            })
            .catch(function (err) {
                showError(err && err.message ? err.message : 'Gagal menyimpan rating.');
            });
        });
    });

    input.addEventListener('input', autoResize);
    input.addEventListener('keydown', function (e) {
        if (window.innerWidth >= 768 && e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendMessage();
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) fetchUpdates();
        else if (pollTimer) clearTimeout(pollTimer);
    });

    // Lightbox Overlay saat foto diklik
    var lb      = document.getElementById('csMediaLightbox');
    var lbImg   = document.getElementById('csMediaLightboxImg');
    var lbClose = document.getElementById('csMediaLightboxClose');

    function openLightbox(src) {
        if (!lb || !lbImg || !src) return;
        lbImg.src = src;
        lb.classList.add('is-open');
    }
    function closeLightbox() {
        if (!lb) return;
        lb.classList.remove('is-open');
        if (lbImg) lbImg.src = '';
    }

    box.addEventListener('click', function (e) {
        var link = e.target.closest('.js-media-lightbox');
        if (!link) return;
        e.preventDefault();
        openLightbox(link.getAttribute('href'));
    });
    if (lbClose) lbClose.addEventListener('click', closeLightbox);
    if (lb) {
        lb.addEventListener('click', function (e) {
            if (e.target === lb) closeLightbox();
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeLightbox();
    });

    scrollToBottom();
    schedulePoll();
})();
</script>
</body>
</html>
