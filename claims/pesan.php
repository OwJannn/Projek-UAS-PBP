<?php
require_once __DIR__ . '/../includes/init.php';
wajibLogin();

$currentUserId = (int) $_SESSION['user_id'];
$isAdmin       = (($_SESSION['role'] ?? '') === 'admin');
$claimId       = filter_input(INPUT_GET, 'claim_id', FILTER_VALIDATE_INT);

if (!$claimId) {
    http_response_code(404);
    $pageTitle = 'Chat Tidak Ditemukan';
    include __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-warning">Data klaim tidak ditemukan.</div>';
    echo '<a href="' . e(base_url('claims/my_claims.php')) . '" class="btn btn-mist-soft btn-sm">Kembali</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$stmt = $pdo->prepare(
    "SELECT c.id, c.item_id, c.user_id AS claimer_id, c.status AS claim_status, c.created_at AS claim_created_at,
            i.user_id AS reporter_id, i.title AS item_title, i.type AS item_type, i.status AS item_status, i.photo,
            cat.name AS category_name, loc.name AS location_name,
            claimer.nama AS claimer_name,
            reporter.nama AS reporter_name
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
    echo '<a href="' . e(base_url('claims/my_claims.php')) . '" class="btn btn-mist-soft btn-sm">Kembali</a>';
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
    echo '<a href="' . e(base_url('index.php')) . '" class="btn btn-mist-soft btn-sm">Ke Beranda</a>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$chatActive = ($claim['claim_status'] === 'approved');
$initialMessages = [];

if ($chatActive) {
    // Tandai pesan dari pihak lain sebagai sudah dibaca
    $markRead = $pdo->prepare(
        "UPDATE claim_messages
         SET is_read = 1
         WHERE claim_id = ? AND sender_id != ? AND is_read = 0"
    );
    $markRead->execute([$claimId, $currentUserId]);

    $msgStmt = $pdo->prepare(
        "SELECT cm.id, cm.sender_id, cm.message, cm.created_at,
                u.nama AS sender_name, u.role AS sender_role
         FROM claim_messages cm
         JOIN users u ON u.id = cm.sender_id
         WHERE cm.claim_id = ?
         ORDER BY cm.id ASC
         LIMIT 200"
    );
    $msgStmt->execute([$claimId]);
    $initialMessages = $msgStmt->fetchAll();
}

$pageTitle = 'Chat Serah Terima — ' . $claim['item_title'];
$backUrl = $isAdmin && !$isClaimer && !$isReporter
    ? base_url('admin/verify_claims.php?status=approved')
    : ($isClaimer ? base_url('claims/my_claims.php') : base_url('items/detail.php?id=' . (int) $claim['item_id']));

$quickReplies = [
    'Halo, kapan dan di mana kita bisa ketemuan?',
    'Bisa ketemuan di Pos Satpam kampus?',
    'Saya sudah di lokasi serah terima.',
    'Terima kasih, barang sudah diterima dengan baik!',
];

include __DIR__ . '/../includes/header.php';
?>

<style>
    .chat-box-messages {
        height: 380px;
        overflow-y: auto;
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 14px;
        padding: 1rem;
    }
    .chat-bubble-row {
        display: flex;
        flex-direction: column;
        margin-bottom: 0.75rem;
    }
    .chat-bubble-row.is-mine {
        align-items: flex-end;
    }
    .chat-bubble-row.is-other {
        align-items: flex-start;
    }
    .chat-bubble {
        max-width: 78%;
        padding: 0.65rem 0.9rem;
        border-radius: 14px;
        font-size: 0.93rem;
        line-height: 1.45;
        word-wrap: break-word;
        white-space: pre-wrap;
    }
    .chat-bubble-row.is-mine .chat-bubble {
        background: #1e3a5f;
        color: #ffffff;
        border-bottom-right-radius: 4px;
    }
    .chat-bubble-row.is-other .chat-bubble {
        background: #ffffff;
        color: #1e293b;
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-bottom-left-radius: 4px;
    }
    .chat-meta {
        font-size: 0.74rem;
        color: #64748b;
        margin-top: 0.25rem;
        padding: 0 0.25rem;
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 fw-bold mb-1">Chat Serah Terima</h1>
        <p class="text-muted small mb-0">Koordinasikan waktu dan titik temu serah terima barang di area kampus.</p>
    </div>
    <a href="<?= e($backUrl) ?>" class="btn btn-mist-soft btn-sm">&larr; Kembali</a>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm">
            <?php if (!empty($claim['photo'])): ?>
                <img src="<?= e(base_url('uploads/' . $claim['photo'])) ?>"
                     class="card-img-top item-card-img"
                     alt="<?= e($claim['item_title']) ?>">
            <?php endif; ?>
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <span class="badge <?= $claim['item_type'] === 'lost' ? 'bg-danger' : 'bg-success' ?>">
                        <?= $claim['item_type'] === 'lost' ? 'Hilang' : 'Ditemukan' ?>
                    </span>
                    <span class="badge bg-secondary"><?= e($claim['category_name']) ?></span>
                    <span class="badge bg-success">Klaim Disetujui</span>
                </div>
                <h2 class="h6 fw-bold mb-2"><?= e($claim['item_title']) ?></h2>
                <div class="small text-muted mb-3">
                    <div>Lokasi: <strong><?= e($claim['location_name']) ?></strong></div>
                    <div>Pelapor: <strong><?= e($claim['reporter_name']) ?></strong></div>
                    <div>Pengklaim: <strong><?= e($claim['claimer_name']) ?></strong></div>
                </div>
                <a href="<?= e(base_url('items/detail.php?id=' . (int) $claim['item_id'])) ?>"
                   class="btn btn-outline-primary btn-sm w-100">
                    Lihat Detail Barang
                </a>
            </div>
        </div>

        <div class="alert alert-info small mt-3 mb-0">
            <strong>Tips Serah Terima Aman:</strong><br>
            Usahakan bertemu di titik ramai kampus (Pos Satpam / Sekretariat) dan tunjukkan KTM atau identitas saat serah terima.
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-3 p-md-4">
                <?php if (!$chatActive): ?>
                    <div class="alert alert-warning mb-0">
                        Chat serah terima hanya tersedia setelah klaim berstatus <strong>Disetujui (approved)</strong> oleh admin.
                    </div>
                <?php else: ?>
                    <div id="chatMessages" class="chat-box-messages mb-3" aria-live="polite">
                        <?php if (empty($initialMessages)): ?>
                            <div id="chatEmptyState" class="text-center text-muted small py-5">
                                Belum ada pesan. Mulai percakapan untuk menentukan waktu &amp; lokasi serah terima.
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
                                    <div class="chat-bubble"><?= e($msg['message']) ?></div>
                                    <div class="chat-meta">
                                        <?= $isMine ? 'Anda' : e($msg['sender_name']) ?> (<?= e($roleLabel) ?>) &middot; <?= e(date('d/m H:i', strtotime($msg['created_at']))) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-wrap gap-1 mb-2">
                        <?php foreach ($quickReplies as $qr): ?>
                            <button type="button"
                                    class="btn btn-mist-soft btn-sm py-1 px-2 js-quick-reply"
                                    data-text="<?= e($qr) ?>">
                                <?= e($qr) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div id="chatErrorAlert" class="alert alert-danger py-2 small d-none mb-2"></div>

                    <form id="chatForm" class="d-flex gap-2 align-items-end">
                        <?= csrfInput() ?>
                        <input type="hidden" name="claim_id" value="<?= (int) $claimId ?>">
                        <textarea id="chatInput"
                                  name="message"
                                  rows="2"
                                  maxlength="1000"
                                  class="form-control"
                                  placeholder="Tulis pesan untuk koordinasi serah terima..."
                                  required></textarea>
                        <button type="submit" id="chatSendBtn" class="btn btn-primary px-3 flex-shrink-0">
                            Kirim
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($chatActive): ?>
<script>
(function () {
    var box       = document.getElementById('chatMessages');
    var form      = document.getElementById('chatForm');
    var input     = document.getElementById('chatInput');
    var sendBtn   = document.getElementById('chatSendBtn');
    var errAlert  = document.getElementById('chatErrorAlert');
    var claimId   = <?= (int) $claimId ?>;
    var apiUrl    = <?= json_encode(base_url('claims/pesan_api.php')) ?>;
    var lastMsgId = <?= !empty($initialMessages) ? (int) end($initialMessages)['id'] : 0 ?>;
    var isSending = false;

    function scrollToBottom() {
        box.scrollTop = box.scrollHeight;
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

    function appendMessage(msg) {
        if (!msg || !msg.id) return;
        if (box.querySelector('[data-msg-id="' + msg.id + '"]')) return;

        var emptyState = document.getElementById('chatEmptyState');
        if (emptyState) emptyState.remove();

        var row = document.createElement('div');
        row.className = 'chat-bubble-row ' + (msg.is_mine ? 'is-mine' : 'is-other');
        row.setAttribute('data-msg-id', String(msg.id));

        var bubble = document.createElement('div');
        bubble.className = 'chat-bubble';
        bubble.textContent = msg.message;

        var meta = document.createElement('div');
        meta.className = 'chat-meta';
        var who = msg.is_mine ? 'Anda' : msg.sender_name;
        meta.textContent = who + ' (' + msg.sender_role_label + ') · ' + msg.time_label;

        row.appendChild(bubble);
        row.appendChild(meta);
        box.appendChild(row);

        if (msg.id > lastMsgId) {
            lastMsgId = msg.id;
        }
        scrollToBottom();
    }

    function fetchNewMessages() {
        fetch(apiUrl + '?claim_id=' + encodeURIComponent(claimId) + '&after_id=' + encodeURIComponent(lastMsgId), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data && data.ok && Array.isArray(data.messages)) {
                data.messages.forEach(appendMessage);
            }
        })
        .catch(function () {
            // Abaikan sementara jika koneksi polling terputus
        });
    }

    document.querySelectorAll('.js-quick-reply').forEach(function (btn) {
        btn.addEventListener('click', function () {
            input.value = btn.getAttribute('data-text') || '';
            input.focus();
        });
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.dispatchEvent(new Event('submit', { cancelable: true }));
        }
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (isSending) return;

        var text = input.value.trim();
        if (!text) return;

        isSending = true;
        sendBtn.disabled = true;
        showError('');

        var formData = new FormData(form);
        fetch(apiUrl, {
            method: 'POST',
            body: formData
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (data && data.ok && data.message) {
                appendMessage(data.message);
                input.value = '';
            } else {
                showError((data && data.error) ? data.error : 'Gagal mengirim pesan.');
            }
        })
        .catch(function () {
            showError('Terjadi kesalahan jaringan saat mengirim pesan.');
        })
        .finally(function () {
            isSending = false;
            sendBtn.disabled = false;
            input.focus();
        });
    });

    scrollToBottom();
    setInterval(fetchNewMessages, 3500);
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
