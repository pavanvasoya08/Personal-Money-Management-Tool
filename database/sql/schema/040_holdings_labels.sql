-- PMM schema 040 — Configuration list, holdings and labels (inventory 20–26).
-- Owned tables: user_id + unique (id, user_id); links between owned records use composite foreign keys
-- (<entity>_id, user_id) so the database rejects a link to another user's record. Class A tables carry the
-- Recycle Bin columns. Names unique per user among non-deleted rows are checked by the service (Conventions).

-- 20. payment_methods — system list managed under Application Settings; not user financial data. A method
--     in use is deactivated, never deleted.
CREATE TABLE `payment_methods` (
  `id`         CHAR(26)    NOT NULL,
  `code`       VARCHAR(30) NOT NULL,
  `name`       VARCHAR(60) NOT NULL,
  `is_active`  TINYINT(1)  NOT NULL DEFAULT 1,
  `sort_order` SMALLINT    NOT NULL DEFAULT 0,
  `created_at` DATETIME    NOT NULL,
  `updated_at` DATETIME    NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payment_methods_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. bank_institutions — (BNK) a bank the user deals with.
CREATE TABLE `bank_institutions` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `reference`         VARCHAR(20)  NOT NULL,
  `name`              VARCHAR(150) NOT NULL,
  `branch`            VARCHAR(150) NULL,
  `ifsc_code`         VARCHAR(11)  NULL,
  `notes`             TEXT         NULL,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  `deleted_at`        DATETIME     NULL,
  `deleted_by`        CHAR(26)     NULL,
  `deletion_batch_id` CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_institutions_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_bank_institutions_user_reference` (`user_id`, `reference`),
  KEY `ix_bank_institutions_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_bank_institutions_deletion_batch` (`deletion_batch_id`),
  KEY `ix_bank_institutions_deleted_by` (`deleted_by`),
  KEY `ix_bank_institutions_created_by` (`created_by`),
  KEY `ix_bank_institutions_updated_by` (`updated_by`),
  CONSTRAINT `fk_bank_institutions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. contacts — (CON) payees and payers.
CREATE TABLE `contacts` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `reference`         VARCHAR(20)  NOT NULL,
  `name`              VARCHAR(150) NOT NULL,
  `contact_type`      VARCHAR(30)  NOT NULL DEFAULT 'person',
  `phone`             VARCHAR(20)  NULL,
  `email`             VARCHAR(191) NULL,
  `notes`             TEXT         NULL,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  `deleted_at`        DATETIME     NULL,
  `deleted_by`        CHAR(26)     NULL,
  `deletion_batch_id` CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contacts_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_contacts_user_reference` (`user_id`, `reference`),
  KEY `ix_contacts_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_contacts_deletion_batch` (`deletion_batch_id`),
  KEY `ix_contacts_deleted_by` (`deleted_by`),
  KEY `ix_contacts_created_by` (`created_by`),
  KEY `ix_contacts_updated_by` (`updated_by`),
  CONSTRAINT `fk_contacts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. categories — income and expense categories, one level of subcategory. system_key marks the five
--     system categories posted to by the Calculation Rules.
CREATE TABLE `categories` (
  `id`                CHAR(26)     NOT NULL,
  `user_id`           CHAR(26)     NOT NULL,
  `parent_id`         CHAR(26)     NULL,
  `name`              VARCHAR(100) NOT NULL,
  `kind`              VARCHAR(30)  NOT NULL,
  `icon`              VARCHAR(50)  NULL,
  `color_token`       VARCHAR(50)  NULL,
  `is_archived`       TINYINT(1)   NOT NULL DEFAULT 0,
  `sort_order`        SMALLINT     NOT NULL DEFAULT 0,
  `system_key`        VARCHAR(40)  NULL,
  `created_by`        CHAR(26)     NULL,
  `updated_by`        CHAR(26)     NULL,
  `created_at`        DATETIME     NOT NULL,
  `updated_at`        DATETIME     NOT NULL,
  `deleted_at`        DATETIME     NULL,
  `deleted_by`        CHAR(26)     NULL,
  `deletion_batch_id` CHAR(26)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_id_user` (`id`, `user_id`),
  KEY `ix_categories_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_categories_deletion_batch` (`deletion_batch_id`),
  KEY `ix_categories_deleted_by` (`deleted_by`),
  KEY `ix_categories_created_by` (`created_by`),
  KEY `ix_categories_updated_by` (`updated_by`),
  CONSTRAINT `fk_categories_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`, `user_id`) REFERENCES `categories` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_categories_not_own_parent` CHECK (`parent_id` IS NULL OR `parent_id` <> `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. tags — labels for transactions and notes; never affect totals.
CREATE TABLE `tags` (
  `id`                CHAR(26)    NOT NULL,
  `user_id`           CHAR(26)    NOT NULL,
  `name`              VARCHAR(60) NOT NULL,
  `color_token`       VARCHAR(50) NULL,
  `created_by`        CHAR(26)    NULL,
  `updated_by`        CHAR(26)    NULL,
  `created_at`        DATETIME    NOT NULL,
  `updated_at`        DATETIME    NOT NULL,
  `deleted_at`        DATETIME    NULL,
  `deleted_by`        CHAR(26)    NULL,
  `deletion_batch_id` CHAR(26)    NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tags_id_user` (`id`, `user_id`),
  KEY `ix_tags_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_tags_deletion_batch` (`deletion_batch_id`),
  KEY `ix_tags_deleted_by` (`deleted_by`),
  KEY `ix_tags_created_by` (`created_by`),
  KEY `ix_tags_updated_by` (`updated_by`),
  CONSTRAINT `fk_tags_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 25. accounts — (ACC) bank and cash accounts (R-5). Only the last 4 digits of an account number are
--     stored.
CREATE TABLE `accounts` (
  `id`                   CHAR(26)      NOT NULL,
  `user_id`              CHAR(26)      NOT NULL,
  `reference`            VARCHAR(20)   NOT NULL,
  `account_type`         VARCHAR(30)   NOT NULL,
  `bank_institution_id`  CHAR(26)      NULL,
  `bank_account_subtype` VARCHAR(30)   NULL,
  `name`                 VARCHAR(150)  NOT NULL,
  `account_number_last4` CHAR(4)       NULL,
  `opening_balance`      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `opening_balance_date` DATE          NOT NULL,
  `current_balance`      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status`               VARCHAR(30)   NOT NULL DEFAULT 'active',
  `include_in_net_worth` TINYINT(1)    NOT NULL DEFAULT 1,
  `notes`                TEXT          NULL,
  `created_by`           CHAR(26)      NULL,
  `updated_by`           CHAR(26)      NULL,
  `created_at`           DATETIME      NOT NULL,
  `updated_at`           DATETIME      NOT NULL,
  `deleted_at`           DATETIME      NULL,
  `deleted_by`           CHAR(26)      NULL,
  `deletion_batch_id`    CHAR(26)      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounts_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_accounts_user_reference` (`user_id`, `reference`),
  KEY `ix_accounts_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_accounts_deletion_batch` (`deletion_batch_id`),
  KEY `ix_accounts_deleted_by` (`deleted_by`),
  KEY `ix_accounts_created_by` (`created_by`),
  KEY `ix_accounts_updated_by` (`updated_by`),
  CONSTRAINT `fk_accounts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_accounts_bank_institution` FOREIGN KEY (`bank_institution_id`, `user_id`) REFERENCES `bank_institutions` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_accounts_bank_needs_institution` CHECK (`account_type` <> 'bank' OR `bank_institution_id` IS NOT NULL),
  CONSTRAINT `ck_accounts_last4_digits` CHECK (`account_number_last4` IS NULL OR `account_number_last4` REGEXP '^[0-9]{4}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. cards — (CRD) debit, credit and prepaid cards. No full number, CVV, PIN or expiry date (D-04, I-3).
CREATE TABLE `cards` (
  `id`                         CHAR(26)      NOT NULL,
  `user_id`                    CHAR(26)      NOT NULL,
  `reference`                  VARCHAR(20)   NOT NULL,
  `card_type`                  VARCHAR(30)   NOT NULL,
  `name`                       VARCHAR(150)  NOT NULL,
  `issuer_bank_institution_id` CHAR(26)      NULL,
  `network`                    VARCHAR(30)   NULL,
  `card_last4`                 CHAR(4)       NULL,
  `linked_account_id`          CHAR(26)      NULL,
  `credit_limit`               DECIMAL(15,2) NULL,
  `opening_outstanding`        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `opening_outstanding_date`   DATE          NULL,
  `statement_day`              TINYINT       NULL,
  `payment_due_day`            TINYINT       NULL,
  `current_outstanding`        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status`                     VARCHAR(30)   NOT NULL DEFAULT 'active',
  `created_by`                 CHAR(26)      NULL,
  `updated_by`                 CHAR(26)      NULL,
  `created_at`                 DATETIME      NOT NULL,
  `updated_at`                 DATETIME      NOT NULL,
  `deleted_at`                 DATETIME      NULL,
  `deleted_by`                 CHAR(26)      NULL,
  `deletion_batch_id`          CHAR(26)      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cards_id_user` (`id`, `user_id`),
  UNIQUE KEY `uq_cards_user_reference` (`user_id`, `reference`),
  KEY `ix_cards_user_deleted` (`user_id`, `deleted_at`),
  KEY `ix_cards_deletion_batch` (`deletion_batch_id`),
  KEY `ix_cards_deleted_by` (`deleted_by`),
  KEY `ix_cards_created_by` (`created_by`),
  KEY `ix_cards_updated_by` (`updated_by`),
  CONSTRAINT `fk_cards_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cards_issuer_bank_institution` FOREIGN KEY (`issuer_bank_institution_id`, `user_id`) REFERENCES `bank_institutions` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_cards_linked_account` FOREIGN KEY (`linked_account_id`, `user_id`) REFERENCES `accounts` (`id`, `user_id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_cards_debit_needs_linked_account` CHECK (`card_type` <> 'debit' OR `linked_account_id` IS NOT NULL),
  CONSTRAINT `ck_cards_statement_day` CHECK (`statement_day` IS NULL OR `statement_day` BETWEEN 1 AND 31),
  CONSTRAINT `ck_cards_payment_due_day` CHECK (`payment_due_day` IS NULL OR `payment_due_day` BETWEEN 1 AND 31),
  CONSTRAINT `ck_cards_last4_digits` CHECK (`card_last4` IS NULL OR `card_last4` REGEXP '^[0-9]{4}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
