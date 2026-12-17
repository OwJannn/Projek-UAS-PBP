<?php
if (empty($shareCardItem) || !is_array($shareCardItem)) {
    return;
}

$scId          = (int) ($shareCardItem['id'] ?? 0);
$scType        = ($shareCardItem['type'] ?? 'lost') === 'found' ? 'found' : 'lost';
$scIsLost      = ($scType === 'lost');
$scTitle       = trim((string) ($shareCardItem['title'] ?? 'Tanpa Judul'));
$scCategory    = trim((string) ($shareCardItem['category_name'] ?? ''));
$scLocation    = trim((string) ($shareCardItem['location_name'] ?? 'Area Kampus'));
$scDescription = trim((string) ($shareCardItem['description'] ?? ''));
$scShortDesc   = function_exists('mb_strimwidth')
    ? mb_strimwidth($scDescription, 0, 120, '...')
    : (strlen($scDescription) > 120 ? substr($scDescription, 0, 117) . '...' : $scDescription);
$scDateLabel   = format_tanggal_id($shareCardItem['created_at'] ?? null);
$scPhotoFile   = trim((string) ($shareCardItem['photo'] ?? ''));
$scHasPhoto    = ($scPhotoFile !== '');
$scPhotoUrl    = $scHasPhoto ? base_url('uploads/' . $scPhotoFile) : '';
$scDetailUrl   = public_url('items/detail.php?id=' . $scId);
$scDisplayHost = public_host();
$scBadgeText   = $scIsLost ? 'BARANG HILANG' : 'BARANG DITEMUKAN';
$scAutoOpen    = !empty($shareModalAutoOpen);

$waEmoji = $scIsLost ? "\u{1F534}" : "\u{1F7E2}";
$waLines = [
    $waEmoji . " *" . $scBadgeText . "*",
    "",
    "*" . $scTitle . "*",
    "\u{1F4CD} Lokasi: " . $scLocation,
    "\u{1F4C5} Tanggal: " . $scDateLabel,
];
if ($scShortDesc !== '') {
    $waLines[] = "\u{1F4DD} Info: " . $scShortDesc;
}
$waLines[] = "";
$waLines[] = "Cek detail & verifikasi klaim di sini:";
$waLines[] = "\u{1F517} " . $scDetailUrl;
// Gunakan api.whatsapp.com/send agar emoji 4-byte tidak rusak saat redirect wa.me
$scWaUrl = 'https://api.whatsapp.com/send?text=' . rawurlencode(implode("\n", $waLines));

$scFileSlug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($scTitle));
$scFileSlug = trim((string) $scFileSlug, '-');
$scFileName = 'lost-found-' . ($scIsLost ? 'hilang' : 'temuan') . '-' . ($scId > 0 ? $scId : 'laporan')
    . ($scFileSlug !== '' ? '-' . substr($scFileSlug, 0, 28) : '') . '.png';
?>

<div class="modal fade share-card-modal" id="autoShareCardModal" tabindex="-1" aria-labelledby="autoShareCardModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered share-card-dialog">
        <div class="modal-content">
            <div class="modal-header border-0 pb-2">
                <h2 class="modal-title h6 fw-bold mb-0" id="autoShareCardModalLabel">
                    <?= $scAutoOpen ? 'Laporan Berhasil Diposting' : 'Bagikan Laporan' ?>
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body pt-1 pb-4 d-flex flex-column align-items-center gap-3">
                <div class="share-card-preview-stage" aria-label="Pratinjau kartu 9:16">
                    <div class="share-card-scale-wrap">
                        <div id="shareCardCapture" class="share-card-canvas <?= $scIsLost ? 'is-lost' : 'is-found' ?>">
                            <div class="share-card-top">
                                <div class="share-card-brand-row">
                                    <span class="share-card-brand">Lost &amp; Found Kampus</span>
                                    <span class="share-card-campus">UNESA</span>
                                </div>
                                <div class="share-card-status-badge <?= $scIsLost ? 'badge-lost' : 'badge-found' ?>">
                                    <?= e($scBadgeText) ?>
                                </div>
                            </div>

                            <div class="share-card-body-box">
                                <div class="share-card-media">
                                    <?php if ($scHasPhoto): ?>
                                        <img src="<?= e($scPhotoUrl) ?>"
                                             alt="<?= e($scTitle) ?>"
                                             crossorigin="anonymous"
                                             class="share-card-photo">
                                    <?php else: ?>
                                        <div class="share-card-photo-fallback">
                                            <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <rect x="3" y="5" width="18" height="14" rx="2.5"/>
                                                <circle cx="9" cy="10.5" r="1.5"/>
                                                <path d="m21 15-4.5-4.5a1.5 1.5 0 0 0-2.1 0L7 18"/>
                                            </svg>
                                            <span>Foto tidak dilampirkan</span>
                                            <?php if ($scCategory !== ''): ?>
                                                <small><?= e($scCategory) ?></small>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="share-card-info">
                                    <?php if ($scCategory !== ''): ?>
                                        <div class="share-card-cat"><?= e($scCategory) ?></div>
                                    <?php endif; ?>
                                    <h3 class="share-card-title"><?= e($scTitle) ?></h3>

                                    <div class="share-card-meta">
                                        <div class="share-card-meta-item">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-6.5-5.7-6.5-11a6.5 6.5 0 1 1 13 0c0 5.3-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.2"/></svg>
                                            <span><?= e($scLocation) ?></span>
                                        </div>
                                        <div class="share-card-meta-item">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                            <span><?= e($scDateLabel) ?></span>
                                        </div>
                                    </div>

                                    <?php if ($scShortDesc !== ''): ?>
                                        <p class="share-card-desc"><?= e($scShortDesc) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="share-card-footer">
                                <div class="share-card-footer-cta">Merasa mengenali barang ini?</div>
                                <div class="share-card-footer-link">Cek detail &amp; klaim di <?= e($scDisplayHost) ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="share-card-actions w-100 d-grid gap-2">
                    <button type="button"
                            id="btnShareCardNative"
                            class="btn btn-primary d-flex align-items-center justify-content-center gap-2">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        <span>Bagikan Gambar</span>
                    </button>

                    <div class="d-grid gap-2" style="grid-template-columns: 1fr 1fr;">
                        <a href="<?= e($scWaUrl) ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="btn btn-mist-mint btn-sm d-flex align-items-center justify-content-center gap-1 py-2">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                            <span>WA (Teks)</span>
                        </a>

                        <button type="button"
                                id="btnDownloadCardPng"
                                class="btn btn-mist-soft btn-sm d-flex align-items-center justify-content-center gap-1 py-2">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <span>Download</span>
                        </button>
                    </div>
                </div>

                <div id="shareCardFeedback" class="small text-danger text-center d-none" role="status" aria-live="polite"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.js" crossorigin="anonymous"></script>
<script>
(function () {
    var modalEl = document.getElementById('autoShareCardModal');
    var cardEl = document.getElementById('shareCardCapture');
    var btnNative = document.getElementById('btnShareCardNative');
    var btnDownload = document.getElementById('btnDownloadCardPng');
    var feedbackEl = document.getElementById('shareCardFeedback');

    if (!modalEl || !cardEl) {
        return;
    }

    var config = {
        autoOpen: <?= $scAutoOpen ? 'true' : 'false' ?>,
        fileName: <?= json_encode($scFileName) ?>,
        shareTitle: <?= json_encode($scBadgeText . ' - ' . $scTitle) ?>,
        shareText: <?= json_encode($scBadgeText . ': ' . $scTitle . ' (' . $scLocation . ') - ' . $scDetailUrl) ?>
    };

    var cachedBlob = null;
    var isGenerating = false;

    function showFeedback(message, isError) {
        if (!feedbackEl) return;
        feedbackEl.textContent = message;
        feedbackEl.classList.remove('d-none', 'text-muted', 'text-danger', 'text-success');
        feedbackEl.classList.add(isError ? 'text-danger' : 'text-muted');
    }

    function setBusy(busy, activeBtn, labelText) {
        isGenerating = busy;
        [btnNative, btnDownload].forEach(function (btn) {
            if (!btn) return;
            btn.disabled = busy;
            var span = btn.querySelector('span');
            if (!span) return;
            if (busy && btn === activeBtn) {
                btn.dataset.origLabel = span.textContent;
                span.textContent = labelText || 'Memproses gambar...';
            } else if (!busy && btn.dataset.origLabel) {
                span.textContent = btn.dataset.origLabel;
                delete btn.dataset.origLabel;
            }
        });
    }

    function waitForImages(container) {
        var imgs = Array.prototype.slice.call(container.querySelectorAll('img'));
        return Promise.all(imgs.map(function (img) {
            if (img.complete && img.naturalWidth > 0) {
                return Promise.resolve();
            }
            return new Promise(function (resolve) {
                var done = function () { resolve(); };
                img.addEventListener('load', done, { once: true });
                img.addEventListener('error', done, { once: true });
            });
        }));
    }

    function generateCardBlob() {
        if (cachedBlob) {
            return Promise.resolve(cachedBlob);
        }
        if (typeof window.htmlToImage === 'undefined' || typeof window.htmlToImage.toBlob !== 'function') {
            return Promise.reject(new Error('Library html-to-image gagal dimuat. Periksa koneksi internet Anda.'));
        }

        var options = {
            pixelRatio: 3,
            width: 360,
            height: 640,
            cacheBust: true,
            backgroundColor: '#EEF6FF'
        };

        return waitForImages(cardEl)
            .then(function () {
                return window.htmlToImage.toBlob(cardEl, options);
            })
            .catch(function () {
                // Fallback jika font eksternal terblokir CORS
                return window.htmlToImage.toBlob(cardEl, Object.assign({}, options, { skipFonts: true }));
            })
            .then(function (blob) {
                if (!blob) {
                    throw new Error('Gagal membuat file gambar kartu.');
                }
                cachedBlob = blob;
                return blob;
            });
    }

    function triggerDownload(blob) {
        var url = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = config.fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function () {
            URL.revokeObjectURL(url);
        }, 1500);
    }

    if (btnDownload) {
        btnDownload.addEventListener('click', function () {
            if (isGenerating) return;
            setBusy(true, btnDownload, 'Memproses...');
            generateCardBlob()
                .then(function (blob) {
                    triggerDownload(blob);
                })
                .catch(function (err) {
                    showFeedback(err && err.message ? err.message : 'Gagal mengunduh gambar.', true);
                })
                .finally(function () {
                    setBusy(false);
                });
        });
    }

    if (btnNative) {
        btnNative.addEventListener('click', function () {
            if (isGenerating) return;
            setBusy(true, btnNative, 'Memproses...');
            generateCardBlob()
                .then(function (blob) {
                    var file = new File([blob], config.fileName, { type: 'image/png' });
                    var canNativeShare = (
                        typeof navigator !== 'undefined' &&
                        typeof navigator.share === 'function' &&
                        typeof navigator.canShare === 'function' &&
                        navigator.canShare({ files: [file] })
                    );

                    if (canNativeShare) {
                        return navigator.share({
                            files: [file],
                            title: config.shareTitle,
                            text: config.shareText
                        }).catch(function (shareErr) {
                            if (shareErr && shareErr.name === 'AbortError') {
                                return;
                            }
                            triggerDownload(blob);
                        });
                    }

                    triggerDownload(blob);
                })
                .catch(function (err) {
                    showFeedback(err && err.message ? err.message : 'Gagal memproses gambar.', true);
                })
                .finally(function () {
                    setBusy(false);
                });
        });
    }

    if (config.autoOpen) {
        window.addEventListener('load', function () {
            if (window.bootstrap && window.bootstrap.Modal) {
                var modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                modalInstance.show();
            }
        });
    }
})();
</script>
