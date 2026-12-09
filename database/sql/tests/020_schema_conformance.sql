-- PMM schema tests — structural conformance with Database Schema Document Final v1.0
-- (table inventory, conventions, ownership, deletion classes, views). Reads information_schema only.

CREATE TEMPORARY TABLE `t_expected` (
  `table_name` VARCHAR(64) PRIMARY KEY,
  `num`        TINYINT     NOT NULL,
  `cls`        CHAR(1)     NOT NULL,
  `owner`      VARCHAR(5)  NOT NULL,   -- fk = user_id with FK to users; plain = user_id without FK; none
  `ref`        VARCHAR(6)  NOT NULL    -- user = unique (user_id, reference); global = unique reference; none
);
INSERT INTO `t_expected` VALUES
 ('cache',1,'E','none','none'),('cache_locks',2,'E','none','none'),('jobs',3,'E','none','none'),('job_batches',4,'E','none','none'),
 ('failed_jobs',5,'E','none','none'),('sessions',6,'C','plain','none'),('roles',7,'E','none','none'),('permissions',8,'E','none','none'),
 ('role_permissions',9,'E','none','none'),('users',10,'C','none','global'),('user_settings',11,'C','fk','none'),
 ('password_reset_tokens',12,'C','none','none'),('email_change_requests',13,'C','fk','none'),('user_devices',14,'C','fk','none'),
 ('reference_sequences',15,'E','none','none'),('application_settings',16,'E','none','none'),('login_histories',17,'D','plain','none'),
 ('activity_logs',18,'D','plain','global'),('audit_logs',19,'D','none','global'),('payment_methods',20,'E','none','none'),
 ('bank_institutions',21,'A','fk','user'),('contacts',22,'A','fk','user'),('categories',23,'A','fk','none'),('tags',24,'A','fk','none'),
 ('accounts',25,'A','fk','user'),('cards',26,'A','fk','user'),('loans',27,'A','fk','user'),('emis',28,'A','fk','user'),
 ('emi_installments',29,'B','fk','none'),('subscriptions',30,'A','fk','user'),('subscription_charges',31,'B','fk','none'),
 ('recurring_rules',32,'A','fk','user'),('recurring_occurrences',33,'B','fk','none'),('transactions',34,'A','fk','user'),
 ('transaction_splits',35,'B','fk','none'),('transaction_corrections',36,'D','plain','none'),('taggables',37,'B','fk','none'),
 ('obligation_payments',38,'B','fk','none'),('budgets',39,'A','fk','user'),('budget_lines',40,'B','fk','none'),
 ('budget_period_results',41,'C','fk','none'),('goals',42,'A','fk','user'),('goal_contributions',43,'B','fk','none'),
 ('reconciliations',44,'A','fk','none'),('reconciliation_items',45,'B','fk','none'),('financial_snapshots',46,'C','fk','user'),
 ('snapshot_revisions',47,'D','plain','none'),('what_if_scenarios',48,'A','fk','none'),('note_categories',49,'A','fk','none'),
 ('notes',50,'A','fk','user'),('note_links',51,'B','fk','none'),('attachments',52,'A','fk','user'),('reminders',53,'A','fk','user'),
 ('reminder_dispatches',54,'D','plain','none'),('notifications',55,'C','none','none'),('exports',56,'C','fk','none'),
 ('help_categories',57,'E','none','none'),('help_articles',58,'E','none','none'),('help_article_links',59,'E','none','none'),
 ('help_media',60,'E','none','none'),('mobile_change_requests',61,'C','fk','none'),('email_otp_challenges',62,'C','fk','none'),
 ('notification_dispatches',63,'D','plain','none'),('admin_permission_grants',64,'C','none','none');

SET @db = DATABASE();

-- Counts --------------------------------------------------------------------------------------------
CALL t_assert('schema', 'Expected list holds 64 tables with class totals A19 B10 C13 D7 E15',
  (SELECT COUNT(*) FROM t_expected) = 64
  AND (SELECT COUNT(*) FROM t_expected WHERE cls='A') = 19 AND (SELECT COUNT(*) FROM t_expected WHERE cls='B') = 10
  AND (SELECT COUNT(*) FROM t_expected WHERE cls='C') = 13 AND (SELECT COUNT(*) FROM t_expected WHERE cls='D') = 7
  AND (SELECT COUNT(*) FROM t_expected WHERE cls='E') = 15, NULL);

SELECT COUNT(*) INTO @n FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME NOT LIKE 't\_%' AND TABLE_NAME <> 'migrations';
CALL t_assert('schema', 'Exactly 64 base tables (approved count; Laravel''s migrations table is reported separately)', @n = 64, CONCAT('found ', @n));

SELECT COUNT(*) INTO @n FROM t_expected e LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = @db AND t.TABLE_NAME = e.table_name AND t.TABLE_TYPE = 'BASE TABLE' WHERE t.TABLE_NAME IS NULL;
CALL t_assert('schema', 'Every approved table name exists exactly as named', @n = 0, CONCAT(@n, ' missing'));

SELECT GROUP_CONCAT(TABLE_NAME ORDER BY TABLE_NAME) INTO @v FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_TYPE = 'VIEW';
CALL t_assert('schema', 'Exactly the 2 approved views', @v = 'admin_activity_view,admin_login_view', @v);

-- Storage conventions ---------------------------------------------------------------------------------
SELECT COUNT(*) INTO @n FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_TYPE = 'BASE TABLE'
  AND TABLE_NAME NOT LIKE 't\_%' AND TABLE_NAME <> 'migrations' AND (ENGINE <> 'InnoDB' OR TABLE_COLLATION <> 'utf8mb4_unicode_ci');
CALL t_assert('conventions', 'Every table is InnoDB, utf8mb4_unicode_ci', @n = 0, CONCAT(@n, ' tables differ'));

SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.CHARACTER_SET_NAME IS NOT NULL AND c.COLLATION_NAME <> 'utf8mb4_unicode_ci'
  AND NOT (c.COLLATION_NAME = 'utf8mb4_bin' AND EXISTS (SELECT 1 FROM information_schema.CHECK_CONSTRAINTS k
           WHERE k.CONSTRAINT_SCHEMA = @db AND k.TABLE_NAME = c.TABLE_NAME AND k.CONSTRAINT_NAME = c.COLUMN_NAME
           AND k.CHECK_CLAUSE LIKE 'json_valid(%'));
CALL t_assert('conventions', 'Every text column uses utf8mb4_unicode_ci (JSON columns: MariaDB utf8mb4_bin with json_valid)', @n = 0, CONCAT(@n, ' columns differ'));
SELECT COUNT(*) INTO @n FROM information_schema.CHECK_CONSTRAINTS k JOIN t_expected e ON e.table_name = k.TABLE_NAME
  WHERE k.CONSTRAINT_SCHEMA = @db AND k.CHECK_CLAUSE LIKE 'json_valid(%';
CALL t_assert('conventions', 'All 15 JSON columns reject invalid JSON (json_valid)', @n = 15, CONCAT(@n, ' JSON columns'));

SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND DATA_TYPE IN ('float', 'double', 'real');
CALL t_assert('money', 'No floating-point column anywhere', @n = 0, CONCAT(@n, ' found'));

SELECT GROUP_CONCAT(CONCAT(c.TABLE_NAME, '.', c.COLUMN_NAME)) INTO @v FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.DATA_TYPE = 'decimal' AND NOT (c.NUMERIC_PRECISION = 15 AND c.NUMERIC_SCALE = 2)
  AND NOT (c.COLUMN_NAME = 'interest_rate_annual' AND c.NUMERIC_PRECISION = 6 AND c.NUMERIC_SCALE = 3);
CALL t_assert('money', 'Every amount is DECIMAL(15,2); only interest rates are DECIMAL(6,3)', @v IS NULL, @v);

SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.DATA_TYPE = 'decimal';
CALL t_assert('money', 'All 44 money and rate columns are exact DECIMAL (count check)', @n = 44, CONCAT(@n, ' decimal columns'));

SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND DATA_TYPE = 'timestamp';
CALL t_assert('time', 'No TIMESTAMP column (year-2038 limit); date-times are DATETIME', @n = 0, CONCAT(@n, ' found'));

SELECT GROUP_CONCAT(CONCAT(c.TABLE_NAME, '.', c.COLUMN_NAME)) INTO @v FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.COLUMN_NAME IN ('created_at', 'updated_at') AND c.DATA_TYPE <> 'datetime'
  AND e.table_name NOT IN ('jobs', 'job_batches');
CALL t_assert('time', 'created_at / updated_at are DATETIME (Laravel queue tables keep integer times)', @v IS NULL, @v);

SELECT GROUP_CONCAT(c.TABLE_NAME) INTO @v FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.COLUMN_NAME = 'id' AND e.num >= 7 AND NOT (c.DATA_TYPE = 'char' AND c.CHARACTER_MAXIMUM_LENGTH = 26)
  AND e.table_name <> 'notifications';
CALL t_assert('identifiers', 'Every application id is CHAR(26) ULID (notifications: Laravel CHAR(36))', @v IS NULL, @v);

SELECT GROUP_CONCAT(CONCAT(c.TABLE_NAME, '.', c.COLUMN_NAME)) INTO @v FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.COLUMN_NAME LIKE '%\_id' AND c.DATA_TYPE <> 'char' AND c.COLUMN_NAME NOT IN ('notification_id')
  AND e.num >= 7;
CALL t_assert('identifiers', 'Every *_id reference column is CHAR (ULID-compatible)', @v IS NULL, @v);

-- Ownership -------------------------------------------------------------------------------------------
SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e
  LEFT JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = @db AND c.TABLE_NAME = e.table_name AND c.COLUMN_NAME = 'user_id'
  WHERE e.owner = 'fk' AND (c.COLUMN_NAME IS NULL OR c.IS_NULLABLE <> 'NO' OR c.CHARACTER_MAXIMUM_LENGTH <> 26);
CALL t_assert('ownership', 'Every owned financial/identity table has user_id CHAR(26) NOT NULL', @v IS NULL, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.owner = 'fk' AND NOT EXISTS (
  SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k WHERE k.TABLE_SCHEMA = @db AND k.TABLE_NAME = e.table_name
  AND k.COLUMN_NAME = 'user_id' AND k.REFERENCED_TABLE_NAME = 'users' AND k.REFERENCED_COLUMN_NAME = 'id');
CALL t_assert('ownership', 'Every owned table has a foreign key user_id -> users.id', @v IS NULL, @v);

SELECT GROUP_CONCAT(r.TABLE_NAME) INTO @v FROM information_schema.REFERENTIAL_CONSTRAINTS r
  JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME AND k.TABLE_NAME = r.TABLE_NAME
  JOIN t_expected e ON e.table_name = k.TABLE_NAME AND e.owner = 'fk'
  WHERE r.CONSTRAINT_SCHEMA = @db AND k.COLUMN_NAME = 'user_id' AND k.REFERENCED_TABLE_NAME = 'users' AND r.DELETE_RULE <> 'RESTRICT';
CALL t_assert('ownership', 'user_id foreign keys are ON DELETE RESTRICT', @v IS NULL, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.owner = 'plain' AND (
  NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = e.table_name AND c.COLUMN_NAME = 'user_id')
  OR EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k WHERE k.TABLE_SCHEMA = @db AND k.TABLE_NAME = e.table_name AND k.REFERENCED_TABLE_NAME IS NOT NULL)
  OR NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = @db AND s.TABLE_NAME = e.table_name AND s.COLUMN_NAME = 'user_id' AND s.SEQ_IN_INDEX = 1));
CALL t_assert('ownership', 'History tables keep user_id as a plain indexed column with no foreign key', @v IS NULL, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.owner = 'fk'
  AND EXISTS (SELECT 1 FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = e.table_name AND c.COLUMN_NAME = 'id')
  AND NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS s1 JOIN information_schema.STATISTICS s2
     ON s2.TABLE_SCHEMA = s1.TABLE_SCHEMA AND s2.TABLE_NAME = s1.TABLE_NAME AND s2.INDEX_NAME = s1.INDEX_NAME
     WHERE s1.TABLE_SCHEMA = @db AND s1.TABLE_NAME = e.table_name AND s1.NON_UNIQUE = 0
     AND s1.SEQ_IN_INDEX = 1 AND s1.COLUMN_NAME = 'id' AND s2.SEQ_IN_INDEX = 2 AND s2.COLUMN_NAME = 'user_id');
CALL t_assert('ownership', 'Every owned table with an id has unique (id, user_id) for composite keys', @v IS NULL, @v);

-- Every foreign key between two owned tables must be composite (<col>, user_id) -> (id, user_id).
SELECT GROUP_CONCAT(DISTINCT k.CONSTRAINT_NAME) INTO @v
FROM information_schema.KEY_COLUMN_USAGE k
JOIN t_expected child ON child.table_name = k.TABLE_NAME AND child.owner = 'fk'
JOIN t_expected parent ON parent.table_name = k.REFERENCED_TABLE_NAME AND parent.owner = 'fk'
WHERE k.TABLE_SCHEMA = @db AND k.REFERENCED_TABLE_NAME IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE k2 WHERE k2.TABLE_SCHEMA = @db AND k2.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                  AND k2.TABLE_NAME = k.TABLE_NAME AND k2.COLUMN_NAME = 'user_id' AND k2.REFERENCED_COLUMN_NAME = 'user_id');
CALL t_assert('ownership', 'Every link between owned tables is a composite (x, user_id) foreign key', @v IS NULL, @v);

SELECT COUNT(DISTINCT k.CONSTRAINT_NAME) INTO @n FROM information_schema.KEY_COLUMN_USAGE k
  WHERE k.TABLE_SCHEMA = @db AND k.COLUMN_NAME = 'user_id' AND k.REFERENCED_COLUMN_NAME = 'user_id';
CALL t_assert('ownership', 'Composite owner-scoped foreign keys present', @n >= 50, CONCAT(@n, ' composite foreign keys'));

-- Display references ------------------------------------------------------------------------------------
SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.ref = 'user' AND NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS s1 JOIN information_schema.STATISTICS s2
    ON s2.TABLE_SCHEMA = s1.TABLE_SCHEMA AND s2.TABLE_NAME = s1.TABLE_NAME AND s2.INDEX_NAME = s1.INDEX_NAME
  WHERE s1.TABLE_SCHEMA = @db AND s1.TABLE_NAME = e.table_name AND s1.NON_UNIQUE = 0
    AND s1.SEQ_IN_INDEX = 1 AND s1.COLUMN_NAME = 'user_id' AND s2.SEQ_IN_INDEX = 2 AND s2.COLUMN_NAME = 'reference');
CALL t_assert('references', 'Per-user display references are unique on (user_id, reference) — 15 tables', @v IS NULL AND (SELECT COUNT(*) FROM t_expected WHERE ref='user') = 15, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.ref = 'global' AND NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = @db AND s.TABLE_NAME = e.table_name AND s.NON_UNIQUE = 0
  AND s.COLUMN_NAME = 'reference' AND s.SEQ_IN_INDEX = 1
  AND NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS x WHERE x.TABLE_SCHEMA = @db AND x.TABLE_NAME = s.TABLE_NAME AND x.INDEX_NAME = s.INDEX_NAME AND x.SEQ_IN_INDEX = 2));
CALL t_assert('references', 'USR, ACT and AUD references are globally unique', @v IS NULL, @v);

SELECT GROUP_CONCAT(c.TABLE_NAME) INTO @v FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.COLUMN_NAME = 'reference'
  AND NOT (c.DATA_TYPE = 'varchar' AND c.CHARACTER_MAXIMUM_LENGTH = 20 AND c.IS_NULLABLE = 'NO');
CALL t_assert('references', 'reference is VARCHAR(20) NOT NULL everywhere', @v IS NULL, @v);

-- Deletion classes ------------------------------------------------------------------------------------
SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.cls IN ('A', 'B') AND (
  SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = e.table_name
  AND c.COLUMN_NAME IN ('deleted_at', 'deleted_by', 'deletion_batch_id') AND c.IS_NULLABLE = 'YES') <> 3;
CALL t_assert('recycle_bin', 'Class A and B tables have deleted_at, deleted_by, deletion_batch_id', @v IS NULL, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.cls IN ('A', 'B') AND NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS s1 JOIN information_schema.STATISTICS s2
    ON s2.TABLE_SCHEMA = s1.TABLE_SCHEMA AND s2.TABLE_NAME = s1.TABLE_NAME AND s2.INDEX_NAME = s1.INDEX_NAME
  WHERE s1.TABLE_SCHEMA = @db AND s1.TABLE_NAME = e.table_name AND s1.SEQ_IN_INDEX = 1 AND s1.COLUMN_NAME = 'user_id'
    AND s2.SEQ_IN_INDEX = 2 AND s2.COLUMN_NAME = 'deleted_at');
CALL t_assert('recycle_bin', 'Class A and B tables index (user_id, deleted_at) for Recycle Bin lists and purge', @v IS NULL, @v);

SELECT GROUP_CONCAT(DISTINCT c.TABLE_NAME) INTO @v FROM information_schema.COLUMNS c JOIN t_expected e ON e.table_name = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = @db AND c.COLUMN_NAME = 'deleted_at' AND e.cls NOT IN ('A', 'B');
CALL t_assert('recycle_bin', 'No soft delete on classes C, D, E (Help, snapshots, logs, configuration)', @v IS NULL, @v);

SELECT GROUP_CONCAT(e.table_name) INTO @v FROM t_expected e WHERE e.cls = 'D' AND (
  EXISTS (SELECT 1 FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = e.table_name AND c.COLUMN_NAME = 'updated_at')
  OR (SELECT COUNT(*) FROM information_schema.TRIGGERS t WHERE t.EVENT_OBJECT_SCHEMA = @db AND t.EVENT_OBJECT_TABLE = e.table_name
      AND t.ACTION_TIMING = 'BEFORE' AND t.EVENT_MANIPULATION IN ('UPDATE', 'DELETE')) <> 2);
CALL t_assert('history', 'The 7 class D tables are append-only: created_at only, BEFORE UPDATE and BEFORE DELETE triggers', @v IS NULL, @v);

-- Retention fields ----------------------------------------------------------------------------------------
SELECT GROUP_CONCAT(t) INTO @v FROM (
  SELECT 'email_change_requests' t UNION SELECT 'mobile_change_requests' UNION SELECT 'email_otp_challenges') x
  WHERE NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = x.t
                    AND c.COLUMN_NAME = 'retention_from' AND c.IS_GENERATED = 'ALWAYS')
     OR NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS s WHERE s.TABLE_SCHEMA = @db AND s.TABLE_NAME = x.t AND s.COLUMN_NAME = 'retention_from');
CALL t_assert('retention', 'Temporary verification tables have an indexed generated retention_from (N-7)', @v IS NULL, @v);

SELECT COUNT(*) INTO @n FROM (
  SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'login_histories' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'activity_logs' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'audit_logs' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'transaction_corrections' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'snapshot_revisions' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'reminder_dispatches' AND COLUMN_NAME = 'sent_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'notification_dispatches' AND COLUMN_NAME = 'created_at' AND SEQ_IN_INDEX = 1
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'notifications' AND COLUMN_NAME = 'notifiable_id' AND SEQ_IN_INDEX = 1 AND INDEX_NAME = 'ix_notifications_notifiable_read'
  UNION ALL SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'exports' AND COLUMN_NAME = 'status' AND SEQ_IN_INDEX = 1 AND INDEX_NAME = 'ix_exports_status_expires'
) x;
CALL t_assert('retention', 'Every retention period has a usable index (9 checks)', @n = 9, CONCAT(@n, ' of 9'));

-- Privacy-sensitive structures ------------------------------------------------------------------------------
SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'admin_activity_view';
CALL t_assert('privacy', 'admin_activity_view exposes only event, user, timestamp, safe reference (A1-14)', @v = 'event,user_reference,user_full_name,created_at,safe_reference', @v);
SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'admin_login_view';
CALL t_assert('privacy', 'admin_login_view exposes only event, user, timestamp (A1-14)', @v = 'event,user_reference,user_full_name,created_at', @v);

SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'notification_dispatches';
CALL t_assert('privacy', 'notification_dispatches has exactly the approved non-sensitive columns (U-4)',
  @v = 'id,user_id,notification_type,channel,recipient_role,notification_id,subject_type,subject_reference,status,failure_code,dispatched_at,created_at', @v);

SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'reminder_dispatches';
CALL t_assert('privacy', 'reminder_dispatches holds no amount, title or body', @v = 'id,user_id,reminder_id,stage,channel,sent_on,sent_at,result,created_at', @v);

SELECT GROUP_CONCAT(CONCAT(TABLE_NAME, '.', COLUMN_NAME)) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db
  AND (COLUMN_NAME REGEXP '(^|_)(otp|code|secret|cvv|pin|card_number|account_number)$' OR COLUMN_NAME IN ('token', 'password'))
  AND CONCAT(TABLE_NAME, '.', COLUMN_NAME) NOT IN ('users.password', 'password_reset_tokens.token', 'payment_methods.code',
    'bank_institutions.ifsc_code', 'notification_dispatches.failure_code');
CALL t_assert('security', 'No plaintext code, secret, CVV, PIN or full card/account number column (users.password and the reset token hold hashes; IFSC and failure codes are not secrets)', @v IS NULL, @v);

SELECT GROUP_CONCAT(CONCAT(TABLE_NAME, '.', COLUMN_NAME)) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db
  AND COLUMN_NAME IN ('code_hash', 'token_hash') AND NOT (DATA_TYPE = 'char' AND CHARACTER_MAXIMUM_LENGTH = 64);
CALL t_assert('security', 'One-time codes and verification tokens stored only as 64-char hashes', @v IS NULL
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND COLUMN_NAME IN ('code_hash', 'token_hash')) = 3, @v);

SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME IN ('cards', 'accounts')
  AND COLUMN_NAME LIKE '%expir%';
CALL t_assert('security', 'No card expiry date is stored (D-04)', @n = 0, NULL);

-- Single Super Admin structure ----------------------------------------------------------------------------
SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS c JOIN information_schema.STATISTICS s
  ON s.TABLE_SCHEMA = c.TABLE_SCHEMA AND s.TABLE_NAME = c.TABLE_NAME AND s.COLUMN_NAME = c.COLUMN_NAME AND s.NON_UNIQUE = 0
  WHERE c.TABLE_SCHEMA = @db AND c.TABLE_NAME = 'users' AND c.COLUMN_NAME = 'super_admin_marker' AND c.IS_GENERATED = 'ALWAYS';
CALL t_assert('users', 'users.super_admin_marker is a stored generated column with a unique index (U-8)', @n = 1, NULL);

-- Snapshots: every column NOT NULL ------------------------------------------------------------------------
SELECT GROUP_CONCAT(COLUMN_NAME) INTO @v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'financial_snapshots'
  AND IS_NULLABLE = 'YES' AND COLUMN_NAME NOT IN ('created_by', 'updated_by');
CALL t_assert('snapshots', 'financial_snapshots figures are all NOT NULL, so no incomplete snapshot can exist (N-10)', @v IS NULL, @v);

DROP TEMPORARY TABLE `t_expected`;
