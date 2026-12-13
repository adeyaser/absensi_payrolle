<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * database.md §2.6 (payroll_settings — dipakai juga untuk parameter absensi) & §2.7 (audit, notifikasi).
 * Tabel payroll lain dibuat di Fase 4 sesuai implementation-plan.md.
 */
class CreateSettingsAuditNotifications extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE payroll_settings (
              `key` VARCHAR(60) NOT NULL,
              value JSON NOT NULL,
              effective_from DATE NOT NULL,
              PRIMARY KEY (`key`, effective_from)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE audit_logs (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              actor_user_id CHAR(36) NULL,
              action VARCHAR(80) NOT NULL,
              entity VARCHAR(60) NOT NULL,
              entity_id VARCHAR(64) NULL,
              before_data JSON NULL,
              after_data JSON NULL,
              ip VARCHAR(45) NULL,
              user_agent VARCHAR(300) NULL,
              created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
              PRIMARY KEY (id),
              KEY idx_audit_entity (entity, entity_id),
              KEY idx_audit_actor (actor_user_id, created_at)
            ) ENGINE=InnoDB
            SQL);

        $this->db->query(<<<'SQL'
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
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'payroll_settings'] as $table) {
            $this->db->query("DROP TABLE IF EXISTS {$table}");
        }
    }
}
