<?php
/**
 * Service pencocokan barang berbasis Google Gemini API (Google AI Studio).
 * Pemilik fitur: Anggota C (modul claims).
 */

/**
 * Mengambil konfigurasi Gemini API dari config/config.php atau environment variable.
 *
 * @return array{api_key: string, model: string}
 */
function getGeminiConfig(): array
{
    $configFile = __DIR__ . '/../config/config.php';
    if (file_exists($configFile)) {
        require_once $configFile;
    }

    $apiKey = defined('GEMINI_API_KEY') ? (string) GEMINI_API_KEY : (string) (getenv('GEMINI_API_KEY') ?: '');
    $model  = defined('GEMINI_MODEL') ? (string) GEMINI_MODEL : (string) (getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash-lite');

    return [
        'api_key' => trim($apiKey),
        'model'   => trim($model) !== '' ? trim($model) : 'gemini-3.5-flash-lite',
    ];
}

/**
 * Mengecek apakah API Key Gemini sudah dikonfigurasi dengan benar.
 */
function isGeminiConfigured(): bool
{
    $cfg = getGeminiConfig();
    return $cfg['api_key'] !== '' && $cfg['api_key'] !== 'MASUKKAN_API_KEY_GEMINI_ANDA_DI_SINI';
}

/**
 * Menyusun data barang publik (tanpa secret_detail) untuk dikirim ke Gemini.
 */
function formatItemForPrompt(array $item): array
{
    return [
        'item_id'     => (int) $item['id'],
        'type'        => $item['type'],
        'title'       => $item['title'],
        'category'    => $item['category_name'],
        'location'    => $item['location_name'],
        'description' => $item['description'],
        'reported_at' => date('Y-m-d', strtotime($item['created_at'])),
    ];
}

/**
 * Mencocokkan 1 barang target dengan daftar kandidat menggunakan Google Gemini API.
 *
 * @param array $targetItem Barang milik user yang ingin dicari kecocokannya.
 * @param array $candidates Daftar barang bertipe berlawanan yang berstatus 'open'.
 * @return array{ok: bool, matches?: array, error?: string}
 */
function findBestMatchesWithGemini(array $targetItem, array $candidates): array
{
    if (empty($candidates)) {
        return ['ok' => true, 'matches' => []];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL belum aktif di server.'];
    }

    $config = getGeminiConfig();
    if (!isGeminiConfigured()) {
        return [
            'ok'    => false,
            'error' => 'API Key Google Gemini belum dikonfigurasi. Isi GEMINI_API_KEY di file config/config.php.',
        ];
    }

    // Index kandidat berdasarkan ID agar mudah divalidasi setelah AI merespons
    $candidatesById = [];
    $formattedCandidates = [];
    foreach ($candidates as $candidate) {
        $id = (int) $candidate['id'];
        $candidatesById[$id] = $candidate;
        $formattedCandidates[] = formatItemForPrompt($candidate);
    }

    $targetData = formatItemForPrompt($targetItem);

    $promptText = "Kamu adalah asisten pencocokan barang hilang dan ditemukan (Lost & Found Kampus).\n"
        . "Tugasmu: bandingkan BARANG TARGET dengan daftar KANDIDAT BARANG bertipe berlawanan.\n"
        . "Berikan penilaian kecocokan (match_percentage dari 0 sampai 100) berdasarkan kemiripan:\n"
        . "1. Nama/judul barang dan jenis bendanya\n"
        . "2. Deskripsi ciri fisik (warna, merek, ukuran, stiker, kondisi, isi, dll.)\n"
        . "3. Kategori barang\n"
        . "4. Lokasi dan waktu pelaporan\n\n"
        . "Aturan:\n"
        . "- Pilih maksimal 5 kandidat paling relevan (urutkan dari match_percentage tertinggi ke terendah).\n"
        . "- Jangan sertakan kandidat dengan match_percentage di bawah 15% kecuali tidak ada kandidat lain yang lebih baik.\n"
        . "- Gunakan Bahasa Indonesia yang singkat, jelas, dan mudah dipahami untuk field 'reason'.\n"
        . "- Hanya gunakan item_id yang ada di daftar KANDIDAT BARANG.\n\n"
        . "BARANG TARGET:\n" . json_encode($targetData, JSON_UNESCAPED_UNICODE) . "\n\n"
        . "KANDIDAT BARANG:\n" . json_encode($formattedCandidates, JSON_UNESCAPED_UNICODE);

    $payload = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $promptText],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature'      => 0.2,
            'responseMimeType' => 'application/json',
            'responseSchema'   => [
                'type'       => 'OBJECT',
                'properties' => [
                    'matches' => [
                        'type'  => 'ARRAY',
                        'items' => [
                            'type'       => 'OBJECT',
                            'properties' => [
                                'item_id'          => ['type' => 'INTEGER'],
                                'match_percentage' => ['type' => 'INTEGER'],
                                'reason'           => ['type' => 'STRING'],
                                'matched_aspects'  => [
                                    'type'  => 'ARRAY',
                                    'items' => ['type' => 'STRING'],
                                ],
                            ],
                            'required' => ['item_id', 'match_percentage', 'reason'],
                        ],
                    ],
                ],
                'required' => ['matches'],
            ],
        ],
    ];

    $endpoint = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        rawurlencode($config['model']),
        rawurlencode($config['api_key'])
    );

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $responseBody = curl_exec($ch);
    $curlError    = curl_error($ch);
    $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi Google Gemini API: ' . $curlError];
    }

    $decoded = json_decode($responseBody, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $apiMessage = $decoded['error']['message'] ?? ('HTTP ' . $httpCode);
        return ['ok' => false, 'error' => 'Respons error dari Gemini API: ' . $apiMessage];
    }

    $rawText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if ($rawText === '') {
        return ['ok' => false, 'error' => 'Gemini API tidak mengembalikan hasil analisis.'];
    }

    // Bersihkan markdown fence jika sewaktu-waktu muncul
    $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($rawText));
    $parsed    = json_decode($cleanJson, true);

    if (!is_array($parsed) || !isset($parsed['matches']) || !is_array($parsed['matches'])) {
        return ['ok' => false, 'error' => 'Format respons AI tidak valid.'];
    }

    $results = [];
    $seenIds = [];

    foreach ($parsed['matches'] as $match) {
        $itemId = isset($match['item_id']) ? (int) $match['item_id'] : 0;
        if ($itemId <= 0 || !isset($candidatesById[$itemId]) || isset($seenIds[$itemId])) {
            continue;
        }

        $seenIds[$itemId] = true;
        $percentage = isset($match['match_percentage']) ? (int) $match['match_percentage'] : 0;
        $percentage = max(0, min(100, $percentage));

        $aspects = [];
        if (!empty($match['matched_aspects']) && is_array($match['matched_aspects'])) {
            foreach ($match['matched_aspects'] as $aspect) {
                if (is_string($aspect) && trim($aspect) !== '') {
                    $aspects[] = trim($aspect);
                }
            }
        }

        $results[] = [
            'item'             => $candidatesById[$itemId],
            'match_percentage' => $percentage,
            'reason'           => is_string($match['reason'] ?? null) ? trim($match['reason']) : '',
            'matched_aspects'  => array_slice($aspects, 0, 4),
        ];
    }

    // Urutkan dari persentase tertinggi ke terendah dan batasi maksimal 5 kandidat
    usort($results, static fn (array $a, array $b): int => $b['match_percentage'] <=> $a['match_percentage']);
    $results = array_slice($results, 0, 5);

    return ['ok' => true, 'matches' => $results];
}
