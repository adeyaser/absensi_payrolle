<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-2xl mx-auto space-y-4">
  <div>
    <h1 class="text-xl font-semibold">Pendaftaran Wajah</h1>
    <p class="text-xs text-slate-500 dark:text-slate-400">Ambil 3 sudut wajah (depan, sedikit kiri, sedikit kanan). Data disimpan sebagai vektor terenkripsi, bukan foto mentah.</p>
  </div>

  <?php if ($templateMeta !== null): ?>
    <div class="card p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="text-xs space-y-0.5">
        <div class="font-semibold text-emerald-700 dark:text-emerald-400">Wajah sudah terdaftar</div>
        <div class="text-slate-500">Terdaftar: <?= esc(fmt_dt($templateMeta['created_at'])) ?> · Model: <?= esc($templateMeta['model_version']) ?> · Persetujuan: <?= esc($templateMeta['consent_text_version']) ?></div>
      </div>
      <form method="post" action="<?= base_url('face/revoke') ?>" onsubmit="return confirm('Hapus data biometrik wajah Anda? Anda perlu mendaftar ulang agar absen terverifikasi otomatis.')">
        <?= csrf_field() ?>
        <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus Data Wajah</button>
      </form>
    </div>
  <?php endif; ?>

  <div class="card p-5 space-y-4">
    <!-- Persetujuan UU PDP -->
    <div class="rounded-lg bg-slate-50 dark:bg-slate-800/60 p-3.5 text-xs text-slate-700 dark:text-slate-300 space-y-2">
      <div class="font-semibold">Persetujuan Pemrosesan Data Biometrik (UU PDP — <?= esc($consentVersion) ?>)</div>
      <p>Data fitur wajah Anda (vektor matematis terenkripsi) digunakan semata-mata untuk memverifikasi kehadiran kerja di perusahaan ini. Data disimpan terenkripsi, tidak dibagikan ke pihak ketiga, dan dihapus paling lambat 12 bulan setelah status kepegawaian berakhir atau kapan saja atas permintaan Anda.</p>
      <label class="flex items-start gap-2 pt-1 font-medium cursor-pointer">
        <input type="checkbox" id="consent-check" class="mt-0.5">
        <span>Saya menyetujui pemrosesan data biometrik wajah untuk keperluan absensi.</span>
      </label>
    </div>

    <div class="space-y-3">
      <div id="enroll-status" class="text-xs text-slate-600 dark:text-slate-400">Centang persetujuan lalu aktifkan kamera.</div>

      <div class="relative bg-slate-950 rounded-xl overflow-hidden aspect-[4/3] flex items-center justify-center">
        <video id="enroll-video" autoplay muted playsinline class="w-full h-full object-cover scale-x-[-1] hidden"></video>
        <div id="video-placeholder" class="text-xs text-slate-400 px-4 text-center">Kamera belum aktif</div>
      </div>

      <div class="grid grid-cols-3 gap-2 text-center text-xs">
        <div id="slot-0" class="p-2 rounded-lg border border-slate-200 dark:border-slate-700">1. Hadap Depan</div>
        <div id="slot-1" class="p-2 rounded-lg border border-slate-200 dark:border-slate-700">2. Sedikit Kiri</div>
        <div id="slot-2" class="p-2 rounded-lg border border-slate-200 dark:border-slate-700">3. Sedikit Kanan</div>
      </div>

      <div class="flex flex-wrap gap-2">
        <button type="button" id="btn-start-cam" class="btn-secondary flex-1">Aktifkan Kamera</button>
        <button type="button" id="btn-capture" class="btn-primary flex-1" disabled>Ambil Sampel (0/3)</button>
      </div>

      <button type="button" id="btn-save-enroll" class="btn-primary w-full hidden">Simpan Pendaftaran Wajah</button>
    </div>
  </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/vendor/face-api/face-api.js') ?>"></script>
<script>
(function () {
  const MODEL_URL = window.appUrl('/assets/vendor/face-api/models');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const video = document.getElementById('enroll-video');
  const placeholder = document.getElementById('video-placeholder');
  const statusEl = document.getElementById('enroll-status');
  const consentEl = document.getElementById('consent-check');
  const btnStart = document.getElementById('btn-start-cam');
  const btnCapture = document.getElementById('btn-capture');
  const btnSave = document.getElementById('btn-save-enroll');

  let modelsReady = false;
  let stream = null;
  const descriptors = [];
  const scores = [];
  const prompts = ['Hadap lurus ke kamera', 'Tengok sedikit ke kiri', 'Tengok sedikit ke kanan'];

  async function ensureModels() {
    if (modelsReady) return;
    statusEl.textContent = 'Memuat model deteksi wajah (tersimpan otomatis untuk kunjungan berikutnya)...';
    await Promise.all([
      faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
      faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODEL_URL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL),
    ]);
    modelsReady = true;
  }

  async function openCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      throw new Error('Browser tidak mengizinkan kamera pada alamat ini. Gunakan http://localhost/absensi/ atau HTTPS.');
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

  function cameraErrorMessage(err) {
    if (!err) return 'Kamera tidak dapat diakses.';
    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
      return 'Izin kamera ditolak. Klik ikon gembok/kamera di bilah alamat browser, izinkan kamera, lalu coba lagi.';
    }
    if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
      return 'Kamera tidak ditemukan pada perangkat ini. Pastikan webcam terhubung.';
    }
    if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
      return 'Kamera sedang dipakai aplikasi lain (mis. Zoom/Meet/Kamera Windows). Tutup aplikasi tersebut lalu coba lagi.';
    }
    return err.message || 'Kamera tidak dapat diakses.';
  }

  btnStart.addEventListener('click', async () => {
    if (!consentEl.checked) {
      statusEl.textContent = 'Centang persetujuan pemrosesan data biometrik terlebih dahulu.';
      return;
    }
    btnStart.disabled = true;
    statusEl.textContent = 'Meminta izin dan menyalakan kamera...';

    try {
      stream = await openCamera();
      video.srcObject = stream;
      video.classList.remove('hidden');
      placeholder.classList.add('hidden');
      await video.play();
    } catch (err) {
      btnStart.disabled = false;
      statusEl.textContent = cameraErrorMessage(err);
      return;
    }

    try {
      await ensureModels();
      btnCapture.disabled = false;
      statusEl.textContent = 'Kamera aktif. Sampel 1/3: ' + prompts[0] + '.';
    } catch {
      btnStart.disabled = false;
      statusEl.textContent = 'Kamera aktif, tetapi model deteksi wajah gagal dimuat. Muat ulang halaman lalu coba lagi.';
    }
  });

  btnCapture.addEventListener('click', async () => {
    if (descriptors.length >= 3) return;
    btnCapture.disabled = true;
    statusEl.textContent = 'Mendeteksi wajah... pastikan hanya ada satu wajah dan pencahayaan cukup.';
    try {
      const detections = await faceapi
        .detectAllFaces(video, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
        .withFaceLandmarks(true)
        .withFaceDescriptors();

      if (detections.length === 0) {
        statusEl.textContent = 'Wajah tidak terdeteksi. Dekatkan wajah ke kamera di tempat cukup terang.';
        btnCapture.disabled = false;
        return;
      }
      if (detections.length > 1) {
        statusEl.textContent = 'Terdeteksi lebih dari satu wajah. Pastikan hanya wajah Anda di depan kamera.';
        btnCapture.disabled = false;
        return;
      }

      const det = detections[0];
      const idx = descriptors.length;
      descriptors.push(Array.from(det.descriptor));
      scores.push(det.detection.score);

      const slot = document.getElementById('slot-' + idx);
      slot.classList.add('bg-emerald-50', 'border-emerald-500', 'text-emerald-800', 'dark:bg-emerald-950/60', 'dark:text-emerald-300');
      slot.textContent += ' ✓';

      btnCapture.textContent = `Ambil Sampel (${descriptors.length}/3)`;
      if (descriptors.length < 3) {
        statusEl.textContent = `Sampel ${descriptors.length} berhasil. Berikutnya: ${prompts[descriptors.length]}.`;
        btnCapture.disabled = false;
      } else {
        statusEl.textContent = '3 sudut wajah lengkap. Klik "Simpan Pendaftaran Wajah".';
        btnSave.classList.remove('hidden');
      }
    } catch {
      statusEl.textContent = 'Gagal memproses frame kamera. Coba lagi.';
      btnCapture.disabled = false;
    }
  });

  btnSave.addEventListener('click', async () => {
    btnSave.disabled = true;
    statusEl.textContent = 'Menyimpan dan mengenkripsi data wajah...';
    const avgScore = scores.reduce((a, b) => a + b, 0) / scores.length;

    try {
      const res = await fetch(window.appUrl('/api/face/enroll'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({
          descriptors,
          consent_accepted: consentEl.checked,
          quality_score: Number(avgScore.toFixed(3)),
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        statusEl.textContent = data.error || data.message || 'Gagal menyimpan pendaftaran wajah.';
        btnSave.disabled = false;
        return;
      }
      if (stream) stream.getTracks().forEach((t) => t.stop());
      window.location.href = window.appUrl('/attendance');
    } catch {
      statusEl.textContent = 'Koneksi terputus saat menyimpan. Coba lagi.';
      btnSave.disabled = false;
    }
  });
})();
</script>
<?= $this->endSection() ?>
