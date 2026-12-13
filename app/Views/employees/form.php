<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $isEdit = $employee !== null; ?>
<div class="max-w-3xl space-y-4">
  <div class="flex items-center justify-between">
    <h1 class="text-xl font-semibold"><?= $isEdit ? 'Ubah Karyawan' : 'Tambah Karyawan' ?></h1>
    <a href="<?= base_url('employees') ?>" class="btn-secondary">Kembali</a>
  </div>

  <form method="post" action="<?= $isEdit ? base_url('employees') . '/' . esc($employee['id']) : base_url('employees') ?>" class="card p-5 space-y-6">
    <?= csrf_field() ?>

    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-200 border-b border-slate-200 dark:border-slate-800 pb-2">Identitas & Organisasi</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-medium mb-1">Nomor Karyawan *</label>
          <input name="employee_no" required maxlength="30" class="input-field" value="<?= esc(old('employee_no', $employee['employee_no'] ?? '')) ?>" placeholder="EMP-0006">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Nama Lengkap *</label>
          <input name="full_name" required maxlength="150" class="input-field" value="<?= esc(old('full_name', $employee['full_name'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Email</label>
          <input name="email" type="email" maxlength="190" class="input-field" value="<?= esc(old('email', $employee['email'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">No. Telepon</label>
          <input name="phone" maxlength="30" class="input-field" value="<?= esc(old('phone', $employee['phone'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Departemen</label>
          <select name="department_id" class="input-field">
            <option value="">— Pilih —</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= esc($d['id']) ?>" <?= old('department_id', $employee['department_id'] ?? '') === $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Jabatan</label>
          <select name="position_id" class="input-field">
            <option value="">— Pilih —</option>
            <?php foreach ($positions as $p): ?>
              <option value="<?= esc($p['id']) ?>" <?= old('position_id', $employee['position_id'] ?? '') === $p['id'] ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Atasan Langsung</label>
          <select name="manager_id" class="input-field">
            <option value="">— Tidak ada (mis. Owner) —</option>
            <?php foreach ($managers as $m): ?>
              <option value="<?= esc($m['id']) ?>" <?= old('manager_id', $employee['manager_id'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= esc($m['full_name']) ?> (<?= esc($m['employee_no']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Tanggal Masuk *</label>
          <input name="join_date" type="date" required class="input-field" value="<?= esc(old('join_date', $employee['join_date'] ?? date('Y-m-d'))) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Status Kepegawaian *</label>
          <select name="employment_status" class="input-field">
            <?php foreach ($statuses as $code => $label): ?>
              <option value="<?= esc($code) ?>" <?= old('employment_status', $employee['employment_status'] ?? 'PERMANENT') === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">NIK KTP (disimpan terenkripsi)</label>
          <input name="national_id" maxlength="32" class="input-field" placeholder="<?= $isEdit && ! empty($employee['national_id_masked']) ? 'Tersimpan: ' . esc($employee['national_id_masked']) . ' (kosongkan jika tidak diubah)' : '16 digit NIK' ?>">
        </div>
      </div>
    </section>

    <section class="space-y-3">
      <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-200 border-b border-slate-200 dark:border-slate-800 pb-2">Pajak, BPJS & Bank</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-medium mb-1">NPWP</label>
          <input name="npwp" maxlength="25" class="input-field" value="<?= esc(old('npwp', $employee['npwp'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Status PTKP *</label>
          <?php
          $ptkpLabels = [
              'TK/0' => 'TK/0 — Tidak Kawin, 0 tanggungan (TER A)',
              'TK/1' => 'TK/1 — Tidak Kawin, 1 tanggungan (TER A)',
              'TK/2' => 'TK/2 — Tidak Kawin, 2 tanggungan (TER B)',
              'TK/3' => 'TK/3 — Tidak Kawin, 3 tanggungan (TER B)',
              'K/0'  => 'K/0 — Kawin, 0 tanggungan (TER A)',
              'K/1'  => 'K/1 — Kawin, 1 tanggungan (TER B)',
              'K/2'  => 'K/2 — Kawin, 2 tanggungan (TER B)',
              'K/3'  => 'K/3 — Kawin, 3 tanggungan (TER C)',
          ];
          ?>
          <select name="ptkp_status" class="input-field">
            <?php foreach ($ptkpOptions as $ptkp): ?>
              <option value="<?= esc($ptkp) ?>" <?= old('ptkp_status', $employee['ptkp_status'] ?? 'TK/0') === $ptkp ? 'selected' : '' ?>><?= esc($ptkpLabels[$ptkp] ?? $ptkp) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Skema Pajak</label>
          <select name="tax_method" class="input-field">
            <?php foreach ($taxMethods as $code => $label): ?>
              <option value="<?= esc($code) ?>" <?= old('tax_method', $employee['tax_method'] ?? 'GROSS') === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">No. BPJS Kesehatan</label>
          <input name="bpjs_kes_no" maxlength="30" class="input-field" value="<?= esc(old('bpjs_kes_no', $employee['bpjs_kes_no'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">No. BPJS Ketenagakerjaan</label>
          <input name="bpjs_tk_no" maxlength="30" class="input-field" value="<?= esc(old('bpjs_tk_no', $employee['bpjs_tk_no'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Nama Bank</label>
          <input name="bank_name" maxlength="60" class="input-field" value="<?= esc(old('bank_name', $employee['bank_name'] ?? '')) ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">No. Rekening (disimpan terenkripsi)</label>
          <input name="bank_account_no" maxlength="40" class="input-field" placeholder="<?= $isEdit && ! empty($employee['bank_account_no_masked']) ? 'Tersimpan: ' . esc($employee['bank_account_no_masked']) : 'Nomor rekening' ?>">
        </div>
        <div>
          <label class="block text-xs font-medium mb-1">Nama Pemilik Rekening</label>
          <input name="bank_account_name" maxlength="150" class="input-field" value="<?= esc(old('bank_account_name', $employee['bank_account_name'] ?? '')) ?>">
        </div>
      </div>
    </section>

    <?php if (! $isEdit): ?>
      <section class="space-y-3">
        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-200 border-b border-slate-200 dark:border-slate-800 pb-2">Akun Login (Opsional)</h2>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-medium mb-1">Username</label>
            <input name="username" maxlength="60" class="input-field" value="<?= esc(old('username')) ?>" placeholder="Kosongkan jika belum dibuat">
          </div>
          <div>
            <label class="block text-xs font-medium mb-1">Password Sementara</label>
            <input name="password" type="password" minlength="8" class="input-field" placeholder="Min. 8 karakter (huruf+angka)">
          </div>
          <div>
            <label class="block text-xs font-medium mb-1">Role</label>
            <select name="role_code" class="input-field">
              <?php foreach ($roles as $r): ?>
                <option value="<?= esc($r['code']) ?>" <?= old('role_code', 'STAFF') === $r['code'] ? 'selected' : '' ?>><?= esc($r['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <div class="flex justify-end gap-2 pt-2">
      <a href="<?= base_url('employees') ?>" class="btn-secondary">Batal</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan Karyawan' ?></button>
    </div>
  </form>
</div>
<?= $this->endSection() ?>
