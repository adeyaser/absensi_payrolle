# Functional Design Document (FDD) — Aplikasi Absensi & Payroll

> **Stack Implementasi:** CodeIgniter 4.7.7 (PHP 8.2–8.5) · MariaDB 10.11 / MySQL 8 · Tailwind CSS v4 · Leaflet · `@vladmandic/face-api` · PWA Service Worker + IndexedDB.

---

## 1. Arsitektur Sistem

```mermaid
flowchart LR
  subgraph Client["Klien (Mobile iOS/Android & Desktop PWA)"]
    UI["Blade/CI4 Views + Tailwind v4"]
    FaceJS["face-api.js (Deteksi + Liveness + 128-d)"]
    Leaflet["Leaflet MapPicker (OSM)"]
    IDB["IndexedDB Offline Queue + SW"]
  end

  subgraph Server["Server Aplikasi (CodeIgniter 4)"]
    Filters["Filters: CSRF · Throttle · Auth · Permission"]
    Ctrl["Controllers (17 modul)"]
    Svc["Services (12 layanan domain)"]
    Lib["Pure Libraries (Geofence · ApprovalRouter · PayrollEngine · Money)"]
  end

  subgraph Data["Penyimpanan"]
    DB[("MariaDB / MySQL 8 (UTC)")]
    Priv["writable/uploads/ (Foto & Lampiran Privat)"]
    Pub["public/assets/uploads/branding/"]
  end

  Client -->|HTTPS + CSRF| Filters --> Ctrl --> Svc --> Lib
  Svc --> DB
  Svc --> Priv
  Ctrl --> Pub
```

### Prinsip Desain Utama
- **Zona Waktu:** Koneksi DB selalu memaksa `SET time_zone = '+00:00'` ([Connection.php](file:///d:/php85/htdocs/absensi/app/Database/MySQLiUtc/Connection.php)); semua `DATETIME(3)` disimpan UTC dan dikonversi ke zona waktu tampilan (`Asia/Jakarta` / zona Titik Absensi) di lapisan presentasi.
- **Pemisahan Logika Murni:** Logika berisiko tinggi (`Haversine`, `Geofence`, `ApprovalRouter`, `Money`, `BpjsCalculator`, `OvertimeCalculator`, `Pph21Calculator`, `PayrollEngine`) ditulis sebagai *pure functions* tanpa ketergantungan DB sehingga dapat diuji unit secara deterministik.
- **Anti-IDOR & Deny-by-Default:** Setiap route privat melewati `AuthFilter` → `PermissionFilter`, dan query data disaring menggunakan `Acl::visibleEmployeeIds()` (`SELF` / `TEAM` recursive CTE / `ALL`).

---

## 2. Desain Alur Fungsional Utama

### 2.1 Alur Absensi End-to-End (`POST /api/attendance/check`)

```mermaid
flowchart TD
  A["Client kirim GPS + Foto + Descriptor 128-d + Liveness Token"] --> B{"Perangkat REVOKED?"}
  B -->|Ya| R403["403 DEVICE_REVOKED"]
  B -->|Tidak| C{"Geofence & Akurasi GPS lolos?"}
  C -->|Tidak & Online| R422["422 OUTSIDE_RADIUS / LOW_ACCURACY"]
  C -->|Ya / Offline| D{"Duplikat hari ini?"}
  D -->|Ya| R409["409 DUPLICATE_ATTENDANCE"]
  D -->|Tidak| E["Cek anomali: CLOCK_SKEW, IMPOSSIBLE_TRAVEL, UNAPPROVED_DEVICE"]
  E --> F{"Pencocokan Wajah di Server >= threshold?"}
  F -->|Tidak & percobaan < 3| R422F["422 FACE_MISMATCH (coba lagi)"]
  F -->|Gagal ke-3 / Offline / Anomali| PR["Simpan status PENDING_REVIEW + foto privat"]
  F -->|Lolos semua| OK["Simpan status VALID + hitung telat/pulang awal + audit"]
```

### 2.2 State Machine Approval Bertingkat (`RequestService`)

```mermaid
stateDiagram-v2
  [*] --> DRAFT: Simpan Draft
  [*] --> PENDING: Submit (Staf/Atasan)
  [*] --> APPROVED: Submit (Owner Auto-Approve)
  DRAFT --> PENDING: Ajukan
  PENDING --> NEED_REVISION: Minta Revisi (Approver)
  NEED_REVISION --> PENDING: Revisi & Ajukan Ulang
  PENDING --> APPROVED: Langkah Akhir Disetujui (Efek Idempoten)
  PENDING --> REJECTED: Ditolak (Langkah berikutnya SKIPPED)
  DRAFT --> CANCELLED: Batal
  PENDING --> CANCELLED: Batal
  NEED_REVISION --> CANCELLED: Batal
  APPROVED --> CANCELLED: Batal (Restore Saldo & Hapus Lembur)
```

Transisi status dijalankan dalam transaksi tunggal dengan `SELECT ... FOR UPDATE` pada tabel `requests` dan `leave_balances` untuk mencegah *race condition* persetujuan ganda.

### 2.3 Pipeline Payroll Engine (`PayrollEngine::calculatePayslip`)

```mermaid
flowchart LR
  S1["1. Komponen Gaji\n(Prorata Fixed + Per Hari Hadir)"] --> S2["2. Potongan Kehadiran\n(Alpa / Terlambat / Izin)"]
  S2 --> S3["3. Lembur Approved\n(PP35 / Flat Jam / Flat Hari)"]
  S3 --> S4["4. THR\n(1 Bln / Prorata / Manual)"]
  S4 --> S5["5. BPJS KES & TK\n(JHT, JP, JKK, JKM + Cap)"]
  S5 --> S6["6. Bruto PPh 21\n(+ KES Er, JKK, JKM)"]
  S6 --> S7["7. PPh 21\n(TER Jan-Nov / Progresif Des)\nGROSS · NET · GROSS_UP"]
  S7 --> S8["8. Take Home Pay\n+ calc_snapshot JSON"]
```

Seluruh kalkulasi uang dan pajak menggunakan **BCMath** ([Money.php](file:///d:/php85/htdocs/absensi/app/Libraries/Money.php)) dengan skala internal 8 digit desimal dan pembulatan eksplisit sesuai `payroll_settings.payroll_rounding_unit`.

---

## 3. Pemetaan Modul, Controller & Layanan

| Modul | Controller | Service / Library Utama | Tabel DB Utama |
|---|---|---|---|
| Auth & Sesi | `AuthController` | `AuthService`, `DeviceService`, `Acl` | `users`, `roles`, `permissions`, `role_permissions`, `devices` |
| Master Karyawan | `EmployeeController` | `EmployeeService`, `FieldCrypto` | `employees`, `departments`, `positions` |
| Titik Absensi | `LocationController` | `LocationService`, `Haversine`, `Geofence` | `attendance_locations`, `employee_locations`, `department_locations` |
| Wajah & Absensi | `FaceController`, `AttendanceController` | `FaceService`, `AttendanceService` | `face_templates`, `attendances`, `shifts`, `work_schedules` |
| Cuti, Lembur & Approval | `RequestController`, `ApprovalController` | `RequestService`, `LeaveBalanceService`, `DelegationService`, `ApprovalRouter` | `leave_types`, `leave_balances`, `requests`, `approval_steps`, `approval_delegations`, `overtime_records` |
| Payroll & Slip | `PayrollController`, `PayslipController` | `PayrollService`, `PayrollEngine`, `BpjsCalculator`, `OvertimeCalculator`, `Pph21Calculator` | `bpjs_rates`, `pph21_ptkp`, `pph21_ter_rates`, `pph21_brackets`, `salary_components`, `employee_salary`, `payroll_periods`, `payslips`, `payslip_items` |
| Master & Pengaturan | `MasterController`, `SettingController`, `DeviceController`, `AuditController`, `NotificationController` | `BrandingService`, `NotificationService`, `Settings`, `AuditLogger` | `payroll_settings`, `holidays`, `notifications`, `audit_logs` |

---

## 4. Rancangan Keamanan & Enkripsi

- **Password:** `PASSWORD_ARGON2ID` dengan rehash otomatis dan dummy-hash verification untuk mencegah enumerasi username.
- **Kolom Sensitif:** `employees.national_id_enc`, `employees.bank_account_no_enc`, dan `face_templates.embedding_enc` (vektor float32 terkompresi) dienkripsi menggunakan `FieldCrypto` (OpenSSL AES-256-CTR + HMAC-SHA512, key hanya di `.env`) dan di-encode base64.
- **Proteksi File Privat:** Foto bukti absensi (`writable/uploads/attendance/`) dan lampiran cuti (`writable/uploads/requests/`) berada di luar `public/` dan disajikan lewat controller yang memverifikasi ACL pemilik/tim/Admin.
- **Rate Limiting & CSRF:** `ThrottleFilter` membatasi request pada `POST /login` (10/menit), `POST /password/change` (6/menit), dan `POST /api/attendance/check` (15/menit). CSRF aktif secara global di `Filters.php`.
- **Job Terjadwal (CLI):** `php spark approval:remind` (dijadwalkan setiap jam via Cron/Task Scheduler) mengirim pengingat in-app + fallback email SMTP untuk pengajuan `PENDING > 24 jam`.
