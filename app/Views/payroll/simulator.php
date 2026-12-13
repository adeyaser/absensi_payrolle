<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$earnings   = array_values(array_filter($result['items'], static fn ($i) => $i['type'] === 'EARNING'));
$deductions = array_values(array_filter($result['items'], static fn ($i) => $i['type'] === 'DEDUCTION'));
$employer   = array_values(array_filter($result['items'], static fn ($i) => $i['type'] === 'EMPLOYER_COST'));
?>
<div class="space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Simulasi Perhitungan Gaji</h1>
      <p class="text-xs text-slate-500 dark:text-zinc-400">Hitung estimasi gaji <strong>NET</strong>, <strong>GROSS</strong>, atau <strong>GROSS-UP</strong> memakai parameter BPJS & PPh 21 aktif tanpa menyimpan ke database.</p>
    </div>
    <a href="<?= base_url('payroll') ?>" class="btn-secondary">Kembali ke Payroll</a>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    <!-- Form Input Simulasi -->
    <form method="post" action="<?= base_url('payroll/simulator') ?>" id="sim-form" class="lg:col-span-5 card p-5 space-y-4">
      <?= csrf_field() ?>
      <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-zinc-400">Parameter Simulasi</div>

      <div class="grid grid-cols-2 gap-3">
        <div class="col-span-2">
          <label for="sim-employee" class="block text-xs text-slate-500 mb-1">Pilih Karyawan (otomatis muat gaji, PTKP & rekening)</label>
          <select id="sim-employee" name="employee_id" class="input-field" onchange="window.location.href = '<?= base_url('payroll/simulator') ?>?employee_id=' + encodeURIComponent(this.value)">
            <?php foreach ($employees as $e): ?>
              <option value="<?= esc($e['id']) ?>" <?= ($input['employee_id'] ?? '') === $e['id'] ? 'selected' : '' ?>>
                <?= esc($e['full_name']) ?> (<?= esc($e['employee_no']) ?><?= ! empty($e['department_name']) ? ' · ' . esc($e['department_name']) : '' ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Nama Bank Transfer</label>
          <input name="bank_name" value="<?= esc($input['bank_name']) ?>" placeholder="mis. BCA / Mandiri" class="input-field">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">No. Rekening Tujuan</label>
          <input name="bank_account_no" value="<?= esc($input['bank_account_no']) ?>" placeholder="No. rekening" class="input-field font-mono">
        </div>
        <div class="col-span-2">
          <label class="block text-xs text-slate-500 mb-1">Atas Nama Rekening (kosong = sama dengan nama)</label>
          <input name="bank_account_name" value="<?= esc($input['bank_account_name']) ?>" placeholder="Nama pemilik rekening" class="input-field">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Skema Pajak</label>
          <select name="tax_method" class="input-field">
            <option value="NET" <?= $input['tax_method'] === 'NET' ? 'selected' : '' ?>>NET (PPh ditanggung perusahaan)</option>
            <option value="GROSS" <?= $input['tax_method'] === 'GROSS' ? 'selected' : '' ?>>GROSS (PPh potong karyawan)</option>
            <option value="GROSS_UP" <?= $input['tax_method'] === 'GROSS_UP' ? 'selected' : '' ?>>GROSS-UP (tunjangan pajak)</option>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Status PTKP</label>
          <select name="ptkp_status" class="input-field">
            <?php foreach ($ptkpList as $st): ?>
              <option value="<?= esc($st) ?>" <?= $input['ptkp_status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Gaji Pokok (Rp)</label>
          <input type="number" name="basic_salary" min="0" step="100000" value="<?= esc($input['basic_salary']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Tunjangan Tetap (Rp)</label>
          <input type="number" name="fixed_allowance" min="0" step="50000" value="<?= esc($input['fixed_allowance']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Tunj. Makan/Transport (Rp)</label>
          <input type="number" name="non_fixed_allow" min="0" step="10000" value="<?= esc($input['non_fixed_allow']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Bonus (Rp)</label>
          <input type="number" name="bonus" min="0" step="100000" value="<?= esc($input['bonus']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Opsi THR</label>
          <select name="thr_mode" class="input-field">
            <option value="NONE" <?= $input['thr_mode'] === 'NONE' ? 'selected' : '' ?>>Tidak ada THR</option>
            <option value="ONE_MONTH" <?= $input['thr_mode'] === 'ONE_MONTH' ? 'selected' : '' ?>>1 Bulan Gaji Tetap</option>
            <option value="ONE_MONTH_PRORATA" <?= $input['thr_mode'] === 'ONE_MONTH_PRORATA' ? 'selected' : '' ?>>1 Bln Prorata Masa Kerja</option>
            <option value="MANUAL" <?= $input['thr_mode'] === 'MANUAL' ? 'selected' : '' ?>>Manual (Nominal Admin)</option>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Nominal THR Manual (Rp)</label>
          <input type="number" name="thr_manual_amount" min="0" step="100000" value="<?= esc($input['thr_manual_amount']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Masa Kerja THR (bulan)</label>
          <input type="number" name="thr_service_mos" min="0" max="120" value="<?= (int) $input['thr_service_mos'] ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Potongan Lain (Rp)</label>
          <input type="number" name="other_deduction" min="0" step="10000" value="<?= esc($input['other_deduction']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Kelas Risiko JKK (%)</label>
          <select name="jkk_risk_class" class="input-field tabular-nums">
            <?php foreach (['0.24', '0.54', '0.89', '1.27', '1.74'] as $jkk): ?>
              <option value="<?= $jkk ?>" <?= $input['jkk_risk_class'] === $jkk ? 'selected' : '' ?>><?= $jkk ?>%</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Lembur Hari Kerja (jam)</label>
          <input type="number" name="ot_workday_hrs" min="0" step="0.5" value="<?= esc($input['ot_workday_hrs']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Lembur Hari Libur (jam)</label>
          <input type="number" name="ot_holiday_hrs" min="0" step="0.5" value="<?= esc($input['ot_holiday_hrs']) ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Hari Kerja Periode</label>
          <input type="number" name="work_days" min="1" max="31" value="<?= (int) $input['work_days'] ?>" class="input-field tabular-nums">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Hari Kerja Aktif (Prorata)</label>
          <input type="number" name="active_work_days" min="0" max="31" value="<?= (int) $input['active_work_days'] ?>" class="input-field tabular-nums" title="Isi lebih kecil dari Hari Kerja Periode untuk simulasi masuk/keluar tengah bulan">
        </div>
        <div class="col-span-2">
          <label class="block text-xs text-slate-500 mb-1">Hari Alpa</label>
          <input type="number" name="absent_days" min="0" max="31" value="<?= (int) $input['absent_days'] ?>" class="input-field tabular-nums">
        </div>
      </div>

      <div class="flex flex-wrap gap-4 text-xs text-slate-600 dark:text-zinc-300 pt-1">
        <label class="flex items-center gap-1.5 cursor-pointer">
          <input type="hidden" name="has_npwp" value="0">
          <input type="checkbox" name="has_npwp" value="1" <?= ! empty($input['has_npwp']) ? 'checked' : '' ?>>
          <span>Memiliki NPWP</span>
        </label>
        <label class="flex items-center gap-1.5 cursor-pointer">
          <input type="checkbox" name="is_december" value="1" <?= ! empty($input['is_december']) ? 'checked' : '' ?>>
          <span>Mode Desember (Progresif)</span>
        </label>
      </div>

      <div class="flex flex-wrap gap-2 pt-2">
        <button type="submit" class="btn-primary flex-1">Hitung Simulasi</button>
        <button type="submit" formaction="<?= base_url('payroll/simulator/print') ?>" formtarget="_blank" class="btn-secondary">Cetak Slip PDF</button>
      </div>
    </form>

    <!-- Hasil Simulasi -->
    <div class="lg:col-span-7 space-y-4">
      <div class="card p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <div class="text-xs text-slate-500">Total Pendapatan</div>
          <div class="text-lg font-semibold tabular-nums mt-0.5"><?= esc(fmt_idr($result['total_earnings'])) ?></div>
        </div>
        <div>
          <div class="text-xs text-slate-500">Total Potongan Karyawan</div>
          <div class="text-lg font-semibold tabular-nums mt-0.5 text-rose-600 dark:text-rose-400"><?= esc(fmt_idr($result['total_deductions'])) ?></div>
        </div>
        <div>
          <div class="text-xs text-slate-500">Take Home Pay (<?= esc($input['tax_method']) ?>)</div>
          <div class="text-xl font-bold tabular-nums mt-0.5 text-brand"><?= esc(fmt_idr($result['net_pay'])) ?></div>
        </div>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        <div class="card p-4 space-y-2.5">
          <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 border-b border-slate-200/70 dark:border-zinc-800 pb-2">Pendapatan</div>
          <dl class="divide-y divide-slate-100 dark:divide-zinc-800/80 text-sm">
            <?php foreach ($earnings as $it): ?>
              <div class="py-2 first:pt-0 last:pb-0 flex items-start justify-between gap-3">
                <dt class="min-w-0 text-slate-700 dark:text-zinc-200 leading-snug">
                  <div><?= esc($it['label']) ?></div>
                  <?php if (! empty($it['note'])): ?>
                    <div class="text-[11px] text-slate-400"><?= esc($it['note']) ?></div>
                  <?php endif; ?>
                </dt>
                <dd class="tabular-nums font-semibold whitespace-nowrap shrink-0 text-right"><?= esc(fmt_idr($it['amount'])) ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        </div>

        <div class="card p-4 space-y-2.5">
          <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 border-b border-slate-200/70 dark:border-zinc-800 pb-2">Potongan Karyawan</div>
          <dl class="divide-y divide-slate-100 dark:divide-zinc-800/80 text-sm">
            <?php if (empty($deductions)): ?>
              <div class="text-xs text-slate-400 py-1">Tidak ada potongan.</div>
            <?php else: ?>
              <?php foreach ($deductions as $it): ?>
                <div class="py-2 first:pt-0 last:pb-0 flex items-start justify-between gap-3">
                  <dt class="min-w-0 text-slate-700 dark:text-zinc-200 leading-snug">
                    <div><?= esc($it['label']) ?></div>
                    <?php if (! empty($it['note'])): ?>
                      <div class="text-[11px] text-slate-400"><?= esc($it['note']) ?></div>
                    <?php endif; ?>
                  </dt>
                  <dd class="tabular-nums font-semibold whitespace-nowrap shrink-0 text-right"><?= esc(fmt_idr($it['amount'])) ?></dd>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </dl>
        </div>
      </div>

      <div class="card p-4 space-y-2.5">
        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 border-b border-slate-200/70 dark:border-zinc-800 pb-2">Tanggungan Perusahaan & Ringkasan Pajak</div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
          <?php foreach ($employer as $it): ?>
            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-slate-50 dark:bg-zinc-800/60">
              <dt class="min-w-0 truncate"><?= esc($it['label']) ?></dt>
              <dd class="tabular-nums font-semibold whitespace-nowrap shrink-0"><?= esc(fmt_idr($it['amount'])) ?></dd>
            </div>
          <?php endforeach; ?>
        </dl>
        <div class="text-xs text-slate-500 pt-1">
          Bruto PPh 21: <strong class="whitespace-nowrap"><?= esc(fmt_idr($result['gross_income'])) ?></strong> ·
          PPh 21: <strong class="whitespace-nowrap"><?= esc(fmt_idr($result['pph21'])) ?></strong> (<?= esc($result['pph21_method']) ?><?= ! empty($result['calc_snapshot']['pph21_detail']['rate_pct']) ? ' · tarif ' . esc($result['calc_snapshot']['pph21_detail']['rate_pct']) . '%' : '' ?>)
        </div>
      </div>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
