<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Pengajuan Saya</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Ajukan cuti, izin, sakit, lembur, atau koreksi absensi.</p>
    </div>
    <a href="<?= base_url('requests/new') ?>" class="btn-primary">Buat Pengajuan</a>
  </div>

  <?php if (! empty($balances)): ?>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
      <?php foreach ($balances as $b): ?>
        <?php $rem = max(0, (float) $b['quota'] + (float) $b['carried'] - (float) $b['used']); ?>
        <div class="card p-4">
          <div class="text-xs text-slate-500"><?= esc($b['leave_type_name']) ?> (<?= (int) $b['year'] ?>)</div>
          <div class="mt-1 text-2xl font-semibold tabular-nums">
            <?= number_format($rem, 1, ',', '.') ?> <span class="text-xs font-normal text-slate-500">hari tersisa</span>
          </div>
          <div class="mt-1 text-xs text-slate-500">
            Kuota <?= number_format((float) $b['quota'], 1, ',', '.') ?> · Terpakai <?= number_format((float) $b['used'], 1, ',', '.') ?> hari
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">No. Pengajuan</th>
            <th class="px-4 py-2.5">Jenis</th>
            <th class="px-4 py-2.5">Tanggal / Waktu</th>
            <th class="px-4 py-2.5">Status</th>
            <th class="px-4 py-2.5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($requests)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada pengajuan.</td></tr>
          <?php else: ?>
            <?php foreach ($requests as $r): ?>
              <?php $badge = request_status_badge($r['status']); ?>
              <tr>
                <td class="px-4 py-2.5">
                  <a href="<?= base_url('requests') ?>/<?= esc($r['id']) ?>" class="font-mono text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline"><?= esc($r['request_no']) ?></a>
                  <div class="text-xs text-slate-500"><?= esc(fmt_dt($r['created_at'])) ?></div>
                </td>
                <td class="px-4 py-2.5">
                  <div class="font-medium"><?= esc(request_kind_label($r['kind'])) ?></div>
                  <?php if (! empty($r['leave_type_name'])): ?>
                    <div class="text-xs text-slate-500"><?= esc($r['leave_type_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5 text-xs">
                  <div><?= esc($r['start_date']) ?><?= ! empty($r['end_date']) && $r['end_date'] !== $r['start_date'] ? ' s.d. ' . esc($r['end_date']) : '' ?></div>
                  <?php if ($r['total_days'] !== null): ?>
                    <div class="text-slate-500"><?= number_format((float) $r['total_days'], 1, ',', '.') ?> hari kerja</div>
                  <?php elseif (! empty($r['start_time'])): ?>
                    <div class="text-slate-500"><?= esc(substr((string) $r['start_time'], 0, 5)) ?><?= ! empty($r['end_time']) ? '–' . esc(substr((string) $r['end_time'], 0, 5)) : '' ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5"><span class="badge <?= $badge['class'] ?>"><?= esc($badge['label']) ?></span></td>
                <td class="px-4 py-2.5 text-right">
                  <a href="<?= base_url('requests') ?>/<?= esc($r['id']) ?>" class="text-xs font-medium text-teal-700 dark:text-teal-400 hover:underline">Detail</a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
