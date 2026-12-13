<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-5">
  <!-- Header Sapaan & Aksi Utama -->
  <div class="card p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div class="space-y-0.5">
      <div class="text-xs font-medium text-slate-500 dark:text-zinc-400"><?= esc($today) ?> · <?= esc($currentUser->roleName) ?></div>
      <h1 class="text-xl sm:text-2xl font-bold tracking-tight">Halo, <?= esc($currentUser->displayName) ?></h1>
    </div>
    <div class="flex flex-wrap gap-2">
      <?php if ($currentUser->can('attendance:create')): ?>
        <a href="<?= base_url('attendance') ?>" class="btn-primary flex-1 sm:flex-none">Catat Absensi</a>
      <?php endif; ?>
      <?php if ($currentUser->can('request:create')): ?>
        <a href="<?= base_url('requests/new') ?>" class="btn-secondary flex-1 sm:flex-none">Ajukan Cuti / Izin</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (! $hasFace && $currentUser->can('face:create')): ?>
    <div class="card p-4 border-amber-400/50 bg-amber-50/70 dark:bg-amber-950/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="text-sm text-amber-900 dark:text-amber-200">
        <strong>Wajah belum terdaftar.</strong> Daftarkan wajah agar absen langsung sah tanpa menunggu verifikasi manual.
      </div>
      <a href="<?= base_url('face/enroll') ?>" class="btn-secondary whitespace-nowrap">Daftar Wajah</a>
    </div>
  <?php endif; ?>

  <!-- Status Absen Pribadi Hari Ini -->
  <section class="space-y-2.5">
    <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400 px-1">Absensi Anda Hari Ini</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
      <div class="card p-4 space-y-2">
        <div class="flex items-center justify-between">
          <span class="text-xs font-medium text-slate-500 dark:text-zinc-400">Absen Masuk</span>
          <?php if (isset($myToday['CHECK_IN'])): ?>
            <?php $b = attendance_status_badge($myToday['CHECK_IN']['status']); ?>
            <span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span>
          <?php else: ?>
            <span class="badge bg-slate-100 text-slate-500 dark:bg-zinc-800 dark:text-zinc-400">Belum</span>
          <?php endif; ?>
        </div>
        <?php if (isset($myToday['CHECK_IN'])): ?>
          <?php $in = $myToday['CHECK_IN']; ?>
          <div class="text-3xl font-bold tracking-tight tabular-nums"><?= esc(fmt_dt($in['captured_at'], 'H:i')) ?></div>
          <div class="text-xs text-slate-500 dark:text-zinc-400">
            <?= $in['late_minutes'] > 0 ? 'Terlambat ' . (int) $in['late_minutes'] . ' menit' : 'Tepat waktu' ?>
            <?php if ($in['distance_m'] !== null): ?> · <?= esc(fmt_meters($in['distance_m'])) ?> dari titik<?php endif; ?>
          </div>
        <?php else: ?>
          <div class="text-2xl font-semibold text-slate-300 dark:text-zinc-600 tabular-nums">--:--</div>
          <div class="text-xs text-slate-500 dark:text-zinc-400"><?= count($assignedLocations) ?> Titik Absensi aktif tersedia.</div>
        <?php endif; ?>
      </div>

      <div class="card p-4 space-y-2">
        <div class="flex items-center justify-between">
          <span class="text-xs font-medium text-slate-500 dark:text-zinc-400">Absen Pulang</span>
          <?php if (isset($myToday['CHECK_OUT'])): ?>
            <?php $b = attendance_status_badge($myToday['CHECK_OUT']['status']); ?>
            <span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span>
          <?php else: ?>
            <span class="badge bg-slate-100 text-slate-500 dark:bg-zinc-800 dark:text-zinc-400">Belum</span>
          <?php endif; ?>
        </div>
        <?php if (isset($myToday['CHECK_OUT'])): ?>
          <?php $out = $myToday['CHECK_OUT']; ?>
          <div class="text-3xl font-bold tracking-tight tabular-nums"><?= esc(fmt_dt($out['captured_at'], 'H:i')) ?></div>
          <div class="text-xs text-slate-500 dark:text-zinc-400">
            <?= $out['early_leave_minutes'] > 0 ? 'Pulang lebih awal ' . (int) $out['early_leave_minutes'] . ' menit' : 'Sesuai jam pulang' ?>
          </div>
        <?php else: ?>
          <div class="text-2xl font-semibold text-slate-300 dark:text-zinc-600 tabular-nums">--:--</div>
          <div class="text-xs text-slate-500 dark:text-zinc-400">Belum tercatat hari ini.</div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Ringkasan KPI sesuai Scope (TEAM / ALL) -->
  <?php if ($kpi['scope'] !== 'SELF'): ?>
    <section class="space-y-2.5">
      <h2 class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400 px-1">
        Ringkasan <?= $kpi['scope'] === 'TEAM' ? 'Tim Anda' : 'Perusahaan' ?> Hari Ini
      </h2>
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="card p-4">
          <div class="text-xs font-medium text-slate-500 dark:text-zinc-400">Hadir</div>
          <div class="mt-2 flex items-baseline gap-1.5">
            <span class="text-2xl font-bold tabular-nums"><?= (int) $kpi['presentToday'] ?></span>
            <span class="text-xs text-slate-500">orang</span>
          </div>
        </div>
        <div class="card p-4">
          <div class="text-xs font-medium text-slate-500 dark:text-zinc-400">Terlambat</div>
          <div class="mt-2 flex items-baseline gap-1.5">
            <span class="text-2xl font-bold tabular-nums"><?= (int) $kpi['lateToday'] ?></span>
            <span class="text-xs text-slate-500">orang</span>
          </div>
        </div>
        <a href="<?= base_url('attendance/review') ?>" class="card p-4 hover:border-teal-600 transition-colors block">
          <div class="text-xs font-medium text-slate-500 dark:text-zinc-400">Perlu Verifikasi</div>
          <div class="mt-2 flex items-baseline gap-1.5">
            <span class="text-2xl font-bold tabular-nums <?= $kpi['pendingReview'] > 0 ? 'text-amber-600' : '' ?>"><?= (int) $kpi['pendingReview'] ?></span>
            <span class="text-xs text-slate-500">antrean</span>
          </div>
        </a>
        <div class="card p-4">
          <div class="text-xs font-medium text-slate-500 dark:text-zinc-400">Titik Absensi</div>
          <div class="mt-2 flex items-baseline gap-1.5">
            <span class="text-2xl font-bold tabular-nums"><?= (int) $kpi['activeLocations'] ?></span>
            <span class="text-xs text-slate-500">aktif</span>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
