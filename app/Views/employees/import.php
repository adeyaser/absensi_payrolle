<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center justify-between">
    <h1 class="text-xl font-semibold">Import Karyawan (CSV)</h1>
    <a href="<?= base_url('employees') ?>" class="btn-secondary">Kembali</a>
  </div>

  <div class="card p-5 space-y-4">
    <p class="text-xs text-slate-600 dark:text-slate-400">
      Format kolom header CSV (UTF-8):
      <code class="block mt-1 p-2 rounded bg-slate-100 dark:bg-slate-800 text-xs overflow-x-auto">employee_no,full_name,email,phone,department_code,position_name,join_date,employment_status,ptkp_status</code>
    </p>
    <form method="post" action="<?= base_url('employees/import') ?>" enctype="multipart/form-data" class="space-y-4">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-medium mb-1">Pilih File CSV (maks. 2 MB)</label>
        <input type="file" name="csv_file" accept=".csv,text/csv" required class="input-field">
      </div>
      <button type="submit" class="btn-primary">Proses Import</button>
    </form>
  </div>

  <?php if (! empty($report)): ?>
    <div class="card p-5 space-y-3">
      <div class="text-sm font-semibold">Hasil Import: <?= (int) $report['imported'] ?> baris berhasil masuk</div>
      <?php if (! empty($report['errors'])): ?>
        <div class="text-xs font-semibold text-rose-600">Baris gagal (<?= count($report['errors']) ?>):</div>
        <ul class="list-disc pl-5 text-xs text-rose-700 dark:text-rose-300 space-y-1">
          <?php foreach ($report['errors'] as $err): ?>
            <li><?= esc($err) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
