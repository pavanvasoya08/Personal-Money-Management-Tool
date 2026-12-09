-- PMM schema 120 — Stored procedures (Migration order step 5).
--
-- pmm_next_reference       — per-user display reference allocation (R-1, U-9). Call it inside the same
--                            database transaction that inserts the record: the sequence row is locked with
--                            SELECT … FOR UPDATE until COMMIT, so concurrent requests cannot get the same
--                            number, and a rolled-back insert does not consume one. last_number only ever
--                            increases (trigger in file 020), so a deleted record's number is never reissued.
--                            No reset by month or financial year.
-- pmm_redact_record_history — redaction on permanent deletion of one record (A1-06; Deletion step 2).
-- pmm_redact_user_history   — redaction on permanent deletion of a user (Deletion, user account step 5).
--
-- The redaction procedures are the only UPDATE path into the class D tables. They set the session flag
-- @pmm_protected_history = 'redact' for their own statements and always clear it again, also on error.

DELIMITER //

CREATE PROCEDURE `pmm_next_reference`(
  IN  p_scope_key  VARCHAR(26),
  IN  p_prefix     VARCHAR(5),
  IN  p_new_row_id CHAR(26),
  OUT p_reference  VARCHAR(20)
)
BEGIN
  DECLARE v_next BIGINT UNSIGNED;
  IF p_prefix NOT IN ('TXN', 'ACC', 'CRD', 'CON', 'BNK', 'LND', 'BRW', 'EMI', 'SUB', 'REC',
                      'BDG', 'GOL', 'SNP', 'NTE', 'ATT', 'REM') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown per-user reference prefix (USR, ACT and AUD are global)';
  END IF;
  IF p_scope_key IS NULL OR CHAR_LENGTH(p_scope_key) <> 26 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Per-user references need the owner''s user ULID as scope';
  END IF;

  -- First use: create the counter row (p_new_row_id is a fresh ULID from the application).
  INSERT INTO `reference_sequences` (`id`, `scope_key`, `prefix`, `last_number`, `created_at`, `updated_at`)
  VALUES (p_new_row_id, p_scope_key, p_prefix, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())
  ON DUPLICATE KEY UPDATE `scope_key` = `scope_key`;

  SELECT `last_number` + 1 INTO v_next
  FROM `reference_sequences`
  WHERE `scope_key` = p_scope_key AND `prefix` = p_prefix
  FOR UPDATE;

  UPDATE `reference_sequences`
  SET `last_number` = v_next, `updated_at` = UTC_TIMESTAMP()
  WHERE `scope_key` = p_scope_key AND `prefix` = p_prefix;

  SET p_reference = CONCAT(p_prefix, '-', IF(v_next < 1000000, LPAD(v_next, 6, '0'), v_next));
END//

CREATE PROCEDURE `pmm_redact_record_history`(
  IN p_user_id     CHAR(26),
  IN p_record_type VARCHAR(60),
  IN p_record_id   CHAR(26)
)
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    SET @pmm_protected_history = NULL;
    RESIGNAL;
  END;
  SET @pmm_protected_history = 'redact';

  IF p_record_type = 'transaction' THEN
    UPDATE `transaction_corrections`
    SET `old_values` = NULL, `new_values` = NULL, `changed_fields` = NULL, `transaction_id` = NULL
    WHERE `user_id` = p_user_id AND `transaction_id` = p_record_id;
  END IF;

  UPDATE `activity_logs`
  SET `changes` = NULL, `record_id` = NULL
  WHERE `user_id` = p_user_id AND `record_type` = p_record_type AND `record_id` = p_record_id;

  SET @pmm_protected_history = NULL;
END//

CREATE PROCEDURE `pmm_redact_user_history`(IN p_user_id CHAR(26))
BEGIN
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    SET @pmm_protected_history = NULL;
    RESIGNAL;
  END;
  SET @pmm_protected_history = 'redact';

  UPDATE `transaction_corrections`
  SET `old_values` = NULL, `new_values` = NULL, `changed_fields` = NULL, `transaction_id` = NULL
  WHERE `user_id` = p_user_id;

  UPDATE `activity_logs`
  SET `changes` = NULL, `record_id` = NULL, `ip_address` = NULL, `user_agent` = NULL
  WHERE `user_id` = p_user_id;

  UPDATE `login_histories`
  SET `ip_address` = NULL, `user_agent` = NULL, `email_attempted` = NULL
  WHERE `user_id` = p_user_id;

  -- previous_figures is NOT NULL in the approved schema; redaction leaves an empty JSON object.
  UPDATE `snapshot_revisions`
  SET `previous_figures` = '{}'
  WHERE `user_id` = p_user_id;

  SET @pmm_protected_history = NULL;
END//

DELIMITER ;
