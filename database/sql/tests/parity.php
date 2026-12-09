<?php

/**
 * PMM schema parity check — compares two MariaDB schemas object by object.
 *
 * Reference: a database built from the approved Phase 3 SQL (database/sql/schema).
 * Candidate: a database built by the Laravel migrations (database/migrations).
 *
 * Compares tables, views and sequences; every column (position, type, nullability, default, generated
 * expression, collation); every index (name, uniqueness, type, column order); every foreign key (columns,
 * referenced table/columns, delete and update rules); every CHECK constraint; every trigger, procedure and
 * view definition; and sequence settings. Laravel's own `migrations` table is reported separately and is
 * not part of the approved 64.
 *
 * Read-only: it runs SELECT / SHOW statements only.
 *
 * Usage:   php database/sql/tests/parity.php <reference_db> <candidate_db>
 * Env:     PMM_DB_HOST (127.0.0.1), PMM_DB_PORT (3306), PMM_DB_USER (root), PMM_DB_PASSWORD ('')
 * Exit:    0 = identical, 1 = differences found, 2 = usage or connection error.
 */

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php parity.php <reference_db> <candidate_db>\n");
    exit(2);
}
[$_, $refDb, $candDb] = $argv;

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', getenv('PMM_DB_HOST') ?: '127.0.0.1', getenv('PMM_DB_PORT') ?: '3306'),
        getenv('PMM_DB_USER') ?: 'root',
        getenv('PMM_DB_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
    );
} catch (PDOException $e) {
    fwrite(STDERR, 'Connection failed: '.$e->getMessage()."\n");
    exit(2);
}

const FRAMEWORK_EXTRA = ['migrations'];

/** @return array<string, string> key => normalized description */
function snapshot(PDO $pdo, string $db): array
{
    $s = [];
    $q = function (string $sql, array $args = []) use ($pdo): array {
        $st = $pdo->prepare($sql);
        $st->execute($args);

        return $st->fetchAll();
    };
    $exists = $q('SELECT COUNT(*) AS n FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$db]);
    if ((int) $exists[0]['n'] === 0) {
        fwrite(STDERR, "Database not found: {$db}\n");
        exit(2);
    }
    $norm = fn (?string $v): string => preg_replace('/\s+/', ' ', trim((string) $v)) ?? '';
    $stripDb = fn (string $v): string => str_replace(["`{$db}`.", "{$db}."], '', $v);

    foreach ($q('SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$db]) as $r) {
        if (in_array($r['TABLE_NAME'], FRAMEWORK_EXTRA, true)) {
            continue;
        }
        $s["object {$r['TABLE_NAME']}"] = "{$r['TABLE_TYPE']} engine={$r['ENGINE']} collation={$r['TABLE_COLLATION']}";
    }
    foreach ($q('SELECT TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?', [$db]) as $r) {
        if (in_array($r['TABLE_NAME'], FRAMEWORK_EXTRA, true)) {
            continue;
        }
        $s["column {$r['TABLE_NAME']}.{$r['COLUMN_NAME']}"] = sprintf(
            'pos=%s type=%s null=%s default=%s extra=%s generated=%s collation=%s',
            $r['ORDINAL_POSITION'], $r['COLUMN_TYPE'], $r['IS_NULLABLE'], $r['COLUMN_DEFAULT'] ?? '-',
            $norm($r['EXTRA']), $norm($r['GENERATION_EXPRESSION']), $r['COLLATION_NAME'] ?? '-'
        );
    }
    $idx = [];
    foreach ($q('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX', [$db]) as $r) {
        if (in_array($r['TABLE_NAME'], FRAMEWORK_EXTRA, true)) {
            continue;
        }
        $k = "index {$r['TABLE_NAME']}.{$r['INDEX_NAME']}";
        $idx[$k]['head'] = ($r['NON_UNIQUE'] === '0' || $r['NON_UNIQUE'] === 0 ? 'unique ' : '').$r['INDEX_TYPE'];
        $idx[$k]['cols'][] = $r['COLUMN_NAME'].($r['SUB_PART'] ? "({$r['SUB_PART']})" : '');
    }
    foreach ($idx as $k => $v) {
        $s[$k] = $v['head'].' ('.implode(', ', $v['cols']).')';
    }
    $fk = [];
    foreach ($q('SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE
                 FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                   ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
                 WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION', [$db]) as $r) {
        $k = "foreign key {$r['TABLE_NAME']}.{$r['CONSTRAINT_NAME']}";
        $fk[$k]['cols'][] = $r['COLUMN_NAME'];
        $fk[$k]['ref'][] = $r['REFERENCED_COLUMN_NAME'];
        $fk[$k]['meta'] = "{$r['REFERENCED_TABLE_NAME']} delete={$r['DELETE_RULE']} update={$r['UPDATE_RULE']}";
    }
    foreach ($fk as $k => $v) {
        $s[$k] = '('.implode(', ', $v['cols']).') -> '.$v['meta'].' ('.implode(', ', $v['ref']).')';
    }
    foreach ($q('SELECT TABLE_NAME, CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?', [$db]) as $r) {
        $s["check {$r['TABLE_NAME']}.{$r['CONSTRAINT_NAME']}"] = $norm($r['CHECK_CLAUSE']);
    }
    foreach ($q('SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING, EVENT_MANIPULATION, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?', [$db]) as $r) {
        $s["trigger {$r['TRIGGER_NAME']}"] = "{$r['ACTION_TIMING']} {$r['EVENT_MANIPULATION']} ON {$r['EVENT_OBJECT_TABLE']}: ".$norm($r['ACTION_STATEMENT']);
    }
    foreach ($q('SELECT ROUTINE_NAME, ROUTINE_TYPE, ROUTINE_DEFINITION FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?', [$db]) as $r) {
        $params = $q('SELECT PARAMETER_MODE, PARAMETER_NAME, DTD_IDENTIFIER FROM information_schema.PARAMETERS WHERE SPECIFIC_SCHEMA = ? AND SPECIFIC_NAME = ? ORDER BY ORDINAL_POSITION', [$db, $r['ROUTINE_NAME']]);
        $sig = implode(', ', array_map(fn ($p) => trim(($p['PARAMETER_MODE'] ?? '').' '.$p['PARAMETER_NAME'].' '.$p['DTD_IDENTIFIER']), $params));
        $s["routine {$r['ROUTINE_NAME']}"] = "{$r['ROUTINE_TYPE']}({$sig}): ".$norm($r['ROUTINE_DEFINITION']);
    }
    foreach ($q('SELECT TABLE_NAME, VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [$db]) as $r) {
        $s["view definition {$r['TABLE_NAME']}"] = $stripDb($norm($r['VIEW_DEFINITION']));
    }
    foreach ($q("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'SEQUENCE'", [$db]) as $r) {
        $seq = $pdo->query("SELECT start_value, minimum_value, maximum_value, increment, cache_size, cycle_option FROM `{$db}`.`{$r['TABLE_NAME']}`")->fetch();
        $s["sequence {$r['TABLE_NAME']}"] = implode(' ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($seq), $seq));
    }
    ksort($s);

    return $s;
}

$ref = snapshot($pdo, $refDb);
$cand = snapshot($pdo, $candDb);
$diff = 0;
foreach (array_unique(array_merge(array_keys($ref), array_keys($cand))) as $k) {
    $a = $ref[$k] ?? null;
    $b = $cand[$k] ?? null;
    if ($a === $b) {
        continue;
    }
    $diff++;
    echo $a === null ? "+ only in {$candDb}: {$k}\n    {$b}\n" : ($b === null ? "- only in {$refDb}: {$k}\n    {$a}\n" : "~ differs: {$k}\n    {$refDb}: {$a}\n    {$candDb}: {$b}\n");
}
$extra = $pdo->prepare("SELECT GROUP_CONCAT(TABLE_NAME) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('".implode("','", FRAMEWORK_EXTRA)."')");
$extra->execute([$candDb]);
$counts = fn (array $s, string $p) => count(array_filter(array_keys($s), fn ($k) => str_starts_with($k, $p)));
printf(
    "\nCompared %d objects: %d tables/views/sequences, %d columns, %d indexes, %d foreign keys, %d checks, %d triggers, %d routines.\n",
    count($ref), $counts($ref, 'object '), $counts($ref, 'column '), $counts($ref, 'index '), $counts($ref, 'foreign key '),
    $counts($ref, 'check '), $counts($ref, 'trigger '), $counts($ref, 'routine ')
);
echo 'Framework tables outside the approved schema in '.$candDb.': '.($extra->fetchColumn() ?: 'none')."\n";
echo $diff === 0 ? "PARITY: identical\n" : "PARITY: {$diff} difference(s)\n";
exit($diff === 0 ? 0 : 1);
