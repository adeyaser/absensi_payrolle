<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Audit Log</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Catatan append-only untuk aksi sensitif sistem (100 terakhir).</p>
    </div>
    <form method="get" action="<?= base_url('audit') ?>" class="flex flex-wrap gap-2">
      <input type="text" name="action" value="<?= esc($filters['action']) ?>" placeholder="Filter aksi (mis. location)" class="input-field sm:w-48">
      <input type="text" name="entity" value="<?= esc($filters['entity']) ?>" placeholder="Entitas (mis. employees)" class="input-field sm:w-40">
      <button type="submit" class="btn-secondary">Filter</button>
    </form>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Waktu</th>
            <th class="px-4 py-2.5">Aktor</th>
            <th class="px-4 py-2.5">Aksi</th>
            <th class="px-4 py-2.5">Entitas</th>
            <th class="px-4 py-2.5">IP</th>
            <th class="px-4 py-2.5">Perubahan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($logs)): ?>
            <tr>
              <td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada catatan audit yang cocok.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($logs as $log): ?>
              <tr>
                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-600 dark:text-slate-400"><?= esc(fmt_dt($log['created_at'], 'd M Y H:i:s')) ?></td>
                <td class="px-4 py-2.5 whitespace-nowrap">
                  <div class="font-medium"><?= esc($log['actor_name'] ?? $log['actor_username'] ?? 'Sistem') ?></div>
                </td>
                <td class="px-4 py-2.5 font-mono text-xs"><?= esc($log['action']) ?></td>
                <td class="px-4 py-2.5 text-xs">
                  <span><?= esc($log['entity']) ?></span>
                  <?php if (! empty($log['entity_id'])): ?>
                    <span class="text-slate-400"> · <?= esc(substr((string) $log['entity_id'], 0, 8)) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5 text-xs text-slate-500"><?= esc($log['ip'] ?? '-') ?></td>
                <td class="px-4 py-2.5 text-xs max-w-xs truncate font-mono text-slate-500" title="<?= esc((string) ($log['after_data'] ?? '')) ?>">
                  <?= esc(mb_strimwidth((string) ($log['after_data'] ?? '-'), 0, 80, '…')) ?>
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
