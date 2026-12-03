<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSmsDispatchAttempts extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE sms_outbox MODIFY status ENUM('queued','sent','failed','skipped','unconfirmed') NOT NULL DEFAULT 'queued'");
        // MySQL DDL can survive a failed migration before its history is recorded.
        $this->db->query("CREATE TABLE IF NOT EXISTS sms_dispatch_attempts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            sms_outbox_id BIGINT UNSIGNED NOT NULL,
            attempted_at DATETIME NOT NULL,
            outcome VARCHAR(20) NOT NULL,
            api_attempted TINYINT(1) NOT NULL DEFAULT 0,
            http_status SMALLINT UNSIGNED NULL,
            provider_message_id VARCHAR(64) NULL,
            error_reason VARCHAR(255) NULL,
            KEY idx_sms_attempt_outcome_date (outcome, attempted_at),
            KEY idx_sms_attempt_date (attempted_at),
            KEY idx_sms_attempt_message (sms_outbox_id),
            CONSTRAINT fk_sms_attempt_outbox FOREIGN KEY (sms_outbox_id) REFERENCES sms_outbox(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        // Never requeue ambiguous submissions during rollback.
        $this->db->table('sms_outbox')->where('status', 'unconfirmed')->update(['status' => 'failed']);
        $this->db->query("ALTER TABLE sms_outbox MODIFY status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued'");
        $this->forge->dropTable('sms_dispatch_attempts', true);
    }
}
