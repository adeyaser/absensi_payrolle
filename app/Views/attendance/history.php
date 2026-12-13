<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="space-y-4">
  <div>
    <h1 class="text-xl font-bold tracking-tight">Riwayat Absensi</h1>
    <p class="text-xs text-slate-500 dark:text-zinc-400">Menampilkan hingga 200 catatan terbaru sesuai hak akses Anda.</p>
  </div>

  <!-- Filter Card (rapi 2x2 di iPhone, 4 kolom sejajar di desktop) -->
  <form method="get" action="<?= base_url('attendance/history') ?>" class="card p-4 grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
    <div>
      <label for="filter-from" class="block text-xs font-medium text-slate-500 dark:text-zinc-400 mb-1">Dari Tanggal</label>
      <input id="filter-from" type="date" name="from" value="<?= esc($filters['from']) ?>" class="input-field">
    </div>
    <div>
      <label for="filter-to" class="block text-xs font-medium text-slate-500 dark:text-zinc-400 mb-1">Sampai Tanggal</label>
      <input id="filter-to" type="date" name="to" value="<?= esc($filters['to']) ?>" class="input-field">
    </div>
    <div>
      <label for="filter-status" class="block text-xs font-medium text-slate-500 dark:text-zinc-400 mb-1">Status</label>
      <select id="filter-status" name="status" class="input-field">
        <option value="">Semua Status</option>
        <?php foreach (['VALID' => 'Sah', 'PENDING_REVIEW' => 'Perlu Review', 'REJECTED' => 'Ditolak', 'OFFLINE_SYNCED' => 'Sinkron Offline'] as $st => $lbl): ?>
          <option value="<?= $st ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button type="submit" class="btn-primary w-full">Terapkan</button>
    </div>
  </form>

  <!-- Tampilan Kartu iOS untuk Mobile -->
  <div class="md:hidden space-y-2.5">
    <?php if (empty($records)): ?>
      <div class="card p-8 text-center text-sm text-slate-500">Belum ada riwayat absensi pada rentang tanggal ini.</div>
    <?php else: ?>
      <?php foreach ($records as $r): ?>
        <?php $badge = attendance_status_badge($r['status']); ?>
        <div class="card p-4 space-y-2">
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="font-semibold text-sm"><?= esc($r['full_name']) ?></div>
              <div class="text-xs text-slate-500 dark:text-zinc-400 tabular-nums"><?= esc(fmt_dt($r['captured_at'], 'd M Y H:i')) ?> · <?= esc(attendance_type_label($r['type'])) ?></div>
            </div>
            <span class="badge <?= $badge['class'] ?> shrink-0"><?= esc($badge['label']) ?></span>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 dark:text-zinc-400 pt-1 border-t border-slate-100 dark:border-zinc-800">
            <span><?= esc($r['location_name'] ?? '-') ?> (<?= esc(fmt_meters($r['distance_m'])) ?>)</span>
            <span class="tabular-nums">
              <?php if ($r['late_minutes'] > 0): ?>
                <span class="text-amber-600 dark:text-amber-400 font-medium">Telat <?= (int) $r['late_minutes'] ?> mnt</span>
              <?php elseif ($r['early_leave_minutes'] > 0): ?>
                <span class="text-amber-600 dark:text-amber-400 font-medium">Pulang awal <?= (int) $r['early_leave_minutes'] ?> mnt</span>
              <?php else: ?>
                Wajah <?= $r['face_score'] !== null ? number_format((float) $r['face_score'] * 100, 0) . '%' : '-' ?>
              <?php endif; ?>
            </span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Tampilan Tabel untuk Desktop -->
  <div class="hidden md:block card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 dark:bg-zinc-800/60 text-xs text-slate-500 dark:text-zinc-400 border-b border-slate-200/80 dark:border-zinc-800">
          <tr>
            <th class="px-4 py-2.5">Tanggal & Waktu</th>
            <th class="px-4 py-2.5">Karyawan</th>
            <th class="px-4 py-2.5">Jenis</th>
            <th class="px-4 py-2.5">Lokasi & Jarak</th>
            <th class="px-4 py-2.5">Skor Wajah</th>
            <th class="px-4 py-2.5">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200/70 dark:divide-zinc-800">
          <?php if (empty($records)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada riwayat absensi pada rentang tanggal ini.</td></tr>
          <?php else: ?>
            <?php foreach ($records as $r): ?>
              <?php $badge = attendance_status_badge($r['status']); ?>
              <tr>
                <td class="px-4 py-2.5 whitespace-nowrap">
                  <div class="font-medium tabular-nums"><?= esc(fmt_dt($r['captured_at'], 'd M Y H:i')) ?></div>
                  <?php if ($r['late_minutes'] > 0): ?>
                    <div class="text-xs text-amber-700 dark:text-amber-400">Terlambat <?= (int) $r['late_minutes'] ?> menit</div>
                  <?php elseif ($r['early_leave_minutes'] > 0): ?>
                    <div class="text-xs text-amber-700 dark:text-amber-400">Pulang awal <?= (int) $r['early_leave_minutes'] ?> menit</div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5">
                  <div class="font-medium"><?= esc($r['full_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= esc($r['employee_no']) ?></div>
                </td>
                <td class="px-4 py-2.5 text-xs font-medium"><?= esc(attendance_type_label($r['type'])) ?></td>
                <td class="px-4 py-2.5 text-xs">
                  <div><?= esc($r['location_name'] ?? '-') ?></div>
                  <div class="text-slate-500"><?= esc(fmt_meters($r['distance_m'])) ?> · GPS ±<?= esc(fmt_meters($r['gps_accuracy_m'])) ?></div>
                </td>
                <td class="px-4 py-2.5 text-xs tabular-nums">
                  <?= $r['face_score'] !== null ? number_format((float) $r['face_score'] * 100, 1) . '%' : '-' ?>
                </td>
                <td class="px-4 py-2.5">
                  <span class="badge <?= $badge['class'] ?>"><?= esc($badge['label']) ?></span>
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
