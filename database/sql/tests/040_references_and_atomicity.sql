-- PMM schema tests — reference allocation (R-1, U-9) and transactional atomicity.
-- Uses fictional fixture user 3; the concurrency test (run.sh) uses fixture user 4.

SET @u3 = t_id('URU', 3), @u4 = t_id('URU', 4), @acc3 = t_id('ACC', 3), @acc4 = t_id('ACC', 4);
SELECT `id` INTO @r_ru FROM `roles` WHERE `slug` = 'regular-user';
INSERT INTO users (id, role_id, user_type, full_name, email, password, created_at, updated_at) VALUES
  (@u3, @r_ru, 'regular', 'Fixture User Three', 'user3@example.test', '!fixture', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (@u4, @r_ru, 'regular', 'Fixture User Four', 'user4@example.test', '!fixture', UTC_TIMESTAMP(), UTC_TIMESTAMP());
INSERT INTO accounts (id, user_id, reference, account_type, name, opening_balance_date, created_at, updated_at) VALUES
  (@acc3, @u3, 'ACC-000001', 'cash', 'Cash', '2026-04-01', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (@acc4, @u4, 'ACC-000001', 'cash', 'Cash', '2026-04-01', UTC_TIMESTAMP(), UTC_TIMESTAMP());

-- Sequential, per user, one common TXN sequence for every type -------------------------------------------------
START TRANSACTION;
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 1), @r1);
INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, created_at, updated_at)
  VALUES (t_id('TX3', 1), @u3, @r1, 'obligation_out', 100.00, @acc3, UTC_TIMESTAMP(), UTC_TIMESTAMP());
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 2), @r2);
INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, created_at, updated_at)
  VALUES (t_id('TX3', 2), @u3, @r2, 'obligation_in', 50.00, @acc3, UTC_TIMESTAMP(), UTC_TIMESTAMP());
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 3), @r3);
INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, category_id, created_at, updated_at)
  VALUES (t_id('TX3', 3), @u3, @r3, 'obligation_out', 1.00, @acc3, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP());
COMMIT;
CALL t_assert('references', 'References in a new workspace start at TXN-000001 and run on for every type', CONCAT_WS(',', @r1, @r2, @r3) = 'TXN-000001,TXN-000002,TXN-000003', CONCAT_WS(',', @r1, @r2, @r3));
SELECT COUNT(*) INTO @n FROM transactions WHERE user_id = @u3;
CALL t_assert('references', 'One common sequence covers obligation_out and obligation_in transactions', @n = 3, NULL);
START TRANSACTION;
CALL pmm_next_reference(@u4, 'TXN', t_id('SEQ', 4), @r4);
ROLLBACK;
CALL t_assert('references', 'Each workspace has its own independent sequence', @r4 = 'TXN-000001', @r4);

-- A rolled-back insert issues nothing: no record and no consumed number -----------------------------------------
SELECT last_number INTO @before FROM reference_sequences WHERE scope_key = @u3 AND prefix = 'TXN';
START TRANSACTION;
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 5), @r5);
INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, is_split, created_at, updated_at)
  VALUES (t_id('TX3', 5), @u3, @r5, 'expense', 900.00, @acc3, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP());
INSERT INTO categories (id, user_id, name, kind, created_at, updated_at) VALUES (t_id('CAT', 3), @u3, 'Food', 'expense', UTC_TIMESTAMP(), UTC_TIMESTAMP());
INSERT INTO transaction_splits (id, user_id, transaction_id, category_id, amount, created_at, updated_at) VALUES
  (t_id('SP3', 1), @u3, t_id('TX3', 5), t_id('CAT', 3), 600.00, UTC_TIMESTAMP(), UTC_TIMESTAMP()),
  (t_id('SP3', 2), @u3, t_id('TX3', 5), t_id('CAT', 3), 300.00, UTC_TIMESTAMP(), UTC_TIMESTAMP());
ROLLBACK;
SELECT last_number INTO @after FROM reference_sequences WHERE scope_key = @u3 AND prefix = 'TXN';
SELECT COUNT(*) INTO @n FROM transactions WHERE id = t_id('TX3', 5);
SELECT COUNT(*) INTO @m FROM transaction_splits WHERE transaction_id = t_id('TX3', 5);
CALL t_assert('atomicity', 'Rollback removes the transaction, its splits and its category together', @n = 0 AND @m = 0 AND (SELECT COUNT(*) FROM categories WHERE id = t_id('CAT', 3)) = 0, NULL);
CALL t_assert('atomicity', 'Rollback leaves the reference counter unchanged', @before = @after, CONCAT(@before, ' -> ', @after));

-- Deleted references are never issued again ------------------------------------------------------------------------
START TRANSACTION;
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 6), @r6);
INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, created_at, updated_at)
  VALUES (t_id('TX3', 6), @u3, @r6, 'obligation_in', 10.00, @acc3, UTC_TIMESTAMP(), UTC_TIMESTAMP());
COMMIT;
DELETE FROM transactions WHERE id = t_id('TX3', 6);
START TRANSACTION;
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 7), @r7);
COMMIT;
CALL t_assert('references', 'After permanent deletion of TXN-000004 the next number is TXN-000005 (never reused)', CONCAT(@r6, ',', @r7) = 'TXN-000004,TXN-000005', CONCAT(@r6, ',', @r7));

-- Guards ----------------------------------------------------------------------------------------------------------
CALL t_expect_error('references', 'An unknown prefix is rejected', 1644, CONCAT('CALL pmm_next_reference(''', @u3, ''', ''XYZ'', ''', t_id('SEQ', 8), ''', @x)'));
CALL t_expect_error('references', 'A global prefix (USR) cannot be allocated per user', 1644, CONCAT('CALL pmm_next_reference(''', @u3, ''', ''USR'', ''', t_id('SEQ', 9), ''', @x)'));
CALL t_expect_error('references', 'A sequence can never go down (no reset by month or financial year)', 1644, CONCAT('UPDATE reference_sequences SET last_number = 1 WHERE scope_key = ''', @u3, ''' AND prefix = ''TXN'''));
UPDATE reference_sequences SET last_number = 999999 WHERE scope_key = @u3 AND prefix = 'TXN';
CALL pmm_next_reference(@u3, 'TXN', t_id('SEQ', 10), @r8);
CALL t_assert('references', 'After TXN-999999 the number grows to seven digits instead of wrapping', @r8 = 'TXN-1000000', @r8);
CALL t_expect_error('references', 'A second counter row for the same user and prefix is rejected', 1062, CONCAT('INSERT INTO reference_sequences (id, scope_key, prefix, last_number, created_at, updated_at) VALUES (''', t_id('SEQ', 11), ''', ''', @u3, ''', ''TXN'', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
