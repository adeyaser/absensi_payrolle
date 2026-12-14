<?php
/** @var \App\Libraries\Auth\CurrentUser|null $currentUser */
/** @var string $activeMenu */
/** @var string $pageTitle */
/** @var int $unreadNotifications */

$cssVer   = @filemtime(FCPATH . 'assets/css/app.css') ?: '1';
$jsVer    = @filemtime(FCPATH . 'assets/js/app.js') ?: '1';
$brand    = $branding ?? ['app_name' => 'Absensi', 'app_tagline' => '', 'logo_path' => null, 'theme_mode' => 'system', 'palette' => ['c600' => '#0f766e', 'c700' => '#115e59', 'c800' => '#134e4a', 'soft' => 'rgba(15, 118, 110, 0.12)']];
$brandIni = mb_strtoupper(mb_substr($brand['app_name'], 0, 1));
$logoUrl  = ! empty($brand['logo_path']) ? base_url($brand['logo_path']) : null;

$icons = [
    'dashboard'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6.5h-5V21H4a1 1 0 01-1-1v-9.5z"/>',
    'attendance'    => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/>',
    'history'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>',
    'review'        => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    'requests'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>',
    'approvals'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>',
    'payroll'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    'payslips'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>',
    'notifications' => '<path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>',
    'face'          => '<path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
    'locations'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'employees'     => '<path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'devices'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>',
    'audit'         => '<path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>',
    'settings'      => '<path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
    'masters'       => '<path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"/>',
];

$navGroups = [
    'Utama'       => [],
    'Operasional' => [],
    'Manajemen'   => [],
];

if ($currentUser !== null) {
    if ($currentUser->can('dashboard:view')) {
        $navGroups['Utama'][] = ['key' => 'dashboard', 'label' => 'Beranda', 'href' => base_url('dashboard'), 'mobile' => true];
    }
    if ($currentUser->can('attendance:create')) {
        $navGroups['Utama'][] = ['key' => 'attendance', 'label' => 'Absen', 'href' => base_url('attendance'), 'mobile' => true];
    }
    if ($currentUser->can('attendance_history:view')) {
        $navGroups['Utama'][] = ['key' => 'history', 'label' => 'Riwayat', 'href' => base_url('attendance/history'), 'mobile' => true];
    }
    if ($currentUser->can('request:view')) {
        $navGroups['Utama'][] = ['key' => 'requests', 'label' => 'Pengajuan', 'href' => base_url('requests'), 'mobile' => true];
    }
    if ($currentUser->can('payslip:view')) {
        $navGroups['Utama'][] = ['key' => 'payslips', 'label' => 'Slip Gaji', 'href' => base_url('payslips'), 'mobile' => false];
    }
    $navGroups['Utama'][] = ['key' => 'notifications', 'label' => 'Notifikasi', 'href' => base_url('notifications'), 'mobile' => false, 'badge' => (int) ($unreadNotifications ?? 0)];

    if ($currentUser->can('attendance_review:view')) {
        $navGroups['Operasional'][] = ['key' => 'review', 'label' => 'Verifikasi Absen', 'href' => base_url('attendance/review'), 'mobile' => false];
    }
    if ($currentUser->can('approval:view')) {
        $navGroups['Operasional'][] = ['key' => 'approvals', 'label' => 'Persetujuan', 'href' => base_url('approvals'), 'mobile' => false];
    }
    if ($currentUser->can('payroll:view')) {
        $navGroups['Operasional'][] = ['key' => 'payroll', 'label' => 'Payroll', 'href' => base_url('payroll'), 'mobile' => false];
    }
    if ($currentUser->can('face:create')) {
        $navGroups['Operasional'][] = ['key' => 'face', 'label' => 'Daftar Wajah', 'href' => base_url('face/enroll'), 'mobile' => false];
    }

    if ($currentUser->can('location:view')) {
        $navGroups['Manajemen'][] = ['key' => 'locations', 'label' => 'Titik Absensi', 'href' => base_url('locations'), 'mobile' => false];
    }
    if ($currentUser->can('employee:view')) {
        $navGroups['Manajemen'][] = ['key' => 'employees', 'label' => 'Karyawan', 'href' => base_url('employees'), 'mobile' => false];
    }
    if ($currentUser->can('user:view')) {
        $navGroups['Manajemen'][] = ['key' => 'devices', 'label' => 'Perangkat', 'href' => base_url('devices'), 'mobile' => false];
    }
    if ($currentUser->can('audit:view')) {
        $navGroups['Manajemen'][] = ['key' => 'audit', 'label' => 'Audit Log', 'href' => base_url('audit'), 'mobile' => false];
    }
    if ($currentUser->can('setting:view')) {
        $navGroups['Manajemen'][] = ['key' => 'masters', 'label' => 'Master Data', 'href' => base_url('masters'), 'mobile' => false];
        $navGroups['Manajemen'][] = ['key' => 'settings', 'label' => 'Pengaturan', 'href' => base_url('settings'), 'mobile' => false];
    }
}

$allItems      = array_merge($navGroups['Utama'], $navGroups['Operasional'], $navGroups['Manajemen']);
$mobileTabs    = array_slice(array_values(array_filter($allItems, static fn ($i) => $i['mobile'])), 0, 4);
$mobileTabKeys = array_column($mobileTabs, 'key');
$sheetItems    = array_values(array_filter($allItems, static fn ($i) => ! in_array($i['key'], $mobileTabKeys, true)));
?>
<!doctype html>
<html lang="id" class="h-full" data-default-theme="<?= esc($brand['theme_mode']) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#f2f2f7" media="(prefers-color-scheme: light)">
  <meta name="theme-color" content="#000000" media="(prefers-color-scheme: dark)">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="<?= esc($brand['app_name']) ?>">
  <meta name="app-base" content="<?= esc(rtrim(base_url(), '/')) ?>">
  <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
  <title><?= esc($pageTitle ?? $brand['app_name']) ?> — <?= esc($brand['app_name']) ?></title>
  <link rel="manifest" href="<?= base_url('manifest.json') ?>">
  <link rel="icon" href="<?= esc($logoUrl ?? base_url('assets/icons/icon.svg')) ?>">
  <link rel="apple-touch-icon" href="<?= esc($logoUrl ?? base_url('assets/icons/icon.svg')) ?>">
  <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= $cssVer ?>">
  <?php if (! empty($brand['font']['google'])): ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=<?= esc($brand['font']['google']) ?>&display=swap">
  <?php endif; ?>
  <style><?= \App\Services\BrandingService::buildInlineCss($brand) ?></style>
  <?= $this->renderSection('head') ?>
</head>
<body class="min-h-full" data-authenticated="<?= $currentUser !== null ? '1' : '0' ?>">
  <?= view('partials/splash', ['brand' => $brand, 'logoUrl' => $logoUrl]) ?>
  <div id="offline-banner" class="hidden bg-amber-600 text-white text-xs font-medium text-center py-1.5 px-3">
    Mode offline aktif. Absen tetap dicatat dan dikirim otomatis saat koneksi kembali.
  </div>

  <div class="min-h-screen flex">
    <!-- Sidebar Desktop terkelompok rapi (macOS / iPadOS) -->
    <aside class="hidden md:flex md:w-64 md:shrink-0 md:flex-col border-r ios-bar sticky top-0 h-screen">
      <div class="h-14 px-5 flex items-center justify-between border-b border-slate-200/70 dark:border-zinc-800 shrink-0">
        <a href="<?= base_url('dashboard') ?>" class="flex items-center gap-2.5 font-semibold text-[15px] tracking-tight min-w-0">
          <?php if ($logoUrl !== null): ?>
            <img src="<?= esc($logoUrl) ?>" alt="<?= esc($brand['app_name']) ?>" width="28" height="28" style="width:28px;height:28px;object-fit:contain;" class="w-7 h-7 rounded-lg shrink-0">
          <?php else: ?>
            <span class="w-7 h-7 rounded-lg bg-brand inline-flex items-center justify-center text-xs font-bold shrink-0"><?= esc($brandIni) ?></span>
          <?php endif; ?>
          <span class="truncate"><?= esc($brand['app_name']) ?></span>
        </a>
        <button type="button" onclick="toggleTheme()" class="p-1.5 rounded-lg text-slate-500 hover:bg-black/5 dark:hover:bg-white/10" aria-label="Ganti tema" title="Ganti tema">
          <svg width="16" height="16" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
        </button>
      </div>

      <nav class="flex-1 px-3 py-3 space-y-4 overflow-y-auto" aria-label="Menu utama">
        <?php foreach ($navGroups as $groupLabel => $items): ?>
          <?php if (empty($items)) continue; ?>
          <div class="space-y-0.5">
            <div class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-zinc-500"><?= esc($groupLabel) ?></div>
            <?php foreach ($items as $item): ?>
              <?php $isActive = ($activeMenu ?? '') === $item['key']; ?>
              <a href="<?= esc($item['href']) ?>"
                 class="flex items-center justify-between gap-2.5 px-3 py-2 rounded-xl text-[13.5px] font-medium transition-colors <?= $isActive ? 'bg-brand' : 'text-slate-700 hover:bg-black/5 dark:text-zinc-200 dark:hover:bg-white/10' ?>">
                <span class="flex items-center gap-2.5 min-w-0">
                  <svg width="16" height="16" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><?= $icons[$item['key']] ?? '' ?></svg>
                  <span class="truncate"><?= esc($item['label']) ?></span>
                </span>
                <?php if ($item['key'] === 'notifications'): ?>
                  <span data-notif-badge class="px-1.5 py-0.5 rounded-full text-[11px] font-semibold <?= $isActive ? 'bg-white/20 text-white' : 'bg-rose-500 text-white' ?> <?= empty($item['badge']) ? 'hidden' : '' ?>"><?= (int) ($item['badge'] ?? 0) ?></span>
                <?php elseif (! empty($item['badge'])): ?>
                  <span class="px-1.5 py-0.5 rounded-full text-[11px] font-semibold <?= $isActive ? 'bg-white/20 text-white' : 'bg-rose-500 text-white' ?>"><?= (int) $item['badge'] ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </nav>

      <?php if ($currentUser !== null): ?>
        <div class="px-3 pb-2 space-y-1.5 shrink-0">
          <button type="button" data-pwa-install-btn onclick="window.PwaInstall.prompt()" class="hidden w-full flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold bg-teal-50 text-teal-800 hover:bg-teal-100 dark:bg-teal-950/60 dark:text-teal-300 dark:hover:bg-teal-950 transition-colors">
            <svg width="15" height="15" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3"/></svg>
            <span>Pasang ke Perangkat</span>
          </button>
          <button type="button" data-notif-enable-btn onclick="window.DeviceNotify.requestPermission()" class="hidden w-full flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold bg-amber-50 text-amber-800 hover:bg-amber-100 dark:bg-amber-950/50 dark:text-amber-300 transition-colors">
            <svg width="15" height="15" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><?= $icons['notifications'] ?></svg>
            <span>Aktifkan Notifikasi</span>
          </button>
        </div>
        <div class="p-3.5 border-t border-slate-200/70 dark:border-zinc-800 text-xs shrink-0">
          <div class="font-semibold truncate"><?= esc($currentUser->displayName) ?></div>
          <div class="text-slate-500 dark:text-zinc-400 mb-2"><?= esc($currentUser->roleName) ?></div>
          <div class="flex items-center gap-3">
            <a href="<?= base_url('password/change') ?>" class="text-teal-700 dark:text-teal-400 font-medium hover:underline">Password</a>
            <form method="post" action="<?= base_url('logout') ?>" class="inline">
              <?= csrf_field() ?>
              <button type="submit" class="text-rose-600 dark:text-rose-400 font-medium hover:underline">Keluar</button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </aside>

    <!-- Konten Utama -->
    <div class="flex-1 flex flex-col min-w-0 pb-24 md:pb-6">
      <!-- iOS Navigation Bar (Mobile) -->
      <header class="md:hidden sticky top-0 z-30 ios-bar border-b safe-top">
        <div class="h-12 px-4 flex items-center justify-between gap-2">
          <a href="<?= base_url('dashboard') ?>" class="shrink-0">
            <?php if ($logoUrl !== null): ?>
              <img src="<?= esc($logoUrl) ?>" alt="<?= esc($brand['app_name']) ?>" width="32" height="32" style="width:32px;height:32px;object-fit:contain;" class="w-8 h-8 rounded-full">
            <?php else: ?>
              <span class="w-8 h-8 rounded-full bg-brand inline-flex items-center justify-center text-xs font-bold"><?= esc($brandIni) ?></span>
            <?php endif; ?>
          </a>
          <div class="font-semibold text-[16px] tracking-tight truncate text-center flex-1"><?= esc($pageTitle ?? $brand['app_name']) ?></div>
          <div class="flex items-center gap-1 shrink-0">
            <a href="<?= base_url('notifications') ?>" class="relative p-2 rounded-full text-slate-600 dark:text-zinc-300" aria-label="Notifikasi">
              <svg width="20" height="20" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><?= $icons['notifications'] ?></svg>
              <span data-notif-dot class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-rose-500 <?= empty($unreadNotifications) ? 'hidden' : '' ?>"></span>
            </a>
            <button type="button" onclick="toggleTheme()" class="p-2 rounded-full text-slate-600 dark:text-zinc-300" aria-label="Ganti tema">
              <svg width="20" height="20" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            </button>
          </div>
        </div>
      </header>

      <main class="flex-1 w-full max-w-5xl mx-auto px-4 py-4 md:px-7 md:py-6">
        <!-- Banner Instalasi PWA ke Perangkat & Notifikasi -->
        <div id="pwa-install-banner" class="hidden mb-4 rounded-2xl bg-teal-50/90 dark:bg-teal-950/50 border border-teal-200 dark:border-teal-800/80 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="w-8 h-8 rounded-xl bg-brand inline-flex items-center justify-center shrink-0">
              <svg width="16" height="16" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3"/></svg>
            </span>
            <div class="min-w-0">
              <div class="text-xs font-semibold text-slate-900 dark:text-white truncate">Pasang <?= esc($brand['app_name']) ?> di Perangkat</div>
              <div class="text-[11px] text-slate-600 dark:text-slate-300">Akses cepat dari layar utama &amp; terima notifikasi langsung.</div>
            </div>
          </div>
          <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" onclick="window.PwaInstall.prompt()" class="btn-primary text-xs py-1.5 px-3">Pasang</button>
            <button type="button" data-notif-enable-btn onclick="window.DeviceNotify.requestPermission()" class="hidden btn-secondary text-xs py-1.5 px-3">Aktifkan Notifikasi</button>
            <button type="button" onclick="window.PwaInstall.dismissBanner()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" aria-label="Tutup banner">
              <svg width="14" height="14" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
          </div>
        </div>
        <?php if ($msg = session()->getFlashdata('success')): ?>
          <div class="mb-4 rounded-2xl bg-emerald-500/12 border border-emerald-500/25 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-200" role="status">
            <?= esc($msg) ?>
          </div>
        <?php endif; ?>
        <?php if ($msg = session()->getFlashdata('warning')): ?>
          <div class="mb-4 rounded-2xl bg-amber-500/12 border border-amber-500/25 px-4 py-3 text-sm text-amber-900 dark:text-amber-200" role="alert">
            <?= esc($msg) ?>
          </div>
        <?php endif; ?>
        <?php if ($msg = session()->getFlashdata('error')): ?>
          <div class="mb-4 rounded-2xl bg-rose-500/12 border border-rose-500/25 px-4 py-3 text-sm text-rose-800 dark:text-rose-200" role="alert">
            <?= esc($msg) ?>
          </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>
      </main>
    </div>
  </div>

  <!-- iOS Bottom Action Sheet (Menu Lainnya di Mobile) -->
  <div id="ios-sheet-backdrop" class="hidden md:hidden fixed inset-0 z-40 bg-black/40" onclick="closeIosSheet()"></div>
  <div id="ios-sheet" class="hidden md:hidden fixed inset-x-0 bottom-0 z-50 rounded-t-3xl bg-white dark:bg-zinc-900 border-t border-slate-200/80 dark:border-zinc-800 shadow-2xl max-h-[82vh] flex flex-col safe-bottom">
    <div class="pt-2.5 pb-2 flex justify-center">
      <div class="w-10 h-1 rounded-full bg-slate-300 dark:bg-zinc-700"></div>
    </div>
    <?php if ($currentUser !== null): ?>
      <div class="px-5 pb-3 border-b border-slate-200/70 dark:border-zinc-800 flex items-center justify-between">
        <div>
          <div class="font-semibold text-base"><?= esc($currentUser->displayName) ?></div>
          <div class="text-xs text-slate-500 dark:text-zinc-400"><?= esc($currentUser->roleName) ?></div>
        </div>
        <button type="button" onclick="closeIosSheet()" class="text-xs font-semibold text-teal-700 dark:text-teal-400 px-3 py-1.5 rounded-full bg-teal-50 dark:bg-teal-950/60">Tutup</button>
      </div>
    <?php endif; ?>
    <div class="overflow-y-auto p-3 space-y-1">
      <?php foreach ($sheetItems as $item): ?>
        <?php $isActive = ($activeMenu ?? '') === $item['key']; ?>
        <a href="<?= esc($item['href']) ?>"
           class="flex items-center justify-between px-3.5 py-3 rounded-2xl text-[15px] font-medium <?= $isActive ? 'bg-teal-50 text-teal-800 dark:bg-teal-950/60 dark:text-teal-300' : 'text-slate-800 dark:text-zinc-100 active:bg-black/5 dark:active:bg-white/10' ?>">
          <span class="flex items-center gap-3">
            <svg width="20" height="20" class="w-5 h-5 text-teal-700 dark:text-teal-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><?= $icons[$item['key']] ?? '' ?></svg>
            <span><?= esc($item['label']) ?></span>
          </span>
          <?php if (! empty($item['badge'])): ?>
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-500 text-white"><?= (int) $item['badge'] ?></span>
          <?php else: ?>
            <svg width="16" height="16" class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if ($currentUser !== null): ?>
        <div class="pt-2 mt-2 border-t border-slate-200/70 dark:border-zinc-800 space-y-2 px-1 pb-2">
          <div class="grid grid-cols-1 gap-2">
            <button type="button" data-pwa-install-btn onclick="closeIosSheet(); window.PwaInstall.prompt();" class="hidden w-full flex items-center justify-center gap-2 min-h-[40px] rounded-2xl text-sm font-semibold bg-teal-50 text-teal-800 dark:bg-teal-950/60 dark:text-teal-300">
              <svg width="16" height="16" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3"/></svg>
              <span>Pasang Aplikasi ke HP</span>
            </button>
            <button type="button" data-notif-enable-btn onclick="closeIosSheet(); window.DeviceNotify.requestPermission();" class="hidden w-full flex items-center justify-center gap-2 min-h-[40px] rounded-2xl text-sm font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">
              <svg width="16" height="16" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><?= $icons['notifications'] ?></svg>
              <span>Aktifkan Notifikasi Perangkat</span>
            </button>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <a href="<?= base_url('password/change') ?>" class="btn-secondary text-sm">Ganti Password</a>
            <form method="post" action="<?= base_url('logout') ?>">
              <?= csrf_field() ?>
              <button type="submit" class="w-full min-h-[40px] rounded-2xl text-sm font-semibold bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400">Keluar</button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- iOS Bottom Tab Bar (Mobile) -->
  <?php if (! empty($mobileTabs)): ?>
    <nav class="md:hidden fixed bottom-0 inset-x-0 z-30 ios-bar border-t safe-bottom" aria-label="Navigasi bawah">
      <div class="grid h-14" style="grid-template-columns: repeat(<?= count($mobileTabs) + 1 ?>, minmax(0, 1fr));">
        <?php foreach ($mobileTabs as $item): ?>
          <?php $isActive = ($activeMenu ?? '') === $item['key']; ?>
          <a href="<?= esc($item['href']) ?>"
             class="flex flex-col items-center justify-center gap-0.5 <?= $isActive ? 'text-brand' : 'text-slate-500 dark:text-zinc-400' ?>">
            <svg width="22" height="22" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="<?= $isActive ? '2.2' : '1.7' ?>" viewBox="0 0 24 24"><?= $icons[$item['key']] ?? '' ?></svg>
            <span class="text-[10px] font-medium leading-none"><?= esc($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
        <button type="button" onclick="openIosSheet()"
                class="flex flex-col items-center justify-center gap-0.5 text-slate-500 dark:text-zinc-400">
          <svg width="22" height="22" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
          <span class="text-[10px] font-medium leading-none">Lainnya</span>
        </button>
      </div>
    </nav>
  <?php endif; ?>

  <!-- Modal Panduan Instalasi ke Perangkat (iOS Safari & Browser Manual) -->
  <div id="ios-install-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-4" onclick="if (event.target === this) window.PwaInstall.closeIosModal()">
    <div class="w-full max-w-sm rounded-3xl bg-white dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 shadow-2xl p-5 space-y-3">
      <div class="flex items-center justify-between">
        <h2 class="text-base font-semibold">Pasang <?= esc($brand['app_name']) ?> ke Perangkat</h2>
        <button type="button" onclick="window.PwaInstall.closeIosModal()" class="text-xs font-semibold text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">Tutup</button>
      </div>
      <div class="space-y-2.5 text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
        <div class="rounded-xl bg-slate-50 dark:bg-zinc-800/70 p-3 space-y-1">
          <div class="font-semibold text-slate-900 dark:text-white">iPhone / iPad (Safari)</div>
          <p>1. Ketuk ikon <strong>Share</strong> (kotak dengan panah ke atas) di bawah layar.</p>
          <p>2. Pilih <strong>Add to Home Screen / Tambah ke Layar Utama</strong>.</p>
          <p>3. Ketuk <strong>Add / Tambah</strong>.</p>
        </div>
        <div class="rounded-xl bg-slate-50 dark:bg-zinc-800/70 p-3 space-y-1">
          <div class="font-semibold text-slate-900 dark:text-white">Android (Chrome) / Desktop</div>
          <p>1. Ketuk menu titik tiga (<strong>⋮</strong>) di pojok kanan atas browser.</p>
          <p>2. Pilih <strong>Install app / Pasang aplikasi</strong> atau <strong>Tambahkan ke Layar Utama</strong>.</p>
        </div>
      </div>
      <button type="button" onclick="window.PwaInstall.closeIosModal()" class="btn-primary w-full text-sm">Mengerti</button>
    </div>
  </div>

  <script src="<?= base_url('assets/js/app.js') ?>?v=<?= $jsVer ?>"></script>
  <script>
    function openIosSheet() {
      document.getElementById('ios-sheet-backdrop').classList.remove('hidden');
      document.getElementById('ios-sheet').classList.remove('hidden');
    }
    function closeIosSheet() {
      document.getElementById('ios-sheet-backdrop').classList.add('hidden');
      document.getElementById('ios-sheet').classList.add('hidden');
    }
  </script>
  <?= $this->renderSection('scripts') ?>
</body>
</html>
