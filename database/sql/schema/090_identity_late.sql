-- PMM schema 090 — Tables 61–64, created after tables 1–60 (Migration order step 2).

-- 61. mobile_change_requests — D-01 self-service only; the confirmation link goes to the registered email.
--     Hash only. Deleted 30 days after retention_from (N-7).
CREATE TABLE `mobile_change_requests` (
  `id`             CHAR(26)    NOT NULL,
  `user_id`        CHAR(26)    NOT NULL,
  `new_mobile`     VARCHAR(20) NOT NULL,
  `token_hash`     CHAR(64)    NOT NULL,
  `requested_by`   CHAR(26)    NOT NULL,
  `expires_at`     DATETIME    NOT NULL,
  `verified_at`    DATETIME    NULL,
  `cancelled_at`   DATETIME    NULL,
  `retention_from` DATETIME AS (COALESCE(`verified_at`, `cancelled_at`, `expires_at`)) PERSISTENT,
  `created_by`     CHAR(26)    NULL,
  `updated_by`     CHAR(26)    NULL,
  `created_at`     DATETIME    NOT NULL,
  `updated_at`     DATETIME    NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mobile_change_requests_id_user` (`id`, `user_id`),
  KEY `ix_mobile_change_requests_created_by` (`created_by`),
  KEY `ix_mobile_change_requests_updated_by` (`updated_by`),
  KEY `ix_mobile_change_requests_retention` (`retention_from`),
  KEY `ix_mobile_change_requests_requested_by` (`requested_by`),
  CONSTRAINT `fk_mobile_change_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 62. email_otp_challenges — R-4, U-3, N-5, N-9: email one-time codes. Only an HMAC-SHA256 of the code is
--     stored. Five wrong attempts invalidate the code; the account is not locked. Deleted 30 days after
--     retention_from (N-7).
CREATE TABLE `email_otp_challenges` (
  `id`                 CHAR(26)    NOT NULL,
  `user_id`            CHAR(26)    NOT NULL,
  `purpose`            VARCHAR(30) NOT NULL,
  `code_hash`          CHAR(64)    NOT NULL,
  `expires_at`         DATETIME    NOT NULL,
  `attempts`           SMALLINT    NOT NULL DEFAULT 0,
  `consumed_at`        DATETIME    NULL,
  `invalidated_at`     DATETIME    NULL,
  `invalidated_reason` VARCHAR(30) NULL,
  `retention_from`     DATETIME AS (COALESCE(`consumed_at`, `invalidated_at`, `expires_at`)) PERSISTENT,
  `created_by`         CHAR(26)    NULL,
  `updated_by`         CHAR(26)    NULL,
  `created_at`         DATETIME    NOT NULL,
  `updated_at`         DATETIME    NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_otp_challenges_id_user` (`id`, `user_id`),
  KEY `ix_email_otp_challenges_created_by` (`created_by`),
  KEY `ix_email_otp_challenges_updated_by` (`updated_by`),
  KEY `ix_email_otp_challenges_resend` (`user_id`, `purpose`, `created_at`),
  KEY `ix_email_otp_challenges_retention` (`retention_from`),
  CONSTRAINT `fk_email_otp_challenges_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_email_otp_challenges_attempts` CHECK (`attempts` >= 0),
  CONSTRAINT `ck_email_otp_challenges_invalidation_pair` CHECK ((`invalidated_at` IS NULL) = (`invalidated_reason` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 63. notification_dispatches — class D; one row per non-reminder notification delivery on one channel.
--     Never stores amounts, titles, bodies, addresses, codes, tokens or secrets. Deleted 1 year after
--     created_at (U-4).
CREATE TABLE `notification_dispatches` (
  `id`                CHAR(26)    NOT NULL,
  `user_id`           CHAR(26)    NOT NULL,
  `notification_type` VARCHAR(60) NOT NULL,
  `channel`           VARCHAR(10) NOT NULL,
  `recipient_role`    VARCHAR(20) NULL,
  `notification_id`   CHAR(36)    NULL,
  `subject_type`      VARCHAR(60) NULL,
  `subject_reference` VARCHAR(20) NULL,
  `status`            VARCHAR(20) NOT NULL,
  `failure_code`      VARCHAR(60) NULL,
  `dispatched_at`     DATETIME    NULL,
  `created_at`        DATETIME    NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_notification_dispatches_user_created` (`user_id`, `created_at`),
  KEY `ix_notification_dispatches_created` (`created_at`),
  KEY `ix_notification_dispatches_sent_check` (`notification_type`, `subject_reference`, `channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 64. admin_permission_grants — N-1, N-8: administrative permissions the Super Admin grants to each Admin.
--     Only admin users; only admin-scope keys marked grantable (trigger below). Every change is audited by
--     the grant service.
CREATE TABLE `admin_permission_grants` (
  `user_id`       CHAR(26) NOT NULL,
  `permission_id` CHAR(26) NOT NULL,
  `granted_by`    CHAR(26) NOT NULL,
  `granted_at`    DATETIME NOT NULL,
  PRIMARY KEY (`user_id`, `permission_id`),
  KEY `ix_admin_permission_grants_permission` (`permission_id`),
  KEY `ix_admin_permission_grants_granted_by` (`granted_by`),
  CONSTRAINT `fk_admin_permission_grants_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_admin_permission_grants_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
