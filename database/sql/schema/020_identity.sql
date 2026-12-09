-- PMM schema 020 — Identity, access and configuration (inventory 6–16).
-- Source: Database Schema Document Final v1.0, "Identity, access and security".
-- None of these tables holds financial data.

-- 6. sessions — Laravel database session driver. user_id is a plain indexed column (no foreign key).
CREATE TABLE `sessions` (
  `id`            VARCHAR(255) NOT NULL,
  `user_id`       CHAR(26)     NULL,
  `ip_address`    VARCHAR(45)  NULL,
  `user_agent`    TEXT         NULL,
  `payload`       LONGTEXT     NOT NULL,
  `last_activity` INT          NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_sessions_user_id` (`user_id`),
  KEY `ix_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. roles — system roles super-admin, admin, regular-user; custom roles only of type regular (I-1, U-8).
CREATE TABLE `roles` (
  `id`          CHAR(26)     NOT NULL,
  `name`        VARCHAR(100) NOT NULL,
  `slug`        VARCHAR(100) NOT NULL,
  `user_type`   VARCHAR(30)  NOT NULL,
  `is_system`   TINYINT(1)   NOT NULL DEFAULT 0,
  `description` VARCHAR(255) NULL,
  `created_at`  DATETIME     NOT NULL,
  `updated_at`  DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. permissions — seeded from the Roles & Permissions Matrix; never edited in the interface.
--    admin_grantable (N-1) and admin_default (N-8). `key` is the approved column name (a MariaDB
--    keyword, so always quoted).
CREATE TABLE `permissions` (
  `id`              CHAR(26)     NOT NULL,
  `key`             VARCHAR(100) NOT NULL,
  `module`          VARCHAR(60)  NOT NULL,
  `action`          VARCHAR(30)  NOT NULL,
  `scope`           VARCHAR(10)  NOT NULL,
  `description`     VARCHAR(255) NOT NULL,
  `admin_grantable` TINYINT(1)   NOT NULL DEFAULT 0,
  `admin_default`   TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`      DATETIME     NOT NULL,
  `updated_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_key` (`key`),
  KEY `ix_permissions_scope_module` (`scope`, `module`),
  CONSTRAINT `ck_permissions_scope` CHECK (`scope` IN ('own', 'admin')),
  CONSTRAINT `ck_permissions_grantable_admin_only` CHECK (`admin_grantable` = 0 OR `scope` = 'admin'),
  CONSTRAINT `ck_permissions_default_needs_grantable` CHECK (`admin_default` = 0 OR (`scope` = 'admin' AND `admin_grantable` = 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. role_permissions
CREATE TABLE `role_permissions` (
  `role_id`       CHAR(26) NOT NULL,
  `permission_id` CHAR(26) NOT NULL,
  `created_at`    DATETIME NOT NULL,
  `updated_at`    DATETIME NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `ix_role_permissions_permission` (`permission_id`),
  CONSTRAINT `fk_role_permissions_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_role_permissions_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. users (USR, global). Exactly one Super Admin: unique index on the generated super_admin_marker (U-8).
--     seq/reference: see seq_users and trg_users_reference below.
CREATE SEQUENCE `seq_users` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE;

CREATE TABLE `users` (
  `id`                        CHAR(26)        NOT NULL,
  `seq`                       BIGINT UNSIGNED NOT NULL,
  `reference`                 VARCHAR(20)     NOT NULL,
  `user_type`                 VARCHAR(30)     NOT NULL DEFAULT 'regular',
  `super_admin_marker`        TINYINT AS (IF(`user_type` = 'super_admin', 1, NULL)) PERSISTENT,
  `role_id`                   CHAR(26)        NOT NULL,
  `full_name`                 VARCHAR(150)    NOT NULL,
  `email`                     VARCHAR(191)    NOT NULL,
  `email_verified_at`         DATETIME        NULL,
  `mobile`                    VARCHAR(20)     NULL,
  `mobile_verified_at`        DATETIME        NULL,
  `password`                  VARCHAR(255)    NOT NULL,
  `two_factor_enabled_at`     DATETIME        NULL,
  `two_factor_reset_required` TINYINT(1)      NOT NULL DEFAULT 0,
  `profile_photo_path`        VARCHAR(255)    NULL,
  `date_of_birth`             DATE            NULL,
  `gender`                    VARCHAR(30)     NULL,
  `address_line`              VARCHAR(255)    NULL,
  `city`                      VARCHAR(100)    NULL,
  `state`                     VARCHAR(100)    NULL,
  `country`                   VARCHAR(100)    NULL,
  `status`                    VARCHAR(30)     NOT NULL DEFAULT 'active',
  `failed_login_count`        SMALLINT        NOT NULL DEFAULT 0,
  `locked_until`              DATETIME        NULL,
  `last_login_at`             DATETIME        NULL,
  `remember_token`            VARCHAR(100)    NULL,
  `created_by`                CHAR(26)        NULL,
  `created_at`                DATETIME        NOT NULL,
  `updated_at`                DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_seq` (`seq`),
  UNIQUE KEY `uq_users_reference` (`reference`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_super_admin_marker` (`super_admin_marker`),
  KEY `ix_users_role` (`role_id`),
  KEY `ix_users_status` (`status`),
  KEY `ix_users_user_type` (`user_type`),
  KEY `ix_users_created_by` (`created_by`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_users_failed_login_count` CHECK (`failed_login_count` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER //
-- The USR- number comes from seq_users (never reused, safe under concurrency). seq and reference are
-- server-set and cannot be changed afterwards. (user_type immutability is enforced by the application
-- service, as approved; it is not a trigger, so the deferred N-4 / OM-02 procedure is not pre-empted.)
CREATE TRIGGER `trg_users_reference` BEFORE INSERT ON `users` FOR EACH ROW
BEGIN
  SET NEW.`seq` = NEXT VALUE FOR `seq_users`;
  SET NEW.`reference` = CONCAT('USR-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
END//

CREATE TRIGGER `trg_users_immutable` BEFORE UPDATE ON `users` FOR EACH ROW
BEGIN
  IF NEW.`seq` <> OLD.`seq` OR NEW.`reference` <> OLD.`reference` THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'users.seq and users.reference cannot be changed';
  END IF;
END//
DELIMITER ;

-- 11. user_settings — one row per user; user_id is the primary key. Email defaults ON for every
--     account type (U-2, N-6); dashboard notifications are always on and have no column (D-12).
CREATE TABLE `user_settings` (
  `user_id`               CHAR(26)    NOT NULL,
  `timezone`              VARCHAR(64) NOT NULL,
  `language`              VARCHAR(10) NOT NULL DEFAULT 'en',
  `date_format`           VARCHAR(20) NOT NULL DEFAULT 'd M Y',
  `fy_start_month`        TINYINT     NOT NULL DEFAULT 4,
  `reminder_lead_days`    TINYINT     NULL,
  `overdue_repeat_days`   TINYINT     NULL,
  `email_budget_alerts`   TINYINT(1)  NOT NULL DEFAULT 1,
  `email_goal_achieved`   TINYINT(1)  NOT NULL DEFAULT 1,
  `dashboard_preferences` JSON        NULL,
  `created_by`            CHAR(26)    NULL,
  `updated_by`            CHAR(26)    NULL,
  `created_at`            DATETIME    NOT NULL,
  `updated_at`            DATETIME    NOT NULL,
  PRIMARY KEY (`user_id`),
  KEY `ix_user_settings_created_by` (`created_by`),
  KEY `ix_user_settings_updated_by` (`updated_by`),
  CONSTRAINT `fk_user_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_user_settings_fy_start_month` CHECK (`fy_start_month` BETWEEN 1 AND 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. password_reset_tokens — Laravel standard; token is stored hashed; expires after 60 minutes.
CREATE TABLE `password_reset_tokens` (
  `email`      VARCHAR(191) NOT NULL,
  `token`      VARCHAR(255) NOT NULL,
  `created_at` DATETIME     NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. email_change_requests — D-01 self-service only; hash of the token only; deleted 30 days after
--     retention_from (N-7).
CREATE TABLE `email_change_requests` (
  `id`             CHAR(26)     NOT NULL,
  `user_id`        CHAR(26)     NOT NULL,
  `new_email`      VARCHAR(191) NOT NULL,
  `token_hash`     CHAR(64)     NOT NULL,
  `requested_by`   CHAR(26)     NOT NULL,
  `expires_at`     DATETIME     NOT NULL,
  `verified_at`    DATETIME     NULL,
  `cancelled_at`   DATETIME     NULL,
  `retention_from` DATETIME AS (COALESCE(`verified_at`, `cancelled_at`, `expires_at`)) PERSISTENT,
  `created_by`     CHAR(26)     NULL,
  `updated_by`     CHAR(26)     NULL,
  `created_at`     DATETIME     NOT NULL,
  `updated_at`     DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_change_requests_id_user` (`id`, `user_id`),
  KEY `ix_email_change_requests_user` (`user_id`),
  KEY `ix_email_change_requests_retention` (`retention_from`),
  KEY `ix_email_change_requests_requested_by` (`requested_by`),
  KEY `ix_email_change_requests_created_by` (`created_by`),
  KEY `ix_email_change_requests_updated_by` (`updated_by`),
  CONSTRAINT `fk_email_change_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. user_devices — a new device triggers a security email.
CREATE TABLE `user_devices` (
  `id`            CHAR(26)     NOT NULL,
  `user_id`       CHAR(26)     NOT NULL,
  `device_hash`   CHAR(64)     NOT NULL,
  `browser`       VARCHAR(100) NULL,
  `platform`      VARCHAR(100) NULL,
  `first_seen_at` DATETIME     NOT NULL,
  `last_seen_at`  DATETIME     NOT NULL,
  `last_ip`       VARCHAR(45)  NULL,
  `revoked_at`    DATETIME     NULL,
  `created_by`    CHAR(26)     NULL,
  `updated_by`    CHAR(26)     NULL,
  `created_at`    DATETIME     NOT NULL,
  `updated_at`    DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_devices_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_user_devices_user_device` (`user_id`, `device_hash`),
  KEY `ix_user_devices_created_by` (`created_by`),
  KEY `ix_user_devices_updated_by` (`updated_by`),
  CONSTRAINT `fk_user_devices_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. reference_sequences — per-user display numbers (R-1, U-9). scope_key is a user ULID (or
--     'global'); last_number only ever increases. Allocation: procedure pmm_next_reference (file 120).
CREATE TABLE `reference_sequences` (
  `id`          CHAR(26)        NOT NULL,
  `scope_key`   VARCHAR(26)     NOT NULL,
  `prefix`      VARCHAR(5)      NOT NULL,
  `last_number` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`  DATETIME        NOT NULL,
  `updated_at`  DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reference_sequences_scope_prefix` (`scope_key`, `prefix`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER //
CREATE TRIGGER `trg_reference_sequences_never_decrease` BEFORE UPDATE ON `reference_sequences` FOR EACH ROW
BEGIN
  IF NEW.`last_number` < OLD.`last_number` OR NEW.`scope_key` <> OLD.`scope_key` OR NEW.`prefix` <> OLD.`prefix` THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reference_sequences.last_number can only increase (U-9)';
  END IF;
END//
DELIMITER ;

-- 16. application_settings — key-value configuration managed by the Super Admin; changes audited.
CREATE TABLE `application_settings` (
  `key`        VARCHAR(100) NOT NULL,
  `value`      JSON         NOT NULL,
  `updated_by` CHAR(26)     NULL,
  `updated_at` DATETIME     NOT NULL,
  PRIMARY KEY (`key`),
  KEY `ix_application_settings_updated_by` (`updated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
