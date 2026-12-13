<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$canUpdate = $currentUser->can('setting:update');
$logoUrl   = ! empty($branding['logo_path']) ? base_url($branding['logo_path']) : null;
$bgUrl     = ! empty($branding['bg_image_path']) ? base_url($branding['bg_image_path']) : null;
$activeColor = (string) old('theme_color', $branding['theme_color']);
$accentHex   = (string) old('accent_hex', $branding['accent_hex']);
$bgColor     = (string) old('bg_color', $branding['bg_color'] ?? '#f2f2f7');
$fontColor   = (string) old('font_color', $branding['font_color'] ?? '#0f172a');
$hasCustomBg   = ! empty($branding['bg_color']);
$hasCustomFont = ! empty($branding['font_color']);
?>
<div class="max-w-2xl space-y-5">
  <div>
    <h1 class="text-xl font-bold tracking-tight">Pengaturan Sistem</h1>
    <p class="text-xs text-slate-500 dark:text-zinc-400">Sesuaikan nama aplikasi, logo, warna tema, latar belakang, jenis font, dan warna teks.</p>
  </div>

  <!-- Pratinjau Langsung -->
  <div class="card p-4 flex items-center gap-3.5">
    <?php if ($logoUrl !== null): ?>
      <img src="<?= esc($logoUrl) ?>" alt="Logo" class="w-12 h-12 rounded-2xl object-cover shrink-0 border border-slate-200/70 dark:border-zinc-700">
    <?php else: ?>
      <div class="w-12 h-12 rounded-2xl bg-brand flex items-center justify-center text-lg font-bold shrink-0">
        <?= esc(mb_strtoupper(mb_substr($branding['app_name'], 0, 1))) ?>
      </div>
    <?php endif; ?>
    <div class="min-w-0 flex-1">
      <div class="font-bold text-base truncate"><?= esc($branding['app_name']) ?></div>
      <div class="text-xs text-slate-500 dark:text-zinc-400 truncate"><?= esc($branding['app_tagline'] ?: 'Sistem Absensi & Payroll') ?></div>
    </div>
    <span class="badge bg-brand-soft"><?= esc($branding['palette']['label']) ?> · <?= esc($branding['font']['label']) ?></span>
  </div>

  <form method="post" action="<?= base_url('settings/branding') ?>" enctype="multipart/form-data" class="card p-5 space-y-6">
    <?= csrf_field() ?>

    <!-- 1. Identitas & Logo -->
    <section class="space-y-4">
      <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Identitas & Logo</h2>
      <div>
        <label for="app_name" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Nama Sistem / Aplikasi *</label>
        <input id="app_name" name="app_name" type="text" required maxlength="60"
               value="<?= esc(old('app_name', $branding['app_name'])) ?>"
               class="input-field" placeholder="mis. Absensi PT Maju Bersama" <?= ! $canUpdate ? 'disabled' : '' ?>>
      </div>

      <div>
        <label for="app_tagline" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Tagline / Subjudul</label>
        <input id="app_tagline" name="app_tagline" type="text" maxlength="120"
               value="<?= esc(old('app_tagline', $branding['app_tagline'])) ?>"
               class="input-field" placeholder="mis. Portal Kehadiran & Payroll Karyawan" <?= ! $canUpdate ? 'disabled' : '' ?>>
      </div>

      <div>
        <label for="logo" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Logo Aplikasi (PNG/JPG/WebP/SVG · maks. 1 MB)</label>
        <input id="logo" name="logo" type="file" accept=".png,.jpg,.jpeg,.webp,.svg" class="input-field" <?= ! $canUpdate ? 'disabled' : '' ?>>
      </div>
    </section>

    <!-- 2. Warna Tema, Latar Belakang & Warna Font -->
    <section class="space-y-4 pt-4 border-t border-slate-200/70 dark:border-zinc-800">
      <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Warna & Latar Belakang</h2>

      <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-2">Preset Warna Aksen</label>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
          <?php foreach ($themePresets as $key => $preset): ?>
            <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-colors <?= $activeColor === $key ? 'border-slate-900 dark:border-white bg-black/5 dark:bg-white/10' : 'border-slate-200/80 dark:border-zinc-800' ?>">
              <input type="radio" name="theme_color" value="<?= esc($key) ?>" data-hex="<?= esc($preset['c600']) ?>"
                     <?= $activeColor === $key ? 'checked' : '' ?> <?= ! $canUpdate ? 'disabled' : '' ?> class="sr-only theme-preset-radio">
              <span class="w-5 h-5 rounded-full shrink-0" style="background-color: <?= esc($preset['c600']) ?>;"></span>
              <span class="text-xs font-medium"><?= esc($preset['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label for="accent_hex" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Warna Aksen Kustom</label>
          <div class="flex items-center gap-2">
            <input id="accent_hex" name="accent_hex" type="color" value="<?= esc($accentHex) ?>"
                   class="h-10 w-12 rounded-xl border border-slate-200 dark:border-zinc-700 cursor-pointer bg-transparent p-0.5" <?= ! $canUpdate ? 'disabled' : '' ?>>
            <span id="accent_hex_text" class="text-xs font-mono text-slate-500"><?= esc($accentHex) ?></span>
          </div>
        </div>

        <div>
          <label class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5 cursor-pointer">
            <input type="checkbox" name="use_custom_bg_color" value="1" <?= $hasCustomBg ? 'checked' : '' ?> <?= ! $canUpdate ? 'disabled' : '' ?>>
            <span>Warna Latar Kustom</span>
          </label>
          <div class="flex items-center gap-2">
            <input id="bg_color" name="bg_color" type="color" value="<?= esc($bgColor) ?>"
                   class="h-10 w-12 rounded-xl border border-slate-200 dark:border-zinc-700 cursor-pointer bg-transparent p-0.5" <?= ! $canUpdate ? 'disabled' : '' ?>>
            <span class="text-xs font-mono text-slate-500"><?= esc($bgColor) ?></span>
          </div>
        </div>

        <div>
          <label class="flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5 cursor-pointer">
            <input type="checkbox" name="use_custom_font_color" value="1" <?= $hasCustomFont ? 'checked' : '' ?> <?= ! $canUpdate ? 'disabled' : '' ?>>
            <span>Warna Font Kustom</span>
          </label>
          <div class="flex items-center gap-2">
            <input id="font_color" name="font_color" type="color" value="<?= esc($fontColor) ?>"
                   class="h-10 w-12 rounded-xl border border-slate-200 dark:border-zinc-700 cursor-pointer bg-transparent p-0.5" <?= ! $canUpdate ? 'disabled' : '' ?>>
            <span class="text-xs font-mono text-slate-500"><?= esc($fontColor) ?></span>
          </div>
        </div>
      </div>

      <div>
        <label for="bg_image" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Gambar Latar Belakang (JPG/PNG/WebP · maks. 2 MB)</label>
        <input id="bg_image" name="bg_image" type="file" accept=".png,.jpg,.jpeg,.webp" class="input-field" <?= ! $canUpdate ? 'disabled' : '' ?>>
        <?php if ($bgUrl !== null): ?>
          <div class="mt-2 flex items-center gap-3">
            <img src="<?= esc($bgUrl) ?>" alt="Background" class="w-20 h-12 rounded-lg object-cover border border-slate-200 dark:border-zinc-700">
            <span class="text-xs text-slate-500">Gambar latar aktif (dilapisi transparansi agar teks tetap terbaca).</span>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- 3. Tipografi & Mode Tema -->
    <section class="space-y-4 pt-4 border-t border-slate-200/70 dark:border-zinc-800">
      <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Tipografi & Mode Tampilan</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label for="font_family" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Jenis Font</label>
          <select id="font_family" name="font_family" class="input-field" <?= ! $canUpdate ? 'disabled' : '' ?>>
            <?php $activeFont = (string) old('font_family', $branding['font_family']); ?>
            <?php foreach ($fontPresets as $fKey => $fCfg): ?>
              <option value="<?= esc($fKey) ?>" <?= $activeFont === $fKey ? 'selected' : '' ?>><?= esc($fCfg['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="theme_mode" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Mode Tema Default</label>
          <select id="theme_mode" name="theme_mode" class="input-field" <?= ! $canUpdate ? 'disabled' : '' ?>>
            <?php $activeMode = (string) old('theme_mode', $branding['theme_mode']); ?>
            <?php foreach ($themeModes as $modeKey => $modeLabel): ?>
              <option value="<?= esc($modeKey) ?>" <?= $activeMode === $modeKey ? 'selected' : '' ?>><?= esc($modeLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

    <?php if ($canUpdate): ?>
      <div class="flex justify-end pt-2">
        <button type="submit" class="btn-primary w-full sm:w-auto">Simpan Pengaturan</button>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($canUpdate): ?>
    <!-- Pengaturan Operasional Absensi (GPS) -->
    <form method="post" action="<?= base_url('settings/attendance') ?>" class="card p-5 space-y-4">
      <?= csrf_field() ?>
      <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Parameter Absensi & GPS</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
        <div>
          <label for="max_gps_accuracy_m" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Batas Akurasi GPS Maksimal (meter)</label>
          <input id="max_gps_accuracy_m" name="max_gps_accuracy_m" type="number" min="10" max="1000" step="5" required
                 value="<?= esc((string) old('max_gps_accuracy_m', $maxGpsAccuracy ?? 50)) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <button type="submit" class="btn-primary w-full sm:w-auto">Simpan Parameter GPS</button>
        </div>
      </div>
      <p class="text-xs text-slate-500 dark:text-zinc-400">
        Rekomendasi produksi untuk HP: <strong>50 m</strong> (maks. 100 m untuk area gedung tertutup). Nilai lebih tinggi (mis. 250–300 m) hanya disarankan saat uji coba di laptop/PC.
      </p>
    </form>

    <!-- Pengaturan Shift & Toleransi Keterlambatan -->
    <div class="card p-5 space-y-5">
      <div>
        <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Jam Kerja, Shift & Toleransi Keterlambatan</h2>
        <p class="text-xs text-slate-500 dark:text-zinc-400 mt-1">Dipakai untuk menentukan status tepat waktu, terlambat, dan pulang lebih awal saat absen.</p>
      </div>

      <div class="space-y-3">
        <?php foreach ($shifts as $sh): ?>
          <?php $isDef = $sh['id'] === ($defaultShiftId ?? ''); ?>
          <form method="post" action="<?= base_url('settings/shifts') ?>/<?= esc($sh['id']) ?>" class="p-3.5 rounded-xl border border-slate-200/80 dark:border-zinc-800 space-y-3">
            <?= csrf_field() ?>
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-semibold"><?= esc($sh['name']) ?></span>
              <?php if ($isDef): ?>
                <span class="badge bg-brand-soft">Shift Default</span>
              <?php endif; ?>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
              <div>
                <label class="block text-[11px] text-slate-500 mb-1">Nama Shift</label>
                <input type="text" name="name" required maxlength="60" value="<?= esc($sh['name']) ?>" class="input-field">
              </div>
              <div>
                <label class="block text-[11px] text-slate-500 mb-1">Jam Masuk</label>
                <input type="time" name="start_time" required value="<?= esc(substr((string) $sh['start_time'], 0, 5)) ?>" class="input-field tabular-nums">
              </div>
              <div>
                <label class="block text-[11px] text-slate-500 mb-1">Jam Pulang</label>
                <input type="time" name="end_time" required value="<?= esc(substr((string) $sh['end_time'], 0, 5)) ?>" class="input-field tabular-nums">
              </div>
              <div>
                <label class="block text-[11px] text-slate-500 mb-1">Toleransi (menit)</label>
                <input type="number" name="late_tolerance_min" min="0" max="180" required value="<?= (int) $sh['late_tolerance_min'] ?>" class="input-field tabular-nums">
              </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
              <div class="flex flex-wrap items-center gap-4 text-xs text-slate-600 dark:text-zinc-300">
                <label class="flex items-center gap-1.5 cursor-pointer">
                  <input type="checkbox" name="crosses_midnight" value="1" <?= ! empty($sh['crosses_midnight']) ? 'checked' : '' ?>>
                  <span>Lintas tengah malam</span>
                </label>
                <?php if (! $isDef): ?>
                  <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="checkbox" name="set_as_default" value="1">
                    <span>Jadikan shift default</span>
                  </label>
                <?php endif; ?>
              </div>
              <button type="submit" class="btn-secondary text-xs">Simpan Shift</button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>

      <!-- Tambah Shift Baru -->
      <details class="rounded-xl border border-dashed border-slate-300 dark:border-zinc-700 p-3.5">
        <summary class="text-xs font-semibold cursor-pointer text-brand">+ Tambah Shift Baru</summary>
        <form method="post" action="<?= base_url('settings/shifts') ?>" class="mt-3 space-y-3">
          <?= csrf_field() ?>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Nama Shift *</label>
              <input type="text" name="name" required maxlength="60" placeholder="mis. Shift Malam" class="input-field">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Jam Masuk *</label>
              <input type="time" name="start_time" required value="08:00" class="input-field">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Jam Pulang *</label>
              <input type="time" name="end_time" required value="17:00" class="input-field">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Toleransi (menit)</label>
              <input type="number" name="late_tolerance_min" min="0" max="180" required value="10" class="input-field">
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-4 text-xs text-slate-600 dark:text-zinc-300">
              <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" name="crosses_midnight" value="1">
                <span>Lintas tengah malam</span>
              </label>
              <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" name="set_as_default" value="1">
                <span>Jadikan shift default</span>
              </label>
            </div>
            <button type="submit" class="btn-primary text-xs">Tambah Shift</button>
          </div>
        </form>
      </details>

      <!-- Hari Kerja Aktif -->
      <form method="post" action="<?= base_url('settings/work-days') ?>" class="pt-4 border-t border-slate-200/70 dark:border-zinc-800 space-y-3">
        <?= csrf_field() ?>
        <div class="text-xs font-medium text-slate-600 dark:text-zinc-400">Hari Kerja Aktif (dipakai untuk hitung cuti, lembur & payroll)</div>
        <div class="flex flex-wrap gap-2">
          <?php
          $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
          $activeDays = $workDays ?? [1, 2, 3, 4, 5];
          ?>
          <?php foreach ($dayNames as $num => $dName): ?>
            <label class="flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200/80 dark:border-zinc-800 text-xs cursor-pointer">
              <input type="checkbox" name="work_days[]" value="<?= $num ?>" <?= in_array($num, $activeDays, true) ? 'checked' : '' ?>>
              <span><?= $dName ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="flex justify-end">
          <button type="submit" class="btn-secondary text-xs">Simpan Hari Kerja</button>
        </div>
      </form>
    </div>

    <div class="card p-4 flex flex-wrap items-center justify-between gap-2">
      <span class="text-xs text-slate-500 dark:text-zinc-400">Tindakan cepat aset & reset tampilan:</span>
      <div class="flex flex-wrap gap-2">
        <?php if ($logoUrl !== null): ?>
          <form method="post" action="<?= base_url('settings/logo/delete') ?>" onsubmit="return confirm('Hapus logo aplikasi?')">
            <?= csrf_field() ?>
            <button type="submit" class="btn-secondary text-xs text-rose-600 dark:text-rose-400">Hapus Logo</button>
          </form>
        <?php endif; ?>
        <?php if ($bgUrl !== null): ?>
          <form method="post" action="<?= base_url('settings/bg-image/delete') ?>" onsubmit="return confirm('Hapus gambar latar belakang?')">
            <?= csrf_field() ?>
            <button type="submit" class="btn-secondary text-xs text-rose-600 dark:text-rose-400">Hapus Background</button>
          </form>
        <?php endif; ?>
        <form method="post" action="<?= base_url('settings/reset') ?>" onsubmit="return confirm('Kembalikan warna, font, dan latar belakang ke default?')">
          <?= csrf_field() ?>
          <button type="submit" class="btn-secondary text-xs">Reset Tampilan Default</button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  const accentInput = document.getElementById('accent_hex');
  const accentText = document.getElementById('accent_hex_text');
  document.querySelectorAll('.theme-preset-radio').forEach((radio) => {
    radio.addEventListener('change', () => {
      if (radio.checked && radio.dataset.hex) {
        accentInput.value = radio.dataset.hex;
        accentText.textContent = radio.dataset.hex;
      }
    });
  });
  if (accentInput) {
    accentInput.addEventListener('input', () => {
      accentText.textContent = accentInput.value;
    });
  }
})();
</script>
<?= $this->endSection() ?>
