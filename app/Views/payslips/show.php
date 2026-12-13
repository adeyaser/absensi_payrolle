<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$earnings   = array_values(array_filter($items, static fn ($i) => $i['type'] === 'EARNING'));
$deductions = array_values(array_filter($items, static fn ($i) => $i['type'] === 'DEDUCTION'));
$employer   = array_values(array_filter($items, static fn ($i) => $i['type'] === 'EMPLOYER_COST'));
?>
<div class="max-w-3xl space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="text-xl font-semibold">Slip Gaji <?= sprintf('%04d-%02d', $slip['year'], $slip['month']) ?></h1>
      <p class="text-xs text-slate-500"><?= esc($slip['full_name']) ?> (<?= esc($slip['employee_no']) ?>) · <?= esc($slip['position_name'] ?? '-') ?> · <?= esc($slip['department_name'] ?? '-') ?></p>
    </div>
    <div class="flex gap-2">
      <a href="<?= base_url('payslips') ?>" class="btn-secondary">Kembali</a>
      <a href="<?= base_url('payslips') ?>/<?= esc($slip['id']) ?>/print" target="_blank" class="btn-primary">Cetak / Simpan PDF</a>
    </div>
  </div>

  <!-- Ringkasan Take Home Pay -->
  <div class="card p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div>
      <div class="text-xs text-slate-500">Total Pendapatan</div>
      <div class="text-lg font-semibold tabular-nums mt-0.5"><?= esc(fmt_idr($slip['total_earnings'])) ?></div>
    </div>
    <div>
      <div class="text-xs text-slate-500">Total Potongan</div>
      <div class="text-lg font-semibold tabular-nums mt-0.5 text-rose-600 dark:text-rose-400"><?= esc(fmt_idr($slip['total_deductions'])) ?></div>
    </div>
    <div>
      <div class="text-xs text-slate-500">Take Home Pay</div>
      <div class="text-xl font-bold tabular-nums mt-0.5 text-teal-700 dark:text-teal-400"><?= esc(fmt_idr($slip['net_pay'])) ?></div>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <!-- Pendapatan -->
    <div class="card p-4 space-y-2">
      <h2 class="text-sm font-semibold border-b border-slate-200 dark:border-slate-800 pb-2">Pendapatan</h2>
      <dl class="space-y-2 text-sm">
        <?php foreach ($earnings as $it): ?>
          <div class="flex justify-between gap-2">
            <dt>
              <div><?= esc($it['label']) ?></div>
              <?php if (! empty($it['note'])): ?><div class="text-xs text-slate-500"><?= esc($it['note']) ?></div><?php endif; ?>
            </dt>
            <dd class="tabular-nums font-medium whitespace-nowrap shrink-0 text-right"><?= esc(fmt_idr($it['amount'])) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
    </div>

    <!-- Potongan -->
    <div class="card p-4 space-y-2">
      <h2 class="text-sm font-semibold border-b border-slate-200 dark:border-slate-800 pb-2">Potongan</h2>
      <dl class="space-y-2 text-sm">
        <?php foreach ($deductions as $it): ?>
          <div class="flex justify-between gap-2">
            <dt>
              <div><?= esc($it['label']) ?></div>
              <?php if (! empty($it['note'])): ?><div class="text-xs text-slate-500"><?= esc($it['note']) ?></div><?php endif; ?>
            </dt>
            <dd class="tabular-nums font-medium whitespace-nowrap shrink-0 text-right"><?= esc(fmt_idr($it['amount'])) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
    </div>
  </div>

  <!-- Rincian Terlipat: Iuran Perusahaan & Audit Perhitungan -->
  <details class="card p-4">
    <summary class="text-sm font-semibold cursor-pointer">Tanggungan Perusahaan (BPJS) & Rincian Pajak</summary>
    <div class="mt-3 space-y-3 text-xs">
      <dl class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <?php foreach ($employer as $it): ?>
          <div class="flex justify-between p-2 rounded bg-slate-50 dark:bg-slate-800/60">
            <dt><?= esc($it['label']) ?></dt>
            <dd class="tabular-nums font-medium whitespace-nowrap shrink-0 text-right"><?= esc(fmt_idr($it['amount'])) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <div class="text-slate-500">
        Penghasilan Bruto (dasar PPh 21): <strong><?= esc(fmt_idr($slip['gross_income'])) ?></strong> ·
        Metode PPh 21: <strong><?= esc($slip['pph21_method']) ?></strong> ·
        PTKP: <strong><?= esc($slip['ptkp_status']) ?></strong> ·
        Kehadiran: <?= (int) $slip['present_days'] ?>/<?= (int) $slip['work_days'] ?> hari kerja (Alpa: <?= (int) $slip['absent_days'] ?> hari).
      </div>
    </div>
  </details>
</div>
<?= $this->endSection() ?>
