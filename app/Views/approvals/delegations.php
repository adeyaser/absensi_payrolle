<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-3xl space-y-4">
  <div class="flex items-center justify-between">
    <div>
      <h1 class="text-xl font-semibold">Delegasi Persetujuan</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Alihkan wewenang persetujuan Anda sementara (mis. saat Anda sedang cuti).</p>
    </div>
    <a href="<?= base_url('approvals') ?>" class="btn-secondary">Kembali</a>
  </div>

  <form method="post" action="<?= base_url('approvals/delegations') ?>" class="card p-5 space-y-4">
    <?= csrf_field() ?>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div>
        <label class="block text-xs font-medium mb-1">Penerima Delegasi *</label>
        <select name="to_employee_id" required class="input-field">
          <option value="">— Pilih Karyawan —</option>
          <?php foreach ($candidates as $c): ?>
            <?php if ($c['id'] === $currentUser->employeeId) continue; ?>
            <option value="<?= esc($c['id']) ?>"><?= esc($c['full_name']) ?> (<?= esc($c['employee_no']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Mulai Tanggal *</label>
        <input type="date" name="start_date" required class="input-field" value="<?= esc(old('start_date', date('Y-m-d'))) ?>">
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Sampai Tanggal *</label>
        <input type="date" name="end_date" required class="input-field" value="<?= esc(old('end_date', date('Y-m-d', strtotime('+3 days')))) ?>">
      </div>
    </div>
    <div class="flex justify-end">
      <button type="submit" class="btn-primary">Simpan Delegasi</button>
    </div>
  </form>

  <div class="card overflow-hidden">
    <table class="w-full text-sm text-left">
      <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
        <tr>
          <th class="px-4 py-2.5">Dari → Kepada</th>
          <th class="px-4 py-2.5">Periode</th>
          <th class="px-4 py-2.5">Status</th>
          <th class="px-4 py-2.5 text-right">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
        <?php if (empty($delegations)): ?>
          <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Belum ada delegasi.</td></tr>
        <?php else: ?>
          <?php foreach ($delegations as $d): ?>
            <tr>
              <td class="px-4 py-2.5"><?= esc($d['from_name']) ?> → <strong><?= esc($d['to_name']) ?></strong></td>
              <td class="px-4 py-2.5 text-xs"><?= esc($d['start_date']) ?> s.d. <?= esc($d['end_date']) ?></td>
              <td class="px-4 py-2.5">
                <span class="badge <?= $d['is_active'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-500' ?>">
                  <?= $d['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td class="px-4 py-2.5 text-right">
                <?php if ($d['is_active']): ?>
                  <form method="post" action="<?= base_url('approvals/delegations') ?>/<?= esc($d['id']) ?>/deactivate" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Nonaktifkan</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?= $this->endSection() ?>
