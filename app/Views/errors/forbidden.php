<!doctype html>
<html lang="id" class="h-full">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Akses Ditolak — Absensi</title>
  <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body class="min-h-full flex items-center justify-center p-4">
  <div class="card max-w-md w-full p-6 text-center space-y-3">
    <div class="text-sm font-semibold text-rose-600">403 — Akses Ditolak</div>
    <h1 class="text-lg font-semibold">Anda tidak memiliki izin</h1>
    <p class="text-sm text-slate-600 dark:text-slate-400"><?= esc($message ?? 'Halaman ini di luar hak akses peran Anda.') ?></p>
    <div class="pt-2">
      <a href="<?= base_url('dashboard') ?>" class="btn-primary">Kembali ke Beranda</a>
    </div>
  </div>
</body>
</html>
