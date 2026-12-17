<?php
/**
 * Modal Lightbox untuk melihat foto barang secara utuh (tidak ter-crop).
 * Cukup tambahkan atribut:
 *   data-photo-preview="<?= e($url) ?>"
 *   data-photo-title="<?= e($title) ?>"
 *   data-photo-detail-url="<?= e($detailUrl) ?>" (opsional)
 */
?>
<div class="modal fade" id="photoPreviewModal" tabindex="-1" aria-labelledby="photoPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0" style="border-radius: 1.25rem; overflow: hidden;">
            <div class="modal-header border-0 pb-2">
                <h2 class="modal-title h6 fw-bold text-truncate pe-2" id="photoPreviewModalLabel">Preview Foto Barang</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body pt-0 text-center bg-light">
                <img id="photoPreviewModalImg" src="" alt="Preview Foto Penuh"
                     class="img-fluid rounded"
                     style="max-height: 75vh; width: auto; object-fit: contain;">
            </div>
            <div class="modal-footer border-0 pt-2 justify-content-between">
                <a id="photoPreviewModalDetailBtn" href="#" class="btn btn-primary btn-sm d-none">Lihat Detail Barang</a>
                <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('photoPreviewModal');
    var modalImg = document.getElementById('photoPreviewModalImg');
    var modalTitle = document.getElementById('photoPreviewModalLabel');
    var detailBtn = document.getElementById('photoPreviewModalDetailBtn');
    if (!modalEl || !modalImg) return;

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-photo-preview]');
        if (!trigger) return;
        e.preventDefault();

        var src = trigger.getAttribute('data-photo-preview');
        var title = trigger.getAttribute('data-photo-title') || 'Preview Foto Barang';
        var detailUrl = trigger.getAttribute('data-photo-detail-url') || '';
        if (!src) return;

        modalImg.src = src;
        modalImg.alt = title;
        modalTitle.textContent = title;

        if (detailBtn) {
            if (detailUrl) {
                detailBtn.href = detailUrl;
                detailBtn.classList.remove('d-none');
            } else {
                detailBtn.classList.add('d-none');
            }
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });
})();
</script>
