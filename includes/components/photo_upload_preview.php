<?php
/**
 * Komponen input upload foto dengan live preview & validasi instan (< 2MB, JPG/PNG/WEBP).
 * Opsional variabel sebelum include:
 * - $existingPhoto (string|null): nama file foto saat ini (untuk edit.php)
 * - $photoLabel (string): label input
 */
$existingPhoto = $existingPhoto ?? null;
$photoLabel    = $photoLabel ?? 'Foto Barang (Opsional, JPG/PNG/WEBP maks 2MB)';
?>
<div class="mb-4">
    <label for="inputPhotoFile" class="form-label"><?= e($photoLabel) ?></label>

    <?php if (!empty($existingPhoto)): ?>
        <div class="mb-2">
            <img src="<?= e(base_url('uploads/' . $existingPhoto)) ?>"
                 alt="Foto saat ini"
                 class="rounded"
                 style="max-height: 150px; max-width: 100%; object-fit: contain; background: #F0F3F8; padding: 4px;">
        </div>
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" value="1" id="removePhoto" name="remove_photo"
                   <?= !empty($_POST['remove_photo']) ? 'checked' : '' ?>>
            <label class="form-check-label small" for="removePhoto">Hapus foto saat ini</label>
        </div>
    <?php endif; ?>

    <input type="file" id="inputPhotoFile" name="photo" class="form-control"
           accept="image/jpeg,image/png,image/webp">

    <div id="photoClientError" class="alert alert-danger py-2 px-3 small mt-2 d-none" role="alert"></div>

    <div id="photoPreviewWrap" class="soft-panel p-3 mt-2 d-none">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
            <span class="small fw-semibold">Preview Foto Baru</span>
            <button type="button" id="btnCancelPhotoSelect" class="btn btn-outline-secondary btn-sm py-0 px-2">
                Batal Pilih
            </button>
        </div>
        <div class="text-center">
            <img id="photoPreviewImg" src="" alt="Preview foto barang"
                 class="rounded img-fluid"
                 style="max-height: 240px; object-fit: contain; background: #FFFFFF;">
        </div>
        <div id="photoPreviewMeta" class="small text-muted mt-2 text-center"></div>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('inputPhotoFile');
    var errBox = document.getElementById('photoClientError');
    var wrap = document.getElementById('photoPreviewWrap');
    var img = document.getElementById('photoPreviewImg');
    var meta = document.getElementById('photoPreviewMeta');
    var cancelBtn = document.getElementById('btnCancelPhotoSelect');
    if (!input || !errBox || !wrap || !img) return;

    var maxBytes = 2 * 1024 * 1024;
    var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    var activeObjectUrl = null;

    function resetPreview() {
        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }
        img.removeAttribute('src');
        wrap.classList.add('d-none');
        errBox.classList.add('d-none');
        errBox.textContent = '';
    }

    input.addEventListener('change', function () {
        resetPreview();
        var file = input.files && input.files[0];
        if (!file) return;

        var sizeMB = (file.size / (1024 * 1024)).toFixed(2);
        if (allowedTypes.indexOf(file.type) === -1) {
            errBox.textContent = 'Format file tidak didukung. Pilih gambar JPG, PNG, atau WEBP.';
            errBox.classList.remove('d-none');
            input.value = '';
            return;
        }
        if (file.size > maxBytes) {
            errBox.textContent = 'Ukuran foto terlalu besar (' + sizeMB + ' MB). Maksimal 2 MB.';
            errBox.classList.remove('d-none');
            input.value = '';
            return;
        }

        activeObjectUrl = URL.createObjectURL(file);
        img.src = activeObjectUrl;
        meta.textContent = file.name + ' (' + sizeMB + ' MB)';
        wrap.classList.remove('d-none');
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
            input.value = '';
            resetPreview();
        });
    }
})();
</script>
