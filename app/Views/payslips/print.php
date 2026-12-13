<?php
$earnings   = array_values(array_filter($items, static fn ($i) => $i['type'] === 'EARNING'));
$deductions = array_values(array_filter($items, static fn ($i) => $i['type'] === 'DEDUCTION'));
$bpjsSnap   = $snapshot['bpjs'] ?? [];
$pphDetail  = $snapshot['pph21_detail'] ?? [];
$rates      = $bpjsRates ?? [];

$kesEmpPct = $rates['KES']['employee_pct'] ?? '1.000';
$kesErPct  = $rates['KES']['employer_pct'] ?? '4.000';
$jhtEmpPct = $rates['JHT']['employee_pct'] ?? '2.000';
$jhtErPct  = $rates['JHT']['employer_pct'] ?? '3.700';
$jpEmpPct  = $rates['JP']['employee_pct'] ?? '1.000';
$jpErPct   = $rates['JP']['employer_pct'] ?? '2.000';
$jkkErPct  = (string) ($slip['jkk_risk_class'] ?? ($rates['JKK']['employer_pct'] ?? '0.24'));
$jkmErPct  = $rates['JKM']['employer_pct'] ?? '0.300';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Slip Gaji <?= sprintf('%04d-%02d', $slip['year'], $slip['month']) ?> — <?= esc($slip['full_name']) ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= @filemtime(FCPATH . 'assets/css/app.css') ?: '1' ?>">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #ffffff !important; color: #000000 !important; }
      .print-sheet { box-shadow: none !important; border: none !important; margin: 0 !important; padding: 0 !important; }
    }
  </style>
</head>
<body class="bg-slate-100 text-slate-900 p-4 md:p-8">
  <div class="no-print max-w-3xl mx-auto mb-4 flex justify-between items-center">
    <a href="<?= ! empty($isSim) ? base_url('payroll/simulator') : base_url('payslips') . '/' . esc($slip['id']) ?>" class="btn-secondary">Kembali</a>
    <button type="button" onclick="window.print()" class="btn-primary">Cetak / Simpan sebagai PDF</button>
  </div>

  <div class="print-sheet max-w-3xl mx-auto bg-white border border-slate-300 rounded-xl p-6 space-y-5">
    <!-- Header -->
    <div class="flex items-center justify-between gap-4 border-b border-slate-300 pb-4">
      <div class="flex items-center gap-3.5 min-w-0">
        <?php if (! empty($branding['logo_path'])): ?>
          <img src="<?= base_url($branding['logo_path']) ?>" alt="Logo" width="52" height="52"
               style="width:52px;height:52px;object-fit:contain;flex-shrink:0;"
               class="rounded-lg">
        <?php endif; ?>
        <div class="min-w-0">
          <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide"><?= esc($branding['app_name'] ?? 'Absensi') ?></div>
          <div class="text-lg font-bold tracking-tight leading-snug">SLIP GAJI KARYAWAN</div>
          <div class="text-xs text-slate-500">Periode <?= sprintf('%04d-%02d', $slip['year'], $slip['month']) ?> (<?= esc($slip['cutoff_start']) ?> s.d. <?= esc($slip['cutoff_end']) ?>)</div>
        </div>
      </div>
      <div class="text-right text-xs text-slate-500 shrink-0">
        <div>Status: <strong class="text-slate-900"><?= esc($slip['period_status']) ?></strong></div>
        <div>Rahasia / Pribadi</div>
      </div>
    </div>

    <!-- Identitas Karyawan -->
    <div class="grid grid-cols-2 gap-x-6 gap-y-1.5 text-xs">
      <div><span class="text-slate-500">Nama:</span> <strong><?= esc($slip['full_name']) ?></strong></div>
      <div><span class="text-slate-500">No. Karyawan:</span> <?= esc($slip['employee_no']) ?></div>
      <div><span class="text-slate-500">Departemen:</span> <?= esc($slip['department_name'] ?? '-') ?></div>
      <div><span class="text-slate-500">Jabatan:</span> <?= esc($slip['position_name'] ?? '-') ?></div>
      <div><span class="text-slate-500">PTKP / Skema Pajak:</span> <?= esc($slip['ptkp_status']) ?> · <strong><?= esc($slip['tax_method']) ?></strong></div>
      <div><span class="text-slate-500">Kehadiran:</span> <?= (int) $slip['present_days'] ?>/<?= (int) $slip['work_days'] ?> hari<?= (int) ($slip['absent_days'] ?? 0) > 0 ? ' (Alpa ' . (int) $slip['absent_days'] . ' hr)' : '' ?></div>
    </div>

    <!-- Pendapatan & Potongan -->
    <div class="grid grid-cols-2 gap-6 text-xs pt-3 border-t border-slate-200">
      <div>
        <div class="font-bold uppercase tracking-wide text-slate-600 mb-2">Pendapatan</div>
        <table class="w-full">
          <?php foreach ($earnings as $it): ?>
            <tr>
              <td class="py-1"><?= esc($it['label']) ?><?php if (! empty($it['note'])): ?> <span class="text-slate-400">(<?= esc($it['note']) ?>)</span><?php endif; ?></td>
              <td class="py-1 text-right tabular-nums"><?= esc(fmt_idr($it['amount'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <tr class="border-t border-slate-300 font-bold">
            <td class="pt-2">Total Pendapatan</td>
            <td class="pt-2 text-right tabular-nums"><?= esc(fmt_idr($slip['total_earnings'])) ?></td>
          </tr>
        </table>
      </div>

      <div>
        <div class="font-bold uppercase tracking-wide text-slate-600 mb-2">Potongan Karyawan</div>
        <table class="w-full">
          <?php foreach ($deductions as $it): ?>
            <tr>
              <td class="py-1"><?= esc($it['label']) ?><?php if (! empty($it['note'])): ?> <span class="text-slate-400">(<?= esc($it['note']) ?>)</span><?php endif; ?></td>
              <td class="py-1 text-right tabular-nums"><?= esc(fmt_idr($it['amount'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <tr class="border-t border-slate-300 font-bold">
            <td class="pt-2">Total Potongan</td>
            <td class="pt-2 text-right tabular-nums"><?= esc(fmt_idr($slip['total_deductions'])) ?></td>
          </tr>
        </table>
      </div>
    </div>

    <!-- Take Home Pay + Detail Transfer Kemana -->
    <div class="rounded-lg bg-slate-100 border border-slate-200 p-4 space-y-2">
      <div class="flex justify-between items-center">
        <span class="text-sm font-bold">TAKE HOME PAY (GAJI BERSIH DITERIMA)</span>
        <span class="text-xl font-bold tabular-nums"><?= esc(fmt_idr($slip['net_pay'])) ?></span>
      </div>
      <div class="pt-2 border-t border-slate-300/80 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
        <div>
          <span class="text-slate-500 block">Transfer ke Bank</span>
          <strong><?= esc($slip['bank_name'] ?: '-') ?></strong>
        </div>
        <div>
          <span class="text-slate-500 block">No. Rekening Tujuan</span>
          <strong class="font-mono"><?= esc($slip['bank_account_no'] ?: '-') ?></strong>
        </div>
        <div>
          <span class="text-slate-500 block">Atas Nama</span>
          <strong><?= esc($slip['bank_account_name'] ?: $slip['full_name']) ?></strong>
        </div>
      </div>
    </div>

    <!-- Rincian Perhitungan BPJS Kesehatan, BPJS Ketenagakerjaan & PPh 21 -->
    <div class="space-y-3 pt-2 border-t border-slate-200 text-[11px]">
      <div class="font-bold uppercase tracking-wide text-slate-700">Rincian Perhitungan BPJS Kesehatan, BPJS Ketenagakerjaan & PPh 21</div>

      <table class="w-full border border-slate-200 text-left">
        <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
          <tr>
            <th class="px-2.5 py-1.5">Program</th>
            <th class="px-2.5 py-1.5 text-right">Dasar Upah</th>
            <th class="px-2.5 py-1.5 text-right">Iuran Karyawan</th>
            <th class="px-2.5 py-1.5 text-right">Iuran Perusahaan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
          <tr>
            <td class="px-2.5 py-1.5 font-medium">BPJS Kesehatan</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= esc(fmt_idr($bpjsSnap['kes_base'] ?? 0)) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $kesEmpPct ?>% = <?= esc(fmt_idr($slip['bpjs_kes_employee'])) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $kesErPct ?>% = <?= esc(fmt_idr($slip['bpjs_kes_employer'])) ?></td>
          </tr>
          <tr>
            <td class="px-2.5 py-1.5 font-medium">BPJS TK — JHT (Jaminan Hari Tua)</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= esc(fmt_idr($bpjsSnap['bpjs_base'] ?? 0)) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jhtEmpPct ?>% = <?= esc(fmt_idr($slip['jht_employee'])) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jhtErPct ?>% = <?= esc(fmt_idr($slip['jht_employer'])) ?></td>
          </tr>
          <tr>
            <td class="px-2.5 py-1.5 font-medium">BPJS TK — JP (Jaminan Pensiun)</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= esc(fmt_idr($bpjsSnap['jp_base'] ?? 0)) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jpEmpPct ?>% = <?= esc(fmt_idr($slip['jp_employee'])) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jpErPct ?>% = <?= esc(fmt_idr($slip['jp_employer'])) ?></td>
          </tr>
          <tr>
            <td class="px-2.5 py-1.5 font-medium">BPJS TK — JKK (Kecelakaan Kerja)</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= esc(fmt_idr($bpjsSnap['bpjs_base'] ?? 0)) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums">0% = Rp 0</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jkkErPct ?>% = <?= esc(fmt_idr($slip['jkk_employer'])) ?></td>
          </tr>
          <tr>
            <td class="px-2.5 py-1.5 font-medium">BPJS TK — JKM (Jaminan Kematian)</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= esc(fmt_idr($bpjsSnap['bpjs_base'] ?? 0)) ?></td>
            <td class="px-2.5 py-1.5 text-right tabular-nums">0% = Rp 0</td>
            <td class="px-2.5 py-1.5 text-right tabular-nums"><?= (float) $jkmErPct ?>% = <?= esc(fmt_idr($slip['jkm_employer'])) ?></td>
          </tr>
        </tbody>
      </table>

      <!-- Rincian PPh 21 -->
      <div class="rounded border border-slate-200 p-2.5 bg-slate-50/70 space-y-1">
        <div class="font-semibold text-slate-700">Rincian PPh 21 (<?= esc($slip['pph21_method']) ?> · Skema <?= esc($slip['tax_method']) ?>)</div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 tabular-nums">
          <div><span class="text-slate-500 block">Penghasilan Bruto PPh</span><strong><?= esc(fmt_idr($slip['gross_income'])) ?></strong></div>
          <div><span class="text-slate-500 block">PTKP / Kategori TER</span><strong><?= esc($slip['ptkp_status']) ?> (Kategori <?= esc($snapshot['ter_category'] ?? '-') ?>)</strong></div>
          <?php if (($slip['pph21_method'] ?? '') === 'TER'): ?>
            <div><span class="text-slate-500 block">Tarif TER</span><strong><?= esc($pphDetail['rate_pct'] ?? '0') ?>%</strong></div>
          <?php else: ?>
            <div><span class="text-slate-500 block">PKP Setahun</span><strong><?= esc(fmt_idr($pphDetail['pkp'] ?? 0)) ?></strong></div>
          <?php endif; ?>
          <div>
            <span class="text-slate-500 block">PPh 21 <?= $slip['tax_method'] === 'NET' ? '(Ditanggung Perusahaan)' : '(Dipotong)' ?></span>
            <strong><?= esc(fmt_idr($slip['pph21'])) ?></strong>
          </div>
        </div>
        <div class="text-[10px] text-slate-500">
          * Bruto PPh 21 = Pendapatan kena pajak + premi perusahaan (BPJS Kesehatan <?= esc(fmt_idr($slip['bpjs_kes_employer'])) ?> + JKK <?= esc(fmt_idr($slip['jkk_employer'])) ?> + JKM <?= esc(fmt_idr($slip['jkm_employer'])) ?>)<?= ! empty($snapshot['tax_allowance']) && (float) $snapshot['tax_allowance'] > 0 ? ' + Tunjangan Pajak ' . esc(fmt_idr($snapshot['tax_allowance'])) : '' ?>.
        </div>
      </div>
    </div>
  </div>
</body>
</html>
