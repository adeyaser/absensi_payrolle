# Product Requirements Document (PRD) — Aplikasi Absensi & Payroll PWA

> **Versi:** 1.0 (Selaras dengan implementasi Fase 0–4)
> **Sumber kebenaran data & ACL:** `doc/database.md` · **Standar kualitas:** `doc/antislop.md`

---

## 1. Tujuan Produk & Ruang Lingkup

Membangun aplikasi web **PWA mobile-first** bergaya iOS yang menggabungkan:
1. **Absensi kehadiran** berbasis verifikasi **geofence multi-titik dinamis** dan **pengenalan wajah + liveness** (dengan mode antrean offline).
2. **Pengajuan Cuti, Izin, Sakit, Lembur, dan Koreksi Absensi** dengan **approval bertingkat** dan delegasi.
3. **Payroll Indonesia** berbasis parameter regulasi ber-versi (**BPJS Kesehatan, BPJS Ketenagakerjaan, PPh 21 TER + True-Up Progresif Desember, Lembur, THR, Prorata, Potongan Kehadiran, Simulasi Gaji, & Slip PDF**).
4. **Kustomisasi Tampilan & Master Data** (logo, nama sistem, tema warna, background, font, shift, hari kerja, departemen, jabatan, hari libur).

---

## 2. Persona & Hak Akses (4 Role)

| Role | Deskripsi | Hak Akses Utama (`database.md §4`) |
|---|---|---|
| **Staf** | Karyawan operasional | Absen masuk/pulang sendiri, daftar wajah sendiri, lihat riwayat absen sendiri, ajukan cuti/izin/sakit/lembur/koreksi, lihat slip gaji sendiri (`FINAL`/`PAID`). |
| **Atasan** | Supervisor / Manajer tim | Semua hak Staf + lihat absensi & daftar karyawan **tim sendiri** (scope `TEAM` rekursif), verifikasi absen tim (`PENDING_REVIEW`), approval tahap 1 pengajuan tim, kalender cuti tim, delegasi persetujuan. **Dilarang melihat gaji bawahan.** |
| **Admin** | HR / Payroll Officer | Kelola master karyawan (CRUD + import CSV), kelola Titik Absensi dinamis, kelola Master Data & Pengaturan Sistem, kelola komponen gaji & proses payroll (`DRAFT` → `REVIEW`), kelola parameter regulasi & perangkat. **Dilarang finalisasi payroll dan dilarang mengubah gajinya sendiri.** |
| **Owner** | Pemilik / Direktur | Lihat seluruh data (`ALL`), approval tahap akhir pengajuan, **finalisasi & buka ulang** periode payroll (dengan alasan wajib + audit), lihat audit log & laporan, auto-approve untuk pengajuan milik sendiri. |

---

## 3. Kebutuhan Fungsional

### 3.1 Autentikasi, Perangkat & Keamanan (Fase 1)
- Login username/email + password (`PASSWORD_ARGON2ID`), lockout otomatis setelah 5× gagal selama 15 menit, paksa ganti password pertama kali (`must_change_password`).
- *Device binding*: perangkat pertama disetujui otomatis; perangkat baru berstatus `PENDING` (absen tetap diterima tetapi masuk antrean verifikasi `PENDING_REVIEW`).
- Seluruh aksi sensitif tercatat di `audit_logs` (*append-only*) dengan redaksi kolom rahasia/biometrik.

### 3.2 Master Karyawan & Organisasi
- CRUD karyawan dengan hierarki atasan (`manager_id`, pencegahan siklus hierarki), status kepegawaian, PTKP (`TK/0`–`K/3`), NPWP, BPJS, kelas risiko JKK, skema pajak (`GROSS`/`NET`/`GROSS_UP`), serta enkripsi tingkat aplikasi untuk NIK & nomor rekening.
- Import CSV karyawan dengan validasi per baris & laporan error.
- Master Departemen, Jabatan, Hari Libur/Cuti Bersama, dan Jenis Cuti/Izin.

### 3.3 Titik Absensi Dinamis (Fase 2A)
- CRUD + **soft delete** Titik Absensi (riwayat absen lama tetap valid).
- MapPicker interaktif (Leaflet + OpenStreetMap): cari alamat, geser pin, tombol *Lokasi Saya*, slider radius `20–500 m` (default `100 m`), masa berlaku proyek (`valid_from`/`valid_until`), zona waktu (`WIB`/`WITA`/`WIT`), dan penugasan (`ALL`/`DEPARTMENT`/`SELECTED`).

### 3.4 Absensi Geofence, Wajah & Offline (Fase 2B–2C)
- Pendaftaran wajah 3 sudut dengan **persetujuan eksplisit UU PDP** (`consent_at`, `consent_text_version`) dan penyimpanan embedding terenkripsi + hak hapus data wajah.
- Validasi **geofence & akurasi GPS di server** (`distance_m <= radius_m` dan `gps_accuracy_m <= max_gps_accuracy_m`).
- Tantangan liveness acak bertoken dari server (`BLINK`, `TURN_LEFT`, `TURN_RIGHT`), anti-duplikat absen (`once_key`), deteksi anomali (`CLOCK_SKEW`, `IMPOSSIBLE_TRAVEL`, `UNAPPROVED_DEVICE`), 3× gagal wajah → `PENDING_REVIEW` dengan foto bukti privat (anti-IDOR).
- Mode offline PWA: antrean IndexedDB (`pendingAttendances`) + sinkronisasi otomatis saat koneksi kembali (`PENDING_REVIEW`).

### 3.5 Cuti, Izin, Lembur, Koreksi Absensi & Approval Bertingkat (Fase 3)
- Rute approval wajib: **Staf → Atasan → Owner**, **Atasan → Owner**, **Owner → Auto-approve** (fallback ke Owner bila atasan nonaktif). Larangan mutlak *self-approval*.
- Status: `DRAFT → PENDING → (NEED_REVISION ↔ PENDING) → APPROVED | REJECTED | CANCELLED`.
- Hitung hari kerja otomatis (mengecualikan hari non-kerja & hari libur), cek bentrok tanggal, validasi masa kerja 12 bulan untuk Cuti Tahunan.
- Efek samping **idempoten** saat `APPROVED`: potong saldo cuti (di-restore bila batal), catat lembur ke `overtime_records`, tandai koreksi absensi (`MANUAL_CORRECTION`).
- Delegasi persetujuan sementara, kalender cuti tim, notifikasi in-app, dan perintah CLI pengingat > 24 jam (`php spark approval:remind`).

### 3.6 Payroll, Simulasi & Slip Gaji (Fase 4)
- Semua perhitungan memakai presisi desimal **BCMath** (tanpa float) dan parameter ber-versi (`effective_from`): BPJS Kesehatan, BPJS TK (JHT, JP, JKK, JKM), PPh 21 **TER Jan–Nov** (PMK 168/2023) & **True-Up Progresif Desember/Resign** (Pasal 17 UU HPP, +20% non-NPWP), skema `GROSS`/`NET`/`GROSS_UP`.
- Kendali penuh perusahaan: komponen tunjangan/potongan kustom (`FIXED`/`PER_ATTENDANCE_DAY`), prorata masuk/keluar tengah bulan, pembagi hari kerja otomatis atau tetap, lembur 3 mode (`PP35_FORMULA`, `FLAT_HOURLY`, `FLAT_PER_DAY`), THR (`1 bulan`, `prorata`, `manual`), serta toggle potongan **Alpa**, **Terlambat**, dan **Izin**.
- Siklus periode: `DRAFT → REVIEW → OWNER_APPROVED → FINAL (terkunci) → PAID` + pembukaan ulang oleh Owner dengan alasan wajib.
- Export CSV Rekap Payroll/BPJS/PPh 21, CSV Transfer Bank, **Simulasi Gaji** (terhubung ke data karyawan), dan **Slip Gaji A4 siap cetak/PDF** lengkap dengan detail rekening tujuan transfer & rincian BPJS/PPh 21.

### 3.7 Pengaturan Sistem & Branding
- Kustomisasi nama sistem, tagline, logo, warna aksen (preset + hex), warna & gambar latar belakang, jenis font, warna teks, mode terang/gelap default, batas akurasi GPS, shift & toleransi keterlambatan, serta hari kerja aktif.

---

## 4. Kebutuhan Non-Fungsional

- **Keamanan:** RBAC deny-by-default di server, CSRF protection, rate limiting pada login/absen/ganti password, enkripsi AES-256-CTR+HMAC untuk NIK/rekening/embedding wajah, foto & lampiran disimpan di luar `public/`.
- **Responsif & Aksesibilitas:** Mobile-first bergaya iOS (tinggi sentuh ≥ 44 px, input ≥ 16 px di mobile, bottom tab bar + action sheet, dark mode).
- **Kepatuhan & Privasi:** Persetujuan biometrik UU PDP, hak hapus template wajah, audit log append-only, retensi 12 bulan pasca nonaktif.
- **Auditabilitas:** Setiap slip gaji menyimpan `calc_snapshot` JSON lengkap agar dapat direproduksi ulang.

---

## 5. Kriteria Penerimaan & Metrik Keberhasilan

- Seluruh 39 tes otomatis (313 assertion) termasuk matriks ACL 88 skenario dan golden tests payroll lulus (lihat `doc/testing.md`).
- Waktu absen normal di jaringan stabil ≤ 10 detik.
- Tidak ada kebocoran data gaji ke peran Staf/Atasan dan tidak ada bypass approval oleh diri sendiri.
