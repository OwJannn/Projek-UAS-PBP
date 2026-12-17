-- Data Dummy Realistis untuk Demo Lost & Found Kampus UNESA
-- Aman di-import pada database yang sudah memiliki data (menggunakan INSERT IGNORE & LAST_INSERT_ID).
-- Password akun dummy: password

INSERT IGNORE INTO categories (id, name) VALUES
(1, 'Elektronik'),
(2, 'Dokumen & Kartu'),
(3, 'Tas & Dompet'),
(4, 'Kunci'),
(5, 'Lainnya');

INSERT IGNORE INTO locations (id, name) VALUES
(1, 'Gedung A'),
(2, 'Perpustakaan'),
(3, 'Kantin'),
(4, 'Parkiran'),
(5, 'Masjid Kampus');

-- 1. Akun Mahasiswa Dummy (password: password)
INSERT IGNORE INTO users (nama, email, nim_nip, password, role) VALUES
('Nadia Putri Maharani', 'nadia.maharani@mhs.unesa.ac.id', '23051204012', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user'),
('Rafi Pratama Putra', 'rafi.pratama@mhs.unesa.ac.id', '23051204045', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user'),
('Dimas Arya Wijaya', 'dimas.wijaya@mhs.unesa.ac.id', '22051204088', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user');

SET @u_nadia = (SELECT id FROM users WHERE email = 'nadia.maharani@mhs.unesa.ac.id' LIMIT 1);
SET @u_rafi  = (SELECT id FROM users WHERE email = 'rafi.pratama@mhs.unesa.ac.id' LIMIT 1);
SET @u_dimas = (SELECT id FROM users WHERE email = 'dimas.wijaya@mhs.unesa.ac.id' LIMIT 1);

-- 2. Item 1: Tumbler Stainless Hitam Matte (Ditemukan - Perpustakaan Ketintang)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_nadia, 5, 2, -7.31412000, 112.72895000, 'found',
    'Tumbler Stainless Hitam Matte 500ml',
    'Ditemukan tertinggal di meja baca lantai 2 Perpustakaan UNESA Ketintang dekat rak buku teknik informatika sekitar jam 14.30 WIB. Kondisi masih bagus dan terisi sedikit air.',
    '2026-12-16 14:30:00',
    'Ada stiker kecil kucing di bagian bawah tutup dan goresan halus di dasar botol.',
    'dummy_tumbler.jpg', 'open', '2026-12-16 14:45:00'
);
SET @item1 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item1, 'Stiker apa yang menempel di bagian tutup atau badan tumbler?', 'Stiker kucing kecil'),
(@item1, 'Apa merek yang tercetak di bagian bawah tumbler?', 'LocknLock');

-- 3. Item 2: Charger Laptop USB-C 65W (Ditemukan - Gedung A Ketintang)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_rafi, 1, 1, -7.31345000, 112.72812000, 'found',
    'Charger Laptop USB-C 65W Warna Putih',
    'Tertinggal di colokan dinding baris belakang ruang kuliah Gedung A10 lantai 2 setelah jam kuliah PBP selesai. Saat ini saya amankan dan siap diserahkan di area kampus.',
    '2026-12-16 16:15:00',
    'Ada pengikat kabel velcro warna biru tua dan inisial huruf R ditulis spidol tipis di adaptor.',
    'dummy_charger_laptop.jpg', 'open', '2026-12-16 16:40:00'
);
SET @item2 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item2, 'Warna pengikat kabel (velcro) yang terpasang di charger ini?', 'Biru tua'),
(@item2, 'Ada tanda tulisan tangan apa di bodi adaptornya?', 'Inisial huruf R');

-- 4. Item 3: Kunci Motor Honda + Gantungan Kulit (Ditemukan - Parkiran Ketintang)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_dimas, 4, 4, -7.31502000, 112.72768000, 'found',
    'Kunci Motor Honda + Gantungan Kulit Cokelat',
    'Ditemukan terjatuh di area parkiran motor dekat pintu keluar utara UNESA Ketintang. Sudah saya amankan; bagi pemilik silakan ajukan klaim dengan menjawab pertanyaan verifikasi.',
    '2026-12-17 09:20:00',
    'Ada 1 kunci kecil tambahan (kunci gembok kos) dan gantungan kulit bertuliskan emboss plat L.',
    'dummy_kunci_motor.jpg', 'open', '2026-12-17 09:35:00'
);
SET @item3 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item3, 'Selain kunci motor, ada kunci tambahan apa di ring gantungan ini?', 'Kunci gembok kos'),
(@item3, 'Apa nomor polisi depan/kota yang tertera di gantungan kulitnya?', 'L Surabaya');

-- 5. Item 4: Dompet Kulit Cokelat Tua (Hilang - Kantin Lidah Wetan)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_nadia, 3, 3, -7.30085000, 112.67294000, 'lost',
    'Dompet Kulit Cokelat Tua Lipat',
    'Hilang sekitar jam makan siang di area Kantin Pujasera UNESA Lidah Wetan (meja dekat stan es teh). Berisi KTM UNESA, KTP, dan kartu ATM. Mohon bantuannya jika menemukan.',
    '2026-12-17 12:15:00',
    'Di slot foto ada foto pas ukuran 3x4 berlatar biru dan struk Indomaret terbaru.',
    'dummy_dompet.jpg', 'open', '2026-12-17 13:05:00'
);
SET @item4 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item4, 'Nama yang tertera pada KTM di dalam dompet?', 'Nadia Putri Maharani'),
(@item4, 'Warna latar pas foto yang ada di slot transparan dompet?', 'Biru');

-- 6. Item 5: Earbuds TWS Putih (Hilang - Masjid Kampus Ketintang)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_rafi, 1, 5, -7.31468000, 112.72941000, 'lost',
    'Earbuds TWS Putih + Charging Case',
    'Kemungkinan terjatuh dari saku jaket di serambi barat Masjid Baitul Makmur UNESA Ketintang setelah sholat Ashar. Case warna putih polos tanpa pelindung silikon.',
    '2026-12-17 15:40:00',
    'Nama Bluetooth saat tersambung muncul sebagai Rafi Buds dan sisi kanan ada baret tipis.',
    'dummy_tws.jpg', 'open', '2026-12-17 16:10:00'
);
SET @item5 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item5, 'Apa nama perangkat Bluetooth TWS ini saat dinyalakan?', 'Rafi Buds'),
(@item5, 'Apakah kedua earbuds ada di dalam case atau hanya salah satu?', 'Keduanya ada di dalam case');

-- 7. Item 6: Kacamata Frame Hitam Tipis + Kotak Abu (Hilang - Perpustakaan Lidah Wetan)
INSERT INTO items (user_id, category_id, location_id, latitude, longitude, type, title, description, incident_date, secret_detail, photo, status, created_at)
VALUES (
    @u_dimas, 5, 2, -7.30142000, 112.67185000, 'lost',
    'Kacamata Frame Hitam Tipis + Kotak Abu-Abu',
    'Tertinggal di ruang diskusi lantai 1 Perpustakaan UNESA Lidah Wetan sore tadi. Frame bulat tipis warna hitam dengan kotak kacamata kain keras warna abu-abu.',
    '2026-12-17 17:10:00',
    'Di dalam kotak terdapat kain lap microfiber warna biru muda bertuliskan Optik Melawai.',
    'dummy_kacamata.jpg', 'open', '2026-12-17 17:45:00'
);
SET @item6 = LAST_INSERT_ID();
INSERT INTO verification_questions (item_id, question, answer) VALUES
(@item6, 'Apa warna kain lap pembersih di dalam kotak kacamata?', 'Biru muda'),
(@item6, 'Apa tulisan merek optik pada kain lap tersebut?', 'Optik Melawai');
