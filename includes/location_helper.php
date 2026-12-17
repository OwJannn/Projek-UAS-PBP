<?php
/**
 * Helper untuk normalisasi nama lokasi manual, sinkronisasi dengan tabel locations,
 * dan validasi koordinat titik peta (latitude & longitude).
 */

function normalizeLocationName(string $raw): string
{
    $normalized = preg_replace('/\s+/', ' ', trim($raw));
    return is_string($normalized) ? $normalized : trim($raw);
}

/**
 * Cari lokasi yang sudah ada (case-insensitive) di tabel locations,
 * atau simpan sebagai lokasi baru agar tetap kompatibel dengan foreign key items.location_id.
 */
function resolveLocationId(PDO $pdo, string $locationName): int
{
    $cleanName = normalizeLocationName($locationName);

    $stmt = $pdo->prepare('SELECT id FROM locations WHERE LOWER(name) = LOWER(?) LIMIT 1');
    $stmt->execute([$cleanName]);
    $existingId = $stmt->fetchColumn();
    if ($existingId !== false) {
        return (int) $existingId;
    }

    $ins = $pdo->prepare('INSERT INTO locations (name) VALUES (?)');
    $ins->execute([$cleanName]);
    return (int) $pdo->lastInsertId();
}

/**
 * Validasi input koordinat opsional dari peta Leaflet.
 * Return: [?float $latitude, ?float $longitude]
 */
function parseMapCoordinates($rawLat, $rawLng, array &$errors): array
{
    $latStr = trim((string) ($rawLat ?? ''));
    $lngStr = trim((string) ($rawLng ?? ''));

    if ($latStr === '' && $lngStr === '') {
        return [null, null];
    }

    if ($latStr === '' || $lngStr === '') {
        $errors[] = 'Titik lokasi pada peta tidak lengkap. Silakan pilih ulang pada peta.';
        return [null, null];
    }

    if (!is_numeric($latStr) || !is_numeric($lngStr)) {
        $errors[] = 'Format koordinat peta tidak valid.';
        return [null, null];
    }

    $lat = (float) $latStr;
    $lng = (float) $lngStr;

    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        $errors[] = 'Koordinat lokasi pada peta di luar rentang yang valid.';
        return [null, null];
    }

    return [round($lat, 8), round($lng, 8)];
}
