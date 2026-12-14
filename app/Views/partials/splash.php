<?php
/**
 * Splash Screen saat aplikasi pertama kali dibuka dalam sesi (PWA & browser).
 * Menggunakan Logo, Nama Sistem, Tagline, dan Warna Tema dari Pengaturan.
 *
 * @var array<string, mixed> $brand
 * @var string|null $logoUrl
 */
$splashName    = (string) ($brand['app_name'] ?? 'Absensi');
$splashTagline = (string) ($brand['app_tagline'] ?? '');
$splashIni     = mb_strtoupper(mb_substr($splashName, 0, 1));
$splashAccent  = (string) ($brand['palette']['c600'] ?? '#0f766e');
?>
<div id="app-splash"
     class="fixed inset-0 z-[100] flex flex-col items-center justify-center px-6 bg-slate-50 dark:bg-zinc-950 transition-opacity duration-300"
     style="will-change: opacity;">
  <div class="flex flex-col items-center text-center space-y-4 max-w-xs">
    <?php if (! empty($logoUrl)): ?>
      <div class="w-24 h-24 rounded-3xl bg-white dark:bg-zinc-900 shadow-lg border border-slate-200/70 dark:border-zinc-800 flex items-center justify-center p-3">
        <img src="<?= esc($logoUrl) ?>" alt="<?= esc($splashName) ?>"
             width="80" height="80" style="width:80px;height:80px;object-fit:contain;"
             class="rounded-2xl">
      </div>
    <?php else: ?>
      <div class="w-24 h-24 rounded-3xl bg-brand shadow-lg flex items-center justify-center text-4xl font-bold text-white">
        <?= esc($splashIni) ?>
      </div>
    <?php endif; ?>

    <div class="space-y-1">
      <div class="text-xl font-bold tracking-tight text-slate-900 dark:text-white"><?= esc($splashName) ?></div>
      <?php if ($splashTagline !== ''): ?>
        <div class="text-xs text-slate-500 dark:text-zinc-400"><?= esc($splashTagline) ?></div>
      <?php endif; ?>
    </div>

    <div class="w-28 h-1 rounded-full bg-slate-200 dark:bg-zinc-800 overflow-hidden">
      <div class="h-full rounded-full animate-pulse" style="width: 65%; background-color: <?= esc($splashAccent) ?>;"></div>
    </div>
  </div>
</div>
<script>
(function () {
  var el = document.getElementById('app-splash');
  if (!el) return;
  try {
    if (sessionStorage.getItem('absensi_splash_shown') === '1') {
      el.style.display = 'none';
      el.remove();
      return;
    }
    sessionStorage.setItem('absensi_splash_shown', '1');
  } catch (e) {}

  function hideSplash() {
    setTimeout(function () {
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 340);
    }, 520);
  }

  if (document.readyState === 'complete' || document.readyState === 'interactive') {
    hideSplash();
  } else {
    document.addEventListener('DOMContentLoaded', hideSplash, { once: true });
  }
})();
</script>
