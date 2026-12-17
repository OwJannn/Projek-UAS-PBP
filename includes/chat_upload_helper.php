<?php
/**
 * Helper upload gambar aman untuk lampiran Chat Serah Terima dan Chat CS.
 * Validasi: ukuran maks 5 MB, cek MIME asli via finfo (jpg/png/webp), nama acak.
 *
 * @param array  $file      Elemen dari $_FILES['media']
 * @param string $subfolder Subfolder di dalam uploads/ ('chat' atau 'support')
 * @return array{ok: bool, path?: string, error?: string}
 */
function handleChatMediaUpload(array $file, string $subfolder = 'chat'): array
{
    $allowedFolders = ['chat', 'support'];
    if (!in_array($subfolder, $allowedFolders, true)) {
        $subfolder = 'chat';
    }

    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null];
    }

    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran gambar terlalu besar (maksimal 5 MB).'];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah gambar. Silakan coba lagi.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'File unggahan tidak valid.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran gambar maksimal 5 MB.'];
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
        }
    } elseif (function_exists('getimagesize')) {
        $info = @getimagesize($tmpPath);
        $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['ok' => false, 'error' => 'Format media harus berupa gambar JPG, PNG, atau WEBP.'];
    }

    $targetDir = __DIR__ . '/../uploads/' . $subfolder;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Folder penyimpanan media tidak dapat dibuat di server.'];
    }

    $fileName   = bin2hex(random_bytes(16)) . '.' . $mimeToExt[$mime];
    $destPath   = $targetDir . '/' . $fileName;

    if (!@move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file gambar ke server.'];
    }

    return [
        'ok'   => true,
        'path' => $subfolder . '/' . $fileName,
    ];
}
