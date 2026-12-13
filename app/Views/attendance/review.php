<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div>
    <h1 class="text-xl font-semibold">Antrean Verifikasi Absensi</h1>
    <p class="text-xs text-slate-500 dark:text-slate-400">Absensi dengan anomali (skor wajah rendah, perangkat baru, offline, atau jam tidak sinkron) memerlukan tinjauan.</p>
  </div>

  <?php if (empty($items)): ?>
    <div class="card p-8 text-center text-sm text-slate-500">Tidak ada absensi yang menunggu verifikasi saat ini.</div>
  <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <?php foreach ($items as $item): ?>
        <?php $flags = json_decode((string) $item['flags'], true) ?: []; ?>
        <div class="card p-4 space-y-3">
          <div class="flex items-start gap-3">
            <?php if (! empty($item['photo_url'])): ?>
              <img src="<?= base_url('attendance/photo') ?>/<?= esc($item['id']) ?>" alt="Foto bukti <?= esc($item['full_name']) ?>"
                   class="w-24 h-24 rounded-lg object-cover border border-slate-200 dark:border-slate-700 shrink-0">
            <?php else: ?>
              <div class="w-24 h-24 rounded-lg bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-xs text-slate-400 shrink-0">Tanpa foto</div>
            <?php endif; ?>

            <div class="min-w-0 flex-1 space-y-1">
              <div class="font-semibold truncate"><?= esc($item['full_name']) ?></div>
              <div class="text-xs text-slate-500"><?= esc($item['employee_no']) ?> · <?= esc(attendance_type_label($item['type'])) ?></div>
              <div class="text-xs text-slate-600 dark:text-slate-300 tabular-nums"><?= esc(fmt_dt($item['captured_at'], 'd M Y H:i:s')) ?></div>
              <div class="text-xs text-slate-500"><?= esc($item['location_name'] ?? 'Di luar titik') ?> (<?= esc(fmt_meters($item['distance_m'])) ?>)</div>
              <?php if ($item['face_score'] !== null): ?>
                <div class="text-xs text-slate-500">Skor wajah: <?= number_format((float) $item['face_score'] * 100, 1) ?>%</div>
              <?php endif; ?>
            </div>
          </div>

          <?php if (! empty($flags)): ?>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach ($flags as $flag): ?>
                <span class="badge bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"><?= esc(attendance_flag_label((string) $flag)) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($canApprove && $currentUser->employeeId !== $item['employee_id']): ?>
            <form method="post" action="<?= base_url('attendance/review') ?>/<?= esc($item['id']) ?>" class="pt-2 border-t border-slate-200 dark:border-slate-800 space-y-2">
              <?= csrf_field() ?>
              <input type="text" name="review_note" maxlength="500" class="input-field text-xs" placeholder="Catatan verifikasi (opsional)">
              <div class="flex gap-2">
                <button type="submit" name="decision" value="APPROVE" class="btn-primary flex-1 text-xs py-2">Setujui</button>
                <button type="submit" name="decision" value="REJECT" class="flex-1 text-xs py-2 rounded-lg font-semibold border border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/40"
                        onclick="return confirm('Tolak absensi ini?')">Tolak</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
