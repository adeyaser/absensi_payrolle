<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Payroll</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Proses gaji bulanan: Draft → Review Admin → Disetujui Owner → Final (Terkunci) → Dibayar.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="<?= base_url('payroll/simulator') ?>" class="btn-secondary">Simulasi Gaji</a>
      <?php if ($currentUser->can('salary:view')): ?>
        <a href="<?= base_url('payroll/salaries') ?>" class="btn-secondary">Gaji Karyawan</a>
      <?php endif; ?>
      <?php if ($currentUser->can('regulation:view')): ?>
        <a href="<?= base_url('payroll/regulations') ?>" class="btn-secondary">Parameter Regulasi</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($currentUser->can('payroll:create')): ?>
    <form method="post" action="<?= base_url('payroll/periods') ?>" class="card p-4 grid grid-cols-2 sm:grid-cols-5 gap-3 items-end">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-medium mb-1">Tahun</label>
        <input type="number" name="year" min="2020" max="2100" required class="input-field" value="<?= (int) date('Y') ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Bulan</label>
        <select name="month" class="input-field">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $m === (int) date('n') ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Cut-off Mulai</label>
        <input type="date" name="cutoff_start" required class="input-field" value="<?= date('Y-m-01') ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Cut-off Akhir</label>
        <input type="date" name="cutoff_end" required class="input-field" value="<?= date('Y-m-t') ?>">
      </div>
      <button type="submit" class="btn-primary col-span-2 sm:col-span-1">Buat Periode</button>
    </form>
  <?php endif; ?>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Periode</th>
            <th class="px-4 py-2.5">Cut-off</th>
            <th class="px-4 py-2.5 text-right">Karyawan</th>
            <th class="px-4 py-2.5 text-right">Total PPh 21</th>
            <th class="px-4 py-2.5 text-right">Total THP</th>
            <th class="px-4 py-2.5">Status</th>
            <th class="px-4 py-2.5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($periods)): ?>
            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Belum ada periode payroll.</td></tr>
          <?php else: ?>
            <?php foreach ($periods as $p): ?>
              <?php $b = payroll_status_badge($p['status']); ?>
              <tr>
                <td class="px-4 py-2.5 font-semibold tabular-nums"><?= sprintf('%04d-%02d', $p['year'], $p['month']) ?></td>
                <td class="px-4 py-2.5 text-xs text-slate-500"><?= esc($p['cutoff_start']) ?> s.d. <?= esc($p['cutoff_end']) ?></td>
                <td class="px-4 py-2.5 text-right tabular-nums"><?= (int) $p['slip_count'] ?></td>
                <td class="px-4 py-2.5 text-right tabular-nums"><?= esc(fmt_idr($p['total_pph21'])) ?></td>
                <td class="px-4 py-2.5 text-right font-semibold tabular-nums"><?= esc(fmt_idr($p['total_net_pay'])) ?></td>
                <td class="px-4 py-2.5"><span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span></td>
                <td class="px-4 py-2.5 text-right">
                  <a href="<?= base_url('payroll/periods') ?>/<?= esc($p['id']) ?>" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Buka</a>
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
