<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Persetujuan Pengajuan</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Tinjau pengajuan cuti, izin, sakit, lembur, dan koreksi absensi.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="<?= base_url('approvals/calendar') ?>" class="btn-secondary">Kalender Tim</a>
      <?php if ($canApprove): ?>
        <a href="<?= base_url('approvals/delegations') ?>" class="btn-secondary">Delegasi</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($canApprove): ?>
    <div class="flex gap-2">
      <a href="<?= base_url('approvals?tab=mine') ?>" class="btn-secondary <?= $tab === 'mine' ? 'ring-1 ring-teal-600' : '' ?>">
        Menunggu Saya (<?= count($waitingForMe) ?>)
      </a>
      <a href="<?= base_url('approvals?tab=all') ?>" class="btn-secondary <?= $tab === 'all' ? 'ring-1 ring-teal-600' : '' ?>">
        Semua Pengajuan Tim
      </a>
    </div>
  <?php endif; ?>

  <?php if ($tab === 'mine' && $canApprove): ?>
    <?php if (empty($waitingForMe)): ?>
      <div class="card p-8 text-center text-sm text-slate-500">Tidak ada pengajuan yang menunggu keputusan Anda.</div>
    <?php else: ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php foreach ($waitingForMe as $item): ?>
          <div class="card p-4 space-y-3">
            <div class="flex items-start justify-between gap-2">
              <div>
                <a href="<?= base_url('requests') ?>/<?= esc($item['id']) ?>" class="font-semibold text-teal-700 dark:text-teal-400 hover:underline"><?= esc($item['employee_name']) ?></a>
                <div class="text-xs text-slate-500"><?= esc($item['employee_no']) ?> · <?= esc($item['request_no']) ?> · Tahap <?= (int) $item['step_no'] ?></div>
              </div>
              <span class="badge bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"><?= esc(request_kind_label($item['kind'])) ?></span>
            </div>

            <div class="text-xs space-y-1">
              <div>
                <strong><?= esc($item['start_date']) ?><?= ! empty($item['end_date']) && $item['end_date'] !== $item['start_date'] ? ' s.d. ' . esc($item['end_date']) : '' ?></strong>
                <?php if ($item['total_days'] !== null): ?> · <?= number_format((float) $item['total_days'], 1, ',', '.') ?> hari kerja<?php endif; ?>
                <?php if (! empty($item['start_time'])): ?> · <?= esc(substr((string) $item['start_time'], 0, 5)) ?><?= ! empty($item['end_time']) ? '–' . esc(substr((string) $item['end_time'], 0, 5)) : '' ?><?php endif; ?>
              </div>
              <p class="text-slate-600 dark:text-slate-300"><?= esc(mb_strimwidth((string) $item['reason'], 0, 140, '…')) ?></p>
              <?php if (! empty($item['delegated_from'])): ?>
                <div class="text-amber-700 dark:text-amber-400">Anda bertindak sebagai delegasi persetujuan.</div>
              <?php endif; ?>
            </div>

            <form method="post" action="<?= base_url('approvals') ?>/<?= esc($item['id']) ?>/decide" class="pt-2 border-t border-slate-200 dark:border-slate-800 space-y-2">
              <?= csrf_field() ?>
              <input type="text" name="note" maxlength="500" class="input-field text-xs" placeholder="Catatan (wajib jika tolak / revisi)">
              <div class="flex gap-2">
                <button type="submit" name="decision" value="APPROVE" class="btn-primary flex-1 text-xs py-1.5">Setujui</button>
                <button type="submit" name="decision" value="REVISION" class="btn-secondary text-xs py-1.5">Revisi</button>
                <button type="submit" name="decision" value="REJECT" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300" onclick="return confirm('Tolak pengajuan ini?')">Tolak</button>
              </div>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <div class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
            <tr>
              <th class="px-4 py-2.5">Karyawan</th>
              <th class="px-4 py-2.5">Jenis</th>
              <th class="px-4 py-2.5">Tanggal</th>
              <th class="px-4 py-2.5">Status</th>
              <th class="px-4 py-2.5 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
            <?php if (empty($allItems)): ?>
              <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada pengajuan.</td></tr>
            <?php else: ?>
              <?php foreach ($allItems as $r): ?>
                <?php $b = request_status_badge($r['status']); ?>
                <tr>
                  <td class="px-4 py-2.5">
                    <div class="font-medium"><?= esc($r['employee_name']) ?></div>
                    <div class="text-xs font-mono text-slate-500"><?= esc($r['request_no']) ?></div>
                  </td>
                  <td class="px-4 py-2.5 text-xs"><?= esc(request_kind_label($r['kind'])) ?><?= ! empty($r['leave_type_name']) ? ' · ' . esc($r['leave_type_name']) : '' ?></td>
                  <td class="px-4 py-2.5 text-xs"><?= esc($r['start_date']) ?><?= ! empty($r['end_date']) && $r['end_date'] !== $r['start_date'] ? ' s.d. ' . esc($r['end_date']) : '' ?></td>
                  <td class="px-4 py-2.5"><span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span></td>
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
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
