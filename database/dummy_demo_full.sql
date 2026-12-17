-- Data Dummy Tambahan Lengkap untuk Screenshot Laporan UAS:
-- Mengisi: Pencocokan AI, Chat Serah Terima (Aktif), Pusat Bantuan CS AI, Klaim Pending, Dikembalikan, & Laporan Admin.
-- Jalankan SETELAH dummy_data.sql (aman untuk database yang sudah ada datanya).

SET @u_admin = (SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1);
SET @u_nadia = (SELECT id FROM users WHERE email = 'nadia.maharani@mhs.unesa.ac.id' LIMIT 1);
SET @u_rafi  = (SELECT id FROM users WHERE email = 'rafi.pratama@mhs.unesa.ac.id' LIMIT 1);
SET @u_dimas = (SELECT id FROM users WHERE email = 'dimas.wijaya@mhs.unesa.ac.id' LIMIT 1);

-- =========================================================================
-- 1. PENCOCOKAN AI: Laporan milik Admin yang cocok dengan Charger temuan Rafi
-- =========================================================================
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_admin, 1, 1, -7.31348000, 112.72815000, 'lost',
    'Charger Laptop Type-C 65W Putih Hilang',
    'Adaptor charger laptop USB-C 65W warna putih tertinggal di ruang kuliah Gedung A10 lantai 2 setelah praktikum sore. Kabel terikat velcro biru tua.',
    '2026-12-16 16:00:00',
    'Di bodi adaptor ada coretan spidol inisial R tipis.',
    'dummy_charger_laptop.jpg', 'open', '2026-12-16 17:10:00'
);
SET @item_admin_lost = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item_admin_lost, 'Warna pengikat kabel pada charger ini?', 'Biru tua'),
(@item_admin_lost, 'Di gedung mana charger ini terakhir dipakai?', 'Gedung A10');

-- =========================================================================
-- 2. CHAT SERAH TERIMA AKTIF + STATUS DIKEMBALIKAN (Admin klaim Tumbler Nadia)
-- =========================================================================
SET @item_tumbler = (SELECT id FROM items WHERE photo = 'dummy_tumbler.jpg' ORDER BY id DESC LIMIT 1);

INSERT INTO claims (item_id, user_id, status, reviewed_by, reviewed_at, created_at)
VALUES (@item_tumbler, @u_admin, 'approved', @u_admin, '2026-12-17 10:15:00', '2026-12-17 09:40:00');
SET @claim_approved = LAST_INSERT_ID();

INSERT INTO claim_answers (claim_id, question_id, answer)
SELECT @claim_approved, id, answer FROM verification_questions WHERE item_id = @item_tumbler;

UPDATE items SET status = 'returned' WHERE id = @item_tumbler;

INSERT INTO claim_logs (user_id, item_id, status_percobaan, waktu_percobaan)
VALUES (@u_admin, @item_tumbler, 'berhasil', '2026-12-17 10:15:00');

INSERT INTO claim_messages (claim_id, sender_id, message, is_read, created_at) VALUES
(@claim_approved, @u_admin, 'Halo Nadia, terima kasih sudah mengamankan tumbler saya. Kapan dan di mana kita bisa ketemuan?', 1, '2026-12-17 10:20:00'),
(@claim_approved, @u_nadia, 'Halo! Saya ada kuliah di Gedung A Ketintang sampai jam 12.00. Bisa ketemuan di Pos Satpam depan jam 12.15?', 1, '2026-12-17 10:24:00'),
(@claim_approved, @u_admin, 'Siap, bisa banget. Nanti saya tunggu di dekat Pos Satpam UNESA Ketintang jam 12.15 ya.', 1, '2026-12-17 10:26:00'),
(@claim_approved, @u_nadia, 'Oke siap, nanti jangan lupa bawa KTM ya buat konfirmasi singkat.', 0, '2026-12-17 10:28:00');

-- =========================================================================
-- 3. ANTREAN VERIFIKASI KLAIM PENDING (Rafi klaim Kunci Motor milik Dimas)
-- =========================================================================
SET @item_kunci = (SELECT id FROM items WHERE photo = 'dummy_kunci_motor.jpg' ORDER BY id DESC LIMIT 1);

INSERT INTO claims (item_id, user_id, status, created_at)
VALUES (@item_kunci, @u_rafi, 'pending', '2026-12-17 11:05:00');
SET @claim_pending = LAST_INSERT_ID();

INSERT INTO claim_answers (claim_id, question_id, answer)
SELECT @claim_pending, id, answer FROM verification_questions WHERE item_id = @item_kunci;

UPDATE items SET status = 'claim_pending' WHERE id = @item_kunci;

-- =========================================================================
-- 4. PUSAT BANTUAN & CS AI + ESKALASI ADMIN
-- =========================================================================
INSERT INTO support_tickets (user_id, category, subject, status, escalated_at, created_at, updated_at)
VALUES (
    @u_admin, 'Klaim & Verifikasi',
    'Klaim kunci motor saya belum diverifikasi admin',
    'waiting_admin', '2026-12-17 14:12:00', '2026-12-17 14:05:00', '2026-12-17 14:12:00'
);
SET @ticket1 = LAST_INSERT_ID();

INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, is_read, created_at) VALUES
(@ticket1, 'user', @u_admin, 'Halo CS, saya sudah mengajukan klaim barang namun statusnya masih menunggu verifikasi. Berapa lama prosesnya?', 1, '2026-12-17 14:05:00'),
(@ticket1, 'ai', NULL, 'Halo! Verifikasi klaim biasanya diproses admin kampus dalam 1x24 jam kerja setelah pencocokan jawaban verifikasi. Jika darurat, Anda dapat menekan tombol Eskalasi ke CS Manusia.', 1, '2026-12-17 14:05:10'),
(@ticket1, 'user', @u_admin, 'Baik, tolong bantu teruskan ke admin karena barangnya dibutuhkan sore ini.', 1, '2026-12-17 14:11:00'),
(@ticket1, 'system', NULL, 'Percakapan diteruskan ke antrean CS Admin. Mohon tunggu balasan dari petugas.', 1, '2026-12-17 14:12:00');

INSERT INTO support_tickets (user_id, category, subject, status, rating, closed_at, created_at, updated_at)
VALUES (
    @u_nadia, 'Panduan Penggunaan',
    'Cara membagikan kartu laporan ke Instagram Story',
    'closed', 5, '2026-12-17 13:30:00', '2026-12-17 13:20:00', '2026-12-17 13:30:00'
);
SET @ticket2 = LAST_INSERT_ID();

INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, is_read, created_at) VALUES
(@ticket2, 'user', @u_nadia, 'Bagaimana cara membuat poster 9:16 untuk dibagikan ke IG Story?', 1, '2026-12-17 13:20:00'),
(@ticket2, 'ai', NULL, 'Buka halaman Detail Barang lalu klik tombol Bagikan Kartu. Anda bisa langsung memilih Bagikan Gambar (untuk HP) atau Download PNG resolusi tinggi 1080x1920.', 1, '2026-12-17 13:20:08');

-- =========================================================================
-- 5. LAPORAN PELANGGARAN (Tab Laporan di Panel Admin)
-- =========================================================================
SET @item_tws = (SELECT id FROM items WHERE photo = 'dummy_tws.jpg' ORDER BY id DESC LIMIT 1);

INSERT INTO reports (reporter_id, target_type, target_id, reason, description, status, created_at)
VALUES (
    @u_nadia, 'item', @item_tws,
    'Informasi kurang lengkap',
    'Mohon dicek apakah warna case TWS putih polos atau ada goresan tertentu agar tidak tertukar dengan temuan lain.',
    'open', '2026-12-17 16:30:00'
);
