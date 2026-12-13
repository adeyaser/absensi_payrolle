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
