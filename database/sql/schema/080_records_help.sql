-- PMM schema 080 — Notes, attachments, reminders, notifications, exports, Help Center (inventory 49–60).
-- Help tables are application content managed by the Super Admin: no user_id, no deleted_at, never deleted (A1-11).

-- 49. note_categories — note folders.
CREATE TABLE `note_categories` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `name`              VARCHAR(100) NOT NULL,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  `deleted_at`        DATETIME     NULL,
  `deleted_by`        CHAR(26)     NULL,
  `deletion_batch_id` CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_note_categories_id_user` (`id`, `user_id`),
  KEY `ix_note_categories_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_note_categories_deletion_batch` (`deletion_batch_id`),
  KEY `ix_note_categories_deleted_by` (`deleted_by`),
  KEY `ix_note_categories_created_by` (`created_by`),
  KEY `ix_note_categories_updated_by` (`updated_by`),
  CONSTRAINT `fk_note_categories_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 50. notes — (NTE) private notes (MRD Part 20); body_html cleaned on save.
CREATE TABLE `notes` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `reference`         VARCHAR(20)  NOT NULL,
  `title`             VARCHAR(200) NOT NULL,
  `body_html`         MEDIUMTEXT   NOT NULL,
  `body_text`         MEDIUMTEXT   NOT NULL,
  `note_category_id`  CHAR(26)     NULL,
  `is_pinned`         TINYINT(1)   NOT NULL DEFAULT 0,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  `deleted_at`        DATETIME     NULL,
  `deleted_by`        CHAR(26)     NULL,
  `deletion_batch_id` CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notes_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_notes_user_reference` (`user_id`, `reference`),
  KEY `ix_notes_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_notes_deletion_batch` (`deletion_batch_id`),
  KEY `ix_notes_deleted_by` (`deleted_by`),
  KEY `ix_notes_created_by` (`created_by`),
  KEY `ix_notes_updated_by` (`updated_by`),
  FULLTEXT KEY `ft_notes_title_body` (`title`, `body_text`),
  CONSTRAINT `fk_notes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_notes_note_category` FOREIGN KEY (`note_category_id`, `user_id`) REFERENCES `note_categories` (`id`, `user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 51. note_links — class B; polymorphic links; target ownership checked by the service.
CREATE TABLE `note_links` (
  `id`                CHAR(26)    NOT NULL,
  `user_id`           CHAR(26)    NOT NULL,
  `note_id`           CHAR(26)    NOT NULL,
  `linkable_type`     VARCHAR(30) NOT NULL,
  `linkable_id`       CHAR(26)    NOT NULL,
  `created_by`        CHAR(26)    NULL,
  `updated_by`        CHAR(26)    NULL,
  `created_at`        DATETIME    NOT NULL,
  `updated_at`        DATETIME    NOT NULL,
  `deleted_at`        DATETIME    NULL,
  `deleted_by`        CHAR(26)    NULL,
  `deletion_batch_id` CHAR(26)    NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_note_links_id_user` (`id`, `user_id`),
  KEY `ix_note_links_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_note_links_deletion_batch` (`deletion_batch_id`),
  KEY `ix_note_links_deleted_by` (`deleted_by`),
  KEY `ix_note_links_created_by` (`created_by`),
  KEY `ix_note_links_updated_by` (`updated_by`),
  UNIQUE KEY `uq_note_links_target` (`note_id`, `linkable_type`, `linkable_id`),
  KEY `ix_note_links_linkable` (`linkable_type`, `linkable_id`),
  CONSTRAINT `fk_note_links_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_note_links_note` FOREIGN KEY (`note_id`, `user_id`) REFERENCES `notes` (`id`, `user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 52. attachments — (ATT) files on a private disk, served only through an ownership-checked route;
--     standalone financial documents have no attachable target.
CREATE TABLE `attachments` (
  `id`                    CHAR(26)     NOT NULL,
  `user_id`               CHAR(26)     NOT NULL,
  `reference`             VARCHAR(20)  NOT NULL,
  `attachable_type`       VARCHAR(30)  NULL,
  `attachable_id`         CHAR(26)     NULL,
  `is_financial_document` TINYINT(1)   NOT NULL DEFAULT 0,
  `document_type`         VARCHAR(30)  NULL,
  `title`                 VARCHAR(200) NOT NULL,
  `original_filename`     VARCHAR(255) NOT NULL,
  `storage_path`          VARCHAR(255) NOT NULL,
  `mime_type`             VARCHAR(100) NOT NULL,
  `size_bytes`            INT UNSIGNED NOT NULL,
  `sha256`                CHAR(64)     NOT NULL,
  `document_date`         DATE         NULL,
  `created_by`            CHAR(26)     NULL,
  `updated_by`            CHAR(26)     NULL,
  `created_at`            DATETIME     NOT NULL,
  `updated_at`            DATETIME     NOT NULL,
  `deleted_at`            DATETIME     NULL,
  `deleted_by`            CHAR(26)     NULL,
  `deletion_batch_id`     CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attachments_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_attachments_user_reference` (`user_id`, `reference`),
  KEY `ix_attachments_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_attachments_deletion_batch` (`deletion_batch_id`),
  KEY `ix_attachments_deleted_by` (`deleted_by`),
  KEY `ix_attachments_created_by` (`created_by`),
  KEY `ix_attachments_updated_by` (`updated_by`),
  KEY `ix_attachments_attachable` (`attachable_type`, `attachable_id`),
  KEY `ix_attachments_user_library` (`user_id`, `is_financial_document`),
  CONSTRAINT `fk_attachments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_attachments_target_pair` CHECK ((`attachable_type` IS NULL) = (`attachable_id` IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 53. reminders — (REM) payment and custom reminders with overdue escalation (A1-07, I-8). Timing NULL =
--     inherit: reminder > user setting > system default (D-14).
CREATE TABLE `reminders` (
  `id`                      CHAR(26)      NOT NULL,
  `user_id`                 CHAR(26)      NOT NULL,
  `reference`               VARCHAR(20)   NOT NULL,
  `emi_installment_id`      CHAR(26)      NULL,
  `subscription_charge_id`  CHAR(26)      NULL,
  `loan_id`                 CHAR(26)      NULL,
  `card_id`                 CHAR(26)      NULL,
  `recurring_occurrence_id` CHAR(26)      NULL,
  `title`                   VARCHAR(200)  NOT NULL,
  `amount_due`              DECIMAL(15,2) NULL,
  `due_date`                DATE          NOT NULL,
  `lead_days`               TINYINT       NULL,
  `overdue_repeat_days`     TINYINT       NULL,
  `next_send_at`            DATETIME      NULL,
  `status`                  VARCHAR(30)   NOT NULL,
  `completed_at`            DATETIME      NULL,
  `created_by`              CHAR(26)      NULL,
  `updated_by`              CHAR(26)      NULL,
  `created_at`              DATETIME      NOT NULL,
  `updated_at`              DATETIME      NOT NULL,
  `deleted_at`              DATETIME      NULL,
  `deleted_by`              CHAR(26)      NULL,
  `deletion_batch_id`       CHAR(26)      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reminders_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_reminders_user_reference` (`user_id`, `reference`),
  KEY `ix_reminders_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_reminders_deletion_batch` (`deletion_batch_id`),
  KEY `ix_reminders_deleted_by` (`deleted_by`),
  KEY `ix_reminders_created_by` (`created_by`),
  KEY `ix_reminders_updated_by` (`updated_by`),
  KEY `ix_reminders_status_next_send` (`status`, `next_send_at`),
  CONSTRAINT `fk_reminders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_reminders_emi_installment` FOREIGN KEY (`emi_installment_id`, `user_id`) REFERENCES `emi_installments` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_reminders_subscription_charge` FOREIGN KEY (`subscription_charge_id`, `user_id`) REFERENCES `subscription_charges` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_reminders_loan` FOREIGN KEY (`loan_id`, `user_id`) REFERENCES `loans` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_reminders_card` FOREIGN KEY (`card_id`, `user_id`) REFERENCES `cards` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_reminders_recurring_occurrence` FOREIGN KEY (`recurring_occurrence_id`, `user_id`) REFERENCES `recurring_occurrences` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_reminders_at_most_one_source` CHECK ((`emi_installment_id` IS NOT NULL) + (`subscription_charge_id` IS NOT NULL) + (`loan_id` IS NOT NULL) + (`card_id` IS NOT NULL) + (`recurring_occurrence_id` IS NOT NULL) <= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 54. reminder_dispatches — class D; one delivery of one reminder stage on one channel; no amount, title or
--     body. Deleted 1 year after sent_at (U-4).
CREATE TABLE `reminder_dispatches` (
  `id`          CHAR(26)    NOT NULL,
  `user_id`     CHAR(26)    NOT NULL,
  `reminder_id` CHAR(26)    NOT NULL,
  `stage`       VARCHAR(30) NOT NULL,
  `channel`     VARCHAR(30) NOT NULL,
  `sent_on`     DATE        NOT NULL,
  `sent_at`     DATETIME    NOT NULL,
  `result`      VARCHAR(30) NOT NULL,
  `created_at`  DATETIME    NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reminder_dispatches_once_per_day` (`reminder_id`, `stage`, `channel`, `sent_on`),
  KEY `ix_reminder_dispatches_sent_at` (`sent_at`),
  KEY `ix_reminder_dispatches_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 55. notifications — class C; Laravel database notifications (Dashboard Notifications). data holds a
--     template key and the subject reference only. Read rows deleted 90 days after read_at (U-4).
CREATE TABLE `notifications` (
  `id`              CHAR(26)     NOT NULL,
  `type`            VARCHAR(255) NOT NULL,
  `notifiable_type` VARCHAR(255) NOT NULL,
  `notifiable_id`   CHAR(26)     NOT NULL,
  `data`            JSON         NOT NULL,
  `read_at`         DATETIME     NULL,
  `created_at`      DATETIME     NOT NULL,
  `updated_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_notifications_notifiable` (`notifiable_type`, `notifiable_id`),
  KEY `ix_notifications_notifiable_read` (`notifiable_id`, `read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 56. exports — class C; background exports (R-8); available exactly 24 hours from ready_at (U-5).
CREATE TABLE `exports` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `module`            VARCHAR(60)  NOT NULL,
  `report_type`       VARCHAR(60)  NOT NULL,
  `parameters`        JSON         NOT NULL,
  `format`            VARCHAR(10)  NOT NULL,
  `status`            VARCHAR(30)  NOT NULL,
  `ready_at`          DATETIME     NULL,
  `storage_path`      VARCHAR(255) NULL,
  `size_bytes`        INT UNSIGNED NULL,
  `expires_at`        DATETIME     NULL,
  `downloaded_at`     DATETIME     NULL,
  `ready_notified_at` DATETIME     NULL,
  `file_deleted_at`   DATETIME     NULL,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exports_id_user` (`id`, `user_id`),
  KEY `ix_exports_created_by` (`created_by`),
  KEY `ix_exports_updated_by` (`updated_by`),
  KEY `ix_exports_user_status_expires` (`user_id`, `status`, `expires_at`),
  KEY `ix_exports_status_expires` (`status`, `expires_at`),
  CONSTRAINT `fk_exports_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_exports_expiry_24h` CHECK (`expires_at` IS NULL OR (`ready_at` IS NOT NULL AND `expires_at` = `ready_at` + INTERVAL 24 HOUR))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 57. help_categories — class E; hidden (is_visible = 0), never deleted.
CREATE TABLE `help_categories` (
  `id`         CHAR(26)     NOT NULL,
  `name`       VARCHAR(100) NOT NULL,
  `slug`       VARCHAR(100) NOT NULL,
  `sort_order` SMALLINT     NOT NULL DEFAULT 0,
  `is_visible` TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL,
  `updated_at` DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_help_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 58. help_articles — class E; draft / published / unpublished, never deleted (A1-11).
--     required_permission_key NULL = visible to every signed-in user.
CREATE TABLE `help_articles` (
  `id`                      CHAR(26)     NOT NULL,
  `help_category_id`        CHAR(26)     NOT NULL,
  `title`                   VARCHAR(200) NOT NULL,
  `slug`                    VARCHAR(200) NOT NULL,
  `summary`                 VARCHAR(300) NULL,
  `body_html`               MEDIUMTEXT   NOT NULL,
  `body_text`               MEDIUMTEXT   NOT NULL,
  `required_permission_key` VARCHAR(100) NULL,
  `status`                  VARCHAR(30)  NOT NULL,
  `published_at`            DATETIME     NULL,
  `content_updated_at`      DATETIME     NOT NULL,
  `created_at`              DATETIME     NOT NULL,
  `updated_at`              DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_help_articles_slug` (`slug`),
  KEY `ix_help_articles_status_category` (`status`, `help_category_id`),
  FULLTEXT KEY `ft_help_articles_search` (`title`, `summary`, `body_text`),
  CONSTRAINT `fk_help_articles_help_category` FOREIGN KEY (`help_category_id`) REFERENCES `help_categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 59. help_article_links — class E; related guides.
CREATE TABLE `help_article_links` (
  `help_article_id`    CHAR(26) NOT NULL,
  `related_article_id` CHAR(26) NOT NULL,
  `created_at`         DATETIME NOT NULL,
  `updated_at`         DATETIME NOT NULL,
  PRIMARY KEY (`help_article_id`, `related_article_id`),
  KEY `ix_help_article_links_related` (`related_article_id`),
  CONSTRAINT `fk_help_article_links_help_article` FOREIGN KEY (`help_article_id`) REFERENCES `help_articles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_help_article_links_related_article` FOREIGN KEY (`related_article_id`) REFERENCES `help_articles` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_help_article_links_not_self` CHECK (`help_article_id` <> `related_article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 60. help_media — class E; Help screenshots (PNG, JPEG, WebP); detached, never deleted.
CREATE TABLE `help_media` (
  `id`              CHAR(26)     NOT NULL,
  `help_article_id` CHAR(26)     NULL,
  `alt_text`        VARCHAR(255) NOT NULL,
  `storage_path`    VARCHAR(255) NOT NULL,
  `mime_type`       VARCHAR(100) NOT NULL,
  `size_bytes`      INT UNSIGNED NOT NULL,
  `sha256`          CHAR(64)     NOT NULL,
  `uploaded_by`     CHAR(26)     NOT NULL,
  `created_at`      DATETIME     NOT NULL,
  `updated_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_help_media_uploaded_by` (`uploaded_by`),
  CONSTRAINT `fk_help_media_help_article` FOREIGN KEY (`help_article_id`) REFERENCES `help_articles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
