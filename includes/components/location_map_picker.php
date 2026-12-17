<?php
/**
 * Komponen pemilih titik lokasi pada peta (Leaflet + OpenStreetMap).
 * Opsional variabel sebelum include:
 * - $mapLat (string|float|null)
 * - $mapLng (string|float|null)
 */
$pickerLat = isset($mapLat) && $mapLat !== null && $mapLat !== '' ? (string) $mapLat : '';
$pickerLng = isset($mapLng) && $mapLng !== null && $mapLng !== '' ? (string) $mapLng : '';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">

<div class="soft-panel p-3 p-md-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <label class="form-label fw-bold mb-0">Titik Lokasi di Peta (Opsional)</label>
            <div class="small text-muted">Klik pada peta atau geser pin untuk menandai lokasi persis barang hilang/ditemukan.</div>
        </div>
        <div class="d-flex flex-wrap gap-1">
            <button type="button" id="btnCampusKetintang" class="btn btn-mist-glass btn-sm">UNESA Ketintang</button>
            <button type="button" id="btnCampusLidah" class="btn btn-mist-glass btn-sm">UNESA Lidah</button>
            <button type="button" id="btnUseMyLocation" class="btn btn-mist-soft btn-sm">Lokasi Saya (GPS)</button>
            <button type="button" id="btnClearMapPin" class="btn btn-outline-secondary btn-sm">Hapus Titik</button>
        </div>
    </div>

    <div id="itemLocationMap" style="height: 280px; border-radius: 1rem; z-index: 1;"></div>

    <input type="hidden" name="latitude" id="inputLatitude" value="<?= e($pickerLat) ?>">
    <input type="hidden" name="longitude" id="inputLongitude" value="<?= e($pickerLng) ?>">

    <div id="mapCoordInfo" class="small text-muted mt-2">
        <?php if ($pickerLat !== '' && $pickerLng !== ''): ?>
            Titik dipilih: <strong><?= e($pickerLat) ?>, <?= e($pickerLng) ?></strong>
        <?php else: ?>
            Belum ada titik peta dipilih.
        <?php endif; ?>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    var mapEl = document.getElementById('itemLocationMap');
    var latInput = document.getElementById('inputLatitude');
    var lngInput = document.getElementById('inputLongitude');
    var coordInfo = document.getElementById('mapCoordInfo');
    if (!mapEl || typeof L === 'undefined') return;

    var defaultLat = -7.3133;
    var defaultLng = 112.7285;
    var initialLat = parseFloat(latInput.value);
    var initialLng = parseFloat(lngInput.value);
    var hasInitial = !isNaN(initialLat) && !isNaN(initialLng);

    var map = L.map(mapEl).setView(
        hasInitial ? [initialLat, initialLng] : [defaultLat, defaultLng],
        hasInitial ? 17 : 16
    );

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var marker = null;

    function updatePin(lat, lng, pan) {
        var fixedLat = Number(lat).toFixed(6);
        var fixedLng = Number(lng).toFixed(6);
        latInput.value = fixedLat;
        lngInput.value = fixedLng;

        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function (ev) {
                var pos = ev.target.getLatLng();
                updatePin(pos.lat, pos.lng, false);
            });
        } else {
            marker.setLatLng([lat, lng]);
        }

        if (pan) {
            map.setView([lat, lng], 17);
        }

        coordInfo.innerHTML = 'Titik dipilih: <strong>' + fixedLat + ', ' + fixedLng + '</strong>';
    }

    function clearPin() {
        latInput.value = '';
        lngInput.value = '';
        if (marker) {
            map.removeLayer(marker);
            marker = null;
        }
        coordInfo.textContent = 'Belum ada titik peta dipilih.';
    }

    if (hasInitial) {
        updatePin(initialLat, initialLng, false);
    }

    map.on('click', function (e) {
        updatePin(e.latlng.lat, e.latlng.lng, false);
    });

    var btnKetintang = document.getElementById('btnCampusKetintang');
    if (btnKetintang) {
        btnKetintang.addEventListener('click', function () {
            map.setView([-7.3133, 112.7285], 16);
        });
    }

    var btnLidah = document.getElementById('btnCampusLidah');
    if (btnLidah) {
        btnLidah.addEventListener('click', function () {
            map.setView([-7.3016, 112.6730], 16);
        });
    }

    var btnClear = document.getElementById('btnClearMapPin');
    if (btnClear) {
        btnClear.addEventListener('click', clearPin);
    }

    var btnGps = document.getElementById('btnUseMyLocation');
    if (btnGps) {
        btnGps.addEventListener('click', function () {
            if (!navigator.geolocation) {
                coordInfo.textContent = 'Browser tidak mendukung GPS/Geolocation.';
                return;
            }
            coordInfo.textContent = 'Mengambil posisi GPS...';
            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    updatePin(pos.coords.latitude, pos.coords.longitude, true);
                },
                function () {
                    coordInfo.textContent = 'Gagal mengambil lokasi GPS. Pastikan izin lokasi diaktifkan atau klik langsung pada peta.';
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        });
    }
})();
</script>
