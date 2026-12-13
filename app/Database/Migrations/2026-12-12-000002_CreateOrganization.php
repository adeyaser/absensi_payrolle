<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.2 — Master organisasi & karyawan (+ FK siklik users ↔ employees).
 */
class CreateOrganization extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE departments (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              code VARCHAR(30) NOT NULL,
              name VARCHAR(120) NOT NULL,
              deleted_at DATETIME(3) NULL,
              PRIMARY KEY (id),
              UNIQUE KEY uq_dept_code (code)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE positions (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              name VARCHAR(120) NOT NULL,
              level INT NOT NULL DEFAULT 1,
              PRIMARY KEY (id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE employees (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              employee_no VARCHAR(30) NOT NULL,
              full_name VARCHAR(150) NOT NULL,
              national_id_enc VARBINARY(512) NULL,
              gender CHAR(1) NULL,
              birth_date DATE NULL,
              phone VARCHAR(30) NULL,
              email VARCHAR(190) NULL,
              address TEXT NULL,
              department_id CHAR(36) NULL,
              position_id CHAR(36) NULL,
              manager_id CHAR(36) NULL,
              join_date DATE NOT NULL,
              employment_status VARCHAR(12) NOT NULL DEFAULT 'PERMANENT',
              contract_end DATE NULL,
              resign_date DATE NULL,
              npwp VARCHAR(25) NULL,
              ptkp_status VARCHAR(5) NOT NULL DEFAULT 'TK/0',
              bpjs_kes_no VARCHAR(30) NULL,
              bpjs_tk_no VARCHAR(30) NULL,
              jkk_risk_class DECIMAL(4,2) NOT NULL DEFAULT 0.24,
              tax_method VARCHAR(10) NOT NULL DEFAULT 'GROSS',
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query('ALTER TABLE users ADD CONSTRAINT fk_users_employee FOREIGN KEY (employee_id) REFERENCES employees(id)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE users DROP FOREIGN KEY fk_users_employee');

        foreach (['employees', 'positions', 'departments'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
