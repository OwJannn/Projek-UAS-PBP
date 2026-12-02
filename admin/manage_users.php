<?php
require_once __DIR__ . '/../includes/init.php';
wajibAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $newRole  = $_POST['role'] ?? '';

    if (!$targetId || !in_array($newRole, ['user', 'admin'], true)) {
        set_flash('danger', 'Permintaan perubahan role tidak valid.');
        header('Location: ' . base_url('admin/manage_users.php'));
        exit;
    }

    if ($targetId === (int) $_SESSION['user_id']) {
        set_flash('warning', 'Anda tidak dapat mengubah role akun sendiri yang sedang aktif.');
        header('Location: ' . base_url('admin/manage_users.php'));
        exit;
    }

    $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->execute([$newRole, $targetId]);

    if ($stmt->rowCount() > 0) {
        set_flash('success', 'Role pengguna berhasil diperbarui.');
    } else {
        set_flash('info', 'Tidak ada perubahan role pada pengguna tersebut.');
    }

    header('Location: ' . base_url('admin/manage_users.php'));
    exit;
}

$search = trim($_GET['q'] ?? '');
$roleFilter = $_GET['role'] ?? '';

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = "(u.nama LIKE ? OR u.email LIKE ? OR u.nim_nip LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (in_array($roleFilter, ['user', 'admin'], true)) {
    $conditions[] = "u.role = ?";
    $params[] = $roleFilter;
}

$whereSql = empty($conditions) ? '' : 'WHERE ' . implode(' AND ', $conditions);

$sql = "SELECT u.id, u.nama, u.email, u.nim_nip, u.role, u.created_at,
               (SELECT COUNT(*) FROM items i WHERE i.user_id = u.id) AS total_items,
               (SELECT COUNT(*) FROM claims c WHERE c.user_id = u.id) AS total_claims
        FROM users u
        $whereSql
        ORDER BY u.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Kelola Pengguna';
$adminHeading = 'Kelola Pengguna';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/_nav.php';
?>

<div class="card mb-4">
    <div class="card-body p-3 p-md-4">
        <form method="GET" action="<?= e(base_url('admin/manage_users.php')) ?>" class="row g-2 align-items-center">
            <div class="col-12 col-md-6">
                <input type="text" name="q" class="form-control"
                       placeholder="Cari nama, email, atau NIM/NIP..."
                       value="<?= e($search) ?>">
            </div>
            <div class="col-6 col-md-3">
                <select name="role" class="form-select">
                    <option value="">Semua Role</option>
                    <option value="user" <?= $roleFilter === 'user' ? 'selected' : '' ?>>User</option>
                    <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                </select>
            </div>
            <div class="col-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <?php if ($search !== '' || $roleFilter !== ''): ?>
                    <a href="<?= e(base_url('admin/manage_users.php')) ?>" class="btn btn-outline-secondary">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email &amp; NIM/NIP</th>
                    <th>Role</th>
                    <th>Aktivitas</th>
                    <th>Bergabung</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Tidak ada pengguna ditemukan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php $isSelf = ((int) $user['id'] === (int) $_SESSION['user_id']); ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= e($user['nama']) ?>
                                <?php if ($isSelf): ?>
                                    <span class="badge bg-primary ms-1">Anda</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="small"><?= e($user['email']) ?></div>
                                <div class="small text-muted"><?= e($user['nim_nip'] ?? '-') ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $user['role'] === 'admin' ? 'bg-warning' : 'bg-secondary' ?>">
                                    <?= e(ucfirst($user['role'])) ?>
                                </span>
                            </td>
                            <td class="small text-muted">
                                <?= (int) $user['total_items'] ?> laporan &middot; <?= (int) $user['total_claims'] ?> klaim
                            </td>
                            <td class="small text-muted">
                                <?= e(date('d/m/Y', strtotime($user['created_at']))) ?>
                            </td>
                            <td class="text-end">
                                <?php if ($isSelf): ?>
                                    <span class="small text-muted">-</span>
                                <?php else: ?>
                                    <?php $nextRole = $user['role'] === 'admin' ? 'user' : 'admin'; ?>
                                    <form method="POST" action="<?= e(base_url('admin/manage_users.php')) ?>" class="d-inline">
                                        <?= csrfInput() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                        <input type="hidden" name="role" value="<?= e($nextRole) ?>">
                                        <button type="submit"
                                                class="btn btn-sm <?= $nextRole === 'admin' ? 'btn-mist-soft' : 'btn-outline-secondary' ?>"
                                                onclick="return confirm('Ubah role <?= e($user['nama']) ?> menjadi <?= e($nextRole) ?>?');">
                                            <?= $nextRole === 'admin' ? 'Jadikan Admin' : 'Jadikan User' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
