-- PMM schema 030 — Logs (inventory 17–19). Class D: append-only; UPDATE and DELETE are rejected by the
-- protection triggers in file 100. Every *_id column is a plain indexed column with no foreign key, so
-- history survives deletion of what it describes. No password, one-time code, token or full card number
-- is ever stored.

-- 17. login_histories — kept 2 years (D-02, I-5).
CREATE TABLE `login_histories` (
  `id`              CHAR(26)     NOT NULL,
  `user_id`         CHAR(26)     NULL,
  `email_attempted` VARCHAR(191) NULL,
  `event`           VARCHAR(30)  NOT NULL,
  `ip_address`      VARCHAR(45)  NULL,
  `user_agent`      VARCHAR(255) NULL,
  `device_id`       CHAR(26)     NULL,
  `created_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_login_histories_user_created` (`user_id`, `created_at`),
  KEY `ix_login_histories_ip_created` (`ip_address`, `created_at`),
  KEY `ix_login_histories_created` (`created_at`),
  KEY `ix_login_histories_device` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. activity_logs (ACT, global) — kept 5 years (D-02).
CREATE SEQUENCE `seq_activity_logs` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE;

CREATE TABLE `activity_logs` (
  `id`               CHAR(26)        NOT NULL,
  `seq`              BIGINT UNSIGNED NOT NULL,
  `reference`        VARCHAR(20)     NOT NULL,
  `user_id`          CHAR(26)        NOT NULL,
  `actor_id`         CHAR(26)        NULL,
  `event_type`       VARCHAR(60)     NOT NULL,
  `module`           VARCHAR(60)     NOT NULL,
  `record_type`      VARCHAR(60)     NULL,
  `record_id`        CHAR(26)        NULL,
  `record_reference` VARCHAR(20)     NULL,
  `description`      VARCHAR(255)    NOT NULL,
  `changes`          JSON            NULL,
  `safe_reference`   VARCHAR(60)     NULL,
  `is_admin_visible` TINYINT(1)      NOT NULL DEFAULT 0,
  `ip_address`       VARCHAR(45)     NULL,
  `user_agent`       VARCHAR(255)    NULL,
  `result`           VARCHAR(30)     NOT NULL,
  `created_at`       DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_activity_logs_seq` (`seq`),
  UNIQUE KEY `uq_activity_logs_reference` (`reference`),
  KEY `ix_activity_logs_user_created` (`user_id`, `created_at`),
  KEY `ix_activity_logs_user_event_created` (`user_id`, `event_type`, `created_at`),
  KEY `ix_activity_logs_admin_visible_created` (`is_admin_visible`, `created_at`),
  KEY `ix_activity_logs_created` (`created_at`),
  KEY `ix_activity_logs_actor` (`actor_id`),
  KEY `ix_activity_logs_record` (`record_type`, `record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. audit_logs (AUD, global) — the protected system record; kept 8 years (D-02). metadata holds
--     non-financial context only.
CREATE SEQUENCE `seq_audit_logs` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE;

CREATE TABLE `audit_logs` (
  `id`               CHAR(26)        NOT NULL,
  `seq`              BIGINT UNSIGNED NOT NULL,
  `reference`        VARCHAR(20)     NOT NULL,
  `actor_id`         CHAR(26)        NULL,
  `actor_type`       VARCHAR(30)     NOT NULL,
  `event`            VARCHAR(60)     NOT NULL,
  `module`           VARCHAR(60)     NULL,
  `subject_user_id`  CHAR(26)        NULL,
  `record_type`      VARCHAR(60)     NULL,
  `record_reference` VARCHAR(20)     NULL,
  `metadata`         JSON            NULL,
  `ip_address`       VARCHAR(45)     NULL,
  `created_at`       DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_logs_seq` (`seq`),
  UNIQUE KEY `uq_audit_logs_reference` (`reference`),
  KEY `ix_audit_logs_created` (`created_at`),
  KEY `ix_audit_logs_subject_created` (`subject_user_id`, `created_at`),
  KEY `ix_audit_logs_actor` (`actor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER //
CREATE TRIGGER `trg_activity_logs_reference` BEFORE INSERT ON `activity_logs` FOR EACH ROW
BEGIN
  SET NEW.`seq` = NEXT VALUE FOR `seq_activity_logs`;
  SET NEW.`reference` = CONCAT('ACT-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
END//

CREATE TRIGGER `trg_audit_logs_reference` BEFORE INSERT ON `audit_logs` FOR EACH ROW
BEGIN
  SET NEW.`seq` = NEXT VALUE FOR `seq_audit_logs`;
  SET NEW.`reference` = CONCAT('AUD-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
END//
DELIMITER ;
