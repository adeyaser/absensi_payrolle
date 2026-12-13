<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.3 — Titik Absensi dinamis + penugasan.
 */
class CreateAttendanceLocations extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE attendance_locations (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              name VARCHAR(120) NOT NULL,
              address VARCHAR(300) NULL,
              latitude  DECIMAL(9,6) NOT NULL,
              longitude DECIMAL(9,6) NOT NULL,
              radius_m INT NOT NULL DEFAULT 100,
              timezone VARCHAR(40) NOT NULL DEFAULT 'Asia/Jakarta',
              valid_from DATE NULL,
              valid_until DATE NULL,
              assign_mode VARCHAR(12) NOT NULL DEFAULT 'SELECTED',
              is_active BOOLEAN NOT NULL DEFAULT TRUE,
              created_by CHAR(36) NULL,
              created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
              updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
              deleted_at DATETIME(3) NULL,
              PRIMARY KEY (id),
              KEY idx_loc_active (is_active, deleted_at),
              CONSTRAINT ck_loc_lat CHECK (latitude BETWEEN -90 AND 90),
              CONSTRAINT ck_loc_lng CHECK (longitude BETWEEN -180 AND 180),
              CONSTRAINT ck_loc_radius CHECK (radius_m BETWEEN 20 AND 500),
              CONSTRAINT ck_loc_assign CHECK (assign_mode IN ('ALL','DEPARTMENT','SELECTED')),
              CONSTRAINT ck_loc_valid CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from),
              CONSTRAINT fk_loc_creator FOREIGN KEY (created_by) REFERENCES users(id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE employee_locations (
              employee_id CHAR(36) NOT NULL,
              location_id CHAR(36) NOT NULL,
              PRIMARY KEY (employee_id, location_id),
              CONSTRAINT fk_el_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
              CONSTRAINT fk_el_loc FOREIGN KEY (location_id) REFERENCES attendance_locations(id) ON DELETE CASCADE
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE department_locations (
              department_id CHAR(36) NOT NULL,
              location_id CHAR(36) NOT NULL,
              PRIMARY KEY (department_id, location_id),
              CONSTRAINT fk_dl_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
              CONSTRAINT fk_dl_loc FOREIGN KEY (location_id) REFERENCES attendance_locations(id) ON DELETE CASCADE
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach (['department_locations', 'employee_locations', 'attendance_locations'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
