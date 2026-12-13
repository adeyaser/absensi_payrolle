<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$b      = payroll_status_badge($period['status']);
$st     = $period['status'];
$sumNet = array_reduce($slips, static fn ($c, $s) => bcadd($c, (string) $s['net_pay'], 2), '0.00');
$sumPph = array_reduce($slips, static fn ($c, $s) => bcadd($c, (string) $s['pph21'], 2), '0.00');
?>
<div class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        <h1 class="text-xl font-semibold tabular-nums">Payroll <?= sprintf('%04d-%02d', $period['year'], $period['month']) ?></h1>
        <span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span>
      </div>
      <p class="text-xs text-slate-500 mt-0.5">Cut-off: <?= esc($period['cutoff_start']) ?> s.d. <?= esc($period['cutoff_end']) ?> · <?= (int) $period['month'] === 12 ? 'Mode True-Up Progresif Desember' : 'Mode TER Bulanan' ?></p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="<?= base_url('payroll') ?>" class="btn-secondary">Kembali</a>
      <?php if ($currentUser->can('payroll:export') && ! empty($slips)): ?>
        <a href="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/export-recap" class="btn-secondary">Export Rekap CSV</a>
        <a href="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/export-bank" class="btn-secondary">CSV Transfer Bank</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Checklist Validasi Pra-Proses -->
  <?php if (! empty($checklist) && in_array($st, ['DRAFT', 'REVIEW'], true)): ?>
    <div class="card p-4 border-amber-300 dark:border-amber-800 bg-amber-50/60 dark:bg-amber-950/30 space-y-1.5">
      <div class="text-xs font-semibold text-amber-900 dark:text-amber-200">Checklist Validasi Sebelum Finalisasi</div>
      <ul class="list-disc pl-5 text-xs text-amber-900 dark:text-amber-200 space-y-0.5">
        <?php foreach ($checklist as $c): ?>
          <li><?= esc($c['message']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <!-- Kontrol Alur Kerja -->
  <div class="card p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-6 text-sm">
      <div><span class="block text-xs text-slate-500">Jumlah Slip</span><strong class="tabular-nums"><?= count($slips) ?> karyawan</strong></div>
      <div><span class="block text-xs text-slate-500">Total PPh 21</span><strong class="tabular-nums"><?= esc(fmt_idr($sumPph)) ?></strong></div>
      <div><span class="block text-xs text-slate-500">Total Take Home Pay</span><strong class="tabular-nums text-teal-700 dark:text-teal-400"><?= esc(fmt_idr($sumNet)) ?></strong></div>
    </div>

    <div class="flex flex-wrap gap-2">
      <?php if (in_array($st, ['DRAFT', 'REVIEW'], true) && $currentUser->can('payroll:create')): ?>
        <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/process" class="flex flex-wrap items-center gap-2">
          <?= csrf_field() ?>
          <select name="thr_mode" id="period-thr-mode" class="input-field w-auto text-xs">
            <option value="NONE">Tanpa THR</option>
            <option value="ONE_MONTH">THR: 1 Bulan Gaji Tetap</option>
            <option value="ONE_MONTH_PRORATA">THR: 1 Bln Prorata (&lt;12 bln)</option>
            <option value="MANUAL">THR: Nominal Manual</option>
          </select>
          <input type="number" name="thr_manual_amount" id="period-thr-manual" min="0" step="100000" placeholder="Nominal THR (Rp)" class="input-field w-40 text-xs tabular-nums hidden">
          <button type="submit" class="btn-primary"><?= empty($slips) ? 'Hitung Payroll' : 'Hitung Ulang' ?></button>
        </form>
        <script>
          (function () {
            const sel = document.getElementById('period-thr-mode');
            const inp = document.getElementById('period-thr-manual');
            if (sel && inp) {
              sel.addEventListener('change', () => inp.classList.toggle('hidden', sel.value !== 'MANUAL'));
            }
          })();
        </script>
      <?php endif; ?>

      <?php if ($st === 'DRAFT' && ! empty($slips) && $currentUser->can('payroll:update')): ?>
        <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/transition">
          <?= csrf_field() ?>
          <input type="hidden" name="target_status" value="REVIEW">
          <button type="submit" class="btn-secondary">Ajukan Review</button>
        </form>
      <?php endif; ?>

      <?php if ($st === 'REVIEW' && $currentUser->can('payroll:finalize')): ?>
        <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/transition">
          <?= csrf_field() ?>
          <input type="hidden" name="target_status" value="OWNER_APPROVED">
          <button type="submit" class="btn-primary">Setujui (Owner)</button>
        </form>
      <?php endif; ?>

      <?php if ($st === 'OWNER_APPROVED' && $currentUser->can('payroll:finalize')): ?>
        <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/transition" onsubmit="return confirm('Finalisasi dan kunci periode ini? Slip gaji akan terlihat oleh karyawan.')">
          <?= csrf_field() ?>
          <input type="hidden" name="target_status" value="FINAL">
          <button type="submit" class="btn-primary">Finalisasi & Kunci</button>
        </form>
      <?php endif; ?>

      <?php if ($st === 'FINAL' && $currentUser->can('payroll:update')): ?>
        <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/transition">
          <?= csrf_field() ?>
          <input type="hidden" name="target_status" value="PAID">
          <button type="submit" class="btn-secondary">Tandai Sudah Dibayar</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($st === 'FINAL' && $currentUser->can('payroll:finalize')): ?>
    <form method="post" action="<?= base_url('payroll/periods') ?>/<?= esc($period['id']) ?>/transition" class="card p-4 flex flex-col sm:flex-row gap-2 items-center" onsubmit="return confirm('Buka ulang periode Final? Aksi ini tercatat di audit log.')">
      <?= csrf_field() ?>
      <input type="hidden" name="target_status" value="REVIEW">
      <input type="text" name="reason" required class="input-field sm:flex-1 text-xs" placeholder="Alasan membuka ulang periode Final (wajib untuk audit)...">
      <button type="submit" class="btn-secondary text-xs whitespace-nowrap">Buka Ulang (Owner)</button>
    </form>
  <?php endif; ?>

  <!-- Tabel Slip per Karyawan -->
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Karyawan</th>
            <th class="px-4 py-2.5">PTKP / Metode</th>
            <th class="px-4 py-2.5 text-right">Pendapatan</th>
            <th class="px-4 py-2.5 text-right">BPJS Karyawan</th>
            <th class="px-4 py-2.5 text-right">PPh 21</th>
            <th class="px-4 py-2.5 text-right">Take Home Pay</th>
            <th class="px-4 py-2.5 text-right">Slip</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($slips)): ?>
            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Belum ada slip gaji. Klik "Hitung Payroll" untuk memproses.</td></tr>
          <?php else: ?>
            <?php foreach ($slips as $s): ?>
              <?php $bpjsEmp = bcadd(bcadd((string) $s['bpjs_kes_employee'], (string) $s['jht_employee'], 2), (string) $s['jp_employee'], 2); ?>
              <tr>
                <td class="px-4 py-2.5">
                  <div class="font-medium"><?= esc($s['full_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= esc($s['employee_no']) ?> · <?= esc($s['department_name'] ?? '-') ?></div>
                </td>
                <td class="px-4 py-2.5 text-xs">
                  <div><?= esc($s['ptkp_status']) ?> · <?= esc($s['tax_method']) ?></div>
                  <div class="text-slate-500"><?= esc($s['pph21_method']) ?></div>
                </td>
                <td class="px-4 py-2.5 text-right tabular-nums"><?= esc(fmt_idr($s['total_earnings'])) ?></td>
                <td class="px-4 py-2.5 text-right tabular-nums text-slate-600 dark:text-slate-400"><?= esc(fmt_idr($bpjsEmp)) ?></td>
                <td class="px-4 py-2.5 text-right tabular-nums text-slate-600 dark:text-slate-400"><?= esc(fmt_idr($s['pph21'])) ?></td>
                <td class="px-4 py-2.5 text-right font-semibold tabular-nums"><?= esc(fmt_idr($s['net_pay'])) ?></td>
                <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                  <a href="<?= base_url('payslips') ?>/<?= esc($s['id']) ?>" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Rincian</a>
                  <a href="<?= base_url('payslips') ?>/<?= esc($s['id']) ?>/print" target="_blank" class="text-xs text-slate-600 dark:text-slate-300 hover:underline">PDF</a>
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
