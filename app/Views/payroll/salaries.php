<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex items-center justify-between">
    <div>
      <h1 class="text-xl font-semibold">Komponen Gaji & Tunjangan Karyawan</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Kelola daftar tunjangan/potongan dan nominal gaji tiap karyawan (ber-versi). Admin tidak boleh mengubah gaji miliknya sendiri.</p>
    </div>
    <a href="<?= base_url('payroll') ?>" class="btn-secondary">Kembali ke Payroll</a>
  </div>

  <!-- Master Tunjangan & Potongan (salary_components) -->
  <div class="card p-5 space-y-4">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-sm font-semibold">Pengaturan Jenis Tunjangan & Potongan</h2>
        <p class="text-xs text-slate-500 dark:text-zinc-400">Tunjangan yang ditambahkan di sini otomatis muncul pada form gaji setiap karyawan dan dihitung saat proses payroll.</p>
      </div>
    </div>

    <div class="space-y-2">
      <?php foreach ($components as $c): ?>
        <div class="p-3 rounded-xl border border-slate-200/80 dark:border-zinc-800 flex flex-col lg:flex-row lg:items-center gap-2.5 justify-between">
          <form method="post" action="<?= base_url('payroll/salaries/components') ?>/<?= esc($c['id']) ?>" class="flex-1 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
            <?= csrf_field() ?>
            <div class="sm:col-span-2">
              <span class="font-mono text-xs font-semibold"><?= esc($c['code']) ?></span>
              <div class="text-[11px] <?= $c['type'] === 'EARNING' ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' ?>">
                <?= $c['type'] === 'EARNING' ? 'Tunjangan / Pendapatan' : 'Potongan' ?>
              </div>
            </div>
            <div class="sm:col-span-3">
              <input type="text" name="name" required maxlength="120" value="<?= esc($c['name']) ?>" class="input-field text-xs" <?= ! $currentUser->can('salary:update') ? 'disabled' : '' ?>>
            </div>
            <div class="sm:col-span-2">
              <select name="calc_method" class="input-field text-xs" <?= ! $currentUser->can('salary:update') ? 'disabled' : '' ?>>
                <option value="FIXED" <?= $c['calc_method'] === 'FIXED' ? 'selected' : '' ?>>Tetap / Bulan</option>
                <option value="PER_ATTENDANCE_DAY" <?= $c['calc_method'] === 'PER_ATTENDANCE_DAY' ? 'selected' : '' ?>>Per Hari Hadir</option>
              </select>
            </div>
            <div class="sm:col-span-4 flex flex-wrap gap-3 text-xs text-slate-600 dark:text-zinc-300">
              <label class="flex items-center gap-1 cursor-pointer">
                <input type="checkbox" name="is_fixed" value="1" <?= ! empty($c['is_fixed']) ? 'checked' : '' ?> <?= ! $currentUser->can('salary:update') ? 'disabled' : '' ?>>
                <span>Tetap</span>
              </label>
              <label class="flex items-center gap-1 cursor-pointer">
                <input type="checkbox" name="is_taxable" value="1" <?= ! empty($c['is_taxable']) ? 'checked' : '' ?> <?= ! $currentUser->can('salary:update') ? 'disabled' : '' ?>>
                <span>Kena PPh</span>
              </label>
              <?php if ($c['type'] === 'EARNING'): ?>
                <label class="flex items-center gap-1 cursor-pointer">
                  <input type="checkbox" name="is_bpjs_base" value="1" <?= ! empty($c['is_bpjs_base']) ? 'checked' : '' ?> <?= ! $currentUser->can('salary:update') ? 'disabled' : '' ?>>
                  <span>Dasar BPJS</span>
                </label>
              <?php endif; ?>
            </div>
            <?php if ($currentUser->can('salary:update')): ?>
              <div class="sm:col-span-1 flex justify-end">
                <button type="submit" class="btn-secondary text-xs px-2.5 py-1">Simpan</button>
              </div>
            <?php endif; ?>
          </form>

          <?php if ($currentUser->can('salary:update') && $c['code'] !== 'BASIC'): ?>
            <form method="post" action="<?= base_url('payroll/salaries/components') ?>/<?= esc($c['id']) ?>/delete" onsubmit="return confirm('Hapus komponen ini?')">
              <?= csrf_field() ?>
              <button type="submit" class="text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline px-1">Hapus</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($currentUser->can('salary:create')): ?>
      <details class="rounded-xl border border-dashed border-slate-300 dark:border-zinc-700 p-3.5">
        <summary class="text-xs font-semibold cursor-pointer text-brand">+ Tambah Tunjangan / Potongan Baru</summary>
        <form method="post" action="<?= base_url('payroll/salaries/components') ?>" class="mt-3 space-y-3">
          <?= csrf_field() ?>
          <div class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Kode Unik *</label>
              <input type="text" name="code" required maxlength="40" placeholder="mis. JABATAN" class="input-field text-xs uppercase font-mono">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Nama Tunjangan / Potongan *</label>
              <input type="text" name="name" required maxlength="120" placeholder="mis. Tunjangan Jabatan" class="input-field text-xs">
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Jenis *</label>
              <select name="type" class="input-field text-xs">
                <option value="EARNING">Tunjangan / Pendapatan</option>
                <option value="DEDUCTION">Potongan</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] text-slate-500 mb-1">Metode Hitung</label>
              <select name="calc_method" class="input-field text-xs">
                <option value="FIXED">Tetap / Bulan</option>
                <option value="PER_ATTENDANCE_DAY">Per Hari Hadir</option>
              </select>
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-4 text-xs text-slate-600 dark:text-zinc-300">
              <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" name="is_fixed" value="1" checked>
                <span>Komponen Tetap (ikut prorata & lembur)</span>
              </label>
              <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" name="is_taxable" value="1" checked>
                <span>Kena PPh 21</span>
              </label>
              <label class="flex items-center gap-1.5 cursor-pointer">
                <input type="checkbox" name="is_bpjs_base" value="1">
                <span>Masuk Dasar Upah BPJS</span>
              </label>
            </div>
            <button type="submit" class="btn-primary text-xs">Tambah Komponen</button>
          </div>
        </form>
      </details>
    <?php endif; ?>
  </div>

  <div class="space-y-3">
    <?php foreach ($employees as $emp): ?>
      <?php $isSelfAdmin = ($currentUser->roleCode === 'ADMIN' && $currentUser->employeeId === $emp['id']); ?>
      <form method="post" action="<?= base_url('payroll/salaries') ?>/<?= esc($emp['id']) ?>" class="card p-4 space-y-3">
        <?= csrf_field() ?>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <div class="font-semibold"><?= esc($emp['full_name']) ?> <span class="text-xs font-normal text-slate-500">(<?= esc($emp['employee_no']) ?>)</span></div>
            <div class="text-xs text-slate-500"><?= esc($emp['department_name'] ?? '-') ?> · PTKP <?= esc($emp['ptkp_status']) ?> · <?= esc($emp['tax_method']) ?></div>
          </div>
          <div class="flex items-center gap-2">
            <label class="text-xs text-slate-500">Berlaku mulai:</label>
            <input type="date" name="effective_from" value="<?= date('Y-m-d') ?>" class="input-field w-auto text-xs" <?= ($isSelfAdmin || ! $currentUser->can('salary:update')) ? 'disabled' : '' ?>>
            <?php if ($currentUser->can('salary:update') && ! $isSelfAdmin): ?>
              <button type="submit" class="btn-primary text-xs py-1.5">Simpan</button>
            <?php elseif ($isSelfAdmin): ?>
              <span class="text-xs text-amber-600">Dikelola Owner/Admin lain</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
          <?php foreach ($components as $c): ?>
            <?php $val = $salaryMap[$emp['id']][$c['id']] ?? '0'; ?>
            <div>
              <label class="block text-xs text-slate-500 mb-1 truncate" title="<?= esc($c['name']) ?>"><?= esc($c['name']) ?></label>
              <input type="number" step="1000" min="0" name="amounts[<?= esc($c['id']) ?>]"
                     value="<?= esc((string) (int) (float) $val) ?>"
                     class="input-field text-xs tabular-nums"
                     <?= ($isSelfAdmin || ! $currentUser->can('salary:update')) ? 'disabled' : '' ?>>
            </div>
          <?php endforeach; ?>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?= $this->endSection() ?>
