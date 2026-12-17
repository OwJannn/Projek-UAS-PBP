<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/otp_service.php';
wajibLogin();

$currentUserId = (int) $_SESSION['user_id'];
$isAdmin       = (($_SESSION['role'] ?? '') === 'admin');
$claimId       = filter_input(INPUT_GET, 'claim_id', FILTER_VALIDATE_INT);

// =========================================================================
// MODE 1: KOTAK MASUK CHAT (jika tanpa ?claim_id=...)
// =========================================================================
if (!$claimId) {
    $pageTitle = 'Kotak Masuk Chat Serah Terima';

    $activeChats  = [];
    $pendingList  = [];
    $dbChatReady  = true;

    try {
        // Ambil semua ruang chat aktif (klaim approved)
        if ($isAdmin) {
            $sqlActive = "SELECT c.id AS claim_id, c.item_id, c.user_id AS claimer_id, c.reviewed_at, c.created_at,
                                 i.user_id AS reporter_id, i.title AS item_title, i.type AS item_type, i.photo,
                                 loc.name AS location_name,
                                 claimer.nama AS claimer_name,
                                 reporter.nama AS reporter_name,
                                 (SELECT cm.message FROM claim_messages cm WHERE cm.claim_id = c.id ORDER BY cm.id DESC LIMIT 1) AS last_message,
                                 (SELECT cm.created_at FROM claim_messages cm WHERE cm.claim_id = c.id ORDER BY cm.id DESC LIMIT 1) AS last_message_at,
                                 (SELECT COUNT(*) FROM claim_messages cm WHERE cm.claim_id = c.id AND cm.sender_id != ? AND cm.is_read = 0) AS unread_count
                          FROM claims c
                          JOIN items i ON i.id = c.item_id
                          JOIN locations loc ON loc.id = i.location_id
                          JOIN users claimer ON claimer.id = c.user_id
                          JOIN users reporter ON reporter.id = i.user_id
                          WHERE c.status = 'approved'
                          ORDER BY COALESCE(last_message_at, c.reviewed_at, c.created_at) DESC";
            $stmtActive = $pdo->prepare($sqlActive);
            $stmtActive->execute([$currentUserId]);
        } else {
            $sqlActive = "SELECT c.id AS claim_id, c.item_id, c.user_id AS claimer_id, c.reviewed_at, c.created_at,
                                 i.user_id AS reporter_id, i.title AS item_title, i.type AS item_type, i.photo,
                                 loc.name AS location_name,
                                 claimer.nama AS claimer_name,
                                 reporter.nama AS reporter_name,
                                 (SELECT cm.message FROM claim_messages cm WHERE cm.claim_id = c.id ORDER BY cm.id DESC LIMIT 1) AS last_message,
                                 (SELECT cm.created_at FROM claim_messages cm WHERE cm.claim_id = c.id ORDER BY cm.id DESC LIMIT 1) AS last_message_at,
                                 (SELECT COUNT(*) FROM claim_messages cm WHERE cm.claim_id = c.id AND cm.sender_id != ? AND cm.is_read = 0) AS unread_count
                          FROM claims c
                          JOIN items i ON i.id = c.item_id
                          JOIN locations loc ON loc.id = i.location_id
                          JOIN users claimer ON claimer.id = c.user_id
                          JOIN users reporter ON reporter.id = i.user_id
                          WHERE c.status = 'approved'
                            AND (c.user_id = ? OR i.user_id = ?)
                          ORDER BY COALESCE(last_message_at, c.reviewed_at, c.created_at) DESC";
            $stmtActive = $pdo->prepare($sqlActive);
            $stmtActive->execute([$currentUserId, $currentUserId, $currentUserId]);
        }
        $activeChats = $stmtActive->fetchAll();

        // Ambil klaim yang masih menunggu verifikasi agar user tahu kenapa chat belum terbuka
        $sqlPending = "SELECT c.id AS claim_id, c.item_id, c.user_id AS claimer_id, c.created_at,
                              i.user_id AS reporter_id, i.title AS item_title, i.type AS item_type,
                              claimer.nama AS claimer_name, reporter.nama AS reporter_name
                       FROM claims c
                       JOIN items i ON i.id = c.item_id
                       JOIN users claimer ON claimer.id = c.user_id
                       JOIN users reporter ON reporter.id = i.user_id
                       WHERE c.status = 'pending'
                         AND (c.user_id = ? OR i.user_id = ?)
                       ORDER BY c.created_at DESC
                       LIMIT 10";
        $stmtPending = $pdo->prepare($sqlPending);
        $stmtPending->execute([$currentUserId, $currentUserId]);
        $pendingList = $stmtPending->fetchAll();
    } catch (PDOException $e) {
        $dbChatReady = false;
    }

    include __DIR__ . '/../includes/header.php';
    ?>

    <style>
        .chat-inbox-wrap { padding-bottom: 5.5rem; }
        @media (min-width: 992px) { .chat-inbox-wrap { padding-bottom: 1rem; } }
        .chat-step-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            font-size: 0.78rem;
            font-weight: 700;
            background: rgba(30, 58, 95, 0.12);
            color: #1e3a5f;
            flex-shrink: 0;
        }
        .chat-room-card {
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .chat-room-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08) !important;
        }
        .chat-thumb {
            width: 56px;
            height: 56px;
            object-fit: cover;
            border-radius: 12px;
            flex-shrink: 0;
            background: #e2e8f0;
        }
    </style>

    <div class="chat-inbox-wrap">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h1 class="h3 fw-bold mb-1">Chat Serah Terima</h1>
                <p class="text-muted small mb-0">Semua percakapan koordinasi serah terima barang antara pelapor &amp; pengklaim.</p>
            </div>
            <a href="<?= e(base_url('claims/my_claims.php')) ?>" class="btn btn-mist-soft btn-sm">Lihat Riwayat Klaim</a>
        </div>

        <!-- Panduan Alur 3 Langkah -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3 p-md-4">
                <div class="small fw-bold text-uppercase text-muted mb-2" style="letter-spacing: 0.04em;">Alur Chat Serah Terima</div>
                <div class="row g-2 g-md-3 small">
                    <div class="col-12 col-md-4 d-flex align-items-start gap-2">
                        <span class="chat-step-pill">1</span>
                        <div>
                            <div class="fw-semibold">Ajukan Klaim</div>
                            <div class="text-muted">Buka detail barang &amp; jawab pertanyaan verifikasi.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-start gap-2">
                        <span class="chat-step-pill">2</span>
                        <div>
                            <div class="fw-semibold">Verifikasi Admin</div>
                            <div class="text-muted">Admin mencocokkan jawaban &amp; menyetujui klaim.</div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-start gap-2">
                        <span class="chat-step-pill">3</span>
                        <div>
                            <div class="fw-semibold">Chat Otomatis Terbuka</div>
                            <div class="text-muted">Janjian waktu &amp; titik serah terima di sini.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!$dbChatReady): ?>
            <div class="alert alert-warning">
                Tabel <code>claim_messages</code> belum tersedia. Jalankan file migrasi <code>database/004_claim_messages.sql</code> terlebih dahulu.
            </div>
        <?php else: ?>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0">Percakapan Aktif (<?= count($activeChats) ?>)</h2>
            </div>

            <?php if (empty($activeChats)): ?>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body text-center py-5 px-3">
                        <p class="fw-semibold mb-1">Belum ada ruang chat yang aktif</p>
                        <p class="text-muted small mb-3">
                            Ruang chat otomatis muncul di sini begitu ada klaim (milik Anda atau pada barang laporan Anda) yang <strong>disetujui admin</strong>.
                        </p>
                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <a href="<?= e(base_url('items/index.php')) ?>" class="btn btn-primary btn-sm">Cari Barang</a>
                            <a href="<?= e(base_url('claims/my_claims.php')) ?>" class="btn btn-mist-soft btn-sm">Cek Status Klaim</a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="d-flex flex-column gap-2 mb-4">
                    <?php foreach ($activeChats as $chat): ?>
                        <?php
                        $isMineClaimer  = ((int) $chat['claimer_id'] === $currentUserId);
                        $isMineReporter = ((int) $chat['reporter_id'] === $currentUserId);
                        if ($isMineReporter) {
                            $myRoleBadge = 'Anda: Pelapor';
                            $partnerName = $chat['claimer_name'] . ' (Pengklaim)';
                        } elseif ($isMineClaimer) {
                            $myRoleBadge = 'Anda: Pengklaim';
                            $partnerName = $chat['reporter_name'] . ' (Pelapor)';
                        } else {
                            $myRoleBadge = 'Pantauan Admin';
                            $partnerName = $chat['reporter_name'] . ' ↔ ' . $chat['claimer_name'];
                        }
                        $unread = (int) ($chat['unread_count'] ?? 0);
                        $lastMsg = trim((string) ($chat['last_message'] ?? ''));
                        $lastTime = $chat['last_message_at'] ?: ($chat['reviewed_at'] ?: $chat['created_at']);
                        ?>
                        <a href="<?= e(base_url('claims/pesan.php?claim_id=' . (int) $chat['claim_id'])) ?>"
                           class="card border-0 shadow-sm text-decoration-none chat-room-card"
                           style="color: inherit;">
                            <div class="card-body p-3 d-flex align-items-center gap-3">
                                <?php if (!empty($chat['photo'])): ?>
                                    <img src="<?= e(base_url('uploads/' . $chat['photo'])) ?>"
                                         alt="<?= e($chat['item_title']) ?>"
                                         class="chat-thumb">
                                <?php else: ?>
                                    <div class="chat-thumb d-flex align-items-center justify-content-center text-muted small">
                                        Foto
                                    </div>
                                <?php endif; ?>

                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                        <div class="fw-bold text-truncate"><?= e($chat['item_title']) ?></div>
                                        <span class="small text-muted flex-shrink-0">
                                            <?= e(date('d/m H:i', strtotime($lastTime))) ?>
                                        </span>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                        <span class="badge bg-light text-dark border"><?= e($myRoleBadge) ?></span>
                                        <span class="small text-muted text-truncate"><?= e($partnerName) ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <div class="small text-muted text-truncate">
                                            <?php if ($lastMsg !== ''): ?>
                                                <?= e(function_exists('mb_strimwidth') ? mb_strimwidth($lastMsg, 0, 70, '...') : substr($lastMsg, 0, 70)) ?>
                                            <?php else: ?>
                                                <em>Belum ada pesan — ketuk untuk mulai koordinasi serah terima</em>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($unread > 0): ?>
                                            <span class="badge rounded-pill bg-danger flex-shrink-0"><?= $unread ?> baru</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($pendingList)): ?>
                <div class="mt-4">
                    <h2 class="h6 fw-bold mb-2">Menunggu Verifikasi Admin (<?= count($pendingList) ?>)</h2>
                    <p class="small text-muted mb-2">Chat untuk klaim berikut akan otomatis aktif setelah disetujui admin.</p>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($pendingList as $p): ?>
                            <div class="soft-panel p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate"><?= e($p['item_title']) ?></div>
                                    <div class="small text-muted">
                                        <?= ((int) $p['claimer_id'] === $currentUserId) ? 'Klaim Anda' : 'Klaim masuk dari ' . e($p['claimer_name']) ?>
                                        &middot; <?= e(date('d/m/Y H:i', strtotime($p['created_at']))) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-warning text-dark">Menunggu Verifikasi</span>
                                    <a href="<?= e(base_url('items/detail.php?id=' . (int) $p['item_id'])) ?>" class="btn btn-mist-soft btn-sm">Detail</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// =========================================================================
// MODE 2: RUANG CHAT SPESIFIK (?claim_id=X)
// =========================================================================
$stmt = $pdo->prepare(
    "SELECT c.id, c.item_id, c.user_id AS claimer_id, c.status AS claim_status, c.created_at AS claim_created_at,
            i.user_id AS reporter_id, i.title AS item_title, i.type AS item_type, i.status AS item_status, i.photo,
            cat.name AS category_name, loc.name AS location_name,
            claimer.nama AS claimer_name, claimer.email AS claimer_email,
            reporter.nama AS reporter_name, reporter.email AS reporter_email
     FROM claims c
     JOIN items i ON i.id = c.item_id
     JOIN categories cat ON cat.id = i.category_id
     JOIN locations loc ON loc.id = i.location_id
     JOIN users claimer ON claimer.id = c.user_id
     JOIN users reporter ON reporter.id = i.user_id
     WHERE c.id = ?
     LIMIT 1"
);
$stmt->execute([$claimId]);
$claim = $stmt->fetch();

if (!$claim) {
    http_response_code(404);
    $pageTitle = 'Chat Tidak Ditemukan';
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-warning">Data klaim tidak ditemukan.</div>';
    echo '<a href="' . e(base_url('claims/pesan.php')) . '" class="btn btn-mist-soft btn-sm">Ke Kotak Masuk Chat</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$isClaimer  = ((int) $claim['claimer_id'] === $currentUserId);
$isReporter = ((int) $claim['reporter_id'] === $currentUserId);

if (!$isClaimer && !$isReporter && !$isAdmin) {
    http_response_code(403);
    $pageTitle = 'Akses Ditolak';
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-danger">Anda tidak memiliki izin untuk mengakses ruang chat ini.</div>';
    echo '<a href="' . e(base_url('claims/pesan.php')) . '" class="btn btn-mist-soft btn-sm">Ke Kotak Masuk Chat</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$chatActive      = ($claim['claim_status'] === 'approved');
$isHandoverDone  = ($claim['item_status'] === 'closed');

// Proses Konfirmasi Serah Terima Selesai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_handover') {
    verifyCsrfToken();
    if ($chatActive && !$isHandoverDone) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE items SET status = 'closed' WHERE id = ?")
                ->execute([(int) $claim['item_id']]);

            $actorName = $_SESSION['nama'] ?? 'Pengguna';
            $sysMsg    = '[Konfirmasi Serah Terima] ' . $actorName . ' menandai barang sudah diterima & serah terima selesai.';
            $pdo->prepare("INSERT INTO claim_messages (claim_id, sender_id, message, is_read) VALUES (?, ?, ?, 0)")
                ->execute([$claimId, $currentUserId, $sysMsg]);
            $pdo->commit();

            // Kirim email notifikasi singkat ke pihak lawan
            $targetEmail = $isReporter ? (string) ($claim['claimer_email'] ?? '') : (string) ($claim['reporter_email'] ?? '');
            $targetName  = $isReporter ? (string) $claim['claimer_name'] : (string) $claim['reporter_name'];
            if ($targetEmail !== '') {
                $safeTitle = htmlspecialchars((string) $claim['item_title'], ENT_QUOTES, 'UTF-8');
                $safeActor = htmlspecialchars((string) $actorName, ENT_QUOTES, 'UTF-8');
                sendNotificationEmail(
                    $targetEmail,
                    $targetName,
                    'Serah Terima Selesai: ' . (string) $claim['item_title'],
                    'Serah Terima Barang Dikonfirmasi Selesai',
                    '<p style="margin:0 0 10px;"><strong>' . $safeActor . '</strong> telah mengonfirmasi bahwa serah terima untuk barang <strong>' . $safeTitle . '</strong> sudah selesai.</p>'
                    . '<p style="margin:0;">Terima kasih telah menggunakan Lost &amp; Found Kampus.</p>',
                    'Lihat Riwayat Chat',
                    public_url('claims/pesan.php?claim_id=' . (int) $claimId)
                );
            }

            set_flash('success', 'Serah terima dikonfirmasi selesai! Status barang diperbarui menjadi Selesai.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal mengonfirmasi serah terima.');
        }
    }
    header('Location: ' . base_url('claims/pesan.php?claim_id=' . (int) $claimId));
    exit;
}

$initialMessages = [];

if ($chatActive) {
    try {
        $markRead = $pdo->prepare(
            "UPDATE claim_messages
             SET is_read = 1
             WHERE claim_id = ? AND sender_id != ? AND is_read = 0"
        );
        $markRead->execute([$claimId, $currentUserId]);

        $msgStmt = $pdo->prepare(
            "SELECT cm.id, cm.sender_id, cm.message, cm.attachment, cm.latitude, cm.longitude, cm.location_label, cm.created_at,
                    u.nama AS sender_name, u.role AS sender_role
             FROM claim_messages cm
             JOIN users u ON u.id = cm.sender_id
             WHERE cm.claim_id = ?
             ORDER BY cm.id ASC
             LIMIT 200"
        );
        $msgStmt->execute([$claimId]);
        $initialMessages = $msgStmt->fetchAll();
    } catch (PDOException $e) {
        $initialMessages = [];
    }
}

$partnerId = $isReporter
    ? (int) $claim['claimer_id']
    : ($isClaimer ? (int) $claim['reporter_id'] : 0);
$partnerName = $isReporter
    ? $claim['claimer_name']
    : ($isClaimer ? $claim['reporter_name'] : $claim['reporter_name'] . ' & ' . $claim['claimer_name']);
$partnerRole = $isReporter ? 'Pengklaim' : ($isClaimer ? 'Pelapor' : 'Pantauan Admin');
$partnerInitial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($partnerName, 0, 1))
    : strtoupper(substr($partnerName, 0, 1));

$pageTitle = 'Chat — ' . $claim['item_title'];
$quickReplies = [
    'Halo, kapan & di mana bisa ketemuan?',
    'Bisa di Pos Satpam kampus?',
    'Saya sudah di lokasi.',
    'Barang sudah diterima, terima kasih!',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> - Lost &amp; Found Kampus</title>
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
            --mist-surface: #FFFFFF;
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
        .chat-app {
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
            body {
                padding: 1rem;
            }
            .chat-app {
                height: calc(100vh - 2rem);
                height: calc(100dvh - 2rem);
                border-radius: 1.5rem;
            }
        }
        /* Topbar Chat (Serene Mist) */
        .chat-topbar {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            padding: 0.75rem 1rem;
            background: rgba(255, 255, 255, 0.92);
            box-shadow: 0 4px 16px -10px rgba(62, 67, 98, 0.10);
            z-index: 10;
        }
        .chat-back-btn {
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
        .chat-back-btn:hover {
            background: rgba(185, 216, 255, 0.55);
            color: var(--mist-ink);
        }
        .chat-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--mist-sky), var(--mist-lavender));
            color: var(--mist-ink);
            font-weight: 700;
            font-size: 0.92rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .chat-partner-name {
            font-weight: 700;
            font-size: 0.95rem;
            line-height: 1.25;
            color: var(--mist-ink);
        }
        .chat-partner-sub {
            font-size: 0.75rem;
            color: var(--mist-muted);
            display: flex;
            align-items: center;
            gap: 0.35rem;
        }
        .chat-online-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #22A06B;
            display: inline-block;
        }
        .chat-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 0.85rem;
            border: none;
            background: #FCDFE4;
            color: #8C2D3E !important;
            flex-shrink: 0;
            transition: background 0.18s ease;
        }
        .chat-icon-btn:hover {
            background: #F8C6CF;
        }

        /* Slim Static Item Card tepat di bawah topbar */
        .chat-item-banner {
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.86);
            padding: 0.55rem 1rem 0.65rem;
            box-shadow: 0 8px 20px -14px rgba(62, 67, 98, 0.12);
            z-index: 9;
        }
        .chat-item-card {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.45rem 0.7rem;
            border-radius: 1rem;
            background: var(--mist-canvas);
            border: none;
            text-decoration: none;
            color: inherit;
            transition: background 0.18s ease;
        }
        .chat-item-card:hover {
            background: rgba(185, 216, 255, 0.30);
            color: inherit;
        }
        .chat-item-thumb {
            width: 42px;
            height: 42px;
            border-radius: 0.7rem;
            object-fit: cover;
            flex-shrink: 0;
            background: linear-gradient(135deg, var(--mist-grey), rgba(185, 216, 255, 0.45));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 600;
            color: var(--mist-muted);
        }
        .chat-item-title {
            font-weight: 700;
            font-size: 0.86rem;
            line-height: 1.25;
            color: var(--mist-ink);
        }
        .chat-item-meta {
            font-size: 0.74rem;
            color: var(--mist-muted);
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin-top: 2px;
        }
        .chat-item-pill {
            font-size: 0.67rem;
            font-weight: 600;
            padding: 0.14rem 0.5rem;
            border-radius: 999px;
        }
        .chat-item-pill.is-lost {
            background: #FCDFE4;
            color: #8C2D3E;
        }
        .chat-item-pill.is-found {
            background: var(--mist-mint);
            color: #1F5B42;
        }
        .chat-item-detail-link {
            font-size: 0.76rem;
            font-weight: 600;
            color: var(--mist-accent);
            white-space: nowrap;
            flex-shrink: 0;
        }
        .chat-handover-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-top: 0.5rem;
            padding: 0.45rem 0.7rem;
            border-radius: 0.9rem;
            background: rgba(216, 248, 231, 0.42);
        }
        .btn-handover-mint {
            background-color: var(--mist-mint);
            color: #1F5B42;
            border: none;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 0.35rem 0.9rem;
            transition: background-color 0.18s ease;
        }
        .btn-handover-mint:hover {
            background-color: #C2F0D8;
            color: #174733;
        }

        /* Area Pesan (satu-satunya yang scroll) */
        .chat-messages-area {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 1rem 1rem 1.1rem;
            -webkit-overflow-scrolling: touch;
        }
        .chat-safety-tip {
            background: rgba(185, 216, 255, 0.28);
            color: var(--mist-ink);
            font-size: 0.75rem;
            line-height: 1.45;
            text-align: center;
            padding: 0.5rem 0.85rem;
            border-radius: 0.9rem;
            margin: 0 auto 0.95rem;
            max-width: 520px;
        }
        .chat-bubble-row {
            display: flex;
            flex-direction: column;
            margin-bottom: 0.7rem;
        }
        .chat-bubble-row.is-mine {
            align-items: flex-end;
        }
        .chat-bubble-row.is-other {
            align-items: flex-start;
        }
        .chat-bubble {
            width: fit-content;
            max-width: 78%;
            padding: 0.58rem 0.9rem;
            border-radius: 1.15rem;
            font-size: 0.9rem;
            line-height: 1.45;
            word-break: break-word;
        }
        .chat-text {
            white-space: pre-wrap;
        }
        .chat-bubble-row.is-mine .chat-bubble {
            background: var(--mist-accent);
            color: #ffffff;
            border-bottom-right-radius: 0.35rem;
            box-shadow: 0 6px 16px -8px rgba(78, 122, 209, 0.45);
        }
        .chat-bubble-row.is-other .chat-bubble {
            background: #ffffff;
            color: var(--mist-ink);
            border: none;
            border-bottom-left-radius: 0.35rem;
            box-shadow: 0 6px 18px -10px rgba(62, 67, 98, 0.14);
        }
        .chat-bubble-row.is-sending .chat-bubble {
            opacity: 0.7;
        }
        .chat-meta {
            font-size: 0.7rem;
            color: var(--mist-muted);
            margin-top: 0.22rem;
            padding: 0 0.25rem;
        }

        /* Composer bawah statis */
        .chat-composer-wrap {
            flex-shrink: 0;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 -6px 20px -14px rgba(62, 67, 98, 0.14);
            padding: 0.55rem 0.9rem calc(0.65rem + env(safe-area-inset-bottom, 0px));
        }
        .chat-quick-bar {
            display: flex;
            gap: 0.4rem;
            overflow-x: auto;
            padding-bottom: 0.5rem;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .chat-quick-bar::-webkit-scrollbar {
            display: none;
        }
        .chat-quick-chip {
            border: none;
            background: rgba(185, 216, 255, 0.35);
            color: var(--mist-ink);
            border-radius: 999px;
            padding: 0.28rem 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
            flex-shrink: 0;
            cursor: pointer;
            transition: background 0.18s ease;
        }
        .chat-quick-chip:hover {
            background: var(--mist-sky);
        }
        .chat-input-row {
            display: flex;
            align-items: flex-end;
            gap: 0.55rem;
        }
        .chat-textarea {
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
        .chat-textarea:focus {
            background: #ffffff;
            border-color: var(--mist-sky);
            box-shadow: 0 0 0 4px rgba(185, 216, 255, 0.35);
        }
        .chat-send-btn {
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
        .chat-send-btn:hover {
            background: var(--mist-accent-hover);
            transform: translateY(-1px);
        }
        .chat-send-btn:disabled {
            opacity: 0.55;
        }
        .chat-attach-btn {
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
        .chat-attach-btn:hover {
            background: var(--mist-sky);
            color: var(--mist-accent-hover);
        }
        .chat-media-preview {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.4rem 0.6rem;
            margin-bottom: 0.45rem;
            background: #F4F7FC;
            border-radius: 0.85rem;
            font-size: 0.78rem;
        }
        .chat-media-preview img {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }
        .chat-media-img {
            display: block;
            max-width: 220px;
            max-height: 240px;
            width: 100%;
            border-radius: 10px;
            object-fit: cover;
            cursor: pointer;
        }
        .chat-loc-card {
            display: block;
            padding: 0.55rem 0.7rem;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.25);
            text-decoration: none;
            color: inherit;
            min-width: 195px;
        }
        .chat-bubble-row.is-other .chat-loc-card {
            background: #F4F7FC;
            border-color: rgba(78, 122, 209, 0.22);
            color: var(--mist-ink);
        }
        .chat-loc-title {
            font-weight: 700;
            font-size: 0.82rem;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        .chat-loc-sub {
            font-size: 0.72rem;
            opacity: 0.85;
            margin-top: 2px;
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
        .media-lightbox.is-open {
            display: flex;
        }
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
        .media-lightbox-close:hover {
            background: #FCDFE4;
            color: #8C2D3E;
        }
        .media-lightbox-img {
            display: block;
            max-width: 100%;
            max-height: calc(88vh - 3.3rem);
            border-radius: 0.7rem;
            object-fit: contain;
        }
    </style>
</head>
<body>
    <div class="chat-app">
        <!-- 1. Topbar Chat (Static) -->
        <header class="chat-topbar">
            <a href="<?= e(base_url('claims/pesan.php')) ?>" class="chat-back-btn" aria-label="Kembali ke Kotak Masuk" title="Kembali">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>
            </a>
            <div class="chat-avatar" aria-hidden="true"><?= e($partnerInitial) ?></div>
            <div class="flex-grow-1 min-w-0">
                <div class="chat-partner-name text-truncate"><?= e($partnerName) ?></div>
                <div class="chat-partner-sub">
                    <span><?= e($partnerRole) ?></span>
                    <?php if ($chatActive): ?>
                        <span>&middot;</span>
                        <span class="chat-online-dot" aria-hidden="true"></span>
                        <span>Aktif</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($partnerId > 0 && $partnerId !== $currentUserId): ?>
                <button type="button"
                        class="chat-icon-btn text-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#reportPartnerModal"
                        title="Laporkan Pengguna"
                        aria-label="Laporkan Pengguna">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                </button>
            <?php endif; ?>
        </header>

        <!-- 2. Card Barang Tipis (Static, tidak ikut scroll) -->
        <div class="chat-item-banner">
            <a href="<?= e(base_url('items/detail.php?id=' . (int) $claim['item_id'])) ?>" class="chat-item-card" title="Lihat detail barang">
                <?php if (!empty($claim['photo'])): ?>
                    <img src="<?= e(base_url('uploads/' . $claim['photo'])) ?>"
                         alt="<?= e($claim['item_title']) ?>"
                         class="chat-item-thumb">
                <?php else: ?>
                    <div class="chat-item-thumb">Foto</div>
                <?php endif; ?>
                <div class="flex-grow-1 min-w-0">
                    <div class="chat-item-title text-truncate"><?= e($claim['item_title']) ?></div>
                    <div class="chat-item-meta text-truncate">
                        <span class="chat-item-pill <?= $claim['item_type'] === 'lost' ? 'is-lost' : 'is-found' ?>">
                            <?= $claim['item_type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                        </span>
                        <span class="text-truncate"><?= e($claim['location_name']) ?></span>
                    </div>
                </div>
                <span class="chat-item-detail-link">Detail &rsaquo;</span>
            </a>

            <?php if ($chatActive): ?>
                <div class="chat-handover-bar">
                    <?php if ($isHandoverDone): ?>
                        <span class="badge rounded-pill px-3 py-2" style="background: var(--mist-mint); color: #1F5B42; font-size: 0.76rem;">
                            &#10003; Serah Terima Selesai
                        </span>
                        <span class="small" style="color: var(--mist-muted); font-size: 0.76rem;">Status barang sudah ditutup.</span>
                    <?php else: ?>
                        <span class="small" style="color: var(--mist-ink); font-size: 0.78rem;">Sudah bertemu &amp; serah terima barang?</span>
                        <form method="POST" action="" class="m-0"
                              onsubmit="return confirm('Konfirmasi bahwa barang sudah diterima dan serah terima selesai?');">
                            <?= csrfInput() ?>
                            <input type="hidden" name="action" value="confirm_handover">
                            <button type="submit" class="btn-handover-mint">
                                &#10003; Serah Terima Selesai
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- 3. Area Pesan (Scrollable) -->
        <main id="chatMessages" class="chat-messages-area" aria-live="polite">
            <?php if ($flash = get_flash()): ?>
                <div class="alert alert-<?= e($flash['type']) ?> py-2 px-3 small mb-2">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
            <?php if (!$chatActive): ?>
                <div class="alert alert-warning small m-2">
                    Chat serah terima hanya aktif setelah klaim berstatus <strong>Disetujui (approved)</strong> oleh admin.
                </div>
            <?php else: ?>
                <div class="chat-safety-tip">
                    Koordinasikan waktu &amp; tempat serah terima di area ramai kampus (Pos Satpam / Sekretariat) dan tunjukkan KTM.
                </div>

                <?php if (empty($initialMessages)): ?>
                    <div id="chatEmptyState" class="text-center text-muted small py-5 px-3">
                        Belum ada pesan. Mulai percakapan untuk janjian serah terima barang ini.
                    </div>
                <?php else: ?>
                    <?php foreach ($initialMessages as $msg): ?>
                        <?php
                        $senderId = (int) $msg['sender_id'];
                        $isMine   = ($senderId === $currentUserId);
                        if ($senderId === (int) $claim['reporter_id']) {
                            $roleLabel = 'Pelapor';
                        } elseif ($senderId === (int) $claim['claimer_id']) {
                            $roleLabel = 'Pengklaim';
                        } elseif (($msg['sender_role'] ?? '') === 'admin') {
                            $roleLabel = 'Admin';
                        } else {
                            $roleLabel = 'Pengguna';
                        }
                        ?>
                        <div class="chat-bubble-row <?= $isMine ? 'is-mine' : 'is-other' ?>" data-msg-id="<?= (int) $msg['id'] ?>">
                            <div class="chat-bubble">
                                <?php if (!empty($msg['attachment'])): ?>
                                    <a href="<?= e(base_url('uploads/' . $msg['attachment'])) ?>" class="d-block js-media-lightbox <?= ($msg['message'] !== '' || $msg['latitude'] !== null) ? 'mb-2' : '' ?>">
                                        <img src="<?= e(base_url('uploads/' . $msg['attachment'])) ?>" alt="Lampiran foto" class="chat-media-img">
                                    </a>
                                <?php endif; ?>
                                <?php if (isset($msg['latitude'], $msg['longitude']) && $msg['latitude'] !== null && $msg['longitude'] !== null): ?>
                                    <?php
                                    $mLat = (float) $msg['latitude'];
                                    $mLng = (float) $msg['longitude'];
                                    $mUrl = 'https://www.google.com/maps?q=' . rawurlencode($mLat . ',' . $mLng);
                                    $mLbl = !empty($msg['location_label']) ? $msg['location_label'] : 'Lokasi Serah Terima';
                                    ?>
                                    <a href="<?= e($mUrl) ?>" target="_blank" rel="noopener noreferrer" class="chat-loc-card <?= $msg['message'] !== '' ? 'mb-2' : '' ?>">
                                        <div class="chat-loc-title">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                            <span><?= e($mLbl) ?></span>
                                        </div>
                                        <div class="chat-loc-sub">
                                            <?= e(number_format($mLat, 5, '.', '')) ?>, <?= e(number_format($mLng, 5, '.', '')) ?> &middot; Buka Google Maps &rsaquo;
                                        </div>
                                    </a>
                                <?php endif; ?>
                                <?php if (trim((string) $msg['message']) !== ''): ?>
                                    <div class="chat-text"><?= e($msg['message']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="chat-meta">
                                <?= $isMine ? 'Anda' : e($msg['sender_name']) ?> (<?= e($roleLabel) ?>) &middot; <?= e(date('d/m H:i', strtotime($msg['created_at']))) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        </main>

        <!-- 4. Input Bar Bawah (Static) -->
        <?php if ($chatActive): ?>
            <footer class="chat-composer-wrap">
                <div class="chat-quick-bar" aria-label="Pesan cepat">
                    <?php foreach ($quickReplies as $qr): ?>
                        <button type="button" class="chat-quick-chip js-quick-reply" data-text="<?= e($qr) ?>">
                            <?= e($qr) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div id="chatErrorAlert" class="alert alert-danger py-1 px-2 small d-none mb-2"></div>

                <div id="chatMediaPreview" class="chat-media-preview d-none">
                    <img id="chatMediaThumb" src="" alt="Pratinjau foto">
                    <div class="flex-grow-1 min-w-0">
                        <div id="chatMediaName" class="fw-semibold text-truncate"></div>
                        <div class="text-muted" style="font-size: 0.7rem;">Siap dikirim (opsional tambah keterangan)</div>
                    </div>
                    <button type="button" id="chatMediaClear" class="btn-close" aria-label="Batal pilih foto"></button>
                </div>

                <form id="chatForm" method="post" action="<?= e(base_url('claims/pesan_api.php')) ?>" enctype="multipart/form-data" class="chat-input-row">
                    <?= csrfInput() ?>
                    <input type="hidden" name="claim_id" value="<?= (int) $claimId ?>">
                    <input type="file" id="chatMediaInput" name="media" accept="image/jpeg,image/png,image/webp" class="d-none">

                    <button type="button" id="chatMediaBtn" class="chat-attach-btn" title="Kirim Foto / Media" aria-label="Kirim Foto">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    </button>
                    <button type="button" id="chatLocBtn" class="chat-attach-btn" data-bs-toggle="modal" data-bs-target="#sharelocModal" title="Bagikan Lokasi (Shareloc)" aria-label="Bagikan Lokasi">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    </button>

                    <textarea id="chatInput"
                              name="message"
                              rows="1"
                              maxlength="1000"
                              class="chat-textarea"
                              placeholder="Tulis pesan..."></textarea>
                    <button type="submit" id="chatSendBtn" class="chat-send-btn" aria-label="Kirim pesan" title="Kirim">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                    </button>
                </form>
            </footer>
        <?php endif; ?>
    </div>

<?php if ($partnerId > 0 && $partnerId !== $currentUserId): ?>
<div class="modal fade" id="reportPartnerModal" tabindex="-1" aria-labelledby="reportPartnerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e(base_url('reports/submit.php')) ?>" class="modal-content">
            <?= csrfInput() ?>
            <input type="hidden" name="target_type" value="user">
            <input type="hidden" name="target_id" value="<?= (int) $partnerId ?>">
            <input type="hidden" name="redirect_to" value="<?= e('claims/pesan.php?claim_id=' . (int) $claimId) ?>">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="reportPartnerModalLabel">Laporkan Pengguna</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Laporkan <strong><?= e($partnerName) ?></strong> ke admin jika ada pelanggaran saat koordinasi serah terima.</p>
                <div class="mb-3">
                    <label for="reportPartnerReason" class="form-label small fw-semibold">Alasan</label>
                    <select id="reportPartnerReason" name="reason" class="form-select form-select-sm" required>
                        <option value="">-- Pilih alasan --</option>
                        <option value="Meminta uang tebusan / pemerasan">Meminta uang tebusan / pemerasan</option>
                        <option value="Kata kasar / pelecehan di chat">Kata kasar / pelecehan di chat</option>
                        <option value="Tidak kooperatif / mengingkari serah terima">Tidak kooperatif / mengingkari serah terima</option>
                        <option value="Indikasi penipuan">Indikasi penipuan</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
                <div class="mb-0">
                    <label for="reportPartnerDesc" class="form-label small fw-semibold">Keterangan</label>
                    <textarea id="reportPartnerDesc" name="description" rows="3" maxlength="1000" class="form-control form-control-sm" placeholder="Ceritakan kronologi singkat..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-mist-soft btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm">Kirim Laporan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($chatActive): ?>
<!-- Modal Shareloc -->
<div class="modal fade" id="sharelocModal" tabindex="-1" aria-labelledby="sharelocModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="sharelocModalLabel">Bagikan Lokasi Serah Terima (Shareloc)</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div id="sharelocStatus" class="alert alert-danger py-2 small d-none mb-3"></div>
                <button type="button" id="sharelocGpsBtn" class="btn btn-primary w-100 mb-3 d-flex align-items-center justify-content-center gap-2">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                    <span>Kirim Lokasi GPS Saya Sekarang</span>
                </button>

                <div class="small fw-semibold text-muted mb-2">Atau pilih titik serah terima aman di UNESA:</div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm text-start js-preset-loc"
                            data-lat="-7.311200" data-lng="112.728900" data-label="Pos Satpam Rektorat UNESA (Ketintang)">
                        📍 Pos Satpam Rektorat UNESA (Ketintang)
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm text-start js-preset-loc"
                            data-lat="-7.300500" data-lng="112.673200" data-label="Pos Satpam UNESA Lidah Wetan">
                        📍 Pos Satpam UNESA Lidah Wetan
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm text-start js-preset-loc"
                            data-lat="-7.311950" data-lng="112.727800" data-label="Perpustakaan Pusat UNESA">
                        📍 Perpustakaan Pusat UNESA
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm text-start js-preset-loc"
                            data-lat="-7.312600" data-lng="112.729400" data-label="Masjid Baitul Makmur UNESA">
                        📍 Masjid Baitul Makmur UNESA
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div id="mediaLightbox" class="media-lightbox" role="dialog" aria-modal="true" aria-label="Pratinjau foto">
    <div class="media-lightbox-frame">
        <button type="button" id="mediaLightboxClose" class="media-lightbox-close" aria-label="Tutup">&times;</button>
        <img id="mediaLightboxImg" src="" alt="Pratinjau foto" class="media-lightbox-img">
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php if ($chatActive): ?>
<script>
(function () {
    var box          = document.getElementById('chatMessages');
    var form         = document.getElementById('chatForm');
    var input        = document.getElementById('chatInput');
    var sendBtn      = document.getElementById('chatSendBtn');
    var errAlert     = document.getElementById('chatErrorAlert');
    var mediaInput   = document.getElementById('chatMediaInput');
    var mediaBtn     = document.getElementById('chatMediaBtn');
    var mediaPreview = document.getElementById('chatMediaPreview');
    var mediaThumb   = document.getElementById('chatMediaThumb');
    var mediaName    = document.getElementById('chatMediaName');
    var mediaClear   = document.getElementById('chatMediaClear');
    var gpsBtn       = document.getElementById('sharelocGpsBtn');
    var locStatus    = document.getElementById('sharelocStatus');
    var locModalEl   = document.getElementById('sharelocModal');

    var claimId    = <?= (int) $claimId ?>;
    var csrfToken  = <?= json_encode(generateCsrfToken()) ?>;
    var apiUrl     = <?= json_encode(base_url('claims/pesan_api.php')) ?>;
    var lastMsgId  = <?= !empty($initialMessages) ? (int) end($initialMessages)['id'] : 0 ?>;
    var isFetching = false;
    var pollTimer  = null;
    var tempSeq    = 0;
    var selectedFile = null;
    var previewObjUrl = null;

    function scrollToBottom() {
        box.scrollTop = box.scrollHeight;
    }

    function autoResizeInput() {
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

    function clearSelectedMedia() {
        selectedFile = null;
        mediaInput.value = '';
        if (previewObjUrl) {
            URL.revokeObjectURL(previewObjUrl);
            previewObjUrl = null;
        }
        mediaPreview.classList.add('d-none');
    }

    function buildBubbleRow(msg, isTemp) {
        var row = document.createElement('div');
        row.className = 'chat-bubble-row ' + (msg.is_mine ? 'is-mine' : 'is-other') + (isTemp ? ' is-sending' : '');
        if (!isTemp && msg.id) {
            row.setAttribute('data-msg-id', String(msg.id));
        }

        var bubble = document.createElement('div');
        bubble.className = 'chat-bubble';

        if (msg.attachment_url) {
            var aImg = document.createElement('a');
            aImg.href = msg.attachment_url;
            aImg.className = 'd-block js-media-lightbox' + ((msg.message || msg.latitude !== null && msg.latitude !== undefined) ? ' mb-2' : '');
            var img = document.createElement('img');
            img.src = msg.attachment_url;
            img.alt = 'Lampiran foto';
            img.className = 'chat-media-img';
            aImg.appendChild(img);
            bubble.appendChild(aImg);
        }

        if (msg.latitude !== null && msg.latitude !== undefined && msg.longitude !== null && msg.longitude !== undefined) {
            var latNum = Number(msg.latitude);
            var lngNum = Number(msg.longitude);
            var aLoc = document.createElement('a');
            aLoc.href = 'https://www.google.com/maps?q=' + encodeURIComponent(latNum + ',' + lngNum);
            aLoc.target = '_blank';
            aLoc.rel = 'noopener noreferrer';
            aLoc.className = 'chat-loc-card' + (msg.message ? ' mb-2' : '');

            var tDiv = document.createElement('div');
            tDiv.className = 'chat-loc-title';
            tDiv.textContent = '📍 ' + (msg.location_label || 'Lokasi Serah Terima');

            var sDiv = document.createElement('div');
            sDiv.className = 'chat-loc-sub';
            sDiv.textContent = latNum.toFixed(5) + ', ' + lngNum.toFixed(5) + ' · Buka Google Maps ›';

            aLoc.appendChild(tDiv);
            aLoc.appendChild(sDiv);
            bubble.appendChild(aLoc);
        }

        if (msg.message) {
            var txtDiv = document.createElement('div');
            txtDiv.className = 'chat-text';
            txtDiv.textContent = msg.message;
            bubble.appendChild(txtDiv);
        }

        var meta = document.createElement('div');
        meta.className = 'chat-meta';
        if (isTemp) {
            meta.textContent = 'Anda · Mengirim...';
        } else {
            var who = msg.is_mine ? 'Anda' : msg.sender_name;
            meta.textContent = who + ' (' + msg.sender_role_label + ') · ' + msg.time_label + (msg.is_mine ? ' ✓' : '');
        }

        row.appendChild(bubble);
        row.appendChild(meta);
        return row;
    }

    function appendMessage(msg) {
        if (!msg || !msg.id) return;
        if (box.querySelector('[data-msg-id="' + msg.id + '"]')) return;

        var emptyState = document.getElementById('chatEmptyState');
        if (emptyState) emptyState.remove();

        var nearBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 120;
        box.appendChild(buildBubbleRow(msg, false));

        if (msg.id > lastMsgId) {
            lastMsgId = msg.id;
        }
        if (msg.is_mine || nearBottom) {
            scrollToBottom();
        }
    }

    function parseJsonResponse(res) {
        return res.text().then(function (rawText) {
            var data = null;
            try {
                data = JSON.parse(rawText);
            } catch (e) {
                throw new Error('Respons server tidak valid (HTTP ' + res.status + ').');
            }
            if (!res.ok || !data || !data.ok) {
                throw new Error((data && data.error) ? data.error : ('Gagal memproses permintaan (HTTP ' + res.status + ').'));
            }
            return data;
        });
    }

    function scheduleNextPoll() {
        if (pollTimer) clearTimeout(pollTimer);
        if (document.hidden) return;
        pollTimer = setTimeout(fetchNewMessages, 1500);
    }

    function fetchNewMessages() {
        if (isFetching || document.hidden) {
            scheduleNextPoll();
            return;
        }
        isFetching = true;
        var url = apiUrl + '?claim_id=' + encodeURIComponent(claimId) + '&after_id=' + encodeURIComponent(lastMsgId);
        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
        .then(parseJsonResponse)
        .then(function (data) {
            if (Array.isArray(data.messages)) {
                data.messages.forEach(appendMessage);
            }
        })
        .catch(function () {})
        .finally(function () {
            isFetching = false;
            scheduleNextPoll();
        });
    }

    function sendPayload(opts) {
        var text     = (opts.message || '').trim();
        var file     = opts.file || null;
        var lat      = (opts.latitude !== undefined && opts.latitude !== null) ? opts.latitude : null;
        var lng      = (opts.longitude !== undefined && opts.longitude !== null) ? opts.longitude : null;
        var locLabel = opts.location_label || null;

        if (!text && !file && (lat === null || lng === null)) {
            input.focus();
            return;
        }

        showError('');
        var emptyState = document.getElementById('chatEmptyState');
        if (emptyState) emptyState.remove();

        tempSeq += 1;
        var tempUrl = file ? URL.createObjectURL(file) : null;
        var tempRow = buildBubbleRow({
            is_mine: true,
            message: text,
            attachment_url: tempUrl,
            latitude: lat,
            longitude: lng,
            location_label: locLabel
        }, true);
        tempRow.setAttribute('data-temp-id', String(tempSeq));
        box.appendChild(tempRow);
        scrollToBottom();

        if (!opts.keepInput) {
            input.value = '';
            autoResizeInput();
        }
        if (file) {
            clearSelectedMedia();
        }

        var fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('claim_id', String(claimId));
        fd.append('message', text);
        if (file) {
            fd.append('media', file);
        }
        if (lat !== null && lng !== null) {
            fd.append('latitude', String(lat));
            fd.append('longitude', String(lng));
            fd.append('location_label', locLabel || 'Lokasi Serah Terima');
        }

        sendBtn.disabled = true;
        fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            body: fd
        })
        .then(parseJsonResponse)
        .then(function (data) {
            if (tempUrl) URL.revokeObjectURL(tempUrl);
            if (data.message && data.message.id) {
                var confirmed = buildBubbleRow(data.message, false);
                if (tempRow.parentNode) {
                    tempRow.parentNode.replaceChild(confirmed, tempRow);
                } else {
                    appendMessage(data.message);
                }
                if (data.message.id > lastMsgId) {
                    lastMsgId = data.message.id;
                }
            } else {
                if (tempRow.parentNode) tempRow.remove();
                fetchNewMessages();
            }
        })
        .catch(function (err) {
            if (tempUrl) URL.revokeObjectURL(tempUrl);
            if (tempRow.parentNode) tempRow.remove();
            if (text && !input.value.trim()) {
                input.value = text;
                autoResizeInput();
            }
            showError(err && err.message ? err.message : 'Gagal mengirim pesan. Coba lagi.');
        })
        .finally(function () {
            sendBtn.disabled = false;
        });
    }

    function closeSharelocModal() {
        if (locModalEl && typeof bootstrap !== 'undefined') {
            var inst = bootstrap.Modal.getInstance(locModalEl);
            if (inst) inst.hide();
        }
    }

    mediaBtn.addEventListener('click', function () {
        mediaInput.click();
    });

    mediaInput.addEventListener('change', function () {
        var f = mediaInput.files && mediaInput.files[0];
        if (!f) {
            clearSelectedMedia();
            return;
        }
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

    mediaClear.addEventListener('click', clearSelectedMedia);

    if (gpsBtn) {
        gpsBtn.addEventListener('click', function () {
            locStatus.classList.add('d-none');
            if (!navigator.geolocation) {
                locStatus.textContent = 'Browser tidak mendukung GPS. Pilih titik lokasi kampus di bawah.';
                locStatus.classList.remove('d-none');
                return;
            }
            gpsBtn.disabled = true;
            var origHtml = gpsBtn.innerHTML;
            gpsBtn.textContent = 'Mengambil koordinat GPS...';
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    gpsBtn.disabled = false;
                    gpsBtn.innerHTML = origHtml;
                    closeSharelocModal();
                    sendPayload({
                        message: '',
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        location_label: 'Lokasi Saya Saat Ini',
                        keepInput: true
                    });
                },
                function () {
                    gpsBtn.disabled = false;
                    gpsBtn.innerHTML = origHtml;
                    locStatus.textContent = 'Izin GPS ditolak atau gagal. Silakan pilih titik serah terima kampus di bawah.';
                    locStatus.classList.remove('d-none');
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }

    document.querySelectorAll('.js-preset-loc').forEach(function (btn) {
        btn.addEventListener('click', function () {
            closeSharelocModal();
            sendPayload({
                message: '',
                latitude: parseFloat(btn.getAttribute('data-lat')),
                longitude: parseFloat(btn.getAttribute('data-lng')),
                location_label: btn.getAttribute('data-label') || 'Titik Serah Terima',
                keepInput: true
            });
        });
    });

    document.querySelectorAll('.js-quick-reply').forEach(function (btn) {
        btn.addEventListener('click', function () {
            input.value = btn.getAttribute('data-text') || '';
            autoResizeInput();
            input.focus();
        });
    });

    input.addEventListener('input', autoResizeInput);

    input.addEventListener('keydown', function (e) {
        if (window.innerWidth >= 768 && e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendPayload({ message: input.value, file: selectedFile });
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        sendPayload({ message: input.value, file: selectedFile });
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            fetchNewMessages();
        } else if (pollTimer) {
            clearTimeout(pollTimer);
        }
    });

    // Lightbox Overlay saat foto diklik
    var lb      = document.getElementById('mediaLightbox');
    var lbImg   = document.getElementById('mediaLightboxImg');
    var lbClose = document.getElementById('mediaLightboxClose');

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
    scheduleNextPoll();
})();
</script>
<?php endif; ?>
</body>
</html>
