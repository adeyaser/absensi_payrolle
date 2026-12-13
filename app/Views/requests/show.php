<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$badge   = request_status_badge($req['status']);
$payload = $req['payload'] ? (json_decode((string) $req['payload'], true) ?: []) : [];
?>
<div class="max-w-3xl space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <div class="flex items-center gap-2">
        <h1 class="text-xl font-semibold font-mono"><?= esc($req['request_no']) ?></h1>
        <span class="badge <?= $badge['class'] ?>"><?= esc($badge['label']) ?></span>
      </div>
      <p class="text-xs text-slate-500 mt-0.5"><?= esc($req['employee_name']) ?> (<?= esc($req['employee_no']) ?>) · Diajukan <?= esc(fmt_dt($req['created_at'])) ?></p>
    </div>
    <a href="<?= $isMine ? base_url('requests') : base_url('approvals') ?>" class="btn-secondary">Kembali</a>
  </div>

  <!-- Detail Pengajuan -->
  <div class="card p-5 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
    <div><span class="block text-xs text-slate-500">Jenis</span><?= esc(request_kind_label($req['kind'])) ?><?= ! empty($req['leave_type_name']) ? ' — ' . esc($req['leave_type_name']) : '' ?></div>
    <div>
      <span class="block text-xs text-slate-500">Tanggal / Waktu</span>
      <?= esc($req['start_date']) ?><?= ! empty($req['end_date']) && $req['end_date'] !== $req['start_date'] ? ' s.d. ' . esc($req['end_date']) : '' ?>
      <?php if ($req['total_days'] !== null): ?> (<?= number_format((float) $req['total_days'], 1, ',', '.') ?> hari kerja)<?php endif; ?>
      <?php if (! empty($req['start_time'])): ?> · <?= esc(substr((string) $req['start_time'], 0, 5)) ?><?= ! empty($req['end_time']) ? '–' . esc(substr((string) $req['end_time'], 0, 5)) : '' ?><?php endif; ?>
    </div>
    <div class="sm:col-span-2"><span class="block text-xs text-slate-500">Alasan</span><?= nl2br(esc($req['reason'])) ?></div>
    <?php if (! empty($req['attachment_url'])): ?>
      <div class="sm:col-span-2">
        <a href="<?= base_url('requests') ?>/<?= esc($req['id']) ?>/attachment" target="_blank" class="text-xs font-semibold text-teal-700 dark:text-teal-400 hover:underline">Lihat Lampiran Bukti</a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Timeline Persetujuan -->
  <div class="card p-5 space-y-3">
    <h2 class="text-sm font-semibold">Timeline Persetujuan</h2>
    <?php if (empty($steps)): ?>
      <p class="text-xs text-slate-500">Tidak ada langkah persetujuan (auto-approve / masih draft).</p>
    <?php else: ?>
      <ol class="space-y-2.5 text-sm">
        <?php foreach ($steps as $s): ?>
          <li class="flex items-start justify-between gap-3 p-3 rounded-lg bg-slate-50 dark:bg-slate-800/60">
            <div>
              <div class="font-medium">
                Tahap <?= (int) $s['step_no'] ?> · <?= esc($s['approver_name'] ?? '-') ?>
                <span class="text-xs text-slate-500">(<?= esc($s['step_role']) ?>)</span>
              </div>
              <?php if (! empty($s['delegated_from_name'])): ?>
                <div class="text-xs text-amber-700 dark:text-amber-400">Delegasi dari <?= esc($s['delegated_from_name']) ?></div>
              <?php endif; ?>
              <?php if (! empty($s['note'])): ?>
                <div class="text-xs text-slate-600 dark:text-slate-300 mt-1">Catatan: <?= esc($s['note']) ?></div>
              <?php endif; ?>
            </div>
            <div class="text-right shrink-0">
              <div class="text-xs font-semibold"><?= esc($s['decision']) ?></div>
              <?php if (! empty($s['decided_at'])): ?>
                <div class="text-xs text-slate-400"><?= esc(fmt_dt($s['decided_at'])) ?></div>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>

  <!-- Aksi Approver -->
  <?php if ($canDecide): ?>
    <form method="post" action="<?= base_url('approvals') ?>/<?= esc($req['id']) ?>/decide" class="card p-5 space-y-3">
      <?= csrf_field() ?>
      <h2 class="text-sm font-semibold">Keputusan Anda</h2>
      <textarea name="note" rows="2" maxlength="500" class="input-field" placeholder="Catatan (wajib diisi jika menolak atau meminta revisi)"></textarea>
      <div class="flex flex-wrap gap-2">
        <button type="submit" name="decision" value="APPROVE" class="btn-primary">Setujui</button>
        <button type="submit" name="decision" value="REVISION" class="btn-secondary">Minta Revisi</button>
        <button type="submit" name="decision" value="REJECT" class="px-4 py-2 rounded-lg text-sm font-semibold border border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300" onclick="return confirm('Tolak pengajuan ini?')">Tolak</button>
      </div>
    </form>
  <?php endif; ?>

  <!-- Form Revisi untuk Pengaju -->
  <?php if ($isMine && in_array($req['status'], ['DRAFT', 'NEED_REVISION'], true)): ?>
    <form method="post" action="<?= base_url('requests') ?>/<?= esc($req['id']) ?>/resubmit" enctype="multipart/form-data" class="card p-5 space-y-4">
      <?= csrf_field() ?>
      <h2 class="text-sm font-semibold"><?= $req['status'] === 'DRAFT' ? 'Lengkapi & Kirim Draft' : 'Perbaiki & Ajukan Ulang' ?></h2>
      <input type="hidden" name="kind" value="<?= esc($req['kind']) ?>">
      <?php if (! empty($req['leave_type_id'])): ?>
        <input type="hidden" name="leave_type_id" value="<?= esc($req['leave_type_id']) ?>">
      <?php endif; ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-medium mb-1">Tanggal Mulai</label>
          <input type="date" name="start_date" required class="input-field" value="<?= esc($req['start_date']) ?>">
        </div>
        <?php if (in_array($req['kind'], ['LEAVE', 'PERMIT', 'SICK'], true)): ?>
          <div>
            <label class="block text-xs font-medium mb-1">Tanggal Selesai</label>
            <input type="date" name="end_date" required class="input-field" value="<?= esc($req['end_date']) ?>">
          </div>
        <?php endif; ?>
        <?php if (! empty($req['start_time'])): ?>
          <div>
            <label class="block text-xs font-medium mb-1">Jam Mulai</label>
            <input type="time" name="start_time" class="input-field" value="<?= esc(substr((string) $req['start_time'], 0, 5)) ?>">
          </div>
        <?php endif; ?>
        <?php if (! empty($req['end_time'])): ?>
          <div>
            <label class="block text-xs font-medium mb-1">Jam Selesai</label>
            <input type="time" name="end_time" class="input-field" value="<?= esc(substr((string) $req['end_time'], 0, 5)) ?>">
          </div>
        <?php endif; ?>
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Alasan</label>
        <textarea name="reason" rows="3" required class="input-field"><?= esc($req['reason']) ?></textarea>
      </div>
      <div>
        <label class="block text-xs font-medium mb-1">Lampiran Baru (Opsional)</label>
        <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input-field">
      </div>
      <button type="submit" class="btn-primary">Ajukan Ulang</button>
    </form>
  <?php endif; ?>

  <!-- Pembatalan oleh Pengaju -->
  <?php if ($isMine && ! in_array($req['status'], ['REJECTED', 'CANCELLED'], true)): ?>
    <div class="card p-4 flex items-center justify-between gap-4">
      <div class="text-xs text-slate-600 dark:text-slate-400">
        Batalkan pengajuan ini. Jika cuti sudah disetujui, saldo cuti akan dikembalikan otomatis.
      </div>
      <form method="post" action="<?= base_url('requests') ?>/<?= esc($req['id']) ?>/cancel" onsubmit="return confirm('Batalkan pengajuan ini?')">
        <?= csrf_field() ?>
        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-rose-600 border border-rose-300 dark:border-rose-800 hover:bg-rose-50 dark:hover:bg-rose-950/40 whitespace-nowrap">Batalkan</button>
      </form>
    </div>
  <?php endif; ?>
</div>
<?= $this->endSection() ?>
