<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Kalender Cuti & Izin Tim</h1>
      <p class="text-xs text-slate-500 dark:text-slate-400">Periode <?= esc($month) ?> (disetujui dan menunggu persetujuan).</p>
    </div>
    <div class="flex gap-2">
      <form method="get" action="<?= base_url('approvals/calendar') ?>" class="flex gap-2">
        <input type="month" name="month" value="<?= esc($month) ?>" class="input-field w-auto">
        <button type="submit" class="btn-secondary">Lihat</button>
      </form>
      <a href="<?= base_url('approvals') ?>" class="btn-secondary">Kembali</a>
    </div>
  </div>

  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
          <tr>
            <th class="px-4 py-2.5">Tanggal</th>
            <th class="px-4 py-2.5">Karyawan</th>
            <th class="px-4 py-2.5">Kategori</th>
            <th class="px-4 py-2.5">Durasi</th>
            <th class="px-4 py-2.5">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
          <?php if (empty($events)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Tidak ada jadwal cuti/izin pada bulan ini.</td></tr>
          <?php else: ?>
            <?php foreach ($events as $ev): ?>
              <?php $b = request_status_badge($ev['status']); ?>
              <tr>
                <td class="px-4 py-2.5 text-xs font-medium whitespace-nowrap"><?= esc($ev['start_date']) ?> s.d. <?= esc($ev['end_date']) ?></td>
                <td class="px-4 py-2.5">
                  <a href="<?= base_url('requests') ?>/<?= esc($ev['id']) ?>" class="font-medium text-teal-700 dark:text-teal-400 hover:underline"><?= esc($ev['full_name']) ?></a>
                  <div class="text-xs text-slate-500"><?= esc($ev['employee_no']) ?></div>
                </td>
                <td class="px-4 py-2.5 text-xs"><?= esc($ev['leave_type_name'] ?? request_kind_label($ev['kind'])) ?></td>
                <td class="px-4 py-2.5 text-xs"><?= number_format((float) $ev['total_days'], 1, ',', '.') ?> hari</td>
                <td class="px-4 py-2.5"><span class="badge <?= $b['class'] ?>"><?= esc($b['label']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?= $this->endSection() ?>
