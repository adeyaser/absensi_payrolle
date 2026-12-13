<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="max-w-md mx-auto">
  <div class="card p-6 space-y-4">
    <div>
      <h1 class="text-lg font-semibold">Ganti Password</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Minimal 8 karakter, mengandung huruf dan angka.</p>
    </div>

    <form method="post" action="<?= base_url('password/change') ?>" class="space-y-4">
      <?= csrf_field() ?>
      <div>
        <label for="current_password" class="block text-xs font-medium mb-1">Password Saat Ini</label>
        <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input-field">
      </div>
      <div>
        <label for="new_password" class="block text-xs font-medium mb-1">Password Baru</label>
        <input id="new_password" name="new_password" type="password" required minlength="8" autocomplete="new-password" class="input-field">
      </div>
      <div>
        <label for="confirm_password" class="block text-xs font-medium mb-1">Ulangi Password Baru</label>
        <input id="confirm_password" name="confirm_password" type="password" required minlength="8" autocomplete="new-password" class="input-field">
      </div>
      <button type="submit" class="btn-primary w-full">Simpan Password Baru</button>
    </form>
  </div>
</div>
<?= $this->endSection() ?>
