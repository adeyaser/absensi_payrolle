<?= $this->extend('layouts/app') ?>
<?= $this->section('head') ?>
<link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = $location !== null;
$latVal      = (string) old('latitude', $location['latitude'] ?? '-6.175392');
$lngVal      = (string) old('longitude', $location['longitude'] ?? '106.827153');
$radiusVal   = (int) old('radius_m', $location['radius_m'] ?? 100);
$assignMode  = (string) old('assign_mode', $location['assign_mode'] ?? 'ALL');
$selectedEmp = (array) old('employee_ids', $location['employee_ids'] ?? []);
$selectedDep = (array) old('department_ids', $location['department_ids'] ?? []);
?>
<div class="max-w-4xl space-y-4">
  <div class="flex items-center justify-between">
    <h1 class="text-xl font-semibold"><?= $isEdit ? 'Ubah Titik Absensi' : 'Tambah Titik Absensi' ?></h1>
    <a href="<?= base_url('locations') ?>" class="btn-secondary">Kembali</a>
  </div>

  <form method="post" action="<?= $isEdit ? base_url('locations') . '/' . esc($location['id']) : base_url('locations') ?>" class="card p-5 space-y-5">
    <?= csrf_field() ?>

    <!-- Peta Interaktif -->
    <div class="space-y-2">
      <div class="flex flex-col sm:flex-row gap-2">
        <input type="text" id="map-search" class="input-field sm:flex-1" placeholder="Cari alamat atau nama gedung (OpenStreetMap)...">
        <button type="button" id="btn-search-addr" class="btn-secondary">Cari</button>
        <button type="button" id="btn-my-loc" class="btn-secondary">Lokasi Saya</button>
      </div>
      <div id="map-status" class="text-xs text-slate-500">Klik peta atau geser pin untuk menentukan titik pusat.</div>
      <div id="location-map" class="w-full h-72 rounded-lg border border-slate-200 dark:border-slate-700 z-10"></div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="block text-xs font-medium mb-1">Nama Titik Absensi *</label>
        <input name="name" required maxlength="120" class="input-field" value="<?= esc(old('name', $location['name'] ?? '')) ?>" placeholder="mis. Kantor Pusat">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Zona Waktu</label>
        <select name="timezone" class="input-field">
          <?php foreach (['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'] as $tz => $lbl): ?>
            <option value="<?= $tz ?>" <?= old('timezone', $location['timezone'] ?? 'Asia/Jakarta') === $tz ? 'selected' : '' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2">
        <label class="block text-xs font-medium mb-1">Alamat</label>
        <input name="address" id="address-input" maxlength="300" class="input-field" value="<?= esc(old('address', $location['address'] ?? '')) ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Latitude *</label>
        <input name="latitude" id="lat-input" type="number" step="0.000001" min="-90" max="90" required class="input-field font-mono" value="<?= esc($latVal) ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Longitude *</label>
        <input name="longitude" id="lng-input" type="number" step="0.000001" min="-180" max="180" required class="input-field font-mono" value="<?= esc($lngVal) ?>">
      </div>
      <div class="sm:col-span-2">
        <div class="flex items-center justify-between mb-1">
          <label for="radius-range" class="text-xs font-medium">Radius Geofence (20 m – 500 m)</label>
          <span id="radius-label" class="text-xs font-semibold text-teal-700 dark:text-teal-400"><?= $radiusVal ?> m</span>
        </div>
        <input name="radius_m" id="radius-range" type="range" min="20" max="500" step="5" value="<?= $radiusVal ?>" class="w-full accent-teal-700">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Berlaku Mulai (Opsional)</label>
        <input name="valid_from" type="date" class="input-field" value="<?= esc(old('valid_from', $location['valid_from'] ?? '')) ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Berlaku Sampai (Opsional, mis. proyek)</label>
        <input name="valid_until" type="date" class="input-field" value="<?= esc(old('valid_until', $location['valid_until'] ?? '')) ?>">
      </div>
    </div>

    <div class="space-y-3 pt-2 border-t border-slate-200 dark:border-slate-800">
      <div>
        <label class="block text-xs font-medium mb-1">Penugasan Karyawan</label>
        <select name="assign_mode" id="assign-mode" class="input-field sm:w-64">
          <option value="ALL" <?= $assignMode === 'ALL' ? 'selected' : '' ?>>Semua Karyawan</option>
          <option value="DEPARTMENT" <?= $assignMode === 'DEPARTMENT' ? 'selected' : '' ?>>Departemen Tertentu</option>
          <option value="SELECTED" <?= $assignMode === 'SELECTED' ? 'selected' : '' ?>>Karyawan Tertentu</option>
        </select>
      </div>

      <div id="dept-picker" class="<?= $assignMode === 'DEPARTMENT' ? '' : 'hidden' ?>">
        <label class="block text-xs font-medium mb-1">Pilih Departemen</label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto p-2 border border-slate-200 dark:border-slate-700 rounded-lg">
          <?php foreach ($departments as $d): ?>
            <label class="flex items-center gap-2 text-xs">
              <input type="checkbox" name="department_ids[]" value="<?= esc($d['id']) ?>" <?= in_array($d['id'], $selectedDep, true) ? 'checked' : '' ?>>
              <span><?= esc($d['name']) ?> (<?= esc($d['code']) ?>)</span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div id="emp-picker" class="<?= $assignMode === 'SELECTED' ? '' : 'hidden' ?>">
        <label class="block text-xs font-medium mb-1">Pilih Karyawan</label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-2 border border-slate-200 dark:border-slate-700 rounded-lg">
          <?php foreach ($employees as $e): ?>
            <label class="flex items-center gap-2 text-xs">
              <input type="checkbox" name="employee_ids[]" value="<?= esc($e['id']) ?>" <?= in_array($e['id'], $selectedEmp, true) ? 'checked' : '' ?>>
              <span><?= esc($e['full_name']) ?> (<?= esc($e['employee_no']) ?>)</span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <label class="flex items-center gap-2 text-sm pt-1">
        <input type="checkbox" name="is_active" value="1" <?= old('is_active', $location['is_active'] ?? 1) ? 'checked' : '' ?>>
        <span>Titik Absensi aktif</span>
      </label>
    </div>

    <div class="flex justify-end gap-2">
      <a href="<?= base_url('locations') ?>" class="btn-secondary">Batal</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Titik Absensi' ?></button>
    </div>
  </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/vendor/leaflet/leaflet.js') ?>"></script>
<script>
(function () {
  const latInput = document.getElementById('lat-input');
  const lngInput = document.getElementById('lng-input');
  const radiusRange = document.getElementById('radius-range');
  const radiusLabel = document.getElementById('radius-label');
  const statusEl = document.getElementById('map-status');
  const addrInput = document.getElementById('address-input');

  const initLat = parseFloat(latInput.value) || -6.175392;
  const initLng = parseFloat(lngInput.value) || 106.827153;
  const initRadius = parseInt(radiusRange.value, 10) || 100;

  const map = L.map('location-map').setView([initLat, initLng], 16);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
  }).addTo(map);

  const marker = L.marker([initLat, initLng], { draggable: true }).addTo(map);
  const circle = L.circle([initLat, initLng], {
    radius: initRadius,
    color: '#0f766e',
    fillColor: '#0f766e',
    fillOpacity: 0.15
  }).addTo(map);

  function setPosition(lat, lng, pan) {
    latInput.value = Number(lat).toFixed(6);
    lngInput.value = Number(lng).toFixed(6);
    marker.setLatLng([lat, lng]);
    circle.setLatLng([lat, lng]);
    if (pan) map.setView([lat, lng], Math.max(map.getZoom(), 16));
  }

  marker.on('dragend', () => {
    const pos = marker.getLatLng();
    setPosition(pos.lat, pos.lng, false);
  });

  map.on('click', (e) => setPosition(e.latlng.lat, e.latlng.lng, false));

  latInput.addEventListener('change', () => setPosition(parseFloat(latInput.value), parseFloat(lngInput.value), true));
  lngInput.addEventListener('change', () => setPosition(parseFloat(latInput.value), parseFloat(lngInput.value), true));

  radiusRange.addEventListener('input', () => {
    const r = parseInt(radiusRange.value, 10);
    radiusLabel.textContent = r + ' m';
    circle.setRadius(r);
  });

  document.getElementById('btn-my-loc').addEventListener('click', () => {
    if (!navigator.geolocation) {
      statusEl.textContent = 'Browser tidak mendukung GPS.';
      return;
    }
    statusEl.textContent = 'Mengambil posisi GPS Anda...';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setPosition(pos.coords.latitude, pos.coords.longitude, true);
        statusEl.textContent = 'Posisi ditetapkan dari GPS Anda (akurasi ±' + Math.round(pos.coords.accuracy) + ' m).';
      },
      () => { statusEl.textContent = 'Izin lokasi ditolak atau GPS tidak tersedia.'; },
      { enableHighAccuracy: true, timeout: 10000 }
    );
  });

  document.getElementById('btn-search-addr').addEventListener('click', async () => {
    const q = document.getElementById('map-search').value.trim();
    if (!q) return;
    statusEl.textContent = 'Mencari alamat...';
    try {
      const res = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q));
      const data = await res.json();
      if (!data.length) {
        statusEl.textContent = 'Alamat tidak ditemukan. Coba kata kunci lebih spesifik atau klik peta langsung.';
        return;
      }
      setPosition(parseFloat(data[0].lat), parseFloat(data[0].lon), true);
      if (!addrInput.value) addrInput.value = data[0].display_name.slice(0, 300);
      statusEl.textContent = 'Ditemukan: ' + data[0].display_name;
    } catch {
      statusEl.textContent = 'Gagal menghubungi layanan pencarian alamat. Geser pin secara manual.';
    }
  });

  const assignSel = document.getElementById('assign-mode');
  assignSel.addEventListener('change', () => {
    document.getElementById('dept-picker').classList.toggle('hidden', assignSel.value !== 'DEPARTMENT');
    document.getElementById('emp-picker').classList.toggle('hidden', assignSel.value !== 'SELECTED');
  });
})();
</script>
<?= $this->endSection() ?>
