#!/usr/bin/env bash
# PMM Phase 3 — schema verification runner.
#
# Builds the approved schema in a DISPOSABLE MariaDB database, then checks:
#   1. fresh migration (files 010–120 in order) and the approved object counts
#   2. reference data seed, run twice (no duplicates)
#   3. rollback (990) removes every object; then re-execution from scratch
#   4. structural conformance, integrity, reference allocation and atomicity tests (tests/0*.sql)
#   5. concurrent reference allocation (parallel sessions)
#
# Usage:   bash database/sql/tests/run.sh [--keep]            build from the SQL files, then test
#          bash database/sql/tests/run.sh --target <database>  test an existing schema built by the
#                                                              Laravel migrations and seeders (Phase 4)
# Safety:  a database is used only if it is empty/new or carries the disposable-test marker comment
#          'pmm:disposable-test-database' (CREATE DATABASE ... COMMENT '...'). A name is never enough.
# Options: PMM_TEST_DB (default pmm_schema_test; must end in _test), MARIADB (client command, default
#          "mariadb"; on XAMPP for Windows use Git Bash with MARIADB="/c/xampp/mysql/bin/mysql.exe -u root").
#          PMM_WORKERS / PMM_ITERATIONS for the concurrency test (default 8 x 50).
# The database named in PMM_TEST_DB is DROPPED and re-created. Never point it at real data.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SQL="$(cd "$HERE/.." && pwd)"
DB="${PMM_TEST_DB:-pmm_schema_test}"
read -r -a CLIENT <<< "${MARIADB:-mariadb}"
# Every session uses the same settings as the Laravel connection, whatever the server defaults are (XAMPP ships
# utf8mb4_general_ci and a non-strict sql_mode): utf8mb4_unicode_ci, UTC and Laravel's strict sql_mode.
CLIENT+=("--default-character-set=utf8mb4"
  "--init-command=SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00', sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'")
WORKERS="${PMM_WORKERS:-8}"
ITER="${PMM_ITERATIONS:-50}"
MARKER='pmm:disposable-test-database'
KEEP=0; TARGET=0
case "${1:-}" in
  --keep) KEEP=1 ;;
  --target) TARGET=1; KEEP=1; DB="${2:?--target needs a database name}" ;;
esac

# Build mode drops and re-creates the database, so its name must also end in _test. --target mode never drops
# the database; it relies on the disposable marker checked below (the owner may mark pmm_development).
if [[ $TARGET -eq 0 ]]; then
  case "$DB" in *_test) ;; *) echo "Refusing: the database name must end in _test (got '$DB')."; exit 2 ;; esac
fi

q()    { "${CLIENT[@]}" --batch --skip-column-names "$@"; }
run()  { "${CLIENT[@]}" "$DB" < "$1"; }
step() { printf '\n== %s\n' "$*"; }

objects() {  # tables, views, sequences, routines, triggers
  q -e "SELECT CONCAT_WS(' ',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_TYPE='BASE TABLE'),
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_TYPE='VIEW'),
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_TYPE='SEQUENCE'),
    (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$DB'),
    (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='$DB'))"
}
seedcounts() {
  q "$DB" -e "SELECT CONCAT_WS(' ', (SELECT COUNT(*) FROM roles), (SELECT COUNT(*) FROM permissions), (SELECT COUNT(*) FROM role_permissions),
    (SELECT COUNT(*) FROM payment_methods), (SELECT COUNT(*) FROM application_settings), (SELECT MAX(updated_at) FROM permissions))"
}
apply_schema() { for f in "$SQL"/schema/0[0-9][0-9]_*.sql "$SQL"/schema/1[0-9][0-9]_*.sql; do run "$f"; done; }

# On exit (also after an error) remove temp files and, in --target mode, the test harness objects.
TMP=""
cleanup() { [[ -n "$TMP" ]] && rm -rf "$TMP"; if [[ $TARGET -eq 1 ]]; then run "$HERE/900_teardown.sql" >/dev/null 2>&1 || true; fi; }
trap cleanup EXIT

FAILS=0
check() { if [[ "$2" == "$3" ]]; then echo "  PASS  $1"; else echo "  FAIL  $1 (expected '$3', got '$2')"; FAILS=$((FAILS+1)); fi; }

marker_of() { q -e "SELECT IFNULL((SELECT SCHEMA_COMMENT FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$1'), '<missing>')"; }

step "Server"
q -e "SELECT CONCAT('MariaDB ', VERSION(), ', sql_mode=', @@GLOBAL.sql_mode)"
q -e "SELECT VERSION()" | grep -q '^10\.11\.' || echo "  NOTE  approved version is MariaDB 10.11.19; results on other versions are indicative only"

if [[ $TARGET -eq 1 ]]; then
  step "Target database $DB (built by the Laravel migrations and seeders)"
  m="$(marker_of "$DB")"
  [[ "$m" == "$MARKER" ]] || { echo "Refusing: $DB does not carry the disposable-test marker (found '$m')."; exit 2; }
  # Remove harness objects an interrupted earlier run may have left (migrate:fresh drops tables and views, not routines).
  run "$HERE/900_teardown.sql"
  n_users="$(q -e "SELECT COUNT(*) FROM \`$DB\`.\`users\`")"
  [[ "$n_users" == "0" ]] || { echo "Refusing: $DB already holds $n_users user rows. Reset it first: php artisan migrate:fresh --seed --drop-views"; exit 2; }
  extra="$(q -e "SELECT IFNULL(GROUP_CONCAT(TABLE_NAME), '') FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME='migrations'")"
  echo "  NOTE  framework table outside the approved 64: ${extra:-none} (Laravel migration repository)"
  check "approved tables views sequences routines triggers" "$(objects | awk -v x="${extra:+1}" '{ $1 = $1 - (x ? 1 : 0); print }')" "64 2 3 4 21"
  check "reference data: roles permissions role_permissions payment_methods settings" "$(seedcounts | cut -d' ' -f1-5)" "3 184 478 9 12"
else
step "1. Fresh migration into $DB"
m="$(marker_of "$DB")"
if [[ "$m" != "<missing>" && "$m" != "$MARKER" ]]; then
  echo "Refusing: $DB exists and does not carry the disposable-test marker (found '$m')."; exit 2
fi
q -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '$MARKER';"
apply_schema
check "tables views sequences routines triggers" "$(objects)" "64 2 3 4 21"

step "2. Reference data seed, twice"
run "$SQL/seed/900_reference_data.sql"; first="$(seedcounts)"
sleep 1
run "$SQL/seed/900_reference_data.sql"; second="$(seedcounts)"
check "roles permissions role_permissions payment_methods settings" "$(echo "$first" | cut -d' ' -f1-5)" "3 184 478 9 12"
check "second run creates and changes nothing (same counts, same catalogue timestamp)" "$second" "$first"

step "3. Rollback and re-execution"
run "$SQL/schema/990_rollback.sql"
check "after rollback no object remains" "$(objects)" "0 0 0 0 0"
apply_schema
run "$SQL/seed/900_reference_data.sql"
check "re-executed migration" "$(objects)" "64 2 3 4 21"
check "re-executed seed" "$(seedcounts | cut -d' ' -f1-5)" "3 184 478 9 12"
fi

step "4. Conformance, integrity, references, atomicity"
for f in "$HERE"/0[0-9][0-9]_*.sql; do run "$f"; done

step "5. Concurrent reference allocation ($WORKERS sessions x $ITER transactions, one workspace)"
U4="$(q "$DB" -e "SELECT id FROM users WHERE email='user4@example.test'")"
A4="$(q "$DB" -e "SELECT id FROM accounts WHERE user_id='$U4'")"
TMP="$(mktemp -d)"
for w in $(seq 1 "$WORKERS"); do
  f="$TMP/w$w.sql"; : > "$f"
  for i in $(seq 1 "$ITER"); do
    id="$(printf 'W%02d%023d' "$w" "$i")"; sid="$(printf 'S%02d%023d' "$w" "$i")"
    printf "START TRANSACTION; CALL pmm_next_reference('%s','TXN','%s',@r); INSERT INTO transactions (id,user_id,reference,type,amount,source_account_id,created_at,updated_at) VALUES ('%s','%s',@r,'obligation_out',1.00,'%s',UTC_TIMESTAMP(),UTC_TIMESTAMP()); COMMIT;\n" \
      "$U4" "$sid" "$id" "$U4" "$A4" >> "$f"
  done
done
pids=()
for w in $(seq 1 "$WORKERS"); do ( "${CLIENT[@]}" "$DB" < "$TMP/w$w.sql" > "$TMP/w$w.out" 2>&1; echo $? > "$TMP/w$w.rc" ) & pids+=($!); done
wait "${pids[@]}"
errs=0; for w in $(seq 1 "$WORKERS"); do [[ "$(cat "$TMP/w$w.rc")" == 0 ]] || { errs=$((errs+1)); head -3 "$TMP/w$w.out"; }; done
TOTAL=$((WORKERS*ITER))
res="$(q "$DB" -e "SELECT CONCAT_WS(' ', COUNT(*), COUNT(DISTINCT reference), MAX(reference)) FROM transactions WHERE user_id='$U4'")"
last="$(q "$DB" -e "SELECT last_number FROM reference_sequences WHERE scope_key='$U4' AND prefix='TXN'")"
check "sessions finished without error" "$errs" "0"
check "rows, distinct references, highest reference" "$res" "$TOTAL $TOTAL $(printf 'TXN-%06d' "$TOTAL")"
check "counter equals rows (no gaps, no duplicates)" "$last" "$TOTAL"

step "Results"
q "$DB" -e "SELECT CONCAT(IF(passed,'  PASS  ','  FAIL  '), RPAD(area, 12, ' '), name, IF(passed, '', CONCAT('  <-- ', IFNULL(detail,'')))) FROM t_results ORDER BY n"
read -r total passed <<< "$(q "$DB" -e "SELECT COUNT(*), SUM(passed) FROM t_results")"
echo
echo "SQL assertions: $passed / $total passed;  runner checks failed: $FAILS"
run "$HERE/900_teardown.sql"
if [[ $KEEP -eq 0 ]]; then q -e "DROP DATABASE \`$DB\`"; echo "Dropped $DB."; else echo "Kept $DB (harness removed; fixture rows remain — rebuild it before reuse)."; fi
[[ "$passed" == "$total" && $FAILS -eq 0 ]]
