# PMM database — Phase 3 schema implementation

This folder implements the approved **Database Schema Document Final v1.0**: **64 tables and 2 views** for MariaDB 10.11 (InnoDB, `utf8mb4_unicode_ci`). It is plain, dependency-ordered SQL with an automated verification suite.

**Why SQL files and not Laravel migrations.** Approved decision I-2 (Addendum A1, Part 34) says Phase 3 finalises the migration design only. Laravel migration files are created only after development is explicitly authorised, and initialising Laravel is not part of Phase 3. These files are that design in executable form. Each later Laravel migration should reproduce one table, in the same order, with the same columns and constraints. The test suite then serves as the acceptance check for those migrations.

## Files

Apply the files in number order. `run.sh` does this for you.

| File | Contents |
| --- | --- |
| `schema/010_framework.sql` | Tables 1–5: Laravel cache, queue and failed-job tables |
| `schema/020_identity.sql` | Tables 6–16:<br>• sessions, roles, permissions, users, user settings<br>• password reset, email change and devices<br>• reference sequences, application settings |
| `schema/030_logs.sql` | Tables 17–19: login history, activity logs, audit logs |
| `schema/040_holdings_labels.sql` | Tables 20–26: payment methods, bank institutions, contacts, categories, tags, accounts, cards |
| `schema/050_obligations.sql` | Tables 27–33: loans, EMI plans and installments, subscriptions and charges, recurring rules and occurrences |
| `schema/060_transactions.sql` | Tables 34–38: transactions, splits, correction history, tag links, obligation payments |
| `schema/070_planning_review.sql` | Tables 39–48: budgets, goals, reconciliation, monthly snapshots and revisions, What If scenarios |
| `schema/080_records_help.sql` | Tables 49–60: notes, attachments, reminders and dispatches, notifications, exports, Help Center |
| `schema/090_identity_late.sql` | Tables 61–64: mobile change requests, email one-time codes, notification dispatches, admin permission grants |
| `schema/100_triggers.sql` | Protection triggers on the 7 class D tables, plus the admin-grant integrity triggers |
| `schema/110_views.sql` | `admin_activity_view`, `admin_login_view` (A1-14) |
| `schema/120_procedures.sql` | `pmm_next_reference`, `pmm_redact_record_history`, `pmm_redact_user_history` |
| `schema/990_rollback.sql` | Removes everything in safe reverse order. Disposable databases only |
| `seed/900_reference_data.sql` | Idempotent system data:<br>• 3 system roles<br>• 184 permissions and the system-role assignments<br>• 9 payment methods<br>• 12 application settings: one-time codes, default timezone and financial-year start, password length and lockout (5 wrong passwords, 15 minutes), session timeout (120 minutes), keep me signed in (30 days) |
| `tests/` | `run.sh` plus the SQL test files |

The seed does not create:
- users (the single Super Admin is created later by a server command)
- passwords or per-user data
- admin grants
- Help content
- any setting without an approved value

## Run the verification

Requirements: MariaDB 10.11 and a Bash shell.

- **Linux or macOS:** `bash database/sql/tests/run.sh`
- **Windows 11 + XAMPP:** run it from Git Bash:
  `MARIADB="/c/xampp/mysql/bin/mysql.exe -u root" bash database/sql/tests/run.sh`

The runner only works on a database marked as disposable. The mark is the database comment `pmm:disposable-test-database`, and the database name must also end in `_test` (default `pmm_schema_test`).

- In build mode the runner creates that database with the marker. It refuses an existing database that has no marker. It **drops and re-creates** the database, so never point it at real data.

Build mode runs these steps:
1. A fresh migration, checking the object counts.
2. The seed, run twice, confirming nothing is duplicated.
3. A rollback to zero objects, followed by a full re-execution.
4. 189 SQL assertions covering conformance, ownership, constraints, history protection, references, atomicity and the confirmed decisions (default timezone `Asia/Kolkata`, the 184-key catalogue including `profile.edit` and `transactions.perm_delete`).
5. A concurrent reference-allocation test (8 parallel sessions × 50 transactions).

The script exits non-zero if any check fails. Options:

- `--keep` keeps the test database for inspection.
- `--target <database>` runs steps 4 and 5 against an existing schema, for example one built by the Laravel migrations. That database must already carry the marker, and it must be migrated and seeded. Laravel's own `migrations` table is reported separately; it is not counted among the 64 approved tables.

## Compare a Laravel-built schema with this SQL

`php database/sql/tests/parity.php <reference_db> <candidate_db>` is read-only.

- It compares every table, view, sequence, column, index, foreign key, CHECK constraint, trigger and procedure.
- It ignores Laravel's `migrations` table.
- Connection settings come from `PMM_DB_HOST`, `PMM_DB_PORT`, `PMM_DB_USER` and `PMM_DB_PASSWORD`.
- It exits with 0 when the schemas are identical, 1 when they differ and 2 on a connection error.

## Rules later phases must follow

- **Time:** store UTC. Run the application connection with `time_zone = '+00:00'`.
- **Display references:**
  - Per-user references (`TXN`, `ACC`, …): call `pmm_next_reference(owner_ulid, prefix, new_ulid, @ref)` inside the same database transaction that inserts the record.
  - `USR-`, `ACT-` and `AUD-` references are set by triggers from MariaDB sequences.
- **Class D history:** never update or delete it directly.
  - Redaction goes only through the two `pmm_redact_*` procedures.
  - The future retention and user-deletion jobs set `@pmm_protected_history = 'purge'` for their DELETE statements only, then clear it.
- **Privacy:** the database rejects cross-user links (composite foreign keys) but does not stop reads. Read privacy still needs the owner scopes and Policies of the application phases.

## Where the SQL differs from the document

These adjustments keep the approved behaviour:

1. **`seq` and `reference` on users, activity logs and audit logs.** MariaDB cannot derive a column from an AUTO_INCREMENT value before the row is inserted. Each table therefore gets its numbers from a dedicated MariaDB `SEQUENCE`, through a BEFORE INSERT trigger. The result is the same: global, never reused, and safe under concurrency. A rejected insert leaves a gap in the numbers.
2. **`reminders.lead_days` and `overdue_repeat_days` are nullable.** The document's column table says NOT NULL, but its own notes and D-14 need NULL to mean "inherit".
3. **Recycle Bin columns on class B child tables.** The document's standard-columns table lists them for class A only, but its Deletion section needs class B children to share the parent's `deletion_batch_id`.
4. **Redacted `snapshot_revisions.previous_figures` becomes `{}`.** The column is NOT NULL, so redaction cannot set it to NULL.
5. **One index on `subscription_charges` uses `period_start`.** The document lists `due_date` for this table, which it does not have.
6. **Columns named `key`, `interval` and `lines` keep their approved names.** They are MariaDB keywords and are always quoted.
