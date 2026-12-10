<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration order step 3 — protection triggers on the 7 class D tables (append-only history; redaction only
 * through the redaction procedures, deletion only by the retention / user-deletion jobs) and the
 * admin_permission_grants integrity triggers (N-1). Source: database/sql/schema/100_triggers.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Re-runnable: a database wiped by migrate:fresh may still hold routines and views.
        DB::statement('DROP TRIGGER IF EXISTS `trg_audit_logs_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_audit_logs_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_activity_logs_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_activity_logs_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_transaction_corrections_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_transaction_corrections_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_snapshot_revisions_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_snapshot_revisions_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_login_histories_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_login_histories_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_reminder_dispatches_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_reminder_dispatches_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_notification_dispatches_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_notification_dispatches_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_admin_permission_grants_insert`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_admin_permission_grants_update`');
        DB::statement('DROP PROCEDURE IF EXISTS `pmm_assert_admin_grant`');

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE `pmm_assert_admin_grant`(IN p_user_id CHAR(26), IN p_permission_id CHAR(26))
            BEGIN
              DECLARE v_type VARCHAR(30);
              DECLARE v_ok INT;
              SELECT `user_type` INTO v_type FROM `users` WHERE `id` = p_user_id;
              IF v_type IS NULL OR v_type <> 'admin' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrative grants can be given only to Admin accounts (N-1)';
              END IF;
              SELECT COUNT(*) INTO v_ok FROM `permissions` WHERE `id` = p_permission_id AND `scope` = 'admin' AND `admin_grantable` = 1;
              IF v_ok = 0 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only grantable admin-scope permissions can be granted; reserved keys never (N-1)';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_audit_logs_protect_update` BEFORE UPDATE ON `audit_logs` FOR EACH ROW
            BEGIN
              SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only (class D) and has no redactable column';
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_audit_logs_protect_delete` BEFORE DELETE ON `audit_logs` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_activity_logs_protect_update` BEFORE UPDATE ON `activity_logs` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'redact' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs is append-only (class D)';
              END IF;
              IF NOT (NEW.`id` <=> OLD.`id`)
                   OR NOT (NEW.`seq` <=> OLD.`seq`)
                   OR NOT (NEW.`reference` <=> OLD.`reference`)
                   OR NOT (NEW.`user_id` <=> OLD.`user_id`)
                   OR NOT (NEW.`actor_id` <=> OLD.`actor_id`)
                   OR NOT (NEW.`event_type` <=> OLD.`event_type`)
                   OR NOT (NEW.`module` <=> OLD.`module`)
                   OR NOT (NEW.`record_type` <=> OLD.`record_type`)
                   OR NOT (NEW.`record_reference` <=> OLD.`record_reference`)
                   OR NOT (NEW.`description` <=> OLD.`description`)
                   OR NOT (NEW.`safe_reference` <=> OLD.`safe_reference`)
                   OR NOT (NEW.`is_admin_visible` <=> OLD.`is_admin_visible`)
                   OR NOT (NEW.`result` <=> OLD.`result`)
                   OR NOT (NEW.`created_at` <=> OLD.`created_at`) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of activity_logs may only clear its redactable columns';
              END IF;
              IF NOT (NEW.`changes` <=> OLD.`changes` OR NEW.`changes` IS NULL)
                   OR NOT (NEW.`record_id` <=> OLD.`record_id` OR NEW.`record_id` IS NULL)
                   OR NOT (NEW.`ip_address` <=> OLD.`ip_address` OR NEW.`ip_address` IS NULL)
                   OR NOT (NEW.`user_agent` <=> OLD.`user_agent` OR NEW.`user_agent` IS NULL) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of activity_logs may only clear values, never change them';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_activity_logs_protect_delete` BEFORE DELETE ON `activity_logs` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_logs rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_transaction_corrections_protect_update` BEFORE UPDATE ON `transaction_corrections` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'redact' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'transaction_corrections is append-only (class D)';
              END IF;
              IF NOT (NEW.`id` <=> OLD.`id`)
                   OR NOT (NEW.`user_id` <=> OLD.`user_id`)
                   OR NOT (NEW.`transaction_reference` <=> OLD.`transaction_reference`)
                   OR NOT (NEW.`action` <=> OLD.`action`)
                   OR NOT (NEW.`actor_id` <=> OLD.`actor_id`)
                   OR NOT (NEW.`created_at` <=> OLD.`created_at`) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of transaction_corrections may only clear its redactable columns';
              END IF;
              IF NOT (NEW.`transaction_id` <=> OLD.`transaction_id` OR NEW.`transaction_id` IS NULL)
                   OR NOT (NEW.`changed_fields` <=> OLD.`changed_fields` OR NEW.`changed_fields` IS NULL)
                   OR NOT (NEW.`old_values` <=> OLD.`old_values` OR NEW.`old_values` IS NULL)
                   OR NOT (NEW.`new_values` <=> OLD.`new_values` OR NEW.`new_values` IS NULL) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of transaction_corrections may only clear values, never change them';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_transaction_corrections_protect_delete` BEFORE DELETE ON `transaction_corrections` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'transaction_corrections rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_snapshot_revisions_protect_update` BEFORE UPDATE ON `snapshot_revisions` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'redact' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'snapshot_revisions is append-only (class D)';
              END IF;
              IF NOT (NEW.`id` <=> OLD.`id`)
                   OR NOT (NEW.`user_id` <=> OLD.`user_id`)
                   OR NOT (NEW.`snapshot_id` <=> OLD.`snapshot_id`)
                   OR NOT (NEW.`from_version` <=> OLD.`from_version`)
                   OR NOT (NEW.`to_version` <=> OLD.`to_version`)
                   OR NOT (NEW.`reason` <=> OLD.`reason`)
                   OR NOT (NEW.`recalculated_by` <=> OLD.`recalculated_by`)
                   OR NOT (NEW.`created_at` <=> OLD.`created_at`) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of snapshot_revisions may only clear its redactable columns';
              END IF;
              IF NOT (NEW.`previous_figures` <=> OLD.`previous_figures` OR NEW.`previous_figures` = '{}') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of snapshot_revisions may only clear values, never change them';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_snapshot_revisions_protect_delete` BEFORE DELETE ON `snapshot_revisions` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'snapshot_revisions rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_login_histories_protect_update` BEFORE UPDATE ON `login_histories` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'redact' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'login_histories is append-only (class D)';
              END IF;
              IF NOT (NEW.`id` <=> OLD.`id`)
                   OR NOT (NEW.`user_id` <=> OLD.`user_id`)
                   OR NOT (NEW.`event` <=> OLD.`event`)
                   OR NOT (NEW.`device_id` <=> OLD.`device_id`)
                   OR NOT (NEW.`created_at` <=> OLD.`created_at`) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of login_histories may only clear its redactable columns';
              END IF;
              IF NOT (NEW.`email_attempted` <=> OLD.`email_attempted` OR NEW.`email_attempted` IS NULL)
                   OR NOT (NEW.`ip_address` <=> OLD.`ip_address` OR NEW.`ip_address` IS NULL)
                   OR NOT (NEW.`user_agent` <=> OLD.`user_agent` OR NEW.`user_agent` IS NULL) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Redaction of login_histories may only clear values, never change them';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_login_histories_protect_delete` BEFORE DELETE ON `login_histories` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'login_histories rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_reminder_dispatches_protect_update` BEFORE UPDATE ON `reminder_dispatches` FOR EACH ROW
            BEGIN
              SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reminder_dispatches is append-only (class D) and has no redactable column';
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_reminder_dispatches_protect_delete` BEFORE DELETE ON `reminder_dispatches` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reminder_dispatches rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_notification_dispatches_protect_update` BEFORE UPDATE ON `notification_dispatches` FOR EACH ROW
            BEGIN
              SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'notification_dispatches is append-only (class D) and has no redactable column';
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_notification_dispatches_protect_delete` BEFORE DELETE ON `notification_dispatches` FOR EACH ROW
            BEGIN
              IF COALESCE(@pmm_protected_history, '') <> 'purge' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'notification_dispatches rows are deleted only by the retention or user-deletion job';
              END IF;
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_admin_permission_grants_insert` BEFORE INSERT ON `admin_permission_grants` FOR EACH ROW
            BEGIN
              CALL `pmm_assert_admin_grant`(NEW.`user_id`, NEW.`permission_id`);
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_admin_permission_grants_update` BEFORE UPDATE ON `admin_permission_grants` FOR EACH ROW
            BEGIN
              CALL `pmm_assert_admin_grant`(NEW.`user_id`, NEW.`permission_id`);
            END
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS `trg_audit_logs_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_audit_logs_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_activity_logs_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_activity_logs_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_transaction_corrections_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_transaction_corrections_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_snapshot_revisions_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_snapshot_revisions_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_login_histories_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_login_histories_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_reminder_dispatches_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_reminder_dispatches_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_notification_dispatches_protect_update`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_notification_dispatches_protect_delete`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_admin_permission_grants_insert`');
        DB::statement('DROP TRIGGER IF EXISTS `trg_admin_permission_grants_update`');
        DB::statement('DROP PROCEDURE IF EXISTS `pmm_assert_admin_grant`');
    }
};
