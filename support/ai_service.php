<?php
require_once __DIR__ . '/ai_rules.php';
require_once __DIR__ . '/../claims/gemini_service.php';

/**
 * Menghasilkan balasan CS AI berbasis Google Gemini API menggunakan aturan resmi di ai_rules.php.
 * Jika API Gemini tidak tersedia/gagal, otomatis memakai fallback rule-based agar layanan tetap berjalan.
 *
 * @param string $category Kategori tiket
 * @param string $subject  Subjek tiket
 * @param array  $history  Riwayat pesan terakhir [['sender_type' => ..., 'message' => ...], ...]
 * @param string $userMsg  Pesan terbaru dari user
 * @return array{reply: string, suggest_human: bool, source: string}
 */
function generateSupportAiReply(string $category, string $subject, array $history, string $userMsg): array
{
    $userMsgLower = strtolower($userMsg);

    // Hitung jumlah pesan user sejauh ini untuk deteksi percakapan panjang
    $userTurnCount = 0;
    foreach ($history as $h) {
        if (($h['sender_type'] ?? '') === 'user') {
            $userTurnCount++;
        }
    }

    // Cek kata kunci eksplisit minta CS manusia / tindakan admin
    $explicitHumanKeywords = [
        'admin', 'manusia', 'cs manusia', 'petugas', 'orang asli',
        'lupa password', 'reset password', 'penipuan', 'tebusan', 'peras',
        'sengketa', 'salah tolak', 'hapus akun', 'blokir', 'tidak membantu', 'belum selesai',
    ];
    $explicitHuman = false;
    foreach ($explicitHumanKeywords as $kw) {
        if (strpos($userMsgLower, $kw) !== false) {
            $explicitHuman = true;
            break;
        }
    }

    // Coba panggil Google Gemini API jika sudah dikonfigurasi
    if (function_exists('curl_init') && isGeminiConfigured()) {
        $geminiResp = callGeminiForSupport($category, $subject, $history, $userMsg);
        if ($geminiResp !== null) {
            if ($explicitHuman || $userTurnCount >= 3) {
                $geminiResp['suggest_human'] = true;
            }
            return $geminiResp;
        }
    }

    // Fallback rule-based berbasis aturan resmi
    return generateRuleBasedFallbackReply($userMsgLower, $explicitHuman, $userTurnCount);
}

function callGeminiForSupport(string $category, string $subject, array $history, string $userMsg): ?array
{
    $config = getGeminiConfig();
    $systemRules = getSupportAiSystemRules();

    $historyLines = [];
    $recent = array_slice($history, -10);
    foreach ($recent as $row) {
        $role = strtoupper((string) ($row['sender_type'] ?? 'USER'));
        $text = trim((string) ($row['message'] ?? ''));
        if ($text !== '') {
            $historyLines[] = "[$role]: $text";
        }
    }

    $prompt = "Konteks Tiket:\n"
        . "- Kategori: $category\n"
        . "- Subjek: $subject\n\n"
        . "Riwayat Percakapan Terakhir:\n"
        . (!empty($historyLines) ? implode("\n", $historyLines) : "(Belum ada)") . "\n\n"
        . "Pesan Terbaru Pengguna:\n$userMsg\n\n"
        . "Jawab dalam format JSON dengan field 'reply' (string Bahasa Indonesia) dan 'suggest_human' (boolean).";

    $payload = [
        'systemInstruction' => [
            'parts' => [
                ['text' => $systemRules],
            ],
        ],
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature'      => 0.3,
            'responseMimeType' => 'application/json',
            'responseSchema'   => [
                'type'       => 'OBJECT',
                'properties' => [
                    'reply'         => ['type' => 'STRING'],
                    'suggest_human' => ['type' => 'BOOLEAN'],
                ],
                'required' => ['reply', 'suggest_human'],
            ],
        ],
    ];

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . rawurlencode($config['model'])
        . ':generateContent?key=' . rawurlencode($config['api_key']);

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);

    $raw      = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    $decoded = json_decode($raw, true);
    $text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!is_string($text) || trim($text) === '') {
        return null;
    }

    $parsed = json_decode($text, true);
    if (!is_array($parsed) || empty($parsed['reply']) || !is_string($parsed['reply'])) {
        return null;
    }

    return [
        'reply'         => trim($parsed['reply']),
        'suggest_human' => !empty($parsed['suggest_human']),
        'source'        => 'gemini',
    ];
}

function generateRuleBasedFallbackReply(string $msg, bool $explicitHuman, int $userTurnCount): array
{
    if ($explicitHuman) {
        return [
            'reply' => "Saya memahami kendala Anda membutuhkan penanganan langsung dari petugas. Silakan klik tombol \"Hubungi CS Manusia (Admin)\" di bawah agar tiket ini segera dialihkan ke Admin kami.",
            'suggest_human' => true,
            'source' => 'rules',
        ];
    }

    if (strpos($msg, 'klaim') !== false || strpos($msg, 'verifikasi') !== false) {
        return [
            'reply' => "Untuk mengklaim barang:\n1. Buka halaman detail barang yang berstatus Tersedia (open).\n2. Jawab pertanyaan verifikasi yang dibuat pelapor.\n3. Tunggu Admin memeriksa & menyetujui klaim Anda.\n4. Setelah disetujui, ruang Chat Serah Terima akan otomatis terbuka.\n\nJika ada kendala khusus pada status klaim Anda, Anda juga bisa menghubungi CS Manusia (Admin).",
            'suggest_human' => ($userTurnCount >= 2),
            'source' => 'rules',
        ];
    }

    if (strpos($msg, 'chat') !== false || strpos($msg, 'serah terima') !== false || strpos($msg, 'ketemuan') !== false) {
        return [
            'reply' => "Chat Serah Terima otomatis terbuka di menu Chat (ikon pesan di pojok kanan atas) begitu klaim Anda berstatus Disetujui (approved).\n\nDemi keamanan, lakukan serah terima di tempat ramai kampus (Pos Satpam / Sekretariat), tunjukkan KTM, dan jangan pernah mentransfer uang tebusan.",
            'suggest_human' => ($userTurnCount >= 2),
            'source' => 'rules',
        ];
    }

    if (strpos($msg, 'lapor') !== false || strpos($msg, 'report') !== false || strpos($msg, 'spam') !== false || strpos($msg, 'hoaks') !== false) {
        return [
            'reply' => "Untuk melaporkan postingan atau pengguna bermasalah:\n1. Buka detail barang lalu klik \"Laporkan Postingan\" atau \"Laporkan Pelapor\".\n2. Di dalam ruang Chat Serah Terima, klik ikon bendera merah di pojok kanan atas untuk melaporkan lawan bicara.\n\nLaporan Anda akan langsung masuk ke panel Admin untuk ditindak.",
            'suggest_human' => ($userTurnCount >= 2),
            'source' => 'rules',
        ];
    }

    if (strpos($msg, 'hilang') !== false || strpos($msg, 'temu') !== false || strpos($msg, 'posting') !== false) {
        return [
            'reply' => "Untuk membuat laporan barang hilang atau temuan, buka menu \"Lapor Barang\", isi detail lokasi & deskripsi, lalu buat 2 pertanyaan verifikasi agar barang hanya kembali ke pemilik asli. Anda juga bisa memakai fitur \"Pencocokan AI\" untuk mencari barang yang mirip.",
            'suggest_human' => ($userTurnCount >= 2),
            'source' => 'rules',
        ];
    }

    return [
        'reply' => "Terima kasih telah menghubungi CS Lost & Found Kampus. Saya dapat membantu panduan seputar:\n1. Cara melapor barang hilang/ditemukan & Pencocokan AI\n2. Alur klaim & verifikasi\n3. Chat & aturan serah terima aman\n4. Cara melaporkan postingan/pengguna bermasalah\n\nSilakan jelaskan kendala Anda lebih detail, atau klik \"Hubungi CS Manusia (Admin)\" jika butuh bantuan langsung dari admin.",
        'suggest_human' => true,
        'source' => 'rules',
    ];
}
