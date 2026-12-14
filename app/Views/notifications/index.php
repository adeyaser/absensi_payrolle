<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center justify-between">
    <h1 class="text-xl font-semibold">Notifikasi</h1>
    <form method="post" action="<?= base_url('notifications/read-all') ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn-secondary text-xs">Tandai Semua Dibaca</button>
    </form>
  </div>

  <!-- Kartu Pengaturan Notifikasi Perangkat & Instalasi PWA -->
  <div class="card p-4 space-y-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div class="space-y-0.5">
        <div class="text-sm font-semibold">Notifikasi Perangkat (HP / Desktop)</div>
        <p data-notif-perm-status class="text-xs text-slate-500 dark:text-slate-400">Memeriksa dukungan notifikasi browser...</p>
      </div>
      <div class="flex flex-wrap gap-2 shrink-0">
        <button type="button" data-notif-enable-btn onclick="window.DeviceNotify.requestPermission()" class="hidden btn-primary text-xs py-2 px-3">Aktifkan Notifikasi</button>
        <button type="button" data-notif-test-btn onclick="window.DeviceNotify.sendTest()" class="hidden btn-secondary text-xs py-2 px-3">Tes Notifikasi</button>
      </div>
    </div>

    <div class="pt-3 border-t border-slate-200/70 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div class="space-y-0.5">
        <div class="text-sm font-semibold">Instalasi Aplikasi ke Perangkat (PWA)</div>
        <p class="text-xs text-slate-500 dark:text-slate-400">Pasang aplikasi ke layar utama agar dibuka fullscreen seperti aplikasi native.</p>
      </div>
      <div class="shrink-0">
        <button type="button" data-pwa-install-btn onclick="window.PwaInstall.prompt()" class="hidden btn-secondary text-xs py-2 px-3">Pasang ke Perangkat</button>
        <span data-pwa-installed-badge class="hidden badge bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">Sudah Terpasang</span>
      </div>
    </div>
  </div>

  <?php if (empty($notifications)): ?>
    <div class="card p-8 text-center text-sm text-slate-500">Belum ada notifikasi.</div>
  <?php else: ?>
    <div class="space-y-2">
      <?php foreach ($notifications as $n): ?>
        <div class="card p-4 flex items-start justify-between gap-3 <?= $n['read_at'] === null ? 'border-teal-500/60 bg-teal-50/30 dark:bg-teal-950/20' : '' ?>">
          <div class="space-y-0.5">
            <div class="text-sm font-semibold"><?= esc($n['title']) ?></div>
            <?php if (! empty($n['body'])): ?>
              <div class="text-xs text-slate-600 dark:text-slate-300"><?= esc($n['body']) ?></div>
            <?php endif; ?>
            <div class="text-xs text-slate-400"><?= esc(fmt_dt($n['created_at'])) ?></div>
          </div>
          <?php if (! empty($n['link'])): ?>
            <a href="<?= base_url($n['link']) ?>" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline shrink-0">Buka</a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
