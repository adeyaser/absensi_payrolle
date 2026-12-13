<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.4 — Wajah, shift, jadwal, hari libur, absensi.
 * `once_key` (generated column) menggantikan partial unique index untuk mencegah absen ganda.
 * Penyesuaian MariaDB: konversi DATE?string implisit tidak deterministik di generated column,
 * sehingga tanggal dikodekan dengan TO_DAYS(work_date); kolom CHAR dibungkus RTRIM()
 * karena hasilnya bergantung pada sql_mode PAD_CHAR_TO_FULL_LENGTH.
 */
class CreateAttendance extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE face_templates (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              employee_id CHAR(36) NOT NULL,
              embedding_enc VARBINARY(4096) NOT NULL,
              model_version VARCHAR(40) NOT NULL,
              consent_at DATETIME(3) NOT NULL,
              consent_text_version VARCHAR(20) NOT NULL,
              quality_score DECIMAL(4,3) NULL,
              is_active BOOLEAN NOT NULL DEFAULT TRUE,
              created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
              deleted_at DATETIME(3) NULL,
              PRIMARY KEY (id),
              KEY idx_face_emp (employee_id, is_active),
              CONSTRAINT fk_face_emp FOREIGN KEY (employee_id) REFERENCES employees(id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE shifts (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              name VARCHAR(60) NOT NULL,
              start_time TIME NOT NULL,
              end_time TIME NOT NULL,
              late_tolerance_min INT NOT NULL DEFAULT 10,
              crosses_midnight BOOLEAN NOT NULL DEFAULT FALSE,
              PRIMARY KEY (id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE work_schedules (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              employee_id CHAR(36) NOT NULL,
              shift_id CHAR(36) NOT NULL,
              work_date DATE NOT NULL,
              PRIMARY KEY (id),
              UNIQUE KEY uq_sched (employee_id, work_date),
              CONSTRAINT fk_ws_emp FOREIGN KEY (employee_id) REFERENCES employees(id),
              CONSTRAINT fk_ws_shift FOREIGN KEY (shift_id) REFERENCES shifts(id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE holidays (
              holiday_date DATE NOT NULL,
              name VARCHAR(120) NOT NULL,
              is_joint_leave BOOLEAN NOT NULL DEFAULT FALSE,
              PRIMARY KEY (holiday_date)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE attendances (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              employee_id CHAR(36) NOT NULL,
              work_date DATE NOT NULL,
              type VARCHAR(12) NOT NULL,
              captured_at DATETIME(3) NOT NULL,
              client_time DATETIME(3) NULL,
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
              flags JSON NOT NULL DEFAULT (JSON_ARRAY()),
              reviewed_by CHAR(36) NULL,
              reviewed_at DATETIME(3) NULL,
              review_note VARCHAR(500) NULL,
              created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
              once_key VARCHAR(80) GENERATED ALWAYS AS (
                IF(type IN ('CHECK_IN','CHECK_OUT')
                   AND status IN ('VALID','OFFLINE_SYNCED','MANUAL_CORRECTION'),
                   CONCAT(RTRIM(employee_id), '|', TO_DAYS(work_date), '|', type), NULL)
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
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach (['attendances', 'holidays', 'work_schedules', 'shifts', 'face_templates'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
