# agen.md — Panduan Agen AI / Developer

> Dokumen ini adalah **instruksi kerja** bagi agen AI (Claude Code, dsb.) dan developer yang membangun aplikasi Absensi + Payroll PWA. Baca berurutan: `prd.md` → `database.md` → `design.md` → `antislop.md` → `implementation-plan.md`.

## 1. Misi
Bangun PWA absensi (face recognition + geofence multi-titik dinamis), cuti/izin/lembur dengan approval bertingkat, dan payroll (BPJS + PPh 21) dengan ACL per role/menu, UI mobile-first yang nyaman.

## 2. Urutan Baca & Sumber Kebenaran
| Dokumen | Menentukan |
|---|---|
| `prd.md` | Apa yang dibangun, aturan bisnis |
| `database.md` | Skema, ACL, rumus payroll |
| `design.md` | Token, layar, microcopy |
| `antislop.md` | Standar kualitas (wajib dipatuhi) |
| `implementation-plan.md` | Urutan kerja & definisi selesai |

Konflik antar dokumen: **database.md > prd.md > design.md** untuk data & aturan; tanyakan ke manusia bila masih ambigu. Jangan mengarang.

## 3. Tech Stack (default, boleh diganti dengan alasan tertulis)

| Lapisan | Pilihan |
|---|---|
| Framework | **Next.js 14+ (App Router) + TypeScript strict** |
| UI | Tailwind CSS + shadcn/ui + Lucide |
| PWA | Serwist (service worker), Web Push (VAPID), IndexedDB (idb) untuk antrean offline |
| DB | **MySQL 8.0.16+ (disarankan 8.4 LTS), InnoDB, utf8mb4** |
| ORM | Prisma / Drizzle + migrasi SQL |
| Auth | Auth.js / lucia, argon2id, JWT pendek + refresh rotasi |
| Validasi | Zod (shared client/server) |
| Peta | Leaflet + OpenStreetMap tiles (atau MapLibre) |
| Wajah | Klien: MediaPipe Face Landmarker / face-api.js untuk **deteksi + liveness**; Server: layanan embedding (InsightFace/ArcFace via Python FastAPI) untuk **pencocokan** |
| Job | BullMQ + Redis (payroll, retensi, notifikasi) |
| PDF | `@react-pdf/renderer` atau Puppeteer untuk slip gaji |
| Uang | `decimal.js` |
| Test | Vitest, Playwright (E2E mobile viewport), k6 (beban opsional) |
| Observabilitas | Pino logs, Sentry, health check |

Struktur repo:
```
/app            (routes: (auth), (staff), (manager), (admin), (owner), api/)
/components     (ui/, attendance/, map/, payroll/, approvals/)
/lib
  /acl          (permissions.ts, guard.ts)
  /geo          (haversine.ts, geofence.ts)
  /face         (client/, server-client.ts)
  /payroll      (bpjs.ts, pph21.ts, overtime.ts, engine.ts)
  /approval     (router.ts, state-machine.ts)
/db             (schema, migrations, seed)
/docs           (prd.md, database.md, design.md, antislop.md, agen.md, implementation-plan.md)
/tests
```

## 4. Peran Agen (multi-agent opsional)
Jika memakai beberapa agen/sub-agen, bagi tanggung jawab berikut. Satu agen dapat memegang beberapa peran.

| Agen | Tanggung jawab | Keluaran | Tidak boleh |
|---|---|---|---|
| **Architect** | Struktur, ADR, review lintas modul | ADR singkat, diagram | Menulis fitur besar |
| **DB Agent** | Migrasi, seed (roles, permissions, parameter regulasi), indeks | SQL/ORM + seed | Mengubah skema tanpa update `database.md` |
| **Auth/ACL Agent** | Login, device binding, RBAC + scope, guard API/UI | `lib/acl`, middleware, tes ACL | Hardcode role di komponen |
| **Attendance Agent** | Geofence, kamera, liveness, pencocokan, offline queue | Modul absensi + tes batas | Menghitung jarak hanya di klien |
| **Location Agent** | CRUD titik dinamis + peta + penugasan | Halaman & API titik | Hard delete titik terpakai |
| **Workflow Agent** | Cuti/izin/lembur + state machine approval + delegasi | `lib/approval`, API, tes rute | Melewati langkah approval |
| **Payroll Agent** | Engine gaji, BPJS, PPh 21, lembur, slip PDF | `lib/payroll` + tes golden | Hardcode tarif; pakai float |
| **UI/UX Agent** | Komponen, layar, dark mode, a11y, microcopy | Komponen sesuai `design.md` | Hex mentah, layar tanpa state |
| **QA Agent** | Tes unit/integrasi/E2E, checklist antislop | Laporan tes nyata | Menyatakan lulus tanpa menjalankan |
| **Security/Privacy Agent** | Enkripsi, rate limit, audit, kepatuhan UU PDP | Checklist & perbaikan | Melonggarkan kontrol demi kecepatan |

## 5. Aturan Kerja Agen
1. **Rencanakan dulu** (ringkas), kerjakan per slice vertikal kecil (DB → API → UI → tes).
2. **Satu tugas, satu PR/commit logis**; pesan commit: `feat(attendance): validasi radius di server`.
3. **Jalankan** `pnpm typecheck && pnpm lint && pnpm test` sebelum menyatakan selesai; laporkan hasil nyata.
4. Perubahan skema → update `database.md` + migrasi + seed + tes.
5. Perubahan aturan bisnis → update `prd.md` dan beri tanda di changelog.
6. Patuhi **`antislop.md`** — terutama larangan placeholder, hardcode regulasi, dan klaim tanpa bukti.
7. Tanyakan ke manusia untuk: keputusan kebijakan HR (potongan alpa, kebijakan lembur, gross vs net), pilihan vendor face recognition, kebutuhan retensi data.
8. Jangan menyentuh data produksi; gunakan seed & fixture.
9. Rahasia hanya lewat environment variable; sediakan `.env.example`.

## 6. Spesifikasi Teknis Inti

### 6.1 Geofence (server)
```ts
// lib/geo/haversine.ts
export function distanceMeters(a: LatLng, b: LatLng): number {
  const R = 6371000, toRad = (d: number) => (d * Math.PI) / 180;
  const dLat = toRad(b.lat - a.lat), dLng = toRad(b.lng - a.lng);
  const h = Math.sin(dLat / 2) ** 2 +
            Math.cos(toRad(a.lat)) * Math.cos(toRad(b.lat)) * Math.sin(dLng / 2) ** 2;
  return 2 * R * Math.asin(Math.sqrt(h));
}
```
Alur `POST /api/attendance/check`:
1. Auth + permission `attendance:create` (scope SELF).
2. Zod validasi: `type`, `lat`, `lng`, `accuracy`, `clientTime`, `photo`, `livenessProof`, `deviceId`.
3. Ambil titik aktif yang **ditugaskan** ke karyawan (employee ∪ department ∪ ALL, dalam masa berlaku).
4. Hitung jarak ke tiap titik; pilih terdekat. Lolos jika `dist ≤ radius_m` **dan** `accuracy ≤ maxAccuracy`.
5. Cek anomali: selisih `clientTime` vs server > 2 menit, lompatan kecepatan tidak wajar vs absen sebelumnya, perangkat belum disetujui → set `flags`, status `PENDING_REVIEW` bila perlu.
6. Face match (server) → skor ≥ ambang? bila tidak → penolakan/percobaan ulang; 3x gagal → `PENDING_REVIEW`.
7. Cegah duplikat (unique index) → simpan → hitung telat/pulang cepat dari shift → audit → respons.

### 6.2 State Machine Approval
```ts
// lib/approval/router.ts
export function buildRoute(submitterRole: 'STAFF'|'MANAGER'|'OWNER', managerActive: boolean) {
  if (submitterRole === 'OWNER') return [];                       // auto-approve
  if (submitterRole === 'MANAGER') return ['OWNER'];
  return managerActive ? ['MANAGER', 'OWNER'] : ['OWNER'];        // staf
}
```
Status: `DRAFT → PENDING → (NEED_REVISION ↔ PENDING) → APPROVED | REJECTED | CANCELLED`. Transisi hanya lewat fungsi state machine yang memeriksa: approver sesuai langkah, bukan pengaju sendiri, status valid, lalu menulis `approval_steps` + `audit_logs` dalam satu transaksi. Efek samping (saldo cuti, tandai izin di absensi, lembur) dijalankan **idempoten** saat `APPROVED`.

### 6.3 Payroll Engine
- Fungsi murni: `calculatePayslip(input, params): PayslipResult` → mudah dites dengan *golden test*.
- `params` dimuat dari tabel parameter menurut `effective_from` periode.
- Urutan: komponen gaji → kehadiran (potongan alpa/terlambat) → lembur → dasar BPJS → BPJS → bruto PPh → PPh 21 (TER atau true-up) → THP → simpan `calc_snapshot`.
- Bulan Desember / bulan resign → mode `PROGRESSIVE_DEC`.
- Setelah periode `FINAL` → immutable; koreksi lewat periode berikutnya (adjustment) atau pembukaan ulang oleh Owner dengan audit.
- Tes wajib: tiap kategori TER (A/B/C), gaji di atas cap BPJS KES & JP, tanpa NPWP, bulan Desember, karyawan masuk tengah tahun, lembur hari kerja & libur.

### 6.4 ACL
- Sumber: tabel `roles`, `permissions`, `role_permissions` (dengan `scope`).
- Guard server: `await guard(session, 'payroll:finalize')` → mengembalikan scope; query difilter scope (`SELF`/`TEAM`/`ALL`).
- Guard klien hanya untuk menyembunyikan menu; **bukan** keamanan.
- Seed matriks dari `database.md §4`. Ada tes otomatis yang membandingkan matriks seed vs ekspektasi.

### 6.5 PWA & Offline
- App shell di-precache; halaman Absen tetap bisa dibuka offline, absen masuk antrean `IndexedDB` (`pendingAttendances`), sync saat online, ditandai `OFFLINE_SYNCED` → `PENDING_REVIEW`.
- Model wajah di-cache setelah unduhan pertama.

## 7. Definition of Done (per fitur)
- Kriteria penerimaan PRD terpenuhi.
- Tes unit + integrasi + (bila UI kritis) E2E lulus, dilampirkan ringkasan hasil.
- ACL diuji (peran diperbolehkan **dan** peran dilarang).
- Audit log tercatat untuk aksi sensitif.
- UI sesuai `design.md`, lulus a11y dasar (axe), semua state tersedia.
- Checklist `antislop.md §7` terpenuhi.
- Dokumentasi diperbarui.

## 8. Format Laporan Agen (setiap selesai tugas)
```
Selesai: <apa yang dibuat>
File utama: <daftar>
Verifikasi: <perintah + hasil nyata>
Belum diuji / risiko: <jujur>
Perlu keputusan manusia: <jika ada>
```

## 9. Pertanyaan Terbuka (perlu keputusan pemilik produk)
1. Penyedia face recognition: self-hosted (InsightFace) vs layanan cloud?
2. Skema pajak: gross, net, atau gross-up (tunjangan pajak)?
3. Kebijakan potongan terlambat/alpa dan hari kerja (5 atau 6 hari)?
4. Apakah ada atasan bertingkat (atasan dari atasan) atau hanya satu level?
5. Retensi data biometrik & foto (default 12 bulan pasca nonaktif)?
6. Apakah payroll perlu integrasi bank/e-Bupot di fase berikutnya?
7. Zona waktu: satu (WIB) atau multi-lokasi WIB/WITA/WIT?
