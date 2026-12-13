<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Titik Absensi</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Kelola lokasi dan radius geofence. Perubahan langsung berlaku untuk absensi berikutnya.</p>
    </div>
    <?php if ($currentUser->can('location:create')): ?>
      <a href="<?= base_url('locations/new') ?>" class="btn-primary">Tambah Titik Absensi</a>
    <?php endif; ?>
  </div>

  <?php if (empty($locations)): ?>
    <div class="card p-8 text-center text-sm text-slate-500">Belum ada Titik Absensi terdaftar.</div>
  <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <?php foreach ($locations as $loc): ?>
        <div class="card p-4 flex flex-col justify-between gap-3">
          <div class="space-y-1">
            <div class="flex items-start justify-between gap-2">
              <h2 class="font-semibold text-base"><?= esc($loc['name']) ?></h2>
              <span class="badge <?= $loc['is_active'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' ?>">
                <?= $loc['is_active'] ? 'Aktif' : 'Nonaktif' ?>
              </span>
            </div>
            <?php if (! empty($loc['address'])): ?>
              <p class="text-xs text-slate-600 dark:text-slate-400"><?= esc($loc['address']) ?></p>
            <?php endif; ?>
            <div class="text-xs text-slate-500 flex flex-wrap gap-x-3 gap-y-1 pt-1">
              <span>Radius: <strong><?= (int) $loc['radius_m'] ?> m</strong></span>
              <span>Penugasan: <strong><?= esc($loc['assign_mode']) ?></strong></span>
              <span>Zona: <?= esc($loc['timezone']) ?></span>
            </div>
            <div class="text-xs font-mono text-slate-400"><?= esc($loc['latitude']) ?>, <?= esc($loc['longitude']) ?></div>
            <?php if (! empty($loc['valid_from']) || ! empty($loc['valid_until'])): ?>
              <div class="text-xs text-amber-700 dark:text-amber-400">
                Berlaku: <?= esc($loc['valid_from'] ?? '…') ?> s.d. <?= esc($loc['valid_until'] ?? 'seterusnya') ?>
              </div>
            <?php endif; ?>
          </div>

          <?php if ($currentUser->can('location:update') || $currentUser->can('location:delete')): ?>
            <div class="pt-2 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-3">
              <?php if ($currentUser->can('location:update')): ?>
                <a href="<?= base_url('locations') ?>/<?= esc($loc['id']) ?>/edit" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Ubah</a>
              <?php endif; ?>
              <?php if ($currentUser->can('location:delete')): ?>
                <form method="post" action="<?= base_url('locations') ?>/<?= esc($loc['id']) ?>/delete" onsubmit="return confirm('Arsipkan Titik Absensi ini? Riwayat absensi sebelumnya tetap tersimpan.')">
                  <?= csrf_field() ?>
                  <button type="submit" class="text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline">Hapus</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
