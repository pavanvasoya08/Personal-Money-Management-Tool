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
# Usage:   bash database/sql/tests/run.sh [--keep]
# Options: PMM_TEST_DB (default pmm_schema_test; must end in _test), MARIADB (client command, default
#          "mariadb"; on XAMPP for Windows use Git Bash with MARIADB="/c/xampp/mysql/bin/mysql.exe -u root").
#          PMM_WORKERS / PMM_ITERATIONS for the concurrency test (default 8 x 50).
# The database named in PMM_TEST_DB is DROPPED and re-created. Never point it at real data.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SQL="$(cd "$HERE/.." && pwd)"
DB="${PMM_TEST_DB:-pmm_schema_test}"
read -r -a CLIENT <<< "${MARIADB:-mariadb}"
WORKERS="${PMM_WORKERS:-8}"
ITER="${PMM_ITERATIONS:-50}"
KEEP=0; [[ "${1:-}" == "--keep" ]] && KEEP=1

case "$DB" in *_test) ;; *) echo "Refusing: PMM_TEST_DB must end in _test (got '$DB')."; exit 2 ;; esac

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

FAILS=0
check() { if [[ "$2" == "$3" ]]; then echo "  PASS  $1"; else echo "  FAIL  $1 (expected '$3', got '$2')"; FAILS=$((FAILS+1)); fi; }

step "Server"
q -e "SELECT CONCAT('MariaDB ', VERSION(), ', sql_mode=', @@GLOBAL.sql_mode)"
q -e "SELECT VERSION()" | grep -q '^10\.11\.' || echo "  NOTE  approved version is MariaDB 10.11.19; results on other versions are indicative only"

step "1. Fresh migration into $DB"
q -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
apply_schema
check "tables views sequences routines triggers" "$(objects)" "64 2 3 4 21"

step "2. Reference data seed, twice"
run "$SQL/seed/900_reference_data.sql"; first="$(seedcounts)"
sleep 1
run "$SQL/seed/900_reference_data.sql"; second="$(seedcounts)"
check "roles permissions role_permissions payment_methods settings" "$(echo "$first" | cut -d' ' -f1-5)" "3 184 478 9 6"
check "second run creates and changes nothing (same counts, same catalogue timestamp)" "$second" "$first"

step "3. Rollback and re-execution"
run "$SQL/schema/990_rollback.sql"
check "after rollback no object remains" "$(objects)" "0 0 0 0 0"
apply_schema
run "$SQL/seed/900_reference_data.sql"
check "re-executed migration" "$(objects)" "64 2 3 4 21"
check "re-executed seed" "$(seedcounts | cut -d' ' -f1-5)" "3 184 478 9 6"

step "4. Conformance, integrity, references, atomicity"
for f in "$HERE"/0[0-9][0-9]_*.sql; do run "$f"; done

step "5. Concurrent reference allocation ($WORKERS sessions x $ITER transactions, one workspace)"
U4="$(q "$DB" -e "SELECT id FROM users WHERE email='user4@example.test'")"
A4="$(q "$DB" -e "SELECT id FROM accounts WHERE user_id='$U4'")"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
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
if [[ $KEEP -eq 0 ]]; then q -e "DROP DATABASE \`$DB\`"; echo "Dropped $DB."; else echo "Kept $DB for inspection (harness removed)."; fi
[[ "$passed" == "$total" && $FAILS -eq 0 ]]
