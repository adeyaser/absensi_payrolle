<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$checkedIn  = isset($todayRecords['CHECK_IN']);
$checkedOut = isset($todayRecords['CHECK_OUT']);
$nextType   = ! $checkedIn ? 'CHECK_IN' : (! $checkedOut ? 'CHECK_OUT' : null);
?>
<div class="max-w-lg mx-auto space-y-4">
  <div class="flex items-center justify-between">
    <div>
      <h1 class="text-xl font-semibold">Absen Hari Ini</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400"><?= esc($today) ?></p>
    </div>
    <span id="clock-live" class="text-lg font-semibold tabular-nums text-teal-700 dark:text-teal-400">--:--:--</span>
  </div>

  <!-- Banner antrean offline -->
  <div id="offline-queue-box" class="hidden card p-3.5 border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 flex items-center justify-between gap-2 text-xs">
    <span id="offline-queue-text"></span>
    <button type="button" id="btn-sync-queue" class="btn-secondary text-xs py-1 px-2.5">Kirim Sekarang</button>
  </div>

  <!-- Langkah 1: Chip Lokasi Real-time -->
  <div class="card p-4 space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">1. Lokasi GPS</span>
      <button type="button" id="btn-refresh-gps" class="text-xs text-teal-700 dark:text-teal-400 hover:underline">Perbarui GPS</button>
    </div>
    <div id="gps-chip" class="text-sm font-medium text-slate-600 dark:text-slate-300">Mencari sinyal GPS...</div>
    <div id="gps-address" class="hidden flex items-start gap-1.5 text-xs text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-slate-800/70 rounded-lg px-2.5 py-2">
      <svg class="w-3.5 h-3.5 mt-0.5 shrink-0 text-teal-600 dark:text-teal-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6-5.686-6-10a6 6 0 1112 0c0 4.314-6 10-6 10z"/><circle cx="12" cy="11" r="2.2"/></svg>
      <span id="gps-address-text" class="leading-relaxed">Mendeteksi alamat...</span>
    </div>
    <div id="gps-detail" class="text-xs text-slate-500"></div>
  </div>

  <?php if ($nextType === null): ?>
    <div class="card p-6 text-center space-y-2">
      <div class="text-base font-semibold text-emerald-700 dark:text-emerald-400">Absen hari ini sudah lengkap</div>
      <p class="text-xs text-slate-500">
        Masuk: <?= esc(fmt_dt($todayRecords['CHECK_IN']['captured_at'], 'H:i')) ?> ·
        Pulang: <?= esc(fmt_dt($todayRecords['CHECK_OUT']['captured_at'], 'H:i')) ?>
      </p>
      <div class="pt-2"><a href="<?= base_url('attendance/history') ?>" class="btn-secondary">Lihat Riwayat</a></div>
    </div>
  <?php else: ?>
    <!-- Langkah 2: Kamera & Verifikasi Wajah / Liveness -->
    <div class="card p-4 space-y-3">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">2. Verifikasi Wajah</span>
        <span id="liveness-badge" class="text-xs text-slate-500"><?= $hasFace ? 'Wajah terdaftar' : 'Belum daftar wajah (review manual)' ?></span>
      </div>

      <div class="relative bg-slate-950 rounded-xl overflow-hidden aspect-[4/3] flex items-center justify-center">
        <video id="att-video" autoplay muted playsinline class="w-full h-full object-cover scale-x-[-1] hidden"></video>
        <canvas id="att-canvas" class="hidden"></canvas>
        <div id="att-cam-placeholder" class="text-xs text-slate-400 px-4 text-center">Menyiapkan kamera...</div>
      </div>

      <div id="challenge-box" class="rounded-lg bg-slate-50 dark:bg-slate-800/70 px-3 py-2 text-xs text-slate-700 dark:text-slate-200">
        Menyiapkan tantangan liveness...
      </div>

      <!-- Langkah 3: Aksi Utama -->
      <div id="submit-feedback" class="hidden rounded-lg p-3 text-xs"></div>

      <button type="button" id="btn-submit-att" class="btn-primary w-full py-3 text-base" disabled>
        <?= $nextType === 'CHECK_IN' ? 'Catat Absen Masuk' : 'Catat Absen Pulang' ?>
      </button>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/offline-queue.js') ?>"></script>
<script src="<?= base_url('assets/vendor/face-api/face-api.js') ?>"></script>
<script>
(function () {
  const NEXT_TYPE = <?= json_encode($nextType) ?>;
  const HAS_FACE = <?= json_encode($hasFace) ?>;
  const MODEL_URL = window.appUrl('/assets/vendor/face-api/models');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;

  // Jam live lokal
  const clockEl = document.getElementById('clock-live');
  function tickClock() {
    clockEl.textContent = new Date().toLocaleTimeString('id-ID', { hour12: false });
  }
  tickClock();
  setInterval(tickClock, 1000);

  // Sinkronisasi antrean offline
  const queueBox = document.getElementById('offline-queue-box');
  const queueText = document.getElementById('offline-queue-text');
  async function refreshQueueUI() {
    const items = await window.OfflineAttendanceQueue.list();
    if (items.length === 0) {
      queueBox.classList.add('hidden');
      return;
    }
    queueBox.classList.remove('hidden');
    queueText.textContent = `${items.length} absensi offline menunggu sinkronisasi.`;
  }
  document.getElementById('btn-sync-queue').addEventListener('click', async () => {
    const res = await window.OfflineAttendanceQueue.syncAll(csrf);
    await refreshQueueUI();
    if (res.synced > 0) location.reload();
  });
  window.addEventListener('online', async () => {
    const res = await window.OfflineAttendanceQueue.syncAll(csrf);
    await refreshQueueUI();
    if (res.synced > 0) location.reload();
  });
  refreshQueueUI();

  // State GPS
  let currentCoords = null;
  let geoPassed = false;
  let lastGeocodedKey = null;
  const gpsChip = document.getElementById('gps-chip');
  const gpsAddressBox = document.getElementById('gps-address');
  const gpsAddressText = document.getElementById('gps-address-text');
  const gpsDetail = document.getElementById('gps-detail');

  async function resolveGpsAddress(lat, lng) {
    gpsAddressBox.classList.remove('hidden');
    if (!navigator.onLine) {
      gpsAddressText.textContent = 'Mode offline: alamat GPS tidak dapat dimuat.';
      return;
    }

    const key = `${lat.toFixed(4)},${lng.toFixed(4)}`;
    if (key === lastGeocodedKey && gpsAddressText.dataset.resolved === '1') {
      return;
    }

    gpsAddressText.textContent = 'Mendeteksi alamat dari GPS...';
    gpsAddressText.dataset.resolved = '0';

    try {
      const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&zoom=18&addressdetails=1&accept-language=id`;
      const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
      if (res.ok) {
        const data = await res.json();
        if (data && data.display_name) {
          gpsAddressText.textContent = data.display_name;
          gpsAddressText.dataset.resolved = '1';
          lastGeocodedKey = key;
          return;
        }
      }
    } catch {}

    // Fallback jika Nominatim sedang sibuk / rate-limit
    try {
      const fbUrl = `https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${encodeURIComponent(lat)}&longitude=${encodeURIComponent(lng)}&localityLanguage=id`;
      const res = await fetch(fbUrl, { headers: { 'Accept': 'application/json' } });
      if (res.ok) {
        const d = await res.json();
        const parts = [d.locality, d.city, d.principalSubdivision, d.countryName].filter(Boolean);
        if (parts.length > 0) {
          gpsAddressText.textContent = parts.join(', ');
          gpsAddressText.dataset.resolved = '1';
          lastGeocodedKey = key;
          return;
        }
      }
    } catch {}

    gpsAddressText.textContent = 'Alamat tidak dapat dimuat otomatis (koordinat tetap tercatat).';
  }

  async function updateGpsPreview(coords) {
    currentCoords = {
      lat: coords.latitude,
      lng: coords.longitude,
      accuracy: coords.accuracy,
    };
    gpsDetail.textContent = `Akurasi ±${Math.round(coords.accuracy)} m · ${coords.latitude.toFixed(5)}, ${coords.longitude.toFixed(5)}`;
    resolveGpsAddress(coords.latitude, coords.longitude);

    if (!navigator.onLine) {
      geoPassed = true;
      gpsChip.textContent = 'Mode offline: koordinat tersimpan lokal (verifikasi saat sinkron).';
      gpsChip.className = 'text-sm font-medium text-amber-700 dark:text-amber-300';
      updateSubmitState();
      return;
    }

    try {
      const res = await fetch(window.appUrl('/api/attendance/preview'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(currentCoords),
      });
      const data = await res.json();
      geoPassed = !!data.ok;
      gpsChip.textContent = data.message || 'Status lokasi diperbarui.';
      gpsChip.className = data.ok
        ? 'text-sm font-medium text-emerald-700 dark:text-emerald-400'
        : 'text-sm font-medium text-rose-700 dark:text-rose-400';
    } catch {
      gpsChip.textContent = 'Gagal memverifikasi jarak ke server. Periksa koneksi.';
      gpsChip.className = 'text-sm font-medium text-amber-700 dark:text-amber-300';
    }
    updateSubmitState();
  }

  function requestGps() {
    if (!navigator.geolocation) {
      gpsChip.textContent = 'Perangkat tidak mendukung GPS.';
      return;
    }
    gpsChip.textContent = 'Mengambil lokasi GPS...';
    navigator.geolocation.getCurrentPosition(
      (pos) => updateGpsPreview(pos.coords),
      (err) => {
        const msg = err.code === 1
          ? 'Izin lokasi ditolak. Aktifkan izin lokasi di browser lalu tekan Perbarui GPS.'
          : 'GPS timeout. Pindah ke area terbuka lalu tekan Perbarui GPS.';
        gpsChip.textContent = msg;
        gpsChip.className = 'text-sm font-medium text-rose-700 dark:text-rose-400';
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 5000 }
    );
  }

  document.getElementById('btn-refresh-gps').addEventListener('click', requestGps);
  requestGps();

  if (!NEXT_TYPE) return;

  const video = document.getElementById('att-video');
  const canvas = document.getElementById('att-canvas');
  const camPlaceholder = document.getElementById('att-cam-placeholder');
  const challengeBox = document.getElementById('challenge-box');
  const btnSubmit = document.getElementById('btn-submit-att');
  const feedbackEl = document.getElementById('submit-feedback');

  let camReady = false;
  let modelsReady = false;
  let livenessToken = null;
  let livenessChallenge = null;
  let livenessPassed = false;
  let attemptCount = 0;

  function updateSubmitState() {
    btnSubmit.disabled = !(currentCoords && (geoPassed || !navigator.onLine) && camReady);
  }

  function showFeedback(text, isError) {
    feedbackEl.classList.remove('hidden', 'bg-rose-50', 'text-rose-800', 'bg-emerald-50', 'text-emerald-800', 'dark:bg-rose-950/50', 'dark:text-rose-200', 'dark:bg-emerald-950/50', 'dark:text-emerald-200');
    feedbackEl.classList.add(...(isError
      ? ['bg-rose-50', 'text-rose-800', 'dark:bg-rose-950/50', 'dark:text-rose-200']
      : ['bg-emerald-50', 'text-emerald-800', 'dark:bg-emerald-950/50', 'dark:text-emerald-200']));
    feedbackEl.textContent = text;
  }

  async function openCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      throw new Error('Browser memblokir kamera di alamat ini. Gunakan http://localhost/absensi/ atau HTTPS.');
    }
    try {
      return await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 } }, audio: false });
    } catch (e) {
      if (e && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError')) {
        return await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }
      throw e;
    }
  }

  async function initCameraAndModels() {
    try {
      const stream = await openCamera();
      video.srcObject = stream;
      video.classList.remove('hidden');
      camPlaceholder.classList.add('hidden');
      await video.play();
      camReady = true;
      updateSubmitState();
    } catch (err) {
      let msg = 'Kamera tidak dapat diakses.';
      if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
        msg = 'Izin kamera ditolak. Izinkan kamera di bilah alamat browser lalu muat ulang halaman.';
      } else if (err && (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError')) {
        msg = 'Kamera tidak ditemukan pada perangkat ini. Pastikan webcam terhubung.';
      } else if (err && (err.name === 'NotReadableError' || err.name === 'TrackStartError')) {
        msg = 'Kamera sedang digunakan aplikasi lain. Tutup aplikasi lain lalu muat ulang halaman.';
      } else if (err && err.message) {
        msg = err.message;
      }
      camPlaceholder.textContent = msg;
      return;
    }

    if (navigator.onLine) {
      try {
        const res = await fetch(window.appUrl('/api/face/challenge'), { headers: { 'Accept': 'application/json' } });
        const json = await res.json();
        if (json.ok) {
          livenessToken = json.data.token;
          livenessChallenge = json.data.challenge;
          challengeBox.textContent = 'Tantangan: ' + json.data.label;
        }
      } catch {
        challengeBox.textContent = 'Mode offline: foto bukti akan diverifikasi Atasan/Admin.';
      }
    } else {
      challengeBox.textContent = 'Mode offline: foto bukti akan disimpan dan disinkronkan otomatis.';
    }

    try {
      await Promise.all([
        faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
        faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODEL_URL),
        faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL),
      ]);
      modelsReady = true;
      startLivenessCheck();
    } catch {
      challengeBox.textContent = 'Model wajah gagal dimuat; foto bukti akan masuk antrean verifikasi.';
    }
  }

  // Deteksi liveness sederhana berbasis landmark 68 titik (kedip mata / gerak kepala kiri-kanan)
  function eyeAspectRatio(eye) {
    const dist = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    return (dist(eye[1], eye[5]) + dist(eye[2], eye[4])) / (2 * dist(eye[0], eye[3]));
  }

  function startLivenessCheck() {
    if (!modelsReady || !livenessChallenge) return;
    let baselineNoseRatio = null;

    const timer = setInterval(async () => {
      if (livenessPassed || video.readyState < 2) return;
      try {
        const det = await faceapi
          .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.45 }))
          .withFaceLandmarks(true);
        if (!det) return;

        const lm = det.landmarks;
        if (livenessChallenge === 'BLINK') {
          const ear = (eyeAspectRatio(lm.getLeftEye()) + eyeAspectRatio(lm.getRightEye())) / 2;
          if (ear < 0.24) {
            livenessPassed = true;
          }
        } else {
          const jaw = lm.getJawOutline();
          const nose = lm.getNose()[3];
          const ratio = (nose.x - jaw[0].x) / Math.max(1, jaw[16].x - jaw[0].x);
          if (baselineNoseRatio === null) {
            baselineNoseRatio = ratio;
          } else if (livenessChallenge === 'TURN_LEFT' && ratio > baselineNoseRatio + 0.08) {
            livenessPassed = true;
          } else if (livenessChallenge === 'TURN_RIGHT' && ratio < baselineNoseRatio - 0.08) {
            livenessPassed = true;
          }
        }

        if (livenessPassed) {
          clearInterval(timer);
          challengeBox.textContent = 'Liveness terverifikasi ✓. Silakan tekan tombol absen.';
          challengeBox.className = 'rounded-lg bg-emerald-50 dark:bg-emerald-950/50 px-3 py-2 text-xs font-medium text-emerald-800 dark:text-emerald-300';
        }
      } catch {}
    }, 350);
  }

  function capturePhotoBase64() {
    canvas.width = video.videoWidth || 480;
    canvas.height = video.videoHeight || 360;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/jpeg', 0.78);
  }

  btnSubmit.addEventListener('click', async () => {
    btnSubmit.disabled = true;
    attemptCount++;
    showFeedback('Memproses absensi...', false);

    let descriptor = [];
    if (modelsReady && HAS_FACE) {
      try {
        const det = await faceapi
          .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.45 }))
          .withFaceLandmarks(true)
          .withFaceDescriptor();
        if (det) {
          descriptor = Array.from(det.descriptor);
        }
      } catch {}
    }

    const payload = {
      type: NEXT_TYPE,
      lat: currentCoords.lat,
      lng: currentCoords.lng,
      accuracy: currentCoords.accuracy,
      client_time: new Date().toISOString(),
      photo: capturePhotoBase64(),
      descriptor,
      liveness_token: livenessPassed ? livenessToken : null,
      liveness_score: livenessPassed ? 0.95 : 0.0,
      attempt: attemptCount,
      device_fingerprint: window.getDeviceFingerprint(),
      device_label: window.getDeviceLabel(),
    };

    if (!navigator.onLine) {
      await window.OfflineAttendanceQueue.enqueue(payload);
      await refreshQueueUI();
      showFeedback('Tersimpan di antrean offline. Akan dikirim otomatis saat koneksi kembali.', false);
      return;
    }

    try {
      const res = await fetch(window.appUrl('/api/attendance/check'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!res.ok) {
        showFeedback(data.message || 'Gagal mencatat absensi.', true);
        btnSubmit.disabled = false;
        return;
      }
      showFeedback(data.message, false);
      setTimeout(() => { window.location.href = window.appUrl('/dashboard'); }, 1200);
    } catch {
      await window.OfflineAttendanceQueue.enqueue(payload);
      await refreshQueueUI();
      showFeedback('Koneksi terputus. Absen disimpan di antrean offline untuk dikirim otomatis.', false);
    }
  });

  initCameraAndModels();
})();
</script>
<?= $this->endSection() ?>
