<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Perangkat Terdaftar</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Perangkat pertama disetujui otomatis. Perangkat baru butuh persetujuan Admin agar absen tidak masuk antrean review.</p>
    </div>
    <div class="flex gap-2">
      <a href="<?= base_url('devices') ?>" class="btn-secondary <?= $status === '' ? 'ring-1 ring-teal-600' : '' ?>">Semua</a>
      <a href="<?= base_url('devices?status=PENDING') ?>" class="btn-secondary <?= $status === 'PENDING' ? 'ring-1 ring-teal-600' : '' ?>">Menunggu</a>
      <a href="<?= base_url('devices?status=APPROVED') ?>" class="btn-secondary <?= $status === 'APPROVED' ? 'ring-1 ring-teal-600' : '' ?>">Disetujui</a>
      <a href="<?= base_url('devices?status=REVOKED') ?>" class="btn-secondary <?= $status === 'REVOKED' ? 'ring-1 ring-teal-600' : '' ?>">Dicabut</a>
    </div>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Karyawan</th>
            <th class="px-4 py-2.5">Label Perangkat</th>
            <th class="px-4 py-2.5">Terakhir Aktif</th>
            <th class="px-4 py-2.5">Status</th>
            <?php if ($currentUser->can('user:update')): ?>
              <th class="px-4 py-2.5 text-right">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($devices)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada perangkat terdaftar.</td></tr>
          <?php else: ?>
            <?php foreach ($devices as $dev): ?>
              <tr>
                <td class="px-4 py-2.5">
                  <div class="font-medium"><?= esc($dev['full_name'] ?? $dev['username']) ?></div>
                  <div class="text-xs text-slate-500"><?= esc($dev['employee_no'] ?? $dev['username']) ?></div>
                </td>
                <td class="px-4 py-2.5">
                  <div><?= esc($dev['label'] ?? 'Browser') ?></div>
                  <div class="text-xs font-mono text-slate-400"><?= esc(substr((string) $dev['device_fingerprint'], 0, 12)) ?>…</div>
                </td>
                <td class="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400"><?= esc(fmt_dt($dev['last_seen_at'])) ?></td>
                <td class="px-4 py-2.5">
                  <?php
                  $cls = match ($dev['status']) {
                      'APPROVED' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
                      'PENDING'  => 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
                      default    => 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
                  };
                  $lbl = match ($dev['status']) {
                      'APPROVED' => 'Disetujui',
                      'PENDING'  => 'Menunggu',
                      default    => 'Dicabut',
                  };
                  ?>
                  <span class="badge <?= $cls ?>"><?= $lbl ?></span>
                </td>
                <?php if ($currentUser->can('user:update')): ?>
                  <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                    <?php if ($dev['status'] !== 'APPROVED'): ?>
                      <form method="post" action="<?= base_url('devices') ?>/<?= esc($dev['id']) ?>/status" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="APPROVED">
                        <button type="submit" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Setujui</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($dev['status'] !== 'REVOKED'): ?>
                      <form method="post" action="<?= base_url('devices') ?>/<?= esc($dev['id']) ?>/status" class="inline" onsubmit="return confirm('Cabut akses perangkat ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="REVOKED">
                        <button type="submit" class="text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline">Cabut</button>
                      </form>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
