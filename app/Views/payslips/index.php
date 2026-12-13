<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div>
    <h1 class="text-xl font-semibold">Slip Gaji</h1>
    <p class="text-xs text-slate-500 dark:text-slate-400">
      <?= $isAllScope ? 'Daftar seluruh slip gaji karyawan.' : 'Slip gaji Anda yang sudah difinalisasi.' ?>
    </p>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Periode</th>
            <?php if ($isAllScope): ?><th class="px-4 py-2.5">Karyawan</th><?php endif; ?>
            <th class="px-4 py-2.5 text-right">Pendapatan</th>
            <th class="px-4 py-2.5 text-right">Potongan</th>
            <th class="px-4 py-2.5 text-right">Take Home Pay</th>
            <th class="px-4 py-2.5">Status</th>
            <th class="px-4 py-2.5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($slips)): ?>
            <tr><td colspan="<?= $isAllScope ? 7 : 6 ?>" class="px-4 py-8 text-center text-slate-500">Belum ada slip gaji tersedia.</td></tr>
          <?php else: ?>
            <?php foreach ($slips as $s): ?>
              <?php $b = payroll_status_badge($s['period_status']); ?>
              <tr>
                <td class="px-4 py-2.5 font-semibold tabular-nums"><?= sprintf('%04d-%02d', $s['year'], $s['month']) ?></td>
                <?php if ($isAllScope): ?>
                  <td class="px-4 py-2.5">
                    <div class="font-medium"><?= esc($s['full_name']) ?></div>
                    <div class="text-xs text-slate-500"><?= esc($s['employee_no']) ?></div>
                  </td>
                <?php endif; ?>
                <td class="px-4 py-2.5 text-right tabular-nums"><?= esc(fmt_idr($s['total_earnings'])) ?></td>
                <td class="px-4 py-2.5 text-right tabular-nums"><?= esc(fmt_idr($s['total_deductions'])) ?></td>
                <td class="px-4 py-2.5 text-right font-semibold tabular-nums text-teal-700 dark:text-teal-400"><?= esc(fmt_idr($s['net_pay'])) ?></td>
                <td class="px-4 py-2.5"><span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span></td>
                <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                  <a href="<?= base_url('payslips') ?>/<?= esc($s['id']) ?>" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Lihat</a>
                  <a href="<?= base_url('payslips') ?>/<?= esc($s['id']) ?>/print" target="_blank" class="text-xs text-slate-600 dark:text-slate-300 hover:underline">Cetak / PDF</a>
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
