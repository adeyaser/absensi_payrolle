<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $kind = (string) old('kind', 'LEAVE'); ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center justify-between">
    <h1 class="text-xl font-semibold">Buat Pengajuan</h1>
    <a href="<?= base_url('requests') ?>" class="btn-secondary">Kembali</a>
  </div>

  <!-- Stepper Rute Persetujuan -->
  <div class="card p-4 space-y-2">
    <div class="text-xs font-semibold text-slate-600 dark:text-slate-300">Jalur Persetujuan Anda</div>
    <?php if (empty($routeSteps)): ?>
      <div class="text-xs text-emerald-700 dark:text-emerald-400">Sebagai Owner, pengajuan Anda otomatis disetujui dan tercatat di audit log.</div>
    <?php else: ?>
      <ol class="flex flex-wrap items-center gap-2 text-xs">
        <li class="px-2.5 py-1 rounded-full bg-teal-50 text-teal-800 dark:bg-teal-950/60 dark:text-teal-300 font-medium">Pengaju: <?= esc($currentUser->displayName) ?></li>
        <?php foreach ($routeSteps as $s): ?>
          <li class="text-slate-400">→</li>
          <li class="px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
            Tahap <?= (int) $s['step_no'] ?>: <strong><?= esc($s['approver_name']) ?></strong> (<?= esc($s['step_role']) ?>)
            <?php if (! empty($s['delegated_from'])): ?><span class="text-amber-600">· Delegasi</span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>

  <form method="post" action="<?= base_url('requests') ?>" enctype="multipart/form-data" class="card p-5 space-y-4">
    <?= csrf_field() ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="block text-xs font-medium mb-1">Jenis Pengajuan *</label>
        <select name="kind" id="req-kind" class="input-field">
          <option value="LEAVE" <?= $kind === 'LEAVE' ? 'selected' : '' ?>>Cuti</option>
          <option value="PERMIT" <?= $kind === 'PERMIT' ? 'selected' : '' ?>>Izin</option>
          <option value="SICK" <?= $kind === 'SICK' ? 'selected' : '' ?>>Sakit</option>
          <option value="OVERTIME" <?= $kind === 'OVERTIME' ? 'selected' : '' ?>>Lembur</option>
          <option value="ATTENDANCE_CORRECTION" <?= $kind === 'ATTENDANCE_CORRECTION' ? 'selected' : '' ?>>Koreksi Absensi (Lupa Absen)</option>
        </select>
      </div>

      <div id="field-leave-type">
        <label class="block text-xs font-medium mb-1">Kategori Cuti / Izin</label>
        <select name="leave_type_id" class="input-field">
          <?php foreach ($leaveTypes as $lt): ?>
            <option value="<?= esc($lt['id']) ?>" data-code="<?= esc($lt['code']) ?>" <?= old('leave_type_id') === $lt['id'] ? 'selected' : '' ?>>
              <?= esc($lt['name']) ?><?= $lt['requires_attachment'] ? ' (wajib lampiran)' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-xs font-medium mb-1" id="label-start-date">Tanggal Mulai *</label>
        <input type="date" name="start_date" required class="input-field" value="<?= esc(old('start_date', date('Y-m-d'))) ?>">
      </div>

      <div id="field-end-date">
        <label class="block text-xs font-medium mb-1">Tanggal Selesai *</label>
        <input type="date" name="end_date" class="input-field" value="<?= esc(old('end_date', date('Y-m-d'))) ?>">
      </div>

      <div id="field-corr-type" class="hidden">
        <label class="block text-xs font-medium mb-1">Jenis Absen yang Dikoreksi *</label>
        <select name="correction_type" class="input-field">
          <option value="CHECK_IN" <?= old('correction_type') === 'CHECK_IN' ? 'selected' : '' ?>>Absen Masuk</option>
          <option value="CHECK_OUT" <?= old('correction_type') === 'CHECK_OUT' ? 'selected' : '' ?>>Absen Pulang</option>
        </select>
      </div>

      <div id="field-start-time" class="hidden">
        <label class="block text-xs font-medium mb-1" id="label-start-time">Jam Mulai *</label>
        <input type="time" name="start_time" class="input-field" value="<?= esc(old('start_time', '17:00')) ?>">
      </div>

      <div id="field-end-time" class="hidden">
        <label class="block text-xs font-medium mb-1">Jam Selesai *</label>
        <input type="time" name="end_time" class="input-field" value="<?= esc(old('end_time', '19:00')) ?>">
      </div>
    </div>

    <div>
      <label class="block text-xs font-medium mb-1">Alasan / Keterangan *</label>
      <textarea name="reason" rows="3" required maxlength="1000" class="input-field" placeholder="Jelaskan alasan pengajuan Anda..."><?= esc(old('reason')) ?></textarea>
    </div>

    <div>
      <label class="block text-xs font-medium mb-1">Lampiran Bukti (JPG/PNG/PDF, maks. 3 MB)</label>
      <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input-field">
    </div>

    <div class="flex flex-wrap justify-end gap-2 pt-2">
      <button type="submit" name="as_draft" value="1" class="btn-secondary">Simpan Draft</button>
      <button type="submit" class="btn-primary">Kirim Pengajuan</button>
    </div>
  </form>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
  const kindSel = document.getElementById('req-kind');
  const fLeaveType = document.getElementById('field-leave-type');
  const fEndDate = document.getElementById('field-end-date');
  const fCorrType = document.getElementById('field-corr-type');
  const fStartTime = document.getElementById('field-start-time');
  const fEndTime = document.getElementById('field-end-time');
  const lblStartDate = document.getElementById('label-start-date');
  const lblStartTime = document.getElementById('label-start-time');

  function syncFields() {
    const k = kindSel.value;
    const isRange = (k === 'LEAVE' || k === 'PERMIT' || k === 'SICK');
    fLeaveType.classList.toggle('hidden', !isRange);
    fEndDate.classList.toggle('hidden', !isRange);
    fCorrType.classList.toggle('hidden', k !== 'ATTENDANCE_CORRECTION');
    fStartTime.classList.toggle('hidden', k !== 'OVERTIME' && k !== 'ATTENDANCE_CORRECTION');
    fEndTime.classList.toggle('hidden', k !== 'OVERTIME');
    lblStartDate.textContent = isRange ? 'Tanggal Mulai *' : 'Tanggal *';
    lblStartTime.textContent = k === 'ATTENDANCE_CORRECTION' ? 'Jam Seharusnya *' : 'Jam Mulai *';
  }

  kindSel.addEventListener('change', syncFields);
  syncFields();
})();
</script>
<?= $this->endSection() ?>
