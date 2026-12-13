<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Karyawan</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Menampilkan <?= count($employees) ?> karyawan sesuai hak akses Anda.</p>
    </div>
    <?php if ($currentUser->can('employee:create')): ?>
      <div class="flex gap-2">
        <a href="<?= base_url('employees/import') ?>" class="btn-secondary">Import CSV</a>
        <a href="<?= base_url('employees/new') ?>" class="btn-primary">Tambah Karyawan</a>
      </div>
    <?php endif; ?>
  </div>

  <form method="get" action="<?= base_url('employees') ?>" class="card p-3 flex flex-col sm:flex-row gap-2">
    <input type="search" name="q" value="<?= esc($filters['q']) ?>" placeholder="Cari nama, nomor, atau email..." class="input-field sm:flex-1">
    <select name="department_id" class="input-field sm:w-52">
      <option value="">Semua Departemen</option>
      <?php foreach ($departments as $d): ?>
        <option value="<?= esc($d['id']) ?>" <?= $filters['department_id'] === $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-secondary">Filter</button>
  </form>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Karyawan</th>
            <th class="px-4 py-2.5">Departemen / Jabatan</th>
            <th class="px-4 py-2.5">Atasan</th>
            <th class="px-4 py-2.5">Akun</th>
            <th class="px-4 py-2.5">Status</th>
            <th class="px-4 py-2.5 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($employees)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Tidak ada data karyawan.</td></tr>
          <?php else: ?>
            <?php foreach ($employees as $emp): ?>
              <tr>
                <td class="px-4 py-2.5">
                  <a href="<?= base_url('employees') ?>/<?= esc($emp['id']) ?>" class="font-medium text-teal-700 dark:text-teal-400 hover:underline"><?= esc($emp['full_name']) ?></a>
                  <div class="text-xs text-slate-500"><?= esc($emp['employee_no']) ?></div>
                </td>
                <td class="px-4 py-2.5">
                  <div><?= esc($emp['department_name'] ?? '-') ?></div>
                  <div class="text-xs text-slate-500"><?= esc($emp['position_name'] ?? '-') ?></div>
                </td>
                <td class="px-4 py-2.5 text-xs"><?= esc($emp['manager_name'] ?? '-') ?></td>
                <td class="px-4 py-2.5 text-xs">
                  <?php if (! empty($emp['username'])): ?>
                    <div class="font-mono"><?= esc($emp['username']) ?></div>
                    <div class="text-slate-500"><?= esc($emp['role_name'] ?? '') ?></div>
                  <?php else: ?>
                    <span class="text-slate-400">Belum ada</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5">
                  <span class="badge <?= $emp['is_active'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' ?>">
                    <?= $emp['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                  </span>
                </td>
                <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                  <a href="<?= base_url('employees') ?>/<?= esc($emp['id']) ?>" class="text-xs text-slate-600 dark:text-slate-300 hover:underline">Detail</a>
                  <?php if ($currentUser->can('employee:update')): ?>
                    <a href="<?= base_url('employees') ?>/<?= esc($emp['id']) ?>/edit" class="text-xs font-medium text-teal-700 dark:text-teal-400 hover:underline">Ubah</a>
                  <?php endif; ?>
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
