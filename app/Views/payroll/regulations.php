<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex items-center justify-between">
    <div>
      <h1 class="text-xl font-semibold">Parameter Regulasi Payroll</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Parameter dibaca dari tabel ber-versi (`effective_from`), tidak di-hardcode di kode.</p>
    </div>
    <a href="<?= base_url('payroll') ?>" class="btn-secondary">Kembali ke Payroll</a>
  </div>

  <div class="rounded-lg border border-amber-200 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-3.5 text-xs text-amber-900 dark:text-amber-200">
    <strong>Disclaimer Regulasi:</strong> Tarif BPJS, batas upah JP, PTKP, dan tabel TER berubah berkala. Verifikasi seluruh angka bersama konsultan pajak/HR dan peraturan terbaru BPJS/DJP sebelum payroll dipakai resmi.
  </div>

  <div class="card overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 text-sm font-semibold">Tarif BPJS Aktif</div>
    <table class="w-full text-sm text-left">
      <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500">
        <tr>
          <th class="px-4 py-2">Program</th>
          <th class="px-4 py-2 text-right">Perusahaan</th>
          <th class="px-4 py-2 text-right">Karyawan</th>
          <th class="px-4 py-2 text-right">Batas Upah</th>
          <th class="px-4 py-2">Dasar Hukum</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200 dark:divide-slate-800 text-xs">
        <?php foreach ($params['bpjs_rates'] as $r): ?>
          <tr>
            <td class="px-4 py-2 font-semibold"><?= esc($r['program']) ?></td>
            <td class="px-4 py-2 text-right tabular-nums"><?= esc($r['employer_pct']) ?>%</td>
            <td class="px-4 py-2 text-right tabular-nums"><?= esc($r['employee_pct']) ?>%</td>
            <td class="px-4 py-2 text-right tabular-nums"><?= $r['wage_cap'] !== null ? esc(fmt_idr($r['wage_cap'])) : 'Tanpa batas' ?></td>
            <td class="px-4 py-2 text-slate-500"><?= esc($r['legal_basis'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($currentUser->can('regulation:update')): ?>
      <form method="post" action="<?= base_url('payroll/regulations/bpjs') ?>" class="p-4 border-t border-slate-200 dark:border-slate-800 space-y-3 bg-slate-50/50 dark:bg-zinc-900/40">
        <?= csrf_field() ?>
        <div class="text-xs font-semibold">Perbarui Tarif / Batas Upah BPJS (Ber-versi)</div>
        <div class="grid grid-cols-2 sm:grid-cols-6 gap-2.5">
          <div>
            <label class="block text-[11px] text-slate-500 mb-1">Program</label>
            <select name="program" class="input-field text-xs">
              <?php foreach (['KES', 'JHT', 'JP', 'JKK', 'JKM'] as $prog): ?>
                <option value="<?= $prog ?>"><?= $prog ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-[11px] text-slate-500 mb-1">Perusahaan (%)</label>
            <input type="number" name="employer_pct" step="0.01" min="0" max="100" required value="4.00" class="input-field text-xs tabular-nums">
          </div>
          <div>
            <label class="block text-[11px] text-slate-500 mb-1">Karyawan (%)</label>
            <input type="number" name="employee_pct" step="0.01" min="0" max="100" required value="1.00" class="input-field text-xs tabular-nums">
          </div>
          <div>
            <label class="block text-[11px] text-slate-500 mb-1">Batas Upah (Rp)</label>
            <input type="number" name="wage_cap" step="10000" min="0" placeholder="Kosong = tanpa batas" class="input-field text-xs tabular-nums">
          </div>
          <div>
            <label class="block text-[11px] text-slate-500 mb-1">Berlaku Mulai</label>
            <input type="date" name="effective_from" required value="<?= date('Y-m-d') ?>" class="input-field text-xs">
          </div>
          <div class="flex items-end">
            <button type="submit" class="btn-primary text-xs w-full">Simpan BPJS</button>
          </div>
        </div>
        <div>
          <input type="text" name="legal_basis" maxlength="300" placeholder="Dasar hukum (mis. Surat Edaran BPJS TK 2026)" class="input-field text-xs">
        </div>
      </form>
    <?php endif; ?>
  </div>

  <!-- Parameter Umum Payroll -->
  <div class="card p-5 space-y-4">
    <div class="text-sm font-semibold">Parameter Umum Perhitungan Payroll</div>
    <form method="post" action="<?= base_url('payroll/regulations/settings') ?>" class="space-y-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
        <div>
          <label class="block text-xs text-slate-500 mb-1">Pembagi Lembur (jam/bln)</label>
          <input type="number" name="overtime_divisor" min="1" max="500" required value="<?= (int) $params['overtime_divisor'] ?>" class="input-field text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Biaya Jabatan (%)</label>
          <input type="number" name="biaya_jabatan_pct" step="0.1" min="0" max="50" required value="<?= esc((string) $params['biaya_jabatan_pct']) ?>" class="input-field text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Maks. Biaya Jabatan / Thn (Rp)</label>
          <input type="number" name="biaya_jabatan_max_year" step="100000" min="0" required value="<?= (int) (float) $params['biaya_jabatan_max_year'] ?>" class="input-field text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Surcharge Non-NPWP (%)</label>
          <input type="number" name="non_npwp_surcharge_pct" step="1" min="0" max="100" required value="<?= (int) round((float) $params['non_npwp_surcharge'] * 100) ?>" class="input-field text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Pembulatan Rupiah</label>
          <select name="payroll_rounding_unit" class="input-field text-xs" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
            <?php foreach ([1 => 'Rp 1 terdekat', 10 => 'Rp 10', 100 => 'Rp 100', 1000 => 'Rp 1.000'] as $u => $lbl): ?>
              <option value="<?= $u ?>" <?= (int) $params['payroll_rounding_unit'] === $u ? 'selected' : '' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Skema Pajak Default</label>
          <select name="default_tax_method" class="input-field text-xs" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
            <?php foreach (['GROSS' => 'Gross (potong karyawan)', 'NET' => 'Net (ditanggung perusahaan)', 'GROSS_UP' => 'Gross-Up (tunjangan pajak)'] as $m => $lbl): ?>
              <option value="<?= $m ?>" <?= (string) $params['default_tax_method'] === $m ? 'selected' : '' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Hari Kerja Periode Tetap (0 = Otomatis)</label>
          <input type="number" name="fixed_work_days_per_month" min="0" max="31" required value="<?= (int) ($params['fixed_work_days_per_month'] ?? 0) ?>" class="input-field text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
        </div>
      </div>

      <div class="space-y-2.5 pt-2 border-t border-slate-200/70 dark:border-zinc-800">
        <div class="text-xs font-semibold text-slate-600 dark:text-zinc-300">Kebijakan Potongan Kehadiran</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" name="absent_deduction_enabled" value="1" <?= ! empty($params['absent_deduction_enabled']) ? 'checked' : '' ?> <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
            <span>Potong gaji untuk hari <strong>Alpa / Cuti Tanpa Gaji</strong></span>
          </label>
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" name="permit_deduction_enabled" value="1" <?= ! empty($params['permit_deduction_enabled']) ? 'checked' : '' ?> <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
            <span>Potong gaji untuk hari <strong>Izin</strong> (proporsional harian)</span>
          </label>
          <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" name="late_deduction_enabled" value="1" <?= ! empty($params['late_deduction_enabled']) ? 'checked' : '' ?> <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
            <span>Potong gaji jika <strong>Terlambat</strong></span>
          </label>
          <div class="flex items-center gap-2">
            <label class="text-slate-500 whitespace-nowrap">Potongan / kali telat (Rp):</label>
            <input type="number" name="late_deduction_amount" min="0" step="5000" value="<?= (int) (float) ($params['late_deduction_amount'] ?? 0) ?>" class="input-field w-36 text-xs tabular-nums" <?= ! $currentUser->can('regulation:update') ? 'disabled' : '' ?>>
          </div>
        </div>
      </div>

      <div class="flex justify-end pt-1">
        <?php if ($currentUser->can('regulation:update')): ?>
          <div class="flex items-center gap-2">
            <input type="date" name="effective_from" required value="<?= date('Y-m-d') ?>" class="input-field w-auto text-xs">
            <button type="submit" class="btn-primary text-xs">Simpan Parameter</button>
          </div>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Pengaturan Upah & Batas Lembur Perusahaan -->
  <div class="card p-5 space-y-4">
    <div>
      <div class="text-sm font-semibold">Pengaturan Upah & Batas Lembur</div>
      <p class="text-xs text-slate-500">Pilih skema rumus PP 35/2021 (pengali per jam dapat disesuaikan) atau tarif tetap Rp/jam.</p>
    </div>
    <?php $otDisabled = ! $currentUser->can('regulation:update') ? 'disabled' : ''; ?>
    <form method="post" action="<?= base_url('payroll/regulations/overtime') ?>" class="space-y-4">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
          <label class="block text-xs text-slate-500 mb-1">Mode Hitung Lembur</label>
          <select name="overtime_mode" class="input-field text-xs" <?= $otDisabled ?>>
            <option value="PP35_FORMULA" <?= ($params['overtime_mode'] ?? 'PP35_FORMULA') === 'PP35_FORMULA' ? 'selected' : '' ?>>Rumus Upah/Jam × Pengali (PP 35/2021)</option>
            <option value="FLAT_HOURLY" <?= ($params['overtime_mode'] ?? '') === 'FLAT_HOURLY' ? 'selected' : '' ?>>Tarif Tetap Rupiah / Jam</option>
            <option value="FLAT_PER_DAY" <?= ($params['overtime_mode'] ?? '') === 'FLAT_PER_DAY' ? 'selected' : '' ?>>Nominal Langsung / Hari Lembur</option>
          </select>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Pembagi Upah/Jam (Mode Rumus)</label>
          <input type="number" name="overtime_divisor" min="1" max="500" required value="<?= (int) $params['overtime_divisor'] ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Batas Maks. Lembur / Hari (jam)</label>
          <input type="number" name="overtime_max_hours_per_day" step="0.5" min="1" max="24" required value="<?= esc((string) ($params['overtime_max_hours_per_day'] ?? 12)) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 pt-2 border-t border-slate-200/70 dark:border-zinc-800">
        <div>
          <label class="block text-[11px] text-slate-500 mb-1">Pengali Kerja Jam 1</label>
          <input type="number" name="overtime_mult_workday_first" step="0.1" min="0" value="<?= esc((string) ($params['overtime_mult_workday_first'] ?? '1.5')) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-[11px] text-slate-500 mb-1">Pengali Kerja Jam 2+</label>
          <input type="number" name="overtime_mult_workday_next" step="0.1" min="0" value="<?= esc((string) ($params['overtime_mult_workday_next'] ?? '2')) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-[11px] text-slate-500 mb-1">Pengali Libur Jam 1–8</label>
          <input type="number" name="overtime_mult_holiday_1_8" step="0.1" min="0" value="<?= esc((string) ($params['overtime_mult_holiday_1_8'] ?? '2')) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-[11px] text-slate-500 mb-1">Pengali Libur Jam 9</label>
          <input type="number" name="overtime_mult_holiday_9" step="0.1" min="0" value="<?= esc((string) ($params['overtime_mult_holiday_9'] ?? '3')) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-[11px] text-slate-500 mb-1">Pengali Libur Jam 10+</label>
          <input type="number" name="overtime_mult_holiday_10_plus" step="0.1" min="0" value="<?= esc((string) ($params['overtime_mult_holiday_10_plus'] ?? '4')) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-200/70 dark:border-zinc-800">
        <div>
          <label class="block text-xs text-slate-500 mb-1">Nominal Hari Kerja (Rp — per jam atau langsung per hari)</label>
          <input type="number" name="overtime_flat_rate_workday" step="1000" min="0" value="<?= (int) (float) ($params['overtime_flat_rate_workday'] ?? 0) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Nominal Hari Libur (Rp — per jam atau langsung per hari)</label>
          <input type="number" name="overtime_flat_rate_holiday" step="1000" min="0" value="<?= (int) (float) ($params['overtime_flat_rate_holiday'] ?? 0) ?>" class="input-field text-xs tabular-nums" <?= $otDisabled ?>>
        </div>
      </div>

      <?php if ($currentUser->can('regulation:update')): ?>
        <div class="flex justify-end items-center gap-2">
          <input type="date" name="effective_from" required value="<?= date('Y-m-d') ?>" class="input-field w-auto text-xs">
          <button type="submit" class="btn-primary text-xs">Simpan Aturan Lembur</button>
        </div>
      <?php endif; ?>
    </form>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <div class="card overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 text-sm font-semibold">PTKP & Kategori TER</div>
      <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500">
          <tr><th class="px-4 py-2">Status</th><th class="px-4 py-2 text-right">PTKP / Tahun</th><th class="px-4 py-2 text-center">Kategori TER</th><th class="px-4 py-2">Efektif</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php foreach ($params['ptkp'] as $p): ?>
            <tr>
              <td class="px-4 py-2 font-semibold"><?= esc($p['status']) ?></td>
              <td class="px-4 py-2 text-right tabular-nums"><?= esc(fmt_idr($p['annual_amount'])) ?></td>
              <td class="px-4 py-2 text-center font-semibold"><?= esc($p['ter_category']) ?></td>
              <td class="px-4 py-2 text-slate-500 tabular-nums"><?= esc($p['effective_from']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($currentUser->can('regulation:update')): ?>
        <form method="post" action="<?= base_url('payroll/regulations/ptkp') ?>" class="p-4 border-t border-slate-200 dark:border-slate-800 space-y-3 bg-slate-50/50 dark:bg-zinc-900/40">
          <?= csrf_field() ?>
          <div class="text-xs font-semibold">Perbarui Nominal / Kategori PTKP (Ber-versi)</div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Status PTKP</label>
              <select name="status" class="input-field text-xs">
                <?php foreach (\App\Services\EmployeeService::PTKP_OPTIONS as $st): ?>
                  <option value="<?= esc($st) ?>"><?= esc($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Kategori TER</label>
              <select name="ter_category" class="input-field text-xs">
                <option value="A">Kategori A</option>
                <option value="B">Kategori B</option>
                <option value="C">Kategori C</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">PTKP / Tahun (Rp)</label>
              <input type="number" name="annual_amount" min="0" step="500000" required value="54000000" class="input-field text-xs tabular-nums">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Berlaku Mulai</label>
              <input type="date" name="effective_from" required value="<?= date('Y-m-d') ?>" class="input-field text-xs">
            </div>
          </div>
          <div class="flex justify-end">
            <button type="submit" class="btn-primary text-xs">Simpan Versi PTKP</button>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <div class="card overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 text-sm font-semibold">Lapisan Progresif Pasal 17 UU HPP</div>
      <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500">
          <tr><th class="px-4 py-2">Rentang PKP</th><th class="px-4 py-2 text-right">Tarif</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php foreach ($params['pph21_brackets'] as $br): ?>
            <tr>
              <td class="px-4 py-2 tabular-nums"><?= esc(fmt_idr($br['lower_bound'])) ?> – <?= $br['upper_bound'] !== null ? esc(fmt_idr($br['upper_bound'])) : '∞' ?></td>
              <td class="px-4 py-2 text-right font-semibold tabular-nums"><?= esc($br['rate_pct']) ?>%</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($currentUser->can('regulation:update')): ?>
        <form method="post" action="<?= base_url('payroll/regulations/brackets') ?>" class="p-4 border-t border-slate-200 dark:border-slate-800 space-y-3 bg-slate-50/50 dark:bg-zinc-900/40">
          <?= csrf_field() ?>
          <div class="text-xs font-semibold">Tambah Lapisan Progresif (Ber-versi)</div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Batas Bawah PKP (Rp)</label>
              <input type="number" name="lower_bound" min="0" step="1000000" required value="0" class="input-field text-xs tabular-nums">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Batas Atas (kosong = ∞)</label>
              <input type="number" name="upper_bound" min="0" step="1000000" placeholder="Tak terbatas" class="input-field text-xs tabular-nums">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Tarif (%)</label>
              <input type="number" name="rate_pct" min="0" max="100" step="0.5" required value="5" class="input-field text-xs tabular-nums">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Berlaku Mulai</label>
              <input type="date" name="effective_from" required value="<?= date('Y-m-d') ?>" class="input-field text-xs">
            </div>
          </div>
          <div class="flex justify-end">
            <button type="submit" class="btn-primary text-xs">Simpan Lapisan</button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
