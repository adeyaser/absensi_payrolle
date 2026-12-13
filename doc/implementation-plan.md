# Implementation Plan

> Estimasi untuk tim 3–4 orang (1 FE, 1 BE, 1 full-stack/ML-ops, 0,5 QA/UX). Durasi total ± **16 minggu** hingga produksi. Setiap fase berakhir dengan demo dan checklist `antislop.md §7`.

## Ringkasan Fase

| Fase | Minggu | Fokus | Hasil |
|---|---|---|---|
| 0 | 1 | Fondasi & keputusan | Repo, CI, desain token, keputusan terbuka |
| 1 | 2–3 | Auth, ACL, master | Login, role, master karyawan |
| 2 | 4–6 | Titik absensi + absensi | Geofence, wajah, absen end-to-end |
| 3 | 7–9 | Cuti/izin + approval | Workflow bertingkat |
| 4 | 10–13 | Payroll | BPJS, PPh 21, lembur, slip |
| 5 | 14–15 | Dashboard, laporan, PWA lanjut | Dashboard 4 role, offline |
| 6 | 16 | Hardening & rilis | UAT, keamanan, go-live |

---

## Fase 0 — Fondasi (Minggu 1)
- [ ] Putuskan pertanyaan terbuka (`agen.md §9`): penyedia wajah, skema pajak, kebijakan potongan.
- [ ] Inisialisasi repo (Next.js + TS strict, Tailwind, shadcn/ui, ESLint, Prettier, Husky).
- [ ] CI (typecheck, lint, test, build), environment staging, `.env.example`.
- [ ] Implementasi token desain (`design.md §2`) + komponen dasar (Button, Input, Card, Sheet, Toast).
- [ ] Setup MySQL 8 (utf8mb4, time_zone UTC), migrasi awal, mekanisme seed.
- [ ] PWA skeleton: manifest, service worker, ikon.
- **DoD:** `pnpm dev` jalan, CI hijau, halaman login statis sesuai desain.

## Fase 1 — Auth, ACL & Master (Minggu 2–3)
**Backend**
- [ ] Tabel: roles, permissions, role_permissions, users, devices, departments, positions, employees.
- [ ] Auth: login, argon2id, refresh rotasi, lockout, ganti password pertama kali, PIN.
- [ ] RBAC + scope (`SELF/TEAM/ALL`), guard API, seed matriks `database.md §4`.
- [ ] CRUD master karyawan (+ hierarki `manager_id`, data NPWP/PTKP/BPJS/bank terenkripsi).
- [ ] Import CSV/XLSX karyawan + validasi baris + laporan error.
- [ ] Device binding & persetujuan perangkat.
- [ ] Audit log (middleware).

**Frontend**
- [ ] Layout per role (bottom nav mobile, sidebar desktop) tersaring ACL.
- [ ] Halaman Karyawan (daftar, filter, form, detail).

**Tes:** matriks ACL (izinkan & tolak per role), lockout, atasan hanya melihat tim.
**DoD:** 4 role dapat login dan melihat menu yang tepat; Admin dapat mengelola karyawan.

## Fase 2 — Titik Absensi & Absensi (Minggu 4–6)

### 2A. Titik Absensi Dinamis (Minggu 4)
- [ ] Tabel `attendance_locations`, `employee_locations`, `department_locations`.
- [ ] API CRUD + soft delete + validasi (radius 20–500, default 100) + audit.
- [ ] UI: daftar + MapPicker (Leaflet): cari alamat, geser pin, "lokasi saya", slider radius, lingkaran live, toggle aktif, masa berlaku, penugasan.
- [ ] Util `distanceMeters` + tes (tepat 100 m, 100,1 m, antipode, koordinat ekstrem).

### 2B. Enrollment & Pencocokan Wajah (Minggu 5)
- [ ] Layanan embedding (FastAPI + InsightFace) atau adapter vendor; endpoint `enroll` & `verify`.
- [ ] Halaman consent (UU PDP) + simpan `consent_at`, versi teks.
- [ ] Enrollment 3 sudut, cek kualitas (cahaya, blur, satu wajah).
- [ ] Penyimpanan embedding terenkripsi (AES-GCM, key dari KMS/env).
- [ ] Liveness klien (kedip + gerak kepala acak, MediaPipe) + tantangan acak bertoken dari server (anti-replay).
- [ ] Kalibrasi ambang skor dengan data uji internal (FAR/FRR), simpan di `payroll_settings`-style `app_settings`.

### 2C. Absensi End-to-End (Minggu 6)
- [ ] Tabel shifts, work_schedules, attendances, holidays.
- [ ] Endpoint `POST /api/attendance/check` (alur `agen.md §6.1`).
- [ ] UI alur 3 langkah (`design.md §4.2`), chip lokasi real-time, pre-warm GPS & model.
- [ ] Antrean verifikasi (`PENDING_REVIEW`) untuk Atasan/Admin + foto bukti.
- [ ] Deteksi anomali (jam klien, lompatan lokasi, perangkat baru).
- [ ] Beranda Staf + Riwayat absensi.
- [ ] Mode offline: antrean IndexedDB + sync.

**Tes:** geofence (dalam/luar/akurasi buruk/multi-titik/titik kedaluwarsa), duplikat absen, 3x gagal wajah → review, offline sync, E2E di viewport mobile.
**Uji lapangan:** 10 pengguna, berbagai perangkat Android/iOS, kondisi cahaya berbeda.
**DoD:** staf dapat absen masuk/pulang ≤ 10 s; admin dapat menambah/ubah/hapus titik dan efeknya langsung berlaku.

## Fase 3 — Cuti, Izin, Lembur & Approval (Minggu 7–9)
- [ ] Tabel leave_types, leave_balances, requests, approval_steps, approval_delegations, overtime_records.
- [ ] Seed jenis cuti (Tahunan 12 hari setelah 12 bulan, Melahirkan, Sakit, Izin, dll.).
- [ ] Engine saldo (hitung hari kerja tanpa libur nasional/cuti bersama), cek bentrok.
- [ ] `buildRoute` + state machine approval (transaksi + idempoten) sesuai aturan:
  - Staf → Atasan → Owner; Atasan → Owner; Owner → auto-approve.
- [ ] Larangan self-approval; fallback bila atasan nonaktif; delegasi.
- [ ] Efek `APPROVED`: potong saldo, tandai absensi hari terkait, catat lembur.
- [ ] Pembatalan & revisi; lampiran file (validasi tipe/ukuran, penyimpanan privat).
- [ ] Notifikasi in-app + Web Push + email fallback; pengingat > 24 jam.
- [ ] UI: form pengajuan dengan stepper rute, layar persetujuan, timeline status, kalender cuti tim.
- [ ] Koreksi absensi (lupa absen) memakai alur yang sama.

**Tes:** semua kombinasi rute, tolak di langkah 1/2, revisi, batal, delegasi, atasan nonaktif, saldo kurang, bentrok tanggal, idempotensi efek.
**DoD:** seluruh skenario approval di PRD §3.6 lulus E2E.

## Fase 4 — Payroll (Minggu 10–13)

### 4A. Parameter & Komponen (Minggu 10)
- [ ] Tabel bpjs_rates, pph21_ptkp, pph21_ter_rates, pph21_brackets, payroll_settings, salary_components, employee_salary.
- [ ] **Seed dari sumber resmi** (PMK 168/2023 lampiran TER, PMK 101/2016 PTKP, Pasal 17 UU HPP, ketentuan BPJS); catat `legal_basis`. Verifikasi oleh konsultan pajak/HR.
- [ ] UI parameter (Admin ubah → Owner setujui) ber-versi `effective_from`.
- [ ] UI komponen gaji per karyawan + riwayat.

### 4B. Engine (Minggu 11–12)
- [ ] `lib/payroll`: `bpjs.ts`, `overtime.ts`, `pph21.ts` (TER + progresif Desember), `engine.ts` (fungsi murni, `decimal.js`).
- [ ] Integrasi data: kehadiran, alpa, terlambat, cuti tak berbayar, lembur approved.
- [ ] Prorata untuk karyawan masuk/keluar di tengah periode; THR; bonus.
- [ ] `calc_snapshot` lengkap.
- [ ] **Golden tests** dengan kasus yang dihitung manual/bersama akuntan: tiap kategori TER, di atas cap BPJS, tanpa NPWP, Desember, masuk tengah tahun, lembur.

### 4C. Alur & Output (Minggu 13)
- [ ] Periode: Draft → Review Admin → Approval Owner → Final (lock) → Dibayar.
- [ ] Checklist validasi sebelum proses (NPWP/BPJS kosong, absen pending, gaji < UMK peringatan).
- [ ] UI rincian per karyawan (terlipat bertingkat) + banding antarperiode.
- [ ] Slip gaji PDF (per orang & massal), akses PIN; export XLSX rekap, CSV transfer bank, rekap BPJS & PPh 21.
- [ ] Pembukaan ulang periode oleh Owner dengan alasan + audit.

**DoD:** hasil engine cocok dengan perhitungan manual untuk seluruh golden case; slip tampil benar; periode final terkunci.

## Fase 5 — Dashboard, Laporan & PWA Lanjut (Minggu 14–15)
- [ ] Dashboard 4 role (`design.md §4.6`) dengan KPI & daftar "perlu perhatian".
- [ ] Laporan: rekap absensi, telat, lembur, cuti, audit approval; export PDF/XLSX.
- [ ] Kalender tim, riwayat notifikasi.
- [ ] PWA: prompt pasang kontekstual, background sync, caching strategi, uji Lighthouse (PWA ≥ 90, Perf ≥ 85 di mobile).
- [ ] Dark mode, penyempurnaan a11y (axe, uji pembaca layar dasar).
- [ ] Optimasi: indeks, query N+1, caching dashboard.

## Fase 6 — Hardening & Rilis (Minggu 16)
- [ ] **Keamanan:** pen-test ringan (OWASP ASVS L2), rate limit, header (CSP, HSTS), uji IDOR pada setiap endpoint ber-ID, uji bypass ACL.
- [ ] **Privasi:** DPIA singkat, kebijakan privasi & consent final, prosedur hapus data, retensi otomatis.
- [ ] Backup & uji restore, monitoring, alert, runbook insiden.
- [ ] UAT dengan Admin, Atasan, Staf, Owner; perbaikan prioritas.
- [ ] Migrasi data awal (karyawan, saldo cuti, gaji), pelatihan singkat + panduan 1 halaman per role.
- [ ] Pilot 1–2 minggu satu departemen → rollout bertahap.
- **DoD rilis:** tidak ada bug severity-1/2 terbuka; metrik PRD §7 diukur; checklist antislop lulus.

---

## Prioritas Backlog (MoSCoW)

| Must | Should | Could | Won't (v1) |
|---|---|---|---|
| Auth/ACL, master, titik dinamis, absensi wajah+geofence, cuti/izin + approval, payroll BPJS+PPh21, slip PDF | Lembur, delegasi approval, offline sync, laporan lanjut | Anomali dashboard AI, integrasi e-Bupot, kalender sinkron Google | Fingerprint hardware, transfer bank otomatis, app native |

## Risiko Jadwal & Mitigasi
| Risiko | Dampak | Mitigasi |
|---|---|---|
| Akurasi wajah di perangkat kelas bawah | Tinggi | Uji perangkat sejak Fase 2, fallback review manual, kompresi adaptif |
| Aturan payroll berubah/ambigu | Tinggi | Parameter ber-versi, golden test dengan akuntan, jadwalkan review regulasi tiap Januari |
| iOS membatasi PWA (push/background) | Sedang | Fallback in-app + email, dokumentasi instalasi |
| Kebijakan HR belum jelas | Sedang | Putuskan di Fase 0; jadikan konfigurasi |
| Scope creep | Sedang | MoSCoW, gerbang perubahan lewat PRD |

## Strategi Pengujian
| Jenis | Cakupan | Alat |
|---|---|---|
| Unit | geo, approval router, payroll, overtime, ACL | Vitest |
| Integrasi | API + DB (container) | Vitest + testcontainers |
| E2E | Absen, approval, payroll, CRUD titik (viewport mobile) | Playwright |
| Keamanan | IDOR, ACL bypass, rate limit | Tes otomatis + manual |
| Lapangan | Akurasi GPS & wajah di lokasi nyata | Pilot |
| Aksesibilitas | axe + manual | axe-core |

## Metrik Pantau Pasca Rilis
Tingkat sukses absen percobaan pertama · rasio `PENDING_REVIEW` · rata-rata waktu absen · waktu approval · jumlah koreksi payroll pasca-final · CSAT · error rate & latensi p95.

## Disclaimer Regulasi
Parameter BPJS, PTKP, TER, UMK, dan batas upah **berubah berkala**. Verifikasi seluruh angka dengan peraturan terbaru (BPJS, DJP, Kemnaker) dan konsultan pajak/HR sebelum payroll digunakan resmi. Dokumen ini bukan nasihat hukum atau pajak.
