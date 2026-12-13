# Dokumentasi Pengujian (White-Box, Black-Box & Metrik LoC)

> Tanggal eksekusi: **13 Desember 2026**
> Lingkungan: **PHP 8.5.12**, **CodeIgniter 4.7.7**, **MariaDB 10.11.16** (`absensi_test` & `absensi`), **XAMPP Apache**, **PHPUnit 10.5.67**.

---

## 1. Ringkasan Hasil Pengujian

| Kategori | Jumlah Tes | Assertion | Status |
|---|---:|---:|---|
| **White-Box — Unit** (`GeofenceTest`, `ApprovalRouterTest`, `PayrollEngineTest`) | 19 | 64 | **LULUS** |
| **White-Box — Database & Integrasi** (`AclMatrixTest`, `AuthLockoutTest`, `AttendanceFlowTest`, `LeaveAndApprovalFlowTest`, `PayrollWorkflowTest`, `BrandingSettingTest`) | 13 | 127 | **LULUS** |
| **Black-Box — Feature & HTTP ACL** (`HttpAclFeatureTest`, `FullModuleBlackBoxTest`) | 7 | 122 | **LULUS** |
| **Total PHPUnit** | **39** | **313** | **OK (3,48 detik)** |
| **XAMPP Live HTTP Smoke** (4 aset/halaman 200 OK + 2 path sensitif 403) | 6 | 6 | **LULUS** |
| **Static Scan `antislop.md §9`** (`TODO`, `console.log(`, `lorem`) | 5 folder | — | **0 temuan (BERSIH)** |

Perintah eksekusi penuh:
```powershell
D:\php85\php\php.exe vendor\bin\phpunit --no-coverage --testdox `
  tests\unit\GeofenceTest.php `
  tests\unit\ApprovalRouterTest.php `
  tests\unit\PayrollEngineTest.php `
  tests\database\AclMatrixTest.php `
  tests\database\AuthLockoutTest.php `
  tests\database\AttendanceFlowTest.php `
  tests\database\LeaveAndApprovalFlowTest.php `
  tests\database\PayrollWorkflowTest.php `
  tests\database\BrandingSettingTest.php `
  tests\feature\HttpAclFeatureTest.php `
  tests\feature\FullModuleBlackBoxTest.php
```

---

## 2. Metrik Kode (Lines of Code / LoC)

Pengukuran dilakukan langsung terhadap berkas kode sumber aplikasi (di luar `vendor/` dan `node_modules/`):

| Lapisan / Folder | Jumlah File | Baris Kode (LoC) |
|---|---:|---:|
| `app/Controllers` | 17 | 2.807 |
| `app/Services` | 12 | 3.755 |
| `app/Libraries` | 17 | 1.439 |
| `app/Filters` | 3 | 189 |
| `app/Commands` & `app/Helpers` | 2 | 210 |
| `app/Database/Migrations` | 7 | 775 |
| `app/Database/Seeds` | 7 | 639 |
| `app/Views` (aplikasi) | 34 | 4.576 |
| `public/assets/js` & `resources/css` | 3 | 341 |
| `tests/` (unit, database, feature) | 13 | 1.519 |
| **TOTAL** | **115** | **16.250** |

---

## 3. White-Box Testing (Logika Internal, Cabang & Boundary)

Pengujian white-box memverifikasi fungsi murni, state machine, query rekursif, enkripsi, dan nilai batas sesuai `antislop.md §7`.

### 3.1 Geofence & Haversine ([GeofenceTest.php](file:///d:/php85/htdocs/absensi/tests/unit/GeofenceTest.php))
| Kasus Uji | Nilai Batas / Kondisi | Hasil Ekspektasi | Hasil Aktual |
|---|---|---|---|
| Tepat di batas radius | `dist = 100,0 m`, `radius = 100 m`, `acc = 15 m` | `OK` (`passed() = true`) | **LULUS** |
| Sedikit di luar radius | `dist = 100,1 m`, `radius = 100 m`, `acc = 10 m` | `OUTSIDE_RADIUS` + pesan nama titik | **LULUS** |
| Akurasi GPS buruk | `dist = 0 m`, `acc = 50,1 m > 50 m` | `LOW_ACCURACY` (ditolak) | **LULUS** |
| Multi-titik absensi | 2 titik (Bandung & Jakarta) | Memilih titik terdekat | **LULUS** |
| Tanpa titik ditugaskan | Daftar titik kosong `[]` | `NO_LOCATION` | **LULUS** |
| Koordinat ekstrem / antipode | `(0,0) → (0,180)` & `(90,0) → (-90,0)` | Finite (`π × R`, tanpa `NaN`) | **LULUS** |

### 3.2 Router Approval & Jam Lembur ([ApprovalRouterTest.php](file:///d:/php85/htdocs/absensi/tests/unit/ApprovalRouterTest.php))
| Kasus Uji | Input | Hasil Ekspektasi | Hasil Aktual |
|---|---|---|---|
| Staf dengan atasan aktif | `('STAFF', true)` | `['MANAGER', 'OWNER']` | **LULUS** |
| Staf dengan atasan nonaktif/kosong | `('STAFF', false)` | `['OWNER']` | **LULUS** |
| Atasan mengajukan | `('MANAGER', true)` | `['OWNER']` | **LULUS** |
| Owner mengajukan | `('OWNER', true)` | `[]` (auto-approve) | **LULUS** |
| Admin mengajukan | `('ADMIN', true)` | `['MANAGER', 'OWNER']` | **LULUS** |
| Hitung jam lembur lintas tengah malam | `17:00–19:30`, `22:00–01:00` | `2,5 jam`, `3,0 jam` | **LULUS** |

### 3.3 Payroll Engine — Golden Tests BCMath ([PayrollEngineTest.php](file:///d:/php85/htdocs/absensi/tests/unit/PayrollEngineTest.php))
| Kasus Uji | Skenario | Hasil Ekspektasi | Hasil Aktual |
|---|---|---|---|
| TER Kategori A / B / C + premi perusahaan | Gaji Rp 8 jt + KES 4% + JKK 0,24% + JKM 0,30% = Bruto Rp 8.363.200 | Cat A 1,5% = `125.448`; Cat B 1% = `83.632`; Cat C 1% = `83.632` | **LULUS** |
| Gaji di atas cap BPJS KES & JP | Gaji Rp 20 jt (cap KES 12 jt, cap JP 10.547.400) | KES emp `120.000`, JP emp `105.474`, JHT emp `400.000` (tanpa cap) | **LULUS** |
| True-Up Progresif Desember (NPWP & Non-NPWP) | Bruto setahun Rp 125.448.000, YTD PPh Rp 2.500.000 | NPWP: `777.200`; Non-NPWP (+20%): `1.432.640` | **LULUS** |
| Prorata masuk tengah bulan | `11/22` hari dari Rp 10 jt | Pendapatan Rp `5.000.000` | **LULUS** |
| Lembur 3 mode | PP 35/2021 (`1,5×/2×`, `2×/3×/4×`), `FLAT_HOURLY`, `FLAT_PER_DAY` (`80rb`/`100rb`) | `2.850.000`, `155.000`, `180.000` | **LULUS** |
| Skema `NET` & `GROSS_UP` | Gaji Rp 8 jt `TK/0` | `NET`: THP tidak dipotong PPh; `GROSS_UP`: tunjangan pajak = PPh 21 | **LULUS** |
| THR 3 mode | `ONE_MONTH`, `ONE_MONTH_PRORATA` (6/12 bln), `MANUAL` (3,5 jt) | Total earnings `20 jt`, `15 jt`, `13,5 jt`; BPJS base tidak berubah | **LULUS** |
| Toggle Potongan Terlambat & Izin | OFF vs ON (2× telat × 25 rb + 1 hr izin dari 6 jt/20 hr) | OFF: `0`; ON: `LATE_DED = 50.000`, `PERMIT_DED = 300.000` | **LULUS** |

### 3.4 Integrasi Database & State Machine
| Test Suite | Cakupan Logika Internal | Hasil |
|---|---|---|
| [AclMatrixTest.php](file:///d:/php85/htdocs/absensi/tests/database/AclMatrixTest.php) | Sinkronisasi tepat `role_permissions` DB vs `Config\AclMatrix`, hak akses 4 role, scope `TEAM` via recursive CTE 2 tingkat | **LULUS (3/3)** |
| [AuthLockoutTest.php](file:///d:/php85/htdocs/absensi/tests/database/AuthLockoutTest.php) | Lockout setelah 5× gagal login (password benar tetap ditolak), otomatis terbuka setelah 15 menit | **LULUS (1/1)** |
| [AttendanceFlowTest.php](file:///d:/php85/htdocs/absensi/tests/database/AttendanceFlowTest.php) | Enroll wajah terenkripsi AES+base64, check-in sah, tolak duplikat 409, 3× gagal wajah → `PENDING_REVIEW`, offline sync → `PENDING_REVIEW`, titik kedaluwarsa diabaikan | **LULUS (4/4)** |
| [LeaveAndApprovalFlowTest.php](file:///d:/php85/htdocs/absensi/tests/database/LeaveAndApprovalFlowTest.php) | Rute 2 tahap Staf → Atasan → Owner, saldo dipotong hanya saat `APPROVED` (kecualikan akhir pekan & libur Natal), batal → restore saldo, tolak self-approval, delegasi, revisi, tolak, bentrok, saldo kurang, lembur → `overtime_records` | **LULUS (3/3)** |
| [PayrollWorkflowTest.php](file:///d:/php85/htdocs/absensi/tests/database/PayrollWorkflowTest.php) | Siklus `DRAFT → REVIEW → OWNER_APPROVED → FINAL (lock) → reopen` (alasan wajib), Admin dilarang finalize & dilarang ubah gaji sendiri, Atasan 403 di `/payroll` | **LULUS (1/1)** |
| [BrandingSettingTest.php](file:///d:/php85/htdocs/absensi/tests/database/BrandingSettingTest.php) | Ubah nama, warna aksen hex, bg color, font family, warna font, inline CSS generation, reset default, ACL 403 Staf | **LULUS (1/1)** |

---

## 4. Black-Box Testing (Modul, Endpoint HTTP & Validasi Parameter)

### 4.1 Matriks Akses HTTP — 22 Endpoint × 4 Role = 88 Skenario ([FullModuleBlackBoxTest.php](file:///d:/php85/htdocs/absensi/tests/feature/FullModuleBlackBoxTest.php))

| Modul / Endpoint | Staf | Atasan | Admin | Owner | Hasil |
|---|---:|---:|---:|---:|---|
| `/dashboard`, `/attendance`, `/attendance/history`, `/requests`, `/requests/new`, `/payslips`, `/notifications` | 200 | 200 | 200 | 200 | **LULUS** |
| `/attendance/review`, `/approvals`, `/approvals/calendar` | 403 | 200 | 200 | 200 | **LULUS** |
| `/locations` | 403 | 200 | 200 | 200 | **LULUS** |
| `/locations/new`, `/employees/new` | 403 | 403 | 200 | 403 | **LULUS** |
| `/employees` (tersaring scope SELF/TEAM/ALL) | 200 | 200 | 200 | 200 | **LULUS** |
| `/payroll`, `/payroll/salaries`, `/payroll/regulations`, `/payroll/simulator` | 403 | 403 | 200 | 200 | **LULUS** |
| `/masters`, `/settings`, `/devices`, `/audit` | 403 | 403 | 200 | 200 | **LULUS** |
| Tamu tanpa sesi → `/dashboard` | 302 `/login` | — | — | — | **LULUS** |
| Tamu tanpa sesi → `/api/face/challenge` (JSON) | 401 JSON | — | — | — | **LULUS** |

### 4.2 Validasi Batas Parameter & Master Data
| Modul | Input Uji | Ekspektasi | Hasil |
|---|---|---|---|
| Titik Absensi | `radius_m = 19`, `radius_m = 501`, `valid_until < valid_from` | Ditolak validasi | **LULUS** |
| Titik Absensi | `radius_m = 20` + soft delete | Disimpan, soft delete set `deleted_at` (tidak hard delete) | **LULUS** |
| Karyawan | Hierarki atasan melingkar (`Atasan.manager_id = Staf`) | Ditolak | **LULUS** |
| Karyawan | Staf melihat data diri sendiri vs Admin | Staf tidak melihat rekening/NPWP; Admin melihat ter-mask | **LULUS** |
| Master Data | 4 tab (`/masters?tab=departments\|positions\|holidays\|leave_types`) | Semua 200 OK untuk Admin | **LULUS** |
| Payroll Simulator | GET `/payroll/simulator` | 200 OK, memuat karyawan & menampilkan `Take Home Pay` | **LULUS** |

### 4.3 Live Smoke Test XAMPP Apache (`http://localhost/absensi/`)
| URL | Ekspektasi | Hasil Aktual |
|---|---|---|
| `http://localhost/absensi/login` | 200 OK | **200 OK** |
| `http://localhost/absensi/assets/css/app.css` | 200 OK | **200 OK** |
| `http://localhost/absensi/manifest.webmanifest` | 200 OK | **200 OK** |
| `http://localhost/absensi/sw.js` | 200 OK | **200 OK** |
| `http://localhost/absensi/.env` | 403 Forbidden | **403 Forbidden** |
| `http://localhost/absensi/app/Config/Database.php` | 403 Forbidden | **403 Forbidden** |

---

## 5. Belum Diuji Otomatis (Wajib Uji Manual Sebelum Produksi)

Sesuai standar kejujuran `antislop.md §6`:
1. **Perangkat Fisik Android & iOS (HTTPS):** izin kamera, deteksi wajah + liveness (kedip/gerak kepala) di berbagai kondisi cahaya, serta akurasi GPS lapangan nyata.
2. **Kalibrasi `face_threshold`:** nilai default `0,55` di `payroll_settings` adalah asumsi awal dan belum dikalibrasi FAR/FRR dengan sampel foto karyawan nyata.
3. **Verifikasi Regulasi Pajak & BPJS:** seluruh angka seed (batas upah JP, tabel TER PMK 168/2023, PTKP, Pasal 17) wajib diverifikasi ulang oleh konsultan pajak/HR sebelum payroll digunakan resmi.
4. **Uji Beban (Load Testing) & Penetration Test Eksternal:** belum dilakukan dengan k6 / OWASP ZAP.
