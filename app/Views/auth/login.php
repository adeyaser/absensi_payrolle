<?php
$brand   = $branding ?? ['app_name' => 'Absensi', 'app_tagline' => 'Sistem Absensi & Payroll', 'logo_path' => null, 'theme_mode' => 'system', 'palette' => ['c600' => '#0f766e', 'c700' => '#115e59', 'c800' => '#134e4a', 'soft' => 'rgba(15, 118, 110, 0.12)'], 'font' => ['google' => null, 'stack' => null]];
$logoUrl = ! empty($brand['logo_path']) ? base_url($brand['logo_path']) : null;
$cssVer  = @filemtime(FCPATH . 'assets/css/app.css') ?: '1';
?>
<!doctype html>
<html lang="id" class="h-full" data-default-theme="<?= esc($brand['theme_mode']) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#f2f2f7" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= esc($brand['app_name']) ?>">
  <meta name="app-base" content="<?= esc(rtrim(base_url(), '/')) ?>">
  <title>Masuk — <?= esc($brand['app_name']) ?></title>
  <link rel="manifest" href="<?= base_url('manifest.json') ?>">
  <link rel="icon" href="<?= esc($logoUrl ?? base_url('assets/icons/icon.svg')) ?>">
  <link rel="apple-touch-icon" href="<?= esc($logoUrl ?? base_url('assets/icons/icon.svg')) ?>">
  <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= $cssVer ?>">
  <?php if (! empty($brand['font']['google'])): ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=<?= esc($brand['font']['google']) ?>&display=swap">
  <?php endif; ?>
  <style><?= \App\Services\BrandingService::buildInlineCss($brand) ?></style>
</head>
<body class="min-h-full flex flex-col justify-center items-center px-4 py-8 safe-top safe-bottom">
  <?= view('partials/splash', ['brand' => $brand, 'logoUrl' => $logoUrl]) ?>
  <!-- Tombol tema di sudut kanan atas -->
  <button type="button" onclick="toggleTheme()" aria-label="Ganti tema" title="Ganti tema"
          class="fixed top-4 right-4 w-10 h-10 rounded-full ios-bar border flex items-center justify-center text-slate-600 dark:text-zinc-300 shadow-xs">
    <svg width="18" height="18" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
    </svg>
  </button>

  <main class="w-full max-w-[400px]">
    <div class="rounded-3xl bg-white/95 dark:bg-zinc-900/95 backdrop-blur-xl border border-slate-200/80 dark:border-zinc-800 shadow-xl p-6 sm:p-7 space-y-6">
      <!-- Header Identitas -->
      <div class="text-center space-y-2.5">
        <?php if ($logoUrl !== null): ?>
          <img src="<?= esc($logoUrl) ?>" alt="<?= esc($brand['app_name']) ?>" width="64" height="64"
               style="width:64px;height:64px;object-fit:contain;"
               class="mx-auto rounded-2xl">
        <?php else: ?>
          <div class="w-14 h-14 mx-auto rounded-2xl bg-brand flex items-center justify-center shadow-sm">
            <svg width="28" height="28" class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/>
            </svg>
          </div>
        <?php endif; ?>
        <div>
          <h1 class="text-xl font-bold tracking-tight"><?= esc($brand['app_name']) ?></h1>
          <p class="text-xs text-slate-500 dark:text-zinc-400 mt-0.5"><?= esc($brand['app_tagline'] ?: 'Masuk ke akun Anda') ?></p>
        </div>
      </div>

      <!-- Notifikasi Error / Sukses -->
      <?php if ($msg = session()->getFlashdata('error')): ?>
        <div class="rounded-2xl bg-rose-500/12 border border-rose-500/25 px-3.5 py-2.5 text-xs text-rose-700 dark:text-rose-200" role="alert">
          <?= esc($msg) ?>
        </div>
      <?php endif; ?>
      <?php if ($msg = session()->getFlashdata('success')): ?>
        <div class="rounded-2xl bg-emerald-500/12 border border-emerald-500/25 px-3.5 py-2.5 text-xs text-emerald-800 dark:text-emerald-200" role="status">
          <?= esc($msg) ?>
        </div>
      <?php endif; ?>

      <!-- Form Login -->
      <form method="post" action="<?= base_url('login') ?>" id="login-form" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="device_fingerprint" id="device_fingerprint">
        <input type="hidden" name="device_label" id="device_label">

        <div>
          <label for="identity" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Username atau Email</label>
          <input id="identity" name="identity" type="text" required autocomplete="username" autofocus
                 value="<?= esc(old('identity')) ?>" class="input-field" placeholder="Masukkan username atau email">
        </div>

        <div>
          <label for="password" class="block text-xs font-medium text-slate-600 dark:text-zinc-400 mb-1.5">Password</label>
          <div class="relative">
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   class="input-field pr-11" placeholder="Masukkan password">
            <button type="button" id="btn-toggle-pw" aria-label="Tampilkan password"
                    class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-zinc-200">
              <svg width="18" height="18" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
            </button>
          </div>
        </div>

        <!-- CAPTCHA terintegrasi rapi -->
        <div class="rounded-2xl bg-slate-50/90 dark:bg-zinc-800/60 border border-slate-200/80 dark:border-zinc-700/80 p-3 space-y-2.5">
          <div class="flex items-center justify-between gap-2">
            <label for="captcha" class="text-xs font-medium text-slate-600 dark:text-zinc-300">Kode Keamanan</label>
            <button type="button" id="btn-refresh-captcha" class="inline-flex items-center gap-1 text-xs font-medium text-brand hover:underline">
              <svg width="14" height="14" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
              </svg>
              <span>Ganti Gambar</span>
            </button>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 items-center">
            <img id="captcha-img" src="<?= base_url('captcha') ?>?t=<?= time() ?>" alt="Kode CAPTCHA"
                 width="160" height="44" style="width:100%;height:44px;object-fit:contain;"
                 class="rounded-xl border border-slate-200 dark:border-zinc-700 bg-white">
            <input id="captcha" name="captcha" type="text" required maxlength="6" autocomplete="off"
                   class="input-field uppercase tracking-widest font-mono text-center" placeholder="5 KARAKTER">
          </div>
        </div>

        <button type="submit" class="btn-primary w-full">Masuk</button>
      </form>
    </div>

    <p class="text-center text-[11px] text-slate-500 dark:text-zinc-400 mt-4">
      &copy; <?= date('Y') ?> <?= esc($brand['app_name']) ?>
    </p>
  </main>

  <script src="<?= base_url('assets/js/app.js') ?>"></script>
  <script>
    document.getElementById('device_fingerprint').value = window.getDeviceFingerprint();
    document.getElementById('device_label').value = window.getDeviceLabel();

    document.getElementById('btn-refresh-captcha').addEventListener('click', function () {
      document.getElementById('captcha-img').src = window.appUrl('/captcha') + '?t=' + Date.now();
      document.getElementById('captcha').value = '';
      document.getElementById('captcha').focus();
    });

    document.getElementById('btn-toggle-pw').addEventListener('click', function () {
      const pw = document.getElementById('password');
      pw.type = pw.type === 'password' ? 'text' : 'password';
    });
  </script>
</body>
</html>
