<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/upload_helper.php';
wajibLogin();

// Wajib method POST agar aman dari serangan CSRF lewat tautan GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Method tidak diizinkan.');
}

verifyCsrfToken();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    die('ID barang tidak valid.');
}

$stmt = $pdo->prepare('SELECT id, user_id, photo FROM items WHERE id = ?');
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) {
    http_response_code(404);
    die('Data barang tidak ditemukan.');
}

// Cek otorisasi: hanya pemilik barang atau admin yang boleh menghapus
$isOwnerOrAdmin = ((int) $item['user_id'] === (int) $_SESSION['user_id'])
    || (($_SESSION['role'] ?? '') === 'admin');
if (!$isOwnerOrAdmin) {
    http_response_code(403);
    die('Akses ditolak: Anda tidak berhak menghapus postingan ini.');
}

// Hapus baris items (verification_questions, claims, claim_answers ikut terhapus lewat ON DELETE CASCADE)
$del = $pdo->prepare('DELETE FROM items WHERE id = ?');
$del->execute([$id]);

// Hapus file foto fisik di folder uploads/ jika ada
deleteItemPhoto($item['photo'], __DIR__ . '/../uploads');

set_flash('success', 'Postingan barang berhasil dihapus.');
header('Location: ' . base_url('items/index.php'));
exit;
