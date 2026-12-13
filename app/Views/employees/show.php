<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-3xl space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="text-xl font-semibold"><?= esc($employee['full_name']) ?></h1>
      <p class="text-xs text-slate-500"><?= esc($employee['employee_no']) ?> · <?= esc($employee['position_name'] ?? '-') ?> · <?= esc($employee['department_name'] ?? '-') ?></p>
    </div>
    <div class="flex gap-2">
      <a href="<?= base_url('employees') ?>" class="btn-secondary">Kembali</a>
      <?php if ($currentUser->can('employee:update')): ?>
        <a href="<?= base_url('employees') ?>/<?= esc($employee['id']) ?>/edit" class="btn-primary">Ubah</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="card p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
    <div><span class="block text-xs text-slate-500">Email</span><?= esc($employee['email'] ?? '-') ?></div>
    <div><span class="block text-xs text-slate-500">Telepon</span><?= esc($employee['phone'] ?? '-') ?></div>
    <div><span class="block text-xs text-slate-500">Atasan Langsung</span><?= esc($employee['manager_name'] ?? '-') ?></div>
    <div><span class="block text-xs text-slate-500">Tanggal Masuk</span><?= esc($employee['join_date']) ?></div>
    <div><span class="block text-xs text-slate-500">Akun Login</span><?= esc($employee['username'] ?? 'Belum ada') ?> <?= ! empty($employee['role_name']) ? '(' . esc($employee['role_name']) . ')' : '' ?></div>
    <div><span class="block text-xs text-slate-500">Status</span><?= $employee['is_active'] ? 'Aktif' : 'Nonaktif' ?></div>
  </div>

  <?php if (! empty($employee['can_see_sensitive'])): ?>
    <div class="card p-5 space-y-3">
      <h2 class="text-sm font-semibold">Data Pajak, BPJS & Bank (Khusus Admin/Owner)</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
        <div><span class="block text-xs text-slate-500">NIK KTP</span><?= esc($employee['national_id_masked'] ?? '-') ?></div>
        <div><span class="block text-xs text-slate-500">NPWP</span><?= esc($employee['npwp'] ?? '-') ?></div>
        <div><span class="block text-xs text-slate-500">PTKP / Skema</span><?= esc($employee['ptkp_status']) ?> · <?= esc($employee['tax_method']) ?></div>
        <div><span class="block text-xs text-slate-500">BPJS Kesehatan</span><?= esc($employee['bpjs_kes_no'] ?? '-') ?></div>
        <div><span class="block text-xs text-slate-500">BPJS Ketenagakerjaan</span><?= esc($employee['bpjs_tk_no'] ?? '-') ?></div>
        <div><span class="block text-xs text-slate-500">Rekening Bank</span><?= esc($employee['bank_name'] ?? '-') ?> · <?= esc($employee['bank_account_no_masked'] ?? '-') ?></div>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($currentUser->can('employee:delete') && $currentUser->employeeId !== $employee['id']): ?>
    <div class="card p-4 border-rose-200 dark:border-rose-900 flex items-center justify-between gap-4">
      <div class="text-xs text-slate-600 dark:text-slate-400">
        Menonaktifkan karyawan akan mengarsipkan data (soft delete) dan memblokir akses loginnya. Riwayat absensi tetap tersimpan.
      </div>
      <form method="post" action="<?= base_url('employees') ?>/<?= esc($employee['id']) ?>/delete" onsubmit="return confirm('Nonaktifkan dan arsipkan karyawan ini? Akun loginnya juga akan dinonaktifkan.')">
        <?= csrf_field() ?>
        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-600 text-white hover:bg-rose-700 whitespace-nowrap">Nonaktifkan</button>
      </form>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
