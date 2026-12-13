<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.5 (cuti, izin, approval, delegasi) & §2.6 (overtime_records).
 */
class CreateLeaveAndApproval extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE leave_types (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              code VARCHAR(30) NOT NULL,
              name VARCHAR(100) NOT NULL,
              default_quota_days DECIMAL(5,1) NULL,
              is_paid BOOLEAN NOT NULL DEFAULT TRUE,
              requires_attachment BOOLEAN NOT NULL DEFAULT FALSE,
              deducts_balance BOOLEAN NOT NULL DEFAULT FALSE,
              min_service_months INT NOT NULL DEFAULT 0,
              PRIMARY KEY (id),
              UNIQUE KEY uq_lt_code (code)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE requests (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              request_no VARCHAR(30) NOT NULL,
              kind VARCHAR(25) NOT NULL,
              employee_id CHAR(36) NOT NULL,
              leave_type_id CHAR(36) NULL,
              start_date DATE NULL,
              end_date DATE NULL,
              total_days DECIMAL(5,1) NULL,
              start_time TIME NULL,
              end_time TIME NULL,
              reason VARCHAR(1000) NOT NULL,
              attachment_url VARCHAR(500) NULL,
              payload JSON NULL,
              submitter_role VARCHAR(10) NOT NULL,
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE approval_steps (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              request_id CHAR(36) NOT NULL,
              step_no INT NOT NULL,
              step_role VARCHAR(10) NOT NULL,
              approver_id CHAR(36) NULL,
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach (['overtime_records', 'approval_delegations', 'approval_steps', 'requests', 'leave_balances', 'leave_types'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
