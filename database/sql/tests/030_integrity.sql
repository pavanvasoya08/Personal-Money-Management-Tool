-- PMM schema tests — data integrity. Uses fictional fixtures only. Every rejection test checks the exact
-- MariaDB error number, so a test cannot pass because of a typo in its own SQL.
-- Error numbers: 1062 duplicate key; 1451 parent row in use; 1452 missing/foreign parent; 4025 CHECK
-- constraint; 1644 SIGNAL from a trigger or procedure; 1048 NULL in NOT NULL column.

DELIMITER //
CREATE FUNCTION `t_id`(p_prefix VARCHAR(10), p_n INT) RETURNS CHAR(26) DETERMINISTIC
  RETURN CONCAT(p_prefix, LPAD(p_n, 26 - CHAR_LENGTH(p_prefix), '0'))//
DELIMITER ;

SET @now = UTC_TIMESTAMP();
SELECT `id` INTO @r_sa FROM `roles` WHERE `slug` = 'super-admin';
SELECT `id` INTO @r_ad FROM `roles` WHERE `slug` = 'admin';
SELECT `id` INTO @r_ru FROM `roles` WHERE `slug` = 'regular-user';
SET @sa = t_id('USA', 1), @ad1 = t_id('UAD', 1), @ad2 = t_id('UAD', 2), @u1 = t_id('URU', 1), @u2 = t_id('URU', 2);

-- Users and the single Super Admin (U-8) ------------------------------------------------------------------
CALL t_expect_ok('users', 'Create the Super Admin', CONCAT('INSERT INTO users (id, role_id, user_type, full_name, email, password, created_at, updated_at) VALUES (''', @sa, ''', ''', @r_sa, ''', ''super_admin'', ''Fixture Owner'', ''owner@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('users', 'A second Super Admin is rejected by the unique super_admin_marker', 1062, CONCAT('INSERT INTO users (id, role_id, user_type, full_name, email, password, created_at, updated_at) VALUES (''', t_id('USA', 2), ''', ''', @r_sa, ''', ''super_admin'', ''Second Owner'', ''owner2@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('users', 'Several Admin accounts are allowed', CONCAT('INSERT INTO users (id, role_id, user_type, full_name, email, password, created_at, updated_at) VALUES (''', @ad1, ''', ''', @r_ad, ''', ''admin'', ''Fixture Admin One'', ''admin1@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP()), (''', @ad2, ''', ''', @r_ad, ''', ''admin'', ''Fixture Admin Two'', ''admin2@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('users', 'Regular Users are created', CONCAT('INSERT INTO users (id, role_id, user_type, full_name, email, password, created_at, updated_at) VALUES (''', @u1, ''', ''', @r_ru, ''', ''regular'', ''Fixture User One'', ''user1@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP()), (''', @u2, ''', ''', @r_ru, ''', ''regular'', ''Fixture User Two'', ''user2@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('users', 'Promoting an Admin to super_admin is rejected by the same unique marker', 1062, CONCAT('UPDATE users SET user_type = ''super_admin'' WHERE id = ''', @ad1, ''''));
CALL t_expect_error('users', 'Duplicate email is rejected', 1062, CONCAT('INSERT INTO users (id, role_id, full_name, email, password, created_at, updated_at) VALUES (''', t_id('URU', 9), ''', ''', @r_ru, ''', ''Dup'', ''user1@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('users', 'A user with a non-existent role is rejected', 1452, CONCAT('INSERT INTO users (id, role_id, full_name, email, password, created_at, updated_at) VALUES (''', t_id('URU', 8), ''', ''', t_id('NOROLE', 1), ''', ''No role'', ''norole@example.test'', ''!fixture'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

SELECT COUNT(*), SUM(`reference` REGEXP '^USR-[0-9]{6}$'), SUM(`reference` = CONCAT('USR-', LPAD(`seq`, 6, '0'))), GROUP_CONCAT(`reference` ORDER BY `seq`)
  INTO @n, @m, @k, @v FROM `users`;
CALL t_assert('references', 'USR references are server-generated from the global sequence, six digits', @n = 5 AND @m = 5 AND @k = 5, @v);
SELECT `seq` INTO @n FROM `users` WHERE `id` = @sa;
SELECT MIN(`seq`) INTO @m FROM `users` WHERE `id` <> @sa;
CALL t_assert('references', 'The number consumed by the rejected second Super Admin is never reused (gap, no reuse)', @m >= @n + 2, CONCAT(@n, ' then ', @m));
CALL t_expect_error('references', 'A USR reference cannot be edited', 1644, CONCAT('UPDATE users SET reference = ''USR-999999'' WHERE id = ''', @u1, ''''));

CALL t_expect_ok('settings', 'user_settings row with approved defaults', CONCAT('INSERT INTO user_settings (user_id, timezone, created_at, updated_at) VALUES (''', @u1, ''', ''Asia/Kolkata'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
SELECT CONCAT(`fy_start_month`, '/', `email_budget_alerts`, '/', `email_goal_achieved`, '/', `language`) INTO @v FROM `user_settings` WHERE `user_id` = @u1;
CALL t_assert('settings', 'Defaults: FY starts April, budget-alert and goal emails ON (D-13, U-2, N-6)', @v = '4/1/1/en', @v);
CALL t_expect_error('settings', 'Financial year start month outside 1–12 is rejected', 4025, CONCAT('UPDATE user_settings SET fy_start_month = 13 WHERE user_id = ''', @u1, ''''));

-- Fixtures: two private workspaces -------------------------------------------------------------------------
SET @bnk1 = t_id('BNK', 1), @acc1 = t_id('ACC', 1), @acc1b = t_id('ACC', 11), @acc2 = t_id('ACC', 2), @crd1 = t_id('CRD', 1), @dcd1 = t_id('CRD', 11),
    @cat1 = t_id('CAT', 1), @cat2 = t_id('CAT', 2), @con1 = t_id('CON', 1), @con2 = t_id('CON', 2), @lnd2 = t_id('LND', 2), @lnd1 = t_id('LND', 1);
CALL t_expect_ok('fixtures', 'Workspace fixtures for user 1', CONCAT(
  'INSERT INTO bank_institutions (id, user_id, reference, name, created_at, updated_at) VALUES (''', @bnk1, ''', ''', @u1, ''', ''BNK-000001'', ''Fictional Bank'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Bank account and cash account for user 1', CONCAT(
  'INSERT INTO accounts (id, user_id, reference, account_type, bank_institution_id, name, account_number_last4, opening_balance_date, created_at, updated_at) VALUES ',
  '(''', @acc1, ''', ''', @u1, ''', ''ACC-000001'', ''bank'', ''', @bnk1, ''', ''Salary'', ''4821'', ''2026-04-01'', UTC_TIMESTAMP(), UTC_TIMESTAMP()), ',
  '(''', @acc1b, ''', ''', @u1, ''', ''ACC-000002'', ''cash'', NULL, ''Wallet'', NULL, ''2026-04-01'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Account for user 2', CONCAT(
  'INSERT INTO accounts (id, user_id, reference, account_type, name, opening_balance_date, created_at, updated_at) VALUES (''', @acc2, ''', ''', @u2, ''', ''ACC-000001'', ''cash'', ''Cash'', ''2026-04-01'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_assert('references', 'The same reference number may exist in two different workspaces', (SELECT COUNT(*) FROM accounts WHERE reference = 'ACC-000001') = 2, NULL);
CALL t_expect_error('references', 'A duplicate reference in the same workspace is rejected', 1062, CONCAT(
  'INSERT INTO accounts (id, user_id, reference, account_type, name, opening_balance_date, created_at, updated_at) VALUES (''', t_id('ACC', 99), ''', ''', @u1, ''', ''ACC-000001'', ''cash'', ''Dup'', ''2026-04-01'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Credit and debit card for user 1', CONCAT(
  'INSERT INTO cards (id, user_id, reference, card_type, name, card_last4, linked_account_id, created_at, updated_at) VALUES ',
  '(''', @crd1, ''', ''', @u1, ''', ''CRD-000001'', ''credit'', ''Rewards'', ''6165'', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP()), ',
  '(''', @dcd1, ''', ''', @u1, ''', ''CRD-000002'', ''debit'', ''Debit'', ''1111'', ''', @acc1, ''', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Categories and contacts in both workspaces', CONCAT(
  'INSERT INTO categories (id, user_id, name, kind, created_at, updated_at) VALUES (''', @cat1, ''', ''', @u1, ''', ''Groceries'', ''expense'', UTC_TIMESTAMP(), UTC_TIMESTAMP()), (''', @cat2, ''', ''', @u2, ''', ''Groceries'', ''expense'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Contacts', CONCAT(
  'INSERT INTO contacts (id, user_id, reference, name, created_at, updated_at) VALUES (''', @con1, ''', ''', @u1, ''', ''CON-000001'', ''Meera'', UTC_TIMESTAMP(), UTC_TIMESTAMP()), (''', @con2, ''', ''', @u2, ''', ''CON-000001'', ''Kiran'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('fixtures', 'Loans in both workspaces', CONCAT(
  'INSERT INTO loans (id, user_id, reference, direction, contact_id, principal, outstanding_amount, created_at, updated_at) VALUES ',
  '(''', @lnd1, ''', ''', @u1, ''', ''LND-000001'', ''lent'', ''', @con1, ''', 25000.00, 25000.00, UTC_TIMESTAMP(), UTC_TIMESTAMP()), ',
  '(''', @lnd2, ''', ''', @u2, ''', ''LND-000001'', ''lent'', ''', @con2, ''', 5000.00, 5000.00, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
SELECT TIMESTAMPDIFF(SECOND, `occurred_at`, UTC_TIMESTAMP()) INTO @n FROM loans WHERE id = @lnd1;
CALL t_assert('time', 'occurred_at defaults to the current UTC time', @n BETWEEN 0 AND 60, CONCAT(@n, ' seconds'));

-- Holdings rules -------------------------------------------------------------------------------------------
CALL t_expect_error('holdings', 'A bank account without its bank institution is rejected', 4025, CONCAT(
  'INSERT INTO accounts (id, user_id, reference, account_type, name, opening_balance_date, created_at, updated_at) VALUES (''', t_id('ACC', 98), ''', ''', @u1, ''', ''ACC-000098'', ''bank'', ''No bank'', ''2026-04-01'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('holdings', 'A full card number is rejected: only 4 digits are stored (D-04)', 4025, CONCAT(
  'INSERT INTO cards (id, user_id, reference, card_type, name, card_last4, created_at, updated_at) VALUES (''', t_id('CRD', 97), ''', ''', @u1, ''', ''CRD-000097'', ''credit'', ''Bad'', ''41x1'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('holdings', 'A debit card without its linked account is rejected', 4025, CONCAT(
  'INSERT INTO cards (id, user_id, reference, card_type, name, created_at, updated_at) VALUES (''', t_id('CRD', 96), ''', ''', @u1, ''', ''CRD-000096'', ''debit'', ''Bad'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'A card linked to another user''s account is rejected (composite key)', 1452, CONCAT(
  'INSERT INTO cards (id, user_id, reference, card_type, name, linked_account_id, created_at, updated_at) VALUES (''', t_id('CRD', 95), ''', ''', @u1, ''', ''CRD-000095'', ''debit'', ''X'', ''', @acc2, ''', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'A subcategory under another user''s category is rejected', 1452, CONCAT(
  'INSERT INTO categories (id, user_id, parent_id, name, kind, created_at, updated_at) VALUES (''', t_id('CAT', 95), ''', ''', @u1, ''', ''', @cat2, ''', ''Sub'', ''expense'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

-- Transactions ---------------------------------------------------------------------------------------------
SET @txn_cols = 'INSERT INTO transactions (id, user_id, reference, type, amount, source_account_id, source_card_id, destination_account_id, destination_card_id, category_id, refund_of_transaction_id, created_at, updated_at) VALUES ';
SET @t1 = t_id('TXN', 1), @t2 = t_id('TXN', 2), @t3 = t_id('TXN', 3);
CALL t_expect_ok('transactions', 'Valid expense from a bank account', CONCAT(@txn_cols, '(''', @t1, ''', ''', @u1, ''', ''TXN-000001'', ''expense'', 3245.60, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('transactions', 'Valid credit card bill payment (transfer to card)', CONCAT(@txn_cols, '(''', @t2, ''', ''', @u1, ''', ''TXN-000002'', ''transfer'', 18200.00, ''', @acc1, ''', NULL, NULL, ''', @crd1, ''', NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('transactions', 'Valid refund of the expense', CONCAT(@txn_cols, '(''', @t3, ''', ''', @u1, ''', ''TXN-000003'', ''refund'', 245.60, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat1, ''', ''', @t1, ''', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'Amount 0.00 is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 90), ''', ''', @u1, ''', ''TXN-000090'', ''expense'', 0.00, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'Negative amount is rejected (amounts are positive; type gives direction)', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 91), ''', ''', @u1, ''', ''TXN-000091'', ''expense'', -10.00, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'Two sources (account and card) are rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 92), ''', ''', @u1, ''', ''TXN-000092'', ''expense'', 10.00, ''', @acc1, ''', ''', @crd1, ''', NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'No source at all is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 93), ''', ''', @u1, ''', ''TXN-000093'', ''income'', 10.00, NULL, NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A transfer without a destination is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 94), ''', ''', @u1, ''', ''TXN-000094'', ''transfer'', 10.00, ''', @acc1, ''', NULL, NULL, NULL, NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A transfer to the same account is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 95), ''', ''', @u1, ''', ''TXN-000095'', ''transfer'', 10.00, ''', @acc1, ''', NULL, ''', @acc1, ''', NULL, NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'An expense with a destination is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 96), ''', ''', @u1, ''', ''TXN-000096'', ''expense'', 10.00, ''', @acc1, ''', NULL, ''', @acc1b, ''', NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A refund without the refunded expense is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 97), ''', ''', @u1, ''', ''TXN-000097'', ''refund'', 10.00, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A transfer with a category is rejected', 4025, CONCAT(@txn_cols, '(''', t_id('TXN', 98), ''', ''', @u1, ''', ''TXN-000098'', ''transfer'', 10.00, ''', @acc1, ''', NULL, ''', @acc1b, ''', NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A transaction pointing to a non-existent account is rejected', 1452, CONCAT(@txn_cols, '(''', t_id('TXN', 89), ''', ''', @u1, ''', ''TXN-000089'', ''expense'', 10.00, ''', t_id('ACC', 777), ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'User 1''s transaction using user 2''s account is rejected', 1452, CONCAT(@txn_cols, '(''', t_id('TXN', 88), ''', ''', @u1, ''', ''TXN-000088'', ''expense'', 10.00, ''', @acc2, ''', NULL, NULL, NULL, ''', @cat1, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'User 1''s transaction using user 2''s category is rejected', 1452, CONCAT(@txn_cols, '(''', t_id('TXN', 87), ''', ''', @u1, ''', ''TXN-000087'', ''expense'', 10.00, ''', @acc1, ''', NULL, NULL, NULL, ''', @cat2, ''', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'User 2 refunding user 1''s expense is rejected', 1452, CONCAT(@txn_cols, '(''', t_id('TXN', 86), ''', ''', @u2, ''', ''TXN-000086'', ''refund'', 10.00, ''', @acc2, ''', NULL, NULL, NULL, ''', @cat2, ''', ''', @t1, ''', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'Changing a transaction''s owner away from its account is rejected', 1452, CONCAT('UPDATE transactions SET user_id = ''', @u2, ''' WHERE id = ''', @t2, ''''));

-- Splits, corrections and cascades
CALL t_expect_ok('transactions', 'Split lines for a split expense', CONCAT(
  'INSERT INTO transaction_splits (id, user_id, transaction_id, category_id, amount, created_at, updated_at) VALUES (''', t_id('SPL', 1), ''', ''', @u1, ''', ''', @t1, ''', ''', @cat1, ''', 3000.00, UTC_TIMESTAMP(), UTC_TIMESTAMP()), (''', t_id('SPL', 2), ''', ''', @u1, ''', ''', @t1, ''', ''', @cat1, ''', 245.60, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'A split pointing to another user''s category is rejected', 1452, CONCAT(
  'INSERT INTO transaction_splits (id, user_id, transaction_id, category_id, amount, created_at, updated_at) VALUES (''', t_id('SPL', 3), ''', ''', @u1, ''', ''', @t1, ''', ''', @cat2, ''', 1.00, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('transactions', 'A split of 0.00 is rejected', 4025, CONCAT(
  'INSERT INTO transaction_splits (id, user_id, transaction_id, category_id, amount, created_at, updated_at) VALUES (''', t_id('SPL', 4), ''', ''', @u1, ''', ''', @t1, ''', ''', @cat1, ''', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('recycle_bin', 'An account still used by transactions cannot be permanently deleted (RESTRICT)', 1451, CONCAT('DELETE FROM accounts WHERE id = ''', @acc1, ''''));
CALL t_expect_error('recycle_bin', 'A user with owned records cannot be deleted directly (RESTRICT; the deletion job empties first)', 1451, CONCAT('DELETE FROM users WHERE id = ''', @u2, ''''));

-- Obligations and partial payments -------------------------------------------------------------------------
SET @t4 = t_id('TXN', 4);
CALL t_expect_ok('obligations', 'Repayment transaction of a loan', CONCAT(@txn_cols, '(''', @t4, ''', ''', @u1, ''', ''TXN-000004'', ''obligation_in'', 5000.00, ''', @acc1, ''', NULL, NULL, NULL, NULL, NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
SET @op_cols = 'INSERT INTO obligation_payments (id, user_id, transaction_id, purpose, loan_id, emi_id, amount_applied, principal_part, interest_part, fee_part, created_at, updated_at) VALUES ';
CALL t_expect_ok('obligations', 'Partial repayment linked to the loan', CONCAT(@op_cols, '(''', t_id('OBP', 1), ''', ''', @u1, ''', ''', @t4, ''', ''repayment'', ''', @lnd1, ''', NULL, 5000.00, 5000.00, 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'Principal + interest + fee must equal amount applied', 4025, CONCAT(@op_cols, '(''', t_id('OBP', 2), ''', ''', @u1, ''', ''', @t4, ''', ''repayment'', ''', @lnd1, ''', NULL, 5000.00, 4000.00, 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'A payment link to no obligation is rejected', 4025, CONCAT(@op_cols, '(''', t_id('OBP', 3), ''', ''', @u1, ''', ''', @t4, ''', ''repayment'', NULL, NULL, 10.00, 10.00, 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'User 1''s payment linked to user 2''s loan is rejected', 1452, CONCAT(@op_cols, '(''', t_id('OBP', 4), ''', ''', @u1, ''', ''', @t4, ''', ''repayment'', ''', @lnd2, ''', NULL, 10.00, 10.00, 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'A loan principal of 0 is rejected', 4025, CONCAT(
  'INSERT INTO loans (id, user_id, reference, direction, contact_id, principal, outstanding_amount, created_at, updated_at) VALUES (''', t_id('LND', 9), ''', ''', @u1, ''', ''LND-000009'', ''lent'', ''', @con1, ''', 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
SET @emi_cols = 'INSERT INTO emis (id, user_id, reference, name, source, disbursement_mode, card_id, principal, interest_rate_annual, tenure_months, emi_amount, first_due_date, outstanding_principal, status, created_at, updated_at) VALUES ';
CALL t_expect_ok('obligations', 'Card EMI on the user''s own card', CONCAT(@emi_cols, '(''', t_id('EMI', 1), ''', ''', @u1, ''', ''EMI-000001'', ''Laptop'', ''card_emi'', ''none'', ''', @crd1, ''', 60000.00, 15.000, 12, 5415.40, ''2027-01-18'', 60000.00, ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'A card EMI without a card is rejected', 4025, CONCAT(@emi_cols, '(''', t_id('EMI', 2), ''', ''', @u1, ''', ''EMI-000002'', ''Bad'', ''card_emi'', ''none'', NULL, 1000.00, 0, 12, 100.00, ''2027-01-18'', 1000.00, ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'A bank loan with disbursement_mode none is rejected', 4025, CONCAT(@emi_cols, '(''', t_id('EMI', 3), ''', ''', @u1, ''', ''EMI-000003'', ''Bad'', ''bank_loan'', ''none'', NULL, 1000.00, 9, 12, 100.00, ''2027-01-18'', 1000.00, ''draft'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'Tenure of 0 months is rejected (1–600)', 4025, CONCAT(@emi_cols, '(''', t_id('EMI', 4), ''', ''', @u1, ''', ''EMI-000004'', ''Bad'', ''bank_loan'', ''to_account'', NULL, 1000.00, 9, 0, 100.00, ''2027-01-18'', 1000.00, ''draft'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'An EMI on another user''s card is rejected', 1452, CONCAT(@emi_cols, '(''', t_id('EMI', 5), ''', ''', @u2, ''', ''EMI-000001'', ''Bad'', ''card_emi'', ''none'', ''', @crd1, ''', 1000.00, 0, 12, 100.00, ''2027-01-18'', 1000.00, ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('obligations', 'EMI installment 1', CONCAT('INSERT INTO emi_installments (id, user_id, emi_id, installment_no, due_date, principal_component, interest_component, amount_due, status, created_at, updated_at) VALUES (''', t_id('EIN', 1), ''', ''', @u1, ''', ''', t_id('EMI', 1), ''', 1, ''2027-01-18'', 4665.40, 750.00, 5415.40, ''upcoming'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('obligations', 'A duplicate installment number is rejected', 1062, CONCAT('INSERT INTO emi_installments (id, user_id, emi_id, installment_no, due_date, principal_component, interest_component, amount_due, status, created_at, updated_at) VALUES (''', t_id('EIN', 2), ''', ''', @u1, ''', ''', t_id('EMI', 1), ''', 1, ''2027-02-18'', 1, 1, 2, ''upcoming'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

-- Recurring: occurrence uniqueness (scheduler runs twice) ---------------------------------------------------
CALL t_expect_ok('recurring', 'Recurring rule', CONCAT('INSERT INTO recurring_rules (id, user_id, reference, name, txn_type, amount, source_account_id, category_id, frequency, start_date, next_due_date, status, created_at, updated_at) VALUES (''', t_id('REC', 1), ''', ''', @u1, ''', ''REC-000001'', ''Rent'', ''expense'', 28500.00, ''', @acc1, ''', ''', @cat1, ''', ''monthly'', ''2026-01-01'', ''2027-01-01'', ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('recurring', 'Occurrence for 1 Jan', CONCAT('INSERT INTO recurring_occurrences (id, user_id, recurring_rule_id, due_date, status, created_at, updated_at) VALUES (''', t_id('OCC', 1), ''', ''', @u1, ''', ''', t_id('REC', 1), ''', ''2027-01-01'', ''pending_confirmation'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('recurring', 'A second occurrence for the same rule and date is rejected', 1062, CONCAT('INSERT INTO recurring_occurrences (id, user_id, recurring_rule_id, due_date, status, created_at, updated_at) VALUES (''', t_id('OCC', 2), ''', ''', @u1, ''', ''', t_id('REC', 1), ''', ''2027-01-01'', ''pending_confirmation'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

-- Budgets, goals, reconciliation ------------------------------------------------------------------------------
CALL t_expect_ok('planning', 'Budget with a line', CONCAT('INSERT INTO budgets (id, user_id, reference, name, period_type, start_date, end_date, alert_threshold_percent, status, created_at, updated_at) VALUES (''', t_id('BDG', 1), ''', ''', @u1, ''', ''BDG-000001'', ''Household'', ''monthly'', ''2026-12-01'', ''2026-12-31'', 80, ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('planning', 'Budget line', CONCAT('INSERT INTO budget_lines (id, user_id, budget_id, category_id, limit_amount, created_at, updated_at) VALUES (''', t_id('BDL', 1), ''', ''', @u1, ''', ''', t_id('BDG', 1), ''', ''', @cat1, ''', 45000.00, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('planning', 'The same category twice in one budget is rejected', 1062, CONCAT('INSERT INTO budget_lines (id, user_id, budget_id, category_id, limit_amount, created_at, updated_at) VALUES (''', t_id('BDL', 2), ''', ''', @u1, ''', ''', t_id('BDG', 1), ''', ''', @cat1, ''', 1.00, UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('planning', 'A goal target of 0 is rejected', 4025, CONCAT('INSERT INTO goals (id, user_id, reference, name, target_amount, saved_amount, status, created_at, updated_at) VALUES (''', t_id('GOL', 1), ''', ''', @u1, ''', ''GOL-000001'', ''Trip'', 0, 0, ''active'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('review', 'A reconciliation cannot be completed with a difference', 4025, CONCAT('INSERT INTO reconciliations (id, user_id, account_id, statement_date, statement_closing_balance, cleared_balance, difference, status, completed_at, created_at, updated_at) VALUES (''', t_id('RCN', 1), ''', ''', @u1, ''', ''', @acc1, ''', ''2026-11-30'', 100.00, 97.00, 3.00, ''completed'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('review', 'An in-progress reconciliation with a difference is allowed', CONCAT('INSERT INTO reconciliations (id, user_id, account_id, statement_date, statement_closing_balance, cleared_balance, difference, status, created_at, updated_at) VALUES (''', t_id('RCN', 2), ''', ''', @u1, ''', ''', @acc1, ''', ''2026-11-30'', 100.00, 97.00, 3.00, ''in_progress'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('ownership', 'Reconciling another user''s transaction is rejected', 1452, CONCAT('INSERT INTO reconciliation_items (id, user_id, reconciliation_id, transaction_id, created_at, updated_at) VALUES (''', t_id('RCI', 1), ''', ''', @u2, ''', ''', t_id('RCN', 2), ''', ''', @t1, ''', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

-- Snapshots (N-10) --------------------------------------------------------------------------------------------
SET @snap_cols = 'INSERT INTO financial_snapshots (id, user_id, reference, period_year, period_month, version, total_income, total_expense, net_savings, total_assets, total_liabilities, net_worth, figures, calculation_rules_version, source_fingerprint, generated_by, generated_at, created_at, updated_at) VALUES ';
CALL t_expect_ok('snapshots', 'November 2026 snapshot', CONCAT(@snap_cols, '(''', t_id('SNP', 1), ''', ''', @u1, ''', ''SNP-000001'', 2026, 11, 1, 117950.00, 61284.00, 56666.00, 2000000.00, 65420.00, 1934580.00, ''{}'', ''1.0'', REPEAT(''a'', 64), ''system'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('snapshots', 'A second snapshot for the same user and month is rejected', 1062, CONCAT(@snap_cols, '(''', t_id('SNP', 2), ''', ''', @u1, ''', ''SNP-000002'', 2026, 11, 1, 0, 0, 0, 0, 0, 0, ''{}'', ''1.0'', REPEAT(''b'', 64), ''system'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('snapshots', 'Another user may have a snapshot for the same month', CONCAT(@snap_cols, '(''', t_id('SNP', 3), ''', ''', @u2, ''', ''SNP-000001'', 2026, 11, 1, 0, 0, 0, 0, 0, 0, ''{}'', ''1.0'', REPEAT(''c'', 64), ''system'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('snapshots', 'An incomplete snapshot (missing figure) cannot be stored', 1048, CONCAT(@snap_cols, '(''', t_id('SNP', 4), ''', ''', @u1, ''', ''SNP-000004'', 2026, 10, 1, NULL, 0, 0, 0, 0, 0, ''{}'', ''1.0'', REPEAT(''d'', 64), ''system'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('snapshots', 'Month 13 is rejected', 4025, CONCAT(@snap_cols, '(''', t_id('SNP', 5), ''', ''', @u1, ''', ''SNP-000005'', 2026, 13, 1, 0, 0, 0, 0, 0, 0, ''{}'', ''1.0'', REPEAT(''e'', 64), ''system'', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

-- Reminders, exports, verification records --------------------------------------------------------------------
CALL t_expect_ok('reminders', 'Reminder inheriting timing (NULL lead and repeat days, D-14)', CONCAT('INSERT INTO reminders (id, user_id, reference, loan_id, title, due_date, status, created_at, updated_at) VALUES (''', t_id('REM', 1), ''', ''', @u1, ''', ''REM-000001'', ''', @lnd1, ''', ''Repayment due'', ''2026-12-20'', ''scheduled'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('reminders', 'A reminder with two sources is rejected', 4025, CONCAT('INSERT INTO reminders (id, user_id, reference, loan_id, card_id, title, due_date, status, created_at, updated_at) VALUES (''', t_id('REM', 2), ''', ''', @u1, ''', ''REM-000002'', ''', @lnd1, ''', ''', @crd1, ''', ''Bad'', ''2026-12-20'', ''scheduled'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_ok('reminders', 'Reminder dispatch (upcoming, email, today)', CONCAT('INSERT INTO reminder_dispatches (id, user_id, reminder_id, stage, channel, sent_on, sent_at, result, created_at) VALUES (''', t_id('RDS', 1), ''', ''', @u1, ''', ''', t_id('REM', 1), ''', ''upcoming'', ''email'', ''2026-12-17'', UTC_TIMESTAMP(), ''sent'', UTC_TIMESTAMP())'));
CALL t_expect_error('reminders', 'A second dispatch of the same stage, channel and day is rejected', 1062, CONCAT('INSERT INTO reminder_dispatches (id, user_id, reminder_id, stage, channel, sent_on, sent_at, result, created_at) VALUES (''', t_id('RDS', 2), ''', ''', @u1, ''', ''', t_id('REM', 1), ''', ''upcoming'', ''email'', ''2026-12-17'', UTC_TIMESTAMP(), ''sent'', UTC_TIMESTAMP())'));
CALL t_expect_ok('exports', 'Export ready for exactly 24 hours', CONCAT('INSERT INTO exports (id, user_id, module, report_type, parameters, format, status, ready_at, expires_at, created_at, updated_at) VALUES (''', t_id('EXP', 1), ''', ''', @u1, ''', ''transactions'', ''monthly_statement'', ''{}'', ''xlsx'', ''ready'', ''2026-12-09 10:00:00'', ''2026-12-10 10:00:00'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));
CALL t_expect_error('exports', 'An export expiry other than 24 hours is rejected (U-5)', 4025, CONCAT('INSERT INTO exports (id, user_id, module, report_type, parameters, format, status, ready_at, expires_at, created_at, updated_at) VALUES (''', t_id('EXP', 2), ''', ''', @u1, ''', ''transactions'', ''monthly_statement'', ''{}'', ''xlsx'', ''ready'', ''2026-12-09 10:00:00'', ''2026-12-11 10:00:00'', UTC_TIMESTAMP(), UTC_TIMESTAMP())'));

CALL t_expect_ok('verification', 'Open one-time-code challenge', CONCAT('INSERT INTO email_otp_challenges (id, user_id, purpose, code_hash, expires_at, created_at, updated_at) VALUES (''', t_id('OTP', 1), ''', ''', @u1, ''', ''sign_in'', REPEAT(''f'', 64), ''2026-12-09 10:10:00'', ''2026-12-09 10:00:00'', ''2026-12-09 10:00:00'')'));
SELECT `retention_from` INTO @v FROM `email_otp_challenges` WHERE `id` = t_id('OTP', 1);
CALL t_assert('verification', 'An open code counts retention from its future expiry, so it is never deleted early (N-7)', @v = '2026-12-09 10:10:00', @v);
UPDATE `email_otp_challenges` SET `attempts` = 5, `invalidated_at` = '2026-12-09 10:03:00', `invalidated_reason` = 'max_attempts' WHERE `id` = t_id('OTP', 1);
SELECT `retention_from` INTO @v FROM `email_otp_challenges` WHERE `id` = t_id('OTP', 1);
CALL t_assert('verification', 'An invalidated code counts retention from invalidated_at', @v = '2026-12-09 10:03:00', @v);
CALL t_expect_error('verification', 'Invalidation without a reason is rejected', 4025, CONCAT('UPDATE email_otp_challenges SET invalidated_reason = NULL WHERE id = ''', t_id('OTP', 1), ''''));

-- Notifications / dispatch: no FK so rows survive their subject -------------------------------------------------
CALL t_expect_ok('notifications', 'Notification dispatch row with only approved fields', CONCAT('INSERT INTO notification_dispatches (id, user_id, notification_type, channel, recipient_role, subject_type, subject_reference, status, created_at) VALUES (''', t_id('NDS', 1), ''', ''', @u1, ''', ''export_ready'', ''email'', ''account_address'', ''export'', NULL, ''sent'', UTC_TIMESTAMP())'));

-- Project Owner confirmations of 9 Dec 2026 (Phase 4) ---------------------------------------------------------
SELECT GROUP_CONCAT(CONCAT(`key`, '=', `value`) ORDER BY `key`) INTO @v FROM application_settings;
CALL t_assert('confirmations', 'Seeded settings: default timezone Asia/Kolkata, FY April, OTP 6/10/5/3/15, password 10 chars, lock 5 / 15 min, session 120 min, remember 30 days',
  @v = 'default_timezone="Asia/Kolkata",financial_year.default_start_month=4,otp.code_length=6,otp.max_attempts=5,otp.resend_limit=3,otp.resend_window_minutes=15,otp.validity_minutes=10,password.lock_after=5,password.lock_minutes=15,password.min_length=10,session.lifetime_minutes=120,session.remember_days=30', @v);
SELECT COUNT(*) INTO @n FROM permissions WHERE `key` IN ('profile.edit', 'transactions.perm_delete');
CALL t_assert('confirmations', 'Approved catalogue keys profile.edit and transactions.perm_delete exist (184 keys)', @n = 2 AND (SELECT COUNT(*) FROM permissions) = 184, NULL);

-- Permission catalogue and administrative grants (N-1, N-8) ---------------------------------------------------
SELECT COUNT(*) INTO @n FROM permissions WHERE scope = 'admin' AND admin_default = 1;
CALL t_assert('permissions', 'Exactly the 5 approved default Admin permissions (N-8)', @n = 5 AND
  (SELECT GROUP_CONCAT(`key` ORDER BY `key`) FROM permissions WHERE admin_default = 1) =
  'admin.activity.view,admin.login_history.view,admin.users.view,admin.users.view_profile,admin.users.view_status', NULL);
SELECT GROUP_CONCAT(`key` ORDER BY `key`) INTO @v FROM permissions WHERE scope = 'admin' AND admin_grantable = 0
  AND `key` NOT IN ('admin.users.reset_2fa', 'admin.admins.view', 'admin.admins.create', 'admin.admins.edit',
    'admin.admins.status', 'admin.admins.delete', 'admin.admins.permissions', 'admin.help.view_all', 'admin.help.create', 'admin.help.edit',
    'admin.help.publish', 'admin.help.unpublish', 'admin.help.media', 'admin.help.categories');
CALL t_assert('permissions', 'Only the approved Reserved keys are non-grantable', @v IS NULL AND (SELECT COUNT(*) FROM permissions WHERE scope='admin' AND admin_grantable=0) = 14, @v);
CALL t_expect_error('permissions', 'An own-scope key cannot be an Admin default (CHECK)', 4025, 'UPDATE permissions SET admin_default = 1 WHERE `key` = ''transactions.view''');
CALL t_expect_error('permissions', 'A Reserved key cannot be made a default without being grantable (CHECK)', 4025, 'UPDATE permissions SET admin_default = 1 WHERE `key` = ''admin.users.reset_2fa''');
SELECT COUNT(*) INTO @n FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.slug = 'regular-user' AND p.scope = 'admin';
CALL t_assert('permissions', 'The regular-user role holds no admin-scope permission (N-2)', @n = 0, NULL);
SELECT COUNT(*) INTO @n FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.slug = 'admin' AND p.scope = 'admin' AND NOT (p.admin_default = 1 AND p.admin_grantable = 1);
CALL t_assert('permissions', 'The admin role holds no admin-scope permission but the five view keys (N-1; owner decision 17 Dec 2026)', @n = 0, NULL);
SELECT COUNT(*) INTO @n FROM permissions WHERE `key` LIKE '%any%' OR `key` LIKE '%all_users%';
CALL t_assert('permissions', 'No "view any" or "all users" financial key exists', @n = 0, NULL);

SET @grant = 'INSERT INTO admin_permission_grants (user_id, permission_id, granted_by, granted_at) SELECT ''%U'', id, ''%G'', UTC_TIMESTAMP() FROM permissions WHERE `key` = ''%K''';
CALL t_expect_ok('grants', 'Grant a default key to an Admin', REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'admin.users.view'));
CALL t_expect_ok('grants', 'Grant a non-default grantable key to an Admin', REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'admin.users.unlock'));
CALL t_expect_error('grants', 'Granting a Reserved key is rejected (admin.admins.permissions)', 1644, REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'admin.admins.permissions'));
CALL t_expect_error('grants', 'Granting a Reserved key is rejected (admin.users.reset_2fa)', 1644, REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'admin.users.reset_2fa'));
CALL t_expect_error('grants', 'Granting a financial (own-scope) key as an administrative grant is rejected', 1644, REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'transactions.view'));
CALL t_expect_error('grants', 'Granting to a Regular User is rejected', 1644, REPLACE(REPLACE(REPLACE(@grant, '%U', @u1), '%G', @sa), '%K', 'admin.users.view'));
CALL t_expect_error('grants', 'Granting to the Super Admin is rejected', 1644, REPLACE(REPLACE(REPLACE(@grant, '%U', @sa), '%G', @sa), '%K', 'admin.users.view'));
CALL t_expect_error('grants', 'The same grant twice is rejected', 1062, REPLACE(REPLACE(REPLACE(@grant, '%U', @ad1), '%G', @sa), '%K', 'admin.users.view'));
SELECT COUNT(*) INTO @n FROM admin_permission_grants WHERE user_id = @ad2;
CALL t_assert('grants', 'Grants are per Admin: the second Admin received nothing from the first', @n = 0, NULL);
SELECT COUNT(*) INTO @n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_permission_grants' AND COLUMN_NAME NOT IN ('user_id', 'permission_id', 'granted_by', 'granted_at');
CALL t_assert('grants', 'A grant carries no record, owner or financial scope — it cannot express an ownership override', @n = 0, NULL);
CALL t_expect_ok('grants', 'Grant one key to the second Admin', REPLACE(REPLACE(REPLACE(@grant, '%U', @ad2), '%G', @sa), '%K', 'admin.audit.view'));
CALL t_expect_ok('grants', 'Deleting an Admin account (no workspace data) succeeds', CONCAT('DELETE FROM users WHERE id = ''', @ad2, ''''));
SELECT COUNT(*) INTO @n FROM admin_permission_grants WHERE user_id = @ad2;
CALL t_assert('grants', 'Deleting an Admin removes its grants and nothing else (CASCADE)', @n = 0 AND (SELECT COUNT(*) FROM admin_permission_grants WHERE user_id = @ad1) = 2, NULL);

-- Activity and audit logs, views, class D protection ------------------------------------------------------------
CALL t_expect_ok('history', 'Activity log rows (one admin-visible, one private)', CONCAT('INSERT INTO activity_logs (id, user_id, actor_id, event_type, module, record_type, record_id, record_reference, description, changes, safe_reference, is_admin_visible, ip_address, result, created_at) VALUES ',
  '(''', t_id('ACT', 1), ''', ''', @u1, ''', ''', @u1, ''', ''transaction_updated'', ''transactions'', ''transaction'', ''', @t1, ''', ''TXN-000001'', ''Updated transaction TXN-000001'', ''{"amount":[3000,3245.6]}'', NULL, 0, ''192.0.2.10'', ''success'', UTC_TIMESTAMP()), ',
  '(''', t_id('ACT', 2), ''', ''', @u1, ''', ''', @u1, ''', ''report_exported'', ''transactions'', NULL, NULL, NULL, ''Exported report'', NULL, ''monthly_statement.xlsx'', 1, ''192.0.2.10'', ''success'', UTC_TIMESTAMP())'));
SELECT GROUP_CONCAT(`reference` ORDER BY `reference`) INTO @v FROM activity_logs;
CALL t_assert('references', 'ACT references are server-generated from the global sequence', @v = 'ACT-000001,ACT-000002', @v);
SELECT COUNT(*) INTO @n FROM admin_activity_view;
SELECT CONCAT(`event`, '|', `user_reference`, '|', `safe_reference`) INTO @v FROM admin_activity_view LIMIT 1;
SELECT `reference` INTO @r FROM users WHERE id = @u1;
CALL t_assert('privacy', 'admin_activity_view returns only the admin-visible row, with safe reference only', @n = 1 AND @v = CONCAT('report_exported|', @r, '|monthly_statement.xlsx'), @v);

CALL t_expect_ok('history', 'Correction history row', CONCAT('INSERT INTO transaction_corrections (id, user_id, transaction_id, transaction_reference, action, changed_fields, old_values, new_values, actor_id, created_at) VALUES (''', t_id('TCR', 1), ''', ''', @u1, ''', ''', @t1, ''', ''TXN-000001'', ''updated'', ''["amount"]'', ''{"amount":3000}'', ''{"amount":3245.6}'', ''', @u1, ''', UTC_TIMESTAMP())'));
CALL t_expect_ok('history', 'Audit log row', CONCAT('INSERT INTO audit_logs (id, actor_id, actor_type, event, subject_user_id, metadata, created_at) VALUES (''', t_id('AUD', 1), ''', ''', @sa, ''', ''super_admin'', ''admin.permission_granted'', ''', @ad1, ''', ''{"key":"admin.users.view","source":"default"}'', UTC_TIMESTAMP())'));
CALL t_expect_ok('history', 'Login history row', CONCAT('INSERT INTO login_histories (id, user_id, email_attempted, event, ip_address, user_agent, created_at) VALUES (''', t_id('LGH', 1), ''', ''', @u1, ''', ''user1@example.test'', ''login_success'', ''192.0.2.10'', ''Fixture browser'', UTC_TIMESTAMP())'));
SET @pmm_protected_history = NULL;
CALL t_expect_error('history', 'Editing an audit log is rejected', 1644, 'UPDATE audit_logs SET event = ''x''');
CALL t_expect_error('history', 'Deleting an audit log is rejected', 1644, 'DELETE FROM audit_logs');
CALL t_expect_error('history', 'Editing correction history is rejected', 1644, 'UPDATE transaction_corrections SET old_values = NULL');
CALL t_expect_error('history', 'Deleting correction history is rejected', 1644, 'DELETE FROM transaction_corrections');
CALL t_expect_error('history', 'Editing an activity log is rejected', 1644, 'UPDATE activity_logs SET description = ''x''');
CALL t_expect_error('history', 'Deleting login history is rejected', 1644, 'DELETE FROM login_histories');
CALL t_expect_error('history', 'Editing a dispatch record is rejected', 1644, 'UPDATE notification_dispatches SET status = ''failed''');
SET @pmm_protected_history = 'redact';
CALL t_expect_error('history', 'Even with the redact flag, an activity description cannot be changed', 1644, 'UPDATE activity_logs SET description = ''x''');
CALL t_expect_error('history', 'Even with the redact flag, a value cannot be replaced (only cleared)', 1644, 'UPDATE transaction_corrections SET old_values = ''{"amount":1}''');
CALL t_expect_error('history', 'The redact flag never allows deleting history rows', 1644, 'DELETE FROM transaction_corrections');
CALL t_expect_error('history', 'The redact flag never allows editing audit logs', 1644, 'UPDATE audit_logs SET metadata = NULL');
SET @pmm_protected_history = NULL;

CALL pmm_redact_record_history(@u1, 'transaction', @t1);
SELECT CONCAT_WS('|', IFNULL(transaction_id, '-'), IFNULL(old_values, '-'), IFNULL(new_values, '-'), IFNULL(changed_fields, '-'), transaction_reference, action, actor_id = @u1) INTO @v
  FROM transaction_corrections WHERE id = t_id('TCR', 1);
CALL t_assert('history', 'Permanent-deletion redaction clears values, fields and id; keeps reference, action, actor, time (A1-06)', @v = '-|-|-|-|TXN-000001|updated|1', @v);
SELECT CONCAT_WS('|', IFNULL(changes, '-'), IFNULL(record_id, '-'), record_reference) INTO @v FROM activity_logs WHERE id = t_id('ACT', 1);
CALL t_assert('history', 'Redaction clears activity changes and record id, keeps the display reference', @v = '-|-|TXN-000001', @v);
CALL t_assert('history', 'The redaction procedure always clears its session flag', @pmm_protected_history IS NULL, NULL);
CALL pmm_redact_user_history(@u1);
SELECT CONCAT_WS('|', IFNULL(ip_address, '-'), IFNULL(user_agent, '-'), IFNULL(email_attempted, '-'), event) INTO @v FROM login_histories WHERE id = t_id('LGH', 1);
CALL t_assert('history', 'User-deletion redaction clears IP, device and attempted email; keeps event and time', @v = '-|-|-|login_success', @v);
SELECT COUNT(*) INTO @n FROM audit_logs;
CALL t_assert('history', 'Audit rows are untouched by redaction', @n = 1, NULL);

SET @pmm_protected_history = 'purge';
CALL t_expect_ok('history', 'The retention job (purge flag) can delete expired dispatch records', 'DELETE FROM reminder_dispatches WHERE sent_at < UTC_TIMESTAMP() + INTERVAL 1 DAY');
CALL t_expect_error('history', 'The purge flag never allows UPDATE', 1644, 'UPDATE login_histories SET event = ''x''');
SET @pmm_protected_history = NULL;

-- Soft delete leaves relationships valid; permanent delete cascades class B children -----------------------------
UPDATE transactions SET deleted_at = UTC_TIMESTAMP(), deleted_by = @u1, deletion_batch_id = t_id('BAT', 1) WHERE id = @t1;
UPDATE transaction_splits SET deleted_at = UTC_TIMESTAMP(), deleted_by = @u1, deletion_batch_id = t_id('BAT', 1) WHERE transaction_id = @t1;
SELECT COUNT(*) INTO @n FROM transaction_splits WHERE deletion_batch_id = t_id('BAT', 1);
CALL t_assert('recycle_bin', 'Soft delete marks the parent and its children with one deletion batch', @n = 2, NULL);
CALL t_expect_error('recycle_bin', 'A refunded expense cannot be purged while its refund exists (refund joins the batch first)', 1451, CONCAT('DELETE FROM transactions WHERE id = ''', @t1, ''''));
CALL t_expect_ok('recycle_bin', 'Purging the refund', CONCAT('DELETE FROM transactions WHERE id = ''', @t3, ''''));
CALL t_expect_ok('recycle_bin', 'Purging the expense', CONCAT('DELETE FROM transactions WHERE id = ''', @t1, ''''));
SELECT COUNT(*) INTO @n FROM transaction_splits WHERE transaction_id = @t1;
CALL t_assert('recycle_bin', 'Split rows go with their transaction (CASCADE safety net)', @n = 0, NULL);
