<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.1 — Identitas & ACL.
 * DDL ditulis eksplisit (bukan Forge) agar CHECK, DEFAULT (UUID()) dan FK sama persis dengan dokumen.
 * Penyesuaian MariaDB 10.11: collation mengikuti default database (utf8mb4_unicode_ci).
 */
class CreateIdentityAcl extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE roles (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              code VARCHAR(30) NOT NULL,
              name VARCHAR(100) NOT NULL,
              is_system BOOLEAN NOT NULL DEFAULT FALSE,
              PRIMARY KEY (id),
              UNIQUE KEY uq_roles_code (code)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE permissions (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              code VARCHAR(80) NOT NULL,
              menu VARCHAR(50) NOT NULL,
              action VARCHAR(30) NOT NULL,
              PRIMARY KEY (id),
              UNIQUE KEY uq_permissions_code (code)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE role_permissions (
              role_id CHAR(36) NOT NULL,
              permission_id CHAR(36) NOT NULL,
              scope VARCHAR(10) NOT NULL DEFAULT 'SELF',
              PRIMARY KEY (role_id, permission_id),
              CONSTRAINT ck_rp_scope CHECK (scope IN ('SELF','TEAM','ALL')),
              CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
              CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE users (
              id CHAR(36) NOT NULL DEFAULT (UUID()),
              employee_id CHAR(36) NULL,
              email VARCHAR(190) NULL,
              username VARCHAR(60) NOT NULL,
              password_hash VARCHAR(255) NOT NULL,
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
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach (['devices', 'users', 'role_permissions', 'permissions', 'roles'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
