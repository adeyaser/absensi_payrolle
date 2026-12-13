<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $canEdit = $currentUser->can('setting:update'); ?>
<div class="max-w-4xl space-y-4">
  <div>
    <h1 class="text-xl font-bold tracking-tight">Master Data</h1>
    <p class="text-xs text-slate-500 dark:text-zinc-400">Kelola master departemen, jabatan, hari libur nasional, dan jenis cuti/izin.</p>
  </div>

  <!-- Segmented Tabs bergaya iOS -->
  <div class="flex flex-wrap gap-2">
    <?php foreach (['departments' => 'Departemen', 'positions' => 'Jabatan', 'holidays' => 'Hari Libur', 'leave_types' => 'Jenis Cuti & Izin'] as $k => $lbl): ?>
      <a href="<?= base_url('masters?tab=' . $k) ?>"
         class="btn-secondary text-xs <?= $tab === $k ? 'bg-brand border-transparent' : '' ?>"><?= esc($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <!-- TAB 1: DEPARTEMEN -->
  <?php if ($tab === 'departments'): ?>
    <?php if ($canEdit): ?>
      <form method="post" action="<?= base_url('masters/departments') ?>" class="card p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Kode *</label>
          <input name="code" required maxlength="30" placeholder="mis. IT" class="input-field uppercase font-mono">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs text-slate-500 mb-1">Nama Departemen *</label>
          <input name="name" required maxlength="120" placeholder="mis. Teknologi Informasi" class="input-field">
        </div>
        <button type="submit" class="btn-primary w-full">Tambah Departemen</button>
      </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-zinc-800/60 text-xs text-slate-500 border-b border-slate-200/80 dark:border-zinc-800">
          <tr><th class="px-4 py-2.5">Kode</th><th class="px-4 py-2.5">Nama Departemen</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70 dark:divide-zinc-800">
          <?php foreach ($departments as $d): ?>
            <tr>
              <td class="px-4 py-2.5 font-mono text-xs font-semibold"><?= esc($d['code']) ?></td>
              <td class="px-4 py-2.5"><?= esc($d['name']) ?></td>
              <td class="px-4 py-2.5 text-right">
                <?php if ($canEdit): ?>
                  <form method="post" action="<?= base_url('masters/departments') ?>/<?= esc($d['id']) ?>/delete" class="inline" onsubmit="return confirm('Arsipkan departemen ini?')">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Arsipkan</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- TAB 2: JABATAN -->
  <?php if ($tab === 'positions'): ?>
    <?php if ($canEdit): ?>
      <form method="post" action="<?= base_url('masters/positions') ?>" class="card p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div class="sm:col-span-2">
          <label class="block text-xs text-slate-500 mb-1">Nama Jabatan *</label>
          <input name="name" required maxlength="120" placeholder="mis. Staff Accounting" class="input-field">
        </div>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Level (1–20)</label>
          <input name="level" type="number" min="1" max="20" required value="1" class="input-field tabular-nums">
        </div>
        <button type="submit" class="btn-primary w-full">Tambah Jabatan</button>
      </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-zinc-800/60 text-xs text-slate-500 border-b border-slate-200/80 dark:border-zinc-800">
          <tr><th class="px-4 py-2.5">Nama Jabatan</th><th class="px-4 py-2.5">Level</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70 dark:divide-zinc-800">
          <?php foreach ($positions as $p): ?>
            <tr>
              <td class="px-4 py-2.5 font-medium"><?= esc($p['name']) ?></td>
              <td class="px-4 py-2.5 text-xs tabular-nums">Level <?= (int) $p['level'] ?></td>
              <td class="px-4 py-2.5 text-right">
                <?php if ($canEdit): ?>
                  <form method="post" action="<?= base_url('masters/positions') ?>/<?= esc($p['id']) ?>/delete" class="inline" onsubmit="return confirm('Hapus jabatan ini?')">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- TAB 3: HARI LIBUR -->
  <?php if ($tab === 'holidays'): ?>
    <?php if ($canEdit): ?>
      <form method="post" action="<?= base_url('masters/holidays') ?>" class="card p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div>
          <label class="block text-xs text-slate-500 mb-1">Tanggal *</label>
          <input name="holiday_date" type="date" required value="<?= date('Y-m-d') ?>" class="input-field">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs text-slate-500 mb-1">Nama Hari Libur *</label>
          <input name="name" required maxlength="120" placeholder="mis. Hari Raya Idul Fitri" class="input-field">
        </div>
        <button type="submit" class="btn-primary w-full">Simpan Libur</button>
        <label class="sm:col-span-4 flex items-center gap-2 text-xs text-slate-600 dark:text-zinc-300 cursor-pointer">
          <input type="checkbox" name="is_joint_leave" value="1">
          <span>Tandai sebagai Cuti Bersama</span>
        </label>
      </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-zinc-800/60 text-xs text-slate-500 border-b border-slate-200/80 dark:border-zinc-800">
          <tr><th class="px-4 py-2.5">Tanggal</th><th class="px-4 py-2.5">Keterangan</th><th class="px-4 py-2.5">Kategori</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70 dark:divide-zinc-800">
          <?php foreach ($holidays as $h): ?>
            <tr>
              <td class="px-4 py-2.5 font-mono text-xs"><?= esc($h['holiday_date']) ?></td>
              <td class="px-4 py-2.5"><?= esc($h['name']) ?></td>
              <td class="px-4 py-2.5 text-xs"><?= ! empty($h['is_joint_leave']) ? 'Cuti Bersama' : 'Libur Nasional' ?></td>
              <td class="px-4 py-2.5 text-right">
                <?php if ($canEdit): ?>
                  <form method="post" action="<?= base_url('masters/holidays') ?>/<?= esc($h['holiday_date']) ?>/delete" class="inline" onsubmit="return confirm('Hapus hari libur ini?')">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-xs font-semibold text-rose-600 hover:underline">Hapus</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- TAB 4: JENIS CUTI & IZIN -->
  <?php if ($tab === 'leave_types'): ?>
    <?php if ($canEdit): ?>
      <form method="post" action="<?= base_url('masters/leave-types') ?>" class="card p-4 space-y-3">
        <?= csrf_field() ?>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
          <div>
            <label class="block text-xs text-slate-500 mb-1">Kode *</label>
            <input name="code" required maxlength="30" placeholder="mis. STUDY" class="input-field uppercase font-mono">
          </div>
          <div>
            <label class="block text-xs text-slate-500 mb-1">Nama Jenis *</label>
            <input name="name" required maxlength="100" placeholder="mis. Cuti Belajar" class="input-field">
          </div>
          <div>
            <label class="block text-xs text-slate-500 mb-1">Kuota Default (hari)</label>
            <input name="default_quota_days" type="number" step="0.5" min="0" placeholder="Kosong = bebas" class="input-field tabular-nums">
          </div>
          <div>
            <label class="block text-xs text-slate-500 mb-1">Min. Masa Kerja (bln)</label>
            <input name="min_service_months" type="number" min="0" value="0" class="input-field tabular-nums">
          </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap gap-4 text-xs text-slate-600 dark:text-zinc-300">
            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="is_paid" value="1" checked><span>Dibayar (Paid)</span></label>
            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="deducts_balance" value="1"><span>Potong Saldo</span></label>
            <label class="flex items-center gap-1.5 cursor-pointer"><input type="checkbox" name="requires_attachment" value="1"><span>Wajib Lampiran</span></label>
          </div>
          <button type="submit" class="btn-primary text-xs">Tambah Jenis Cuti/Izin</button>
        </div>
      </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
          <thead class="bg-slate-50 dark:bg-zinc-800/60 text-xs text-slate-500 border-b border-slate-200/80 dark:border-zinc-800">
            <tr><th class="px-4 py-2.5">Kode</th><th class="px-4 py-2.5">Nama</th><th class="px-4 py-2.5">Kuota</th><th class="px-4 py-2.5">Aturan</th></tr>
          </thead>
          <tbody class="divide-y divide-slate-200/70 dark:divide-zinc-800 text-xs">
            <?php foreach ($leaveTypes as $lt): ?>
              <tr>
                <td class="px-4 py-2.5 font-mono font-semibold"><?= esc($lt['code']) ?></td>
                <td class="px-4 py-2.5 font-medium text-sm"><?= esc($lt['name']) ?></td>
                <td class="px-4 py-2.5 tabular-nums"><?= $lt['default_quota_days'] !== null ? esc($lt['default_quota_days']) . ' hari' : 'Tanpa kuota' ?></td>
                <td class="px-4 py-2.5 text-slate-500">
                  <?= ! empty($lt['is_paid']) ? 'Paid' : 'Unpaid' ?>
                  <?= ! empty($lt['deducts_balance']) ? ' · Potong saldo' : '' ?>
                  <?= ! empty($lt['requires_attachment']) ? ' · Wajib lampiran' : '' ?>
                  <?= (int) $lt['min_service_months'] > 0 ? ' · Min. ' . (int) $lt['min_service_months'] . ' bln' : '' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
