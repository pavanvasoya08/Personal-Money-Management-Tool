<?php

/*
| Test bootstrap: every `php artisan test` / `vendor/bin/phpunit` run gets its OWN temporary database.
|
| Owner decision (Phase 5): no test database to create or maintain, and pmm_development is never wiped. This
| file creates `pmm_autotest_<random>` with the disposable marker comment, points the run at it, and drops
| it when the run ends. Leftovers of an interrupted run (same prefix AND marker) are dropped at the next start.
| Nothing else is ever dropped. The MariaDB account in .env needs CREATE and DROP privileges (XAMPP's root has
| them). Connection details are read from .env; no credential is stored here.
*/

require __DIR__.'/../vendor/autoload.php';

(static function (): void {
    $root = dirname(__DIR__);
    if (is_file($root.'/.env')) {
        Dotenv\Dotenv::createImmutable($root)->safeLoad();
    }

    $env = static fn (string $key, ?string $default = null): ?string => ($v = $_SERVER[$key] ?? $_ENV[$key] ?? getenv($key)) === false || $v === null ? $default : (string) $v;

    $marker = 'pmm:disposable-test-database';
    $prefix = 'pmm_autotest_';
    $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $env('DB_HOST', '127.0.0.1'), $env('DB_PORT', '3306'));

    try {
        $pdo = new PDO($dsn, $env('DB_USERNAME', 'root'), $env('DB_PASSWORD', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        fwrite(STDERR, "\nCannot connect to MariaDB with the .env credentials to create the temporary test database: {$e->getMessage()}\n");
        exit(1);
    }

    $dropIfOurs = static function (PDO $pdo, string $name) use ($marker, $prefix): void {
        if (! preg_match('/^'.preg_quote($prefix, '/').'[a-f0-9]{8}$/', $name)) {
            return;
        }
        $stmt = $pdo->prepare('SELECT SCHEMA_COMMENT FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
        $stmt->execute([$name]);
        if ($stmt->fetchColumn() === $marker) {
            $pdo->exec("DROP DATABASE `{$name}`");
        }
    };

    foreach ($pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'pmm\\_autotest\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $stale) {
        $dropIfOurs($pdo, $stale);
    }

    $name = $prefix.bin2hex(random_bytes(4));
    $pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '{$marker}'");

    putenv("DB_DATABASE={$name}");
    $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $name;

    register_shutdown_function(static function () use ($dsn, $env, $name, $dropIfOurs): void {
        try {
            $dropIfOurs(new PDO($dsn, $env('DB_USERNAME', 'root'), $env('DB_PASSWORD', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]), $name);
        } catch (Throwable) {
            // The next run drops it.
        }
    });
})();
