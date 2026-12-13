<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.6 — Parameter regulasi (BPJS, PTKP, TER, Pasal 17), komponen gaji, periode & slip gaji.
 * Catatan: `payroll_settings` dan `overtime_records` sudah dibuat di migrasi sebelumnya.
 */
class CreatePayroll extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE bpjs_rates (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              program VARCHAR(5) NOT NULL,
              employer_pct DECIMAL(5,3) NOT NULL DEFAULT 0,
              employee_pct DECIMAL(5,3) NOT NULL DEFAULT 0,
              wage_cap DECIMAL(14,2) NULL,
              effective_from DATE NOT NULL,
              effective_to DATE NULL,
              legal_basis VARCHAR(300) NULL,
              PRIMARY KEY (id),
              KEY idx_bpjs_prog (program, effective_from),
              CONSTRAINT ck_bpjs_prog CHECK (program IN ('KES','JHT','JP','JKK','JKM'))
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE pph21_ptkp (
              status VARCHAR(5) NOT NULL,
              effective_from DATE NOT NULL,
              annual_amount DECIMAL(14,2) NOT NULL,
              ter_category CHAR(1) NOT NULL,
              PRIMARY KEY (status, effective_from),
              CONSTRAINT ck_ptkp_cat CHECK (ter_category IN ('A','B','C'))
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE pph21_ter_rates (
              id INT NOT NULL AUTO_INCREMENT,
              category CHAR(1) NOT NULL,
              gross_from DECIMAL(14,2) NOT NULL,
              gross_to DECIMAL(14,2) NULL,
              rate_pct DECIMAL(6,3) NOT NULL,
              effective_from DATE NOT NULL,
              PRIMARY KEY (id),
              KEY idx_ter_lookup (category, effective_from, gross_from),
              CONSTRAINT ck_ter_cat CHECK (category IN ('A','B','C'))
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE pph21_brackets (
              id INT NOT NULL AUTO_INCREMENT,
              lower_bound DECIMAL(16,2) NOT NULL,
              upper_bound DECIMAL(16,2) NULL,
              rate_pct DECIMAL(5,2) NOT NULL,
              effective_from DATE NOT NULL,
              PRIMARY KEY (id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE salary_components (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              code VARCHAR(40) NOT NULL,
              name VARCHAR(120) NOT NULL,
              type VARCHAR(10) NOT NULL,
              is_fixed BOOLEAN NOT NULL DEFAULT TRUE,
              is_taxable BOOLEAN NOT NULL DEFAULT TRUE,
              is_bpjs_base BOOLEAN NOT NULL DEFAULT FALSE,
              calc_method VARCHAR(20) NOT NULL DEFAULT 'FIXED',
              PRIMARY KEY (id),
              UNIQUE KEY uq_sc_code (code),
              CONSTRAINT ck_sc_type CHECK (type IN ('EARNING','DEDUCTION')),
              CONSTRAINT ck_sc_calc CHECK (calc_method IN ('FIXED','PER_ATTENDANCE_DAY','FORMULA'))
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE employee_salary (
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE payslips (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              period_id CHAR(36) NOT NULL,
              employee_id CHAR(36) NOT NULL,
              work_days INT NULL,
              present_days INT NULL,
              absent_days INT NULL,
              late_count INT NULL,
              leave_days DECIMAL(4,1) NULL,
              gross_income DECIMAL(14,2) NOT NULL,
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
              pph21_method VARCHAR(20) NULL,
              net_pay DECIMAL(14,2) NOT NULL,
              calc_snapshot JSON NOT NULL,
              status VARCHAR(15) NOT NULL DEFAULT 'DRAFT',
              PRIMARY KEY (id),
              UNIQUE KEY uq_payslip (period_id, employee_id),
              KEY idx_ps_emp (employee_id),
              CONSTRAINT fk_ps_period FOREIGN KEY (period_id) REFERENCES payroll_periods(id),
              CONSTRAINT fk_ps_emp FOREIGN KEY (employee_id) REFERENCES employees(id)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach ([
            'payslip_items', 'payslips', 'payroll_periods',
            'employee_salary', 'salary_components',
            'pph21_brackets', 'pph21_ter_rates', 'pph21_ptkp', 'bpjs_rates',
        ] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
