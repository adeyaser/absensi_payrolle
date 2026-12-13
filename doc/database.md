# Database Design (MySQL 8)

> DBMS: **MySQL 8.0.16+** (disarankan **8.4 LTS**), engine **InnoDB**, charset `utf8mb4`, collation `utf8mb4_0900_ai_ci`.
> Versi minimum 8.0.16 diperlukan agar `CHECK` constraint benar-benar ditegakkan dan `DEFAULT (UUID())` didukung (8.0.13+).

## 0. Konvensi

| Topik | Aturan |
|---|---|
| Penamaan | `snake_case`, tabel jamak |
| Primary key | `CHAR(36)` UUID, default `(UUID())`. Untuk performa tulis di tabel besar (`attendances`, `audit_logs`) disarankan UUIDv7/ULID dibuat di aplikasi agar urut waktu (mengurangi page split) |
| Waktu | `DATETIME(3)` disimpan **UTC**. Set `time_zone = '+00:00'` pada koneksi; konversi ke WIB/WITA/WIT di aplikasi. Tidak memakai `TIMESTAMP` (batas 2038) |
| Boolean | `BOOLEAN` (= `TINYINT(1)`) |
| Uang/persen | `DECIMAL(p,s)` — **tidak pernah** `FLOAT/DOUBLE` |
| JSON | tipe `JSON` (pengganti `jsonb`/array). Data yang perlu dicari → ekstrak ke kolom biasa/generated column |
| Biner terenkripsi | `VARBINARY(n)` / `BLOB` |
| Soft delete | `deleted_at DATETIME(3) NULL` |
| Audit kolom | `created_at`, `updated_at ... ON UPDATE CURRENT_TIMESTAMP(3)` |
| Enum | `ENUM(...)` atau `VARCHAR + CHECK`; dokumen ini memakai `VARCHAR + CHECK` agar mudah migrasi |
| Teks terindeks | `VARCHAR(n)` (tipe `TEXT` tidak bisa di-UNIQUE tanpa panjang prefiks) |

Pengaturan sesi/koneksi:
```sql
SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY';
```

## 1. ERD Ringkas

```
roles ─< role_permissions >─ permissions
roles ─< users >─ employees >─ departments
                     │ └─ positions
                     │ └─ employees (manager_id)
                     ├─< face_templates
                     ├─< employee_locations >─ attendance_locations
                     ├─< work_schedules >─ shifts
                     ├─< attendances >─ attendance_locations
                     ├─< requests (cuti/izin/lembur/koreksi) ─< approval_steps
                     ├─< leave_balances >─ leave_types
                     ├─< employee_salary >─ salary_components
                     └─< payslips >─ payroll_periods
                              └─< payslip_items
parameter: bpjs_rates, pph21_ptkp, pph21_ter_rates, pph21_brackets, payroll_settings, holidays
lainnya: devices, audit_logs, notifications, approval_delegations, overtime_records
```

## 2. DDL

> Urutan eksekusi: ikuti urutan bagian di bawah. FK siklik `users ↔ employees` ditambahkan lewat `ALTER TABLE` di akhir §2.2.

### 2.1 Identitas & ACL
```sql
CREATE TABLE roles (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  code VARCHAR(30) NOT NULL,                 -- OWNER, ADMIN, MANAGER, STAFF
  name VARCHAR(100) NOT NULL,
  is_system BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  code VARCHAR(80) NOT NULL,                 -- 'attendance:view', 'payroll:finalize'
  menu VARCHAR(50) NOT NULL,
  action VARCHAR(30) NOT NULL,               -- view|create|update|delete|approve|export|finalize
  PRIMARY KEY (id),
  UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id CHAR(36) NOT NULL,
  permission_id CHAR(36) NOT NULL,
  scope VARCHAR(10) NOT NULL DEFAULT 'SELF',
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT ck_rp_scope CHECK (scope IN ('SELF','TEAM','ALL')),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NULL,                 -- FK ditambah setelah employees dibuat
  email VARCHAR(190) NULL,                   -- collation _ai_ci => tidak peka huruf besar/kecil
  username VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,       -- argon2id
  pin_hash VARCHAR(255) NULL,
  role_id CHAR(36) NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  must_change_password BOOLEAN NOT NULL DEFAULT TRUE,
  last_login_at DATETIME(3) NULL,
  failed_login_count INT NOT NULL DEFAULT 0,
  locked_until DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_employee (employee_id),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE devices (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  user_id CHAR(36) NOT NULL,
  device_fingerprint VARCHAR(190) NOT NULL,
  label VARCHAR(100) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'PENDING',
  push_subscription JSON NULL,
  approved_by CHAR(36) NULL,
  last_seen_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_device_user_fp (user_id, device_fingerprint),
  CONSTRAINT ck_dev_status CHECK (status IN ('PENDING','APPROVED','REVOKED')),
  CONSTRAINT fk_dev_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_dev_approver FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;
```

### 2.2 Master Organisasi & Karyawan
```sql
CREATE TABLE departments (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  code VARCHAR(30) NOT NULL,
  name VARCHAR(120) NOT NULL,
  deleted_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dept_code (code)
) ENGINE=InnoDB;

CREATE TABLE positions (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  name VARCHAR(120) NOT NULL,
  level INT NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE employees (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_no VARCHAR(30) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  national_id_enc VARBINARY(512) NULL,        -- NIK KTP terenkripsi (aplikasi)
  gender CHAR(1) NULL,
  birth_date DATE NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  department_id CHAR(36) NULL,
  position_id CHAR(36) NULL,
  manager_id CHAR(36) NULL,                   -- atasan langsung (NULL untuk Owner)
  join_date DATE NOT NULL,
  employment_status VARCHAR(12) NOT NULL DEFAULT 'PERMANENT',
  contract_end DATE NULL,
  resign_date DATE NULL,
  -- Pajak & BPJS
  npwp VARCHAR(25) NULL,
  ptkp_status VARCHAR(5) NOT NULL DEFAULT 'TK/0',
  bpjs_kes_no VARCHAR(30) NULL,
  bpjs_tk_no VARCHAR(30) NULL,
  jkk_risk_class DECIMAL(4,2) NOT NULL DEFAULT 0.24,   -- % JKK
  tax_method VARCHAR(10) NOT NULL DEFAULT 'GROSS',
  -- Bank
  bank_name VARCHAR(60) NULL,
  bank_account_no_enc VARBINARY(512) NULL,
  bank_account_name VARCHAR(150) NULL,
  photo_url VARCHAR(500) NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  deleted_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_emp_no (employee_no),
  KEY idx_emp_manager (manager_id),
  KEY idx_emp_dept (department_id, deleted_at),
  CONSTRAINT ck_emp_status CHECK (employment_status IN ('PERMANENT','CONTRACT','DAILY','INTERN')),
  CONSTRAINT ck_emp_ptkp CHECK (ptkp_status IN ('TK/0','TK/1','TK/2','TK/3','K/0','K/1','K/2','K/3')),
  CONSTRAINT ck_emp_tax CHECK (tax_method IN ('GROSS','NET','GROSS_UP')),
  CONSTRAINT ck_emp_self_mgr CHECK (manager_id IS NULL OR manager_id <> id),
  CONSTRAINT fk_emp_dept FOREIGN KEY (department_id) REFERENCES departments(id),
  CONSTRAINT fk_emp_pos FOREIGN KEY (position_id) REFERENCES positions(id),
  CONSTRAINT fk_emp_mgr FOREIGN KEY (manager_id) REFERENCES employees(id)
) ENGINE=InnoDB;

ALTER TABLE users
  ADD CONSTRAINT fk_users_employee FOREIGN KEY (employee_id) REFERENCES employees(id);
```
> Catatan: MySQL tidak mengizinkan `CHECK` yang mereferensikan kolom dengan aksi FK `ON DELETE/UPDATE` tertentu (mis. `SET NULL/CASCADE` pada kolom yang sama). `ck_emp_self_mgr` aman karena FK `manager_id` memakai aksi default (RESTRICT).

### 2.3 Titik Absensi (Dinamis)
```sql
CREATE TABLE attendance_locations (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  name VARCHAR(120) NOT NULL,
  address VARCHAR(300) NULL,
  latitude  DECIMAL(9,6) NOT NULL,
  longitude DECIMAL(9,6) NOT NULL,
  radius_m INT NOT NULL DEFAULT 100,
  timezone VARCHAR(40) NOT NULL DEFAULT 'Asia/Jakarta',
  valid_from DATE NULL,
  valid_until DATE NULL,                      -- titik sementara (proyek)
  assign_mode VARCHAR(12) NOT NULL DEFAULT 'SELECTED',
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_by CHAR(36) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  deleted_at DATETIME(3) NULL,                -- soft delete
  PRIMARY KEY (id),
  KEY idx_loc_active (is_active, deleted_at),
  CONSTRAINT ck_loc_lat CHECK (latitude BETWEEN -90 AND 90),
  CONSTRAINT ck_loc_lng CHECK (longitude BETWEEN -180 AND 180),
  CONSTRAINT ck_loc_radius CHECK (radius_m BETWEEN 20 AND 500),
  CONSTRAINT ck_loc_assign CHECK (assign_mode IN ('ALL','DEPARTMENT','SELECTED')),
  CONSTRAINT ck_loc_valid CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from),
  CONSTRAINT fk_loc_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE employee_locations (
  employee_id CHAR(36) NOT NULL,
  location_id CHAR(36) NOT NULL,
  PRIMARY KEY (employee_id, location_id),
  CONSTRAINT fk_el_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT fk_el_loc FOREIGN KEY (location_id) REFERENCES attendance_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE department_locations (
  department_id CHAR(36) NOT NULL,
  location_id CHAR(36) NOT NULL,
  PRIMARY KEY (department_id, location_id),
  CONSTRAINT fk_dl_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
  CONSTRAINT fk_dl_loc FOREIGN KEY (location_id) REFERENCES attendance_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

**Hitung jarak di server.** Pilihan 1 (disarankan, di kode aplikasi): Haversine (`agen.md §6.1`). Pilihan 2 (di SQL, tanpa ekstensi tambahan — fungsi bawaan MySQL, hasil dalam **meter**; urutan argumen `POINT(longitude, latitude)`):
```sql
SELECT l.id, l.name, l.radius_m,
       ST_Distance_Sphere(POINT(:lng, :lat), POINT(l.longitude, l.latitude)) AS dist_m
FROM attendance_locations l
WHERE l.is_active = TRUE
  AND l.deleted_at IS NULL
  AND (l.valid_from  IS NULL OR l.valid_from  <= CURRENT_DATE)
  AND (l.valid_until IS NULL OR l.valid_until >= CURRENT_DATE)
  AND ( l.assign_mode = 'ALL'
     OR EXISTS (SELECT 1 FROM employee_locations el
                WHERE el.location_id = l.id AND el.employee_id = :employee_id)
     OR EXISTS (SELECT 1 FROM department_locations dl
                JOIN employees e ON e.department_id = dl.department_id
                WHERE dl.location_id = l.id AND e.id = :employee_id) )
ORDER BY dist_m ASC
LIMIT 1;
```
Aturan lolos: `dist_m <= radius_m` **dan** `gps_accuracy_m <= max_accuracy` (parameter, default 50). Jumlah titik kecil (puluhan–ratusan), sehingga *full scan* + `ST_Distance_Sphere` sudah cukup; indeks spasial tidak diperlukan.

### 2.4 Wajah & Absensi
```sql
CREATE TABLE face_templates (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  embedding_enc VARBINARY(4096) NOT NULL,     -- vektor 128/512-d terenkripsi (AES-GCM; key di KMS/env, bukan di DB)
  model_version VARCHAR(40) NOT NULL,         -- mis. 'arcface-r50-v1'
  consent_at DATETIME(3) NOT NULL,            -- persetujuan UU PDP
  consent_text_version VARCHAR(20) NOT NULL,
  quality_score DECIMAL(4,3) NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  deleted_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  KEY idx_face_emp (employee_id, is_active),
  CONSTRAINT fk_face_emp FOREIGN KEY (employee_id) REFERENCES employees(id)
) ENGINE=InnoDB;

CREATE TABLE shifts (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  name VARCHAR(60) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  late_tolerance_min INT NOT NULL DEFAULT 10,
  crosses_midnight BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE work_schedules (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  shift_id CHAR(36) NOT NULL,
  work_date DATE NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sched (employee_id, work_date),
  CONSTRAINT fk_ws_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_ws_shift FOREIGN KEY (shift_id) REFERENCES shifts(id)
) ENGINE=InnoDB;

CREATE TABLE holidays (
  holiday_date DATE NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_joint_leave BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (holiday_date)
) ENGINE=InnoDB;

CREATE TABLE attendances (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  work_date DATE NOT NULL,
  type VARCHAR(12) NOT NULL,
  captured_at DATETIME(3) NOT NULL,           -- waktu SERVER (UTC)
  client_time DATETIME(3) NULL,               -- waktu perangkat (deteksi manipulasi jam)
  location_id CHAR(36) NULL,
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  gps_accuracy_m DECIMAL(6,1) NULL,
  distance_m DECIMAL(7,1) NULL,
  face_score DECIMAL(4,3) NULL,
  liveness_score DECIMAL(4,3) NULL,
  photo_url VARCHAR(500) NULL,
  device_id CHAR(36) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'VALID',
  late_minutes INT NOT NULL DEFAULT 0,
  early_leave_minutes INT NOT NULL DEFAULT 0,
  flags JSON NOT NULL DEFAULT (JSON_ARRAY()), -- ["MOCK_SUSPECT","LOW_ACCURACY","CLOCK_SKEW"]
  reviewed_by CHAR(36) NULL,
  reviewed_at DATETIME(3) NULL,
  review_note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  -- Pengganti "partial unique index" (tidak ada di MySQL):
  -- hanya baris valid CHECK_IN/CHECK_OUT yang menghasilkan kunci; lainnya NULL (NULL boleh duplikat di UNIQUE).
  once_key VARCHAR(80) GENERATED ALWAYS AS (
    IF(type IN ('CHECK_IN','CHECK_OUT')
       AND status IN ('VALID','OFFLINE_SYNCED','MANUAL_CORRECTION'),
       CONCAT(employee_id, '|', work_date, '|', type), NULL)
  ) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_att_once (once_key),
  KEY idx_att_emp_date (employee_id, work_date),
  KEY idx_att_status (status, work_date),
  KEY idx_att_loc (location_id),
  CONSTRAINT ck_att_type CHECK (type IN ('CHECK_IN','CHECK_OUT','BREAK_START','BREAK_END')),
  CONSTRAINT ck_att_status CHECK (status IN ('VALID','PENDING_REVIEW','REJECTED','OFFLINE_SYNCED','MANUAL_CORRECTION')),
  CONSTRAINT fk_att_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_att_loc FOREIGN KEY (location_id) REFERENCES attendance_locations(id),
  CONSTRAINT fk_att_dev FOREIGN KEY (device_id) REFERENCES devices(id),
  CONSTRAINT fk_att_rev FOREIGN KEY (reviewed_by) REFERENCES users(id)
) ENGINE=InnoDB;
```
Catatan:
- Untuk volume besar (> puluhan juta baris), pertimbangkan **partisi per bulan/tahun** pada `work_date` (syarat MySQL: kolom partisi harus bagian dari semua UNIQUE/PK — sesuaikan `once_key`/PK atau tunda partisi dan gunakan arsip berkala).
- Query "antrean review": `WHERE status='PENDING_REVIEW'` memakai `idx_att_status`.

### 2.5 Cuti, Izin, Lembur & Approval
```sql
CREATE TABLE leave_types (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  code VARCHAR(30) NOT NULL,       -- ANNUAL, SICK, MATERNITY, MARRIAGE, BEREAVEMENT, PERMIT, UNPAID, OFFICIAL_TRIP
  name VARCHAR(100) NOT NULL,
  default_quota_days DECIMAL(5,1) NULL,
  is_paid BOOLEAN NOT NULL DEFAULT TRUE,
  requires_attachment BOOLEAN NOT NULL DEFAULT FALSE,
  deducts_balance BOOLEAN NOT NULL DEFAULT FALSE,
  min_service_months INT NOT NULL DEFAULT 0,   -- annual: 12
  PRIMARY KEY (id),
  UNIQUE KEY uq_lt_code (code)
) ENGINE=InnoDB;

CREATE TABLE leave_balances (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  leave_type_id CHAR(36) NOT NULL,
  year INT NOT NULL,
  quota DECIMAL(5,1) NOT NULL,
  used DECIMAL(5,1) NOT NULL DEFAULT 0,
  carried DECIMAL(5,1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lb (employee_id, leave_type_id, year),
  CONSTRAINT fk_lb_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_lb_lt FOREIGN KEY (leave_type_id) REFERENCES leave_types(id)
) ENGINE=InnoDB;

-- Satu tabel pengajuan generik: cuti, izin, sakit, koreksi absen, lembur
CREATE TABLE requests (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  request_no VARCHAR(30) NOT NULL,
  kind VARCHAR(25) NOT NULL,
  employee_id CHAR(36) NOT NULL,              -- pengaju
  leave_type_id CHAR(36) NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  total_days DECIMAL(5,1) NULL,
  start_time TIME NULL,                       -- lembur
  end_time TIME NULL,
  reason VARCHAR(1000) NOT NULL,
  attachment_url VARCHAR(500) NULL,
  payload JSON NULL,                          -- data koreksi dll
  submitter_role VARCHAR(10) NOT NULL,        -- STAFF|MANAGER|OWNER saat diajukan
  status VARCHAR(15) NOT NULL DEFAULT 'PENDING',
  current_step INT NOT NULL DEFAULT 1,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_req_no (request_no),
  KEY idx_req_emp (employee_id, status),
  KEY idx_req_status (status, created_at),
  CONSTRAINT ck_req_kind CHECK (kind IN ('LEAVE','PERMIT','SICK','ATTENDANCE_CORRECTION','OVERTIME')),
  CONSTRAINT ck_req_role CHECK (submitter_role IN ('STAFF','MANAGER','OWNER')),
  CONSTRAINT ck_req_status CHECK (status IN ('DRAFT','PENDING','NEED_REVISION','APPROVED','REJECTED','CANCELLED')),
  CONSTRAINT ck_req_dates CHECK (end_date IS NULL OR start_date IS NULL OR end_date >= start_date),
  CONSTRAINT fk_req_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_req_lt FOREIGN KEY (leave_type_id) REFERENCES leave_types(id)
) ENGINE=InnoDB;

CREATE TABLE approval_steps (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  request_id CHAR(36) NOT NULL,
  step_no INT NOT NULL,
  step_role VARCHAR(10) NOT NULL,
  approver_id CHAR(36) NULL,                  -- terisi saat jalur dibuat (atau hasil delegasi)
  delegated_from CHAR(36) NULL,
  decision VARCHAR(10) NOT NULL DEFAULT 'WAITING',
  note VARCHAR(500) NULL,
  decided_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_step (request_id, step_no),
  KEY idx_step_approver (approver_id, decision),
  CONSTRAINT ck_step_role CHECK (step_role IN ('MANAGER','OWNER')),
  CONSTRAINT ck_step_decision CHECK (decision IN ('WAITING','APPROVED','REJECTED','REVISION','SKIPPED')),
  CONSTRAINT fk_step_req FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_step_appr FOREIGN KEY (approver_id) REFERENCES employees(id),
  CONSTRAINT fk_step_deleg FOREIGN KEY (delegated_from) REFERENCES employees(id)
) ENGINE=InnoDB;

CREATE TABLE approval_delegations (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  from_employee_id CHAR(36) NOT NULL,
  to_employee_id CHAR(36) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  CONSTRAINT ck_deleg CHECK (from_employee_id <> to_employee_id AND end_date >= start_date),
  CONSTRAINT fk_dg_from FOREIGN KEY (from_employee_id) REFERENCES employees(id),
  CONSTRAINT fk_dg_to FOREIGN KEY (to_employee_id) REFERENCES employees(id)
) ENGINE=InnoDB;
```
**Pembentukan jalur approval (saat submit):**
| `submitter_role` | Langkah yang dibuat |
|---|---|
| STAFF | 1: MANAGER (= `employees.manager_id`) → 2: OWNER |
| MANAGER | 1: OWNER |
| OWNER | tidak ada langkah; status langsung `APPROVED` (dicatat di audit) |

Aturan: `approver_id <> requests.employee_id` (ditegakkan di aplikasi + tes, karena `CHECK` MySQL tidak boleh lintas tabel); bila `manager_id` NULL/nonaktif → langkah MANAGER diganti OWNER; hasil final `APPROVED` memicu job idempoten: potong saldo, tandai hari tidak masuk, atau tambah lembur. Perubahan status + langkah + audit dilakukan dalam **satu transaksi**, dan baris `requests` dikunci dengan `SELECT ... FOR UPDATE` untuk mencegah dua approver memutuskan bersamaan.

### 2.6 Payroll & Parameter Regulasi
```sql
-- Parameter ber-versi (JANGAN hardcode di kode)
CREATE TABLE bpjs_rates (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  program VARCHAR(5) NOT NULL,
  employer_pct DECIMAL(5,3) NOT NULL DEFAULT 0,
  employee_pct DECIMAL(5,3) NOT NULL DEFAULT 0,
  wage_cap DECIMAL(14,2) NULL,                -- KES 12jt; JP sesuai tahun berjalan; NULL = tanpa batas
  effective_from DATE NOT NULL,
  effective_to DATE NULL,
  legal_basis VARCHAR(300) NULL,
  PRIMARY KEY (id),
  KEY idx_bpjs_prog (program, effective_from),
  CONSTRAINT ck_bpjs_prog CHECK (program IN ('KES','JHT','JP','JKK','JKM'))
) ENGINE=InnoDB;

CREATE TABLE pph21_ptkp (
  status VARCHAR(5) NOT NULL,
  effective_from DATE NOT NULL,
  annual_amount DECIMAL(14,2) NOT NULL,
  ter_category CHAR(1) NOT NULL,              -- TK/0,TK/1,K/0 -> A ; TK/2,TK/3,K/1,K/2 -> B ; K/3 -> C
  PRIMARY KEY (status, effective_from),
  CONSTRAINT ck_ptkp_cat CHECK (ter_category IN ('A','B','C'))
) ENGINE=InnoDB;

CREATE TABLE pph21_ter_rates (
  id INT NOT NULL AUTO_INCREMENT,
  category CHAR(1) NOT NULL,
  gross_from DECIMAL(14,2) NOT NULL,
  gross_to DECIMAL(14,2) NULL,                -- NULL = tak terbatas
  rate_pct DECIMAL(6,3) NOT NULL,
  effective_from DATE NOT NULL,
  PRIMARY KEY (id),
  KEY idx_ter_lookup (category, effective_from, gross_from),
  CONSTRAINT ck_ter_cat CHECK (category IN ('A','B','C'))
) ENGINE=InnoDB;                              -- seed dari Lampiran PMK 168/2023

CREATE TABLE pph21_brackets (
  id INT NOT NULL AUTO_INCREMENT,
  lower_bound DECIMAL(16,2) NOT NULL,         -- 'lower'/'upper' kata terpesan di sebagian konteks, hindari
  upper_bound DECIMAL(16,2) NULL,
  rate_pct DECIMAL(5,2) NOT NULL,
  effective_from DATE NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB;                              -- 5% / 15% / 25% / 30% / 35% (Pasal 17 UU HPP)

CREATE TABLE payroll_settings (
  `key` VARCHAR(60) NOT NULL,
  value JSON NOT NULL,
  effective_from DATE NOT NULL,
  PRIMARY KEY (`key`, effective_from)
) ENGINE=InnoDB;
-- contoh key: overtime_divisor=173, non_npwp_surcharge=0.20, biaya_jabatan_pct=5,
--             biaya_jabatan_max_year=6000000, max_gps_accuracy_m=50, face_threshold=0.80

CREATE TABLE salary_components (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  code VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  type VARCHAR(10) NOT NULL,
  is_fixed BOOLEAN NOT NULL DEFAULT TRUE,
  is_taxable BOOLEAN NOT NULL DEFAULT TRUE,
  is_bpjs_base BOOLEAN NOT NULL DEFAULT FALSE,      -- masuk dasar upah BPJS
  calc_method VARCHAR(20) NOT NULL DEFAULT 'FIXED',
  PRIMARY KEY (id),
  UNIQUE KEY uq_sc_code (code),
  CONSTRAINT ck_sc_type CHECK (type IN ('EARNING','DEDUCTION')),
  CONSTRAINT ck_sc_calc CHECK (calc_method IN ('FIXED','PER_ATTENDANCE_DAY','FORMULA'))
) ENGINE=InnoDB;

CREATE TABLE employee_salary (                -- riwayat gaji
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  component_id CHAR(36) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  effective_from DATE NOT NULL,
  effective_to DATE NULL,
  PRIMARY KEY (id),
  KEY idx_es_emp (employee_id, effective_from),
  CONSTRAINT fk_es_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_es_comp FOREIGN KEY (component_id) REFERENCES salary_components(id)
) ENGINE=InnoDB;

CREATE TABLE payroll_periods (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  year INT NOT NULL,
  month INT NOT NULL,
  cutoff_start DATE NOT NULL,
  cutoff_end DATE NOT NULL,
  status VARCHAR(15) NOT NULL DEFAULT 'DRAFT',
  finalized_by CHAR(36) NULL,
  finalized_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_period (year, month),
  CONSTRAINT ck_pp_month CHECK (month BETWEEN 1 AND 12),
  CONSTRAINT ck_pp_status CHECK (status IN ('DRAFT','REVIEW','OWNER_APPROVED','FINAL','PAID')),
  CONSTRAINT fk_pp_fin FOREIGN KEY (finalized_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE payslips (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  period_id CHAR(36) NOT NULL,
  employee_id CHAR(36) NOT NULL,
  work_days INT NULL,
  present_days INT NULL,
  absent_days INT NULL,
  late_count INT NULL,
  leave_days DECIMAL(4,1) NULL,
  gross_income DECIMAL(14,2) NOT NULL,        -- penghasilan bruto (dasar PPh)
  total_earnings DECIMAL(14,2) NOT NULL,
  total_deductions DECIMAL(14,2) NOT NULL,
  bpjs_kes_employee DECIMAL(14,2) NOT NULL DEFAULT 0,
  bpjs_kes_employer DECIMAL(14,2) NOT NULL DEFAULT 0,
  jht_employee DECIMAL(14,2) NOT NULL DEFAULT 0,
  jht_employer DECIMAL(14,2) NOT NULL DEFAULT 0,
  jp_employee  DECIMAL(14,2) NOT NULL DEFAULT 0,
  jp_employer  DECIMAL(14,2) NOT NULL DEFAULT 0,
  jkk_employer DECIMAL(14,2) NOT NULL DEFAULT 0,
  jkm_employer DECIMAL(14,2) NOT NULL DEFAULT 0,
  pph21 DECIMAL(14,2) NOT NULL DEFAULT 0,
  pph21_method VARCHAR(20) NULL,              -- 'TER' | 'PROGRESSIVE_DEC'
  net_pay DECIMAL(14,2) NOT NULL,             -- take home pay
  calc_snapshot JSON NOT NULL,                -- parameter & langkah hitung (audit/reproducible)
  status VARCHAR(15) NOT NULL DEFAULT 'DRAFT',
  PRIMARY KEY (id),
  UNIQUE KEY uq_payslip (period_id, employee_id),
  KEY idx_ps_emp (employee_id),
  CONSTRAINT fk_ps_period FOREIGN KEY (period_id) REFERENCES payroll_periods(id),
  CONSTRAINT fk_ps_emp FOREIGN KEY (employee_id) REFERENCES employees(id)
) ENGINE=InnoDB;

CREATE TABLE payslip_items (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  payslip_id CHAR(36) NOT NULL,
  component_code VARCHAR(40) NULL,
  label VARCHAR(150) NOT NULL,
  type VARCHAR(15) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  note VARCHAR(300) NULL,
  PRIMARY KEY (id),
  KEY idx_pi_slip (payslip_id),
  CONSTRAINT ck_pi_type CHECK (type IN ('EARNING','DEDUCTION','EMPLOYER_COST')),
  CONSTRAINT fk_pi_slip FOREIGN KEY (payslip_id) REFERENCES payslips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE overtime_records (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  employee_id CHAR(36) NOT NULL,
  request_id CHAR(36) NULL,
  work_date DATE NOT NULL,
  hours DECIMAL(4,2) NOT NULL,
  day_type VARCHAR(12) NOT NULL,
  amount DECIMAL(14,2) NULL,
  PRIMARY KEY (id),
  KEY idx_ot_emp (employee_id, work_date),
  CONSTRAINT ck_ot_day CHECK (day_type IN ('WORKDAY','WEEKLY_REST','HOLIDAY')),
  CONSTRAINT fk_ot_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
  CONSTRAINT fk_ot_req FOREIGN KEY (request_id) REFERENCES requests(id)
) ENGINE=InnoDB;
```
Pencarian TER (contoh):
```sql
SELECT rate_pct FROM pph21_ter_rates
WHERE category = :cat
  AND effective_from <= :period_start
  AND gross_from <= :gross AND (gross_to IS NULL OR :gross <= gross_to)
ORDER BY effective_from DESC LIMIT 1;
```

### 2.7 Audit & Notifikasi
```sql
CREATE TABLE audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id CHAR(36) NULL,
  action VARCHAR(80) NOT NULL,                -- 'location.update', 'payroll.finalize'
  entity VARCHAR(60) NOT NULL,
  entity_id VARCHAR(64) NULL,
  before_data JSON NULL,                      -- 'before'/'after' hindari sebagai nama kolom polos
  after_data JSON NULL,
  ip VARCHAR(45) NULL,                        -- cukup untuk IPv6
  user_agent VARCHAR(300) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_audit_entity (entity, entity_id),
  KEY idx_audit_actor (actor_user_id, created_at)
) ENGINE=InnoDB;
-- Append-only: user aplikasi hanya diberi INSERT & SELECT pada tabel ini.
-- GRANT INSERT, SELECT ON absensi.audit_logs TO 'app_user'@'%';   -- tanpa UPDATE/DELETE

CREATE TABLE notifications (
  id CHAR(36) NOT NULL DEFAULT (UUID()),
  user_id CHAR(36) NOT NULL,
  title VARCHAR(150) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(300) NULL,
  read_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_notif_user (user_id, read_at, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
```

## 3. Rumus Payroll (acuan implementasi)

```
Upah_BPJS_KES = MIN(upah_bulanan_dasar, cap_KES)
KES_karyawan = 1% × Upah_BPJS_KES ; KES_perusahaan = 4% × Upah_BPJS_KES
JHT_karyawan = 2% × upah ; JHT_perusahaan = 3,7% × upah
JP_karyawan  = 1% × MIN(upah, cap_JP) ; JP_perusahaan = 2% × MIN(upah, cap_JP)
JKK = kelas_risiko% × upah ; JKM = 0,30% × upah    (perusahaan)

Upah/jam lembur = upah_bulanan_tetap / 173
Lembur hari kerja = (1 jam × 1,5 + (n-1) × 2) × upah_jam
Potongan alpa = (gaji_pokok+tunj_tetap)/hari_kerja_periode × hari_alpa   (kebijakan perusahaan, parameter)

Bruto_PPh = gaji + tunjangan + lembur + bonus + KES_perusahaan + JKK + JKM
PPh21 (Jan–Nov) = Bruto_PPh × TER[kategori PTKP][rentang Bruto]
PPh21 (Des / resign) =
   Neto_setahun = Bruto_setahun − biaya_jabatan(5%, max 6jt) − (JHT+JP karyawan setahun)
   PKP = max(0, Neto_setahun − PTKP) dibulatkan ke bawah ribuan
   Pajak_setahun = progresif(PKP) [× 1,2 bila tanpa NPWP]
   PPh_Des = Pajak_setahun − Σ PPh Jan..Nov
THP = Total_earnings − BPJS_karyawan − potongan_lain − PPh21 (jika GROSS)
```
Semua langkah disimpan di `payslips.calc_snapshot` agar dapat direproduksi dan diaudit. Hitung di aplikasi dengan **`decimal.js`**, simpan sebagai `DECIMAL`. Aturan pembulatan (mis. ke rupiah terdekat) ditetapkan eksplisit di `payroll_settings`, bukan mengandalkan pembulatan MySQL.

## 4. ACL — Matriks Role × Menu

Scope: **S**=Self, **T**=Team (bawahan), **A**=All, `—`=tidak ada akses. Aksi: V=view, C=create, U=update, D=delete, Ap=approve, X=export, F=finalize.

| Menu | Staf | Atasan | Admin | Owner |
|---|---|---|---|---|
| Dashboard | V(S) | V(T) | V(A) | V(A) |
| Absensi (absen sendiri) | C,V(S) | C,V(S) | C,V(S) | C,V(S) |
| Riwayat absensi | V(S) | V(T) | V,X(A) | V,X(A) |
| Verifikasi absen (review wajah/lokasi) | — | Ap(T) | Ap(A) | V(A) |
| Titik absensi | — | V(A) | V,C,U,D(A) | V(A) |
| Master karyawan | V(S, terbatas) | V(T, terbatas) | V,C,U,D,X(A) | V(A) |
| Enrollment wajah | C(S) | C(S) | C,U,D(A) | — |
| Cuti/Izin/Lembur (ajukan) | C,V,U-draft(S) | C,V(S) | C,V(S) | C,V(S) |
| Approval pengajuan | — | Ap(T) langkah 1 | V(A) | Ap(A) langkah akhir |
| Jadwal & shift | V(S) | V(T) | V,C,U,D(A) | V(A) |
| Payroll — komponen & gaji karyawan | — | — | V,C,U(A) | V(A) |
| Payroll — proses & review | — | — | C,U,V,X(A) | V(A) |
| Payroll — finalisasi | — | — | — | F(A) |
| Slip gaji | V(S) | V(S) | V,X(A) | V,X(A) |
| Parameter regulasi (BPJS/PPh) | — | — | V,U(A) | V,Ap(A) |
| Laporan | — | V,X(T) | V,X(A) | V,X(A) |
| Manajemen user & role | — | — | V,C,U(A) kecuali role OWNER | V,C,U,D(A) |
| Audit log | — | — | V(A) | V(A) |
| Pengaturan sistem | — | — | V,U(A) | V,U(A) |

Aturan tambahan:
1. **Deny by default**; enforcement di API (middleware `requirePermission('menu:action', scope)`) **dan** UI (menu disembunyikan).
2. Scope `TEAM` dihitung dari `employees.manager_id`. Untuk atasan bertingkat (rekursif) gunakan **recursive CTE** (didukung MySQL 8):
   ```sql
   WITH RECURSIVE team AS (
     SELECT id FROM employees WHERE manager_id = :manager_id AND deleted_at IS NULL
     UNION ALL
     SELECT e.id FROM employees e JOIN team t ON e.manager_id = t.id WHERE e.deleted_at IS NULL
   ) SELECT id FROM team;
   ```
3. Atasan tidak boleh approve pengajuan sendiri; Admin tidak boleh mengubah/approve payroll miliknya sendiri.
4. Data gaji karyawan lain hanya Admin/Owner. Atasan **tidak** melihat gaji bawahan.
5. Setiap aksi sensitif (finalisasi payroll, ubah titik, ubah gaji, ubah role) → `audit_logs`.

Seed `permissions` mengikuti pola `menu:action` (contoh: `location:create`, `payroll:finalize`, `request:approve`).

## 5. Operasional MySQL

| Topik | Rekomendasi |
|---|---|
| Koneksi | Pool (mis. 10–20 per instance), `utf8mb4`, `time_zone='+00:00'`, TLS ke server |
| Transaksi | `REPEATABLE READ` (default InnoDB); gunakan `SELECT ... FOR UPDATE` pada `requests`, `leave_balances`, dan `payroll_periods` saat mengubah status/saldo |
| Idempotensi | Kunci unik (`uq_att_once`, `uq_payslip`, `uq_step`) + `INSERT ... ON DUPLICATE KEY UPDATE` untuk job yang bisa terulang |
| Migrasi | Prisma Migrate / Drizzle Kit / Flyway; migrasi harus reversible. Hindari `ALTER` blocking pada tabel besar (gunakan `ALGORITHM=INPLACE`/online DDL, atau gh-ost) |
| Backup | `mysqldump --single-transaction` harian + binlog untuk point-in-time recovery; uji restore tiap kuartal |
| Replikasi | Opsional: 1 replica baca untuk laporan berat (payroll & rekap) |
| Enkripsi | TLS in-transit; *tablespace encryption* (InnoDB) at-rest bila disediakan hosting; kolom sensitif (NIK, rekening, embedding) tetap dienkripsi di level aplikasi |
| Hak akses | User aplikasi tanpa `DROP/ALTER`; user migrasi terpisah; `audit_logs` hanya `INSERT, SELECT` |
| Monitoring | Slow query log (`long_query_time=0.5`), `EXPLAIN ANALYZE` untuk query dashboard/laporan |

### Perbedaan Penting dari PostgreSQL (jebakan umum)
| Hal | MySQL |
|---|---|
| Partial unique index | Tidak ada → pakai *generated column* (`once_key`) |
| Array / `jsonb` | Pakai `JSON`; tidak ada indeks GIN, gunakan generated column + index bila perlu cari |
| `CITEXT` | Gunakan collation `_ci` (default `utf8mb4_0900_ai_ci`) |
| `gen_random_uuid()` | `DEFAULT (UUID())` (ekspresi, 8.0.13+) atau buat di aplikasi |
| `CHECK` | Ditegakkan mulai 8.0.16; tidak boleh subquery/lintas tabel |
| `DATETIME` | Tidak menyimpan zona waktu → simpan UTC dan konversi di aplikasi |
| DDL transaksional | **Tidak**: DDL melakukan commit implisit; migrasi harus idempoten dan terurut |
| Kata terpesan | Hindari kolom `key`, `lower`, `before`, `after` tanpa backtick (sudah dihindari/di-quote di skema ini) |

## 6. Retensi & Privasi
- Embedding wajah & foto absensi: retensi default 12 bulan setelah karyawan nonaktif, lalu dihapus otomatis (job terjadwal).
- Kolom sensitif (NIK, rekening, embedding) dienkripsi di level aplikasi; kunci enkripsi tidak disimpan di database.
- Hak subjek data: Admin dapat menghapus template wajah atas permintaan (`face_templates.deleted_at` + purge fisik oleh job).
- Backup terenkripsi; backup lama dirotasi sesuai kebijakan retensi.
