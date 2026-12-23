<?php
/**
 * Runs all SQL migrations in database/migrations, in filename order.
 * Usage: php database/migrate.php [--fresh]
 *
 *   --fresh  drops and recreates every known table before migrating
 *            (development only — destroys all data).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const MIGRATIONS_DIR = __DIR__ . '/migrations';

// Tables in FK-safe drop order (children before parents) — used only by --fresh.
const TABLES_DROP_ORDER = [
    'notifications',
    'user_achievements',
    'achievements',
    'daily_activity',
    'user_stats',
    'xp_transactions',
    'lesson_progress',
    'question_attempts',
    'exercise_attempts',
    'bac_exams',
    'question_options',
    'questions',
    'exercises',
    'question_types',
    'lesson_resources',
    'lessons',
    'sections',
    'subjects',
    'user_profiles',
    'users',
    'migrations',
];

function out(string $msg): void
{
    fwrite(STDOUT, $msg . PHP_EOL);
}

function fail(string $msg): never
{
    fwrite(STDERR, "ERROR: {$msg}" . PHP_EOL);
    exit(1);
}

function ensure_migrations_table(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS migrations (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration   VARCHAR(255) NOT NULL,
            executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_migrations_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function already_applied(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT migration FROM migrations');
    return array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
}

function run_fresh_drop(PDO $pdo): void
{
    out('--fresh: dropping existing tables...');
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (TABLES_DROP_ORDER as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    out('--fresh: done.');
}

function split_statements(string $sql): array
{
    // Migration files here don't use DELIMITER blocks, so a plain
    // semicolon split (ignoring empties/comments) is sufficient.
    $parts = array_map('trim', explode(';', $sql));
    return array_values(array_filter($parts, static fn ($p) => $p !== ''));
}

function main(array $argv): void
{
    $fresh = in_array('--fresh', $argv, true);

    out('Connecting to database...');
    $pdo = db();
    out('Connected to `' . db_env('DB_DATABASE') . '` on ' . db_env('DB_HOST') . '.');

    if ($fresh) {
        run_fresh_drop($pdo);
    }

    ensure_migrations_table($pdo);
    $applied = already_applied($pdo);

    $files = glob(MIGRATIONS_DIR . '/*.sql');
    sort($files, SORT_STRING);

    if (empty($files)) {
        fail('No migration files found in ' . MIGRATIONS_DIR);
    }

    $ran = 0;

    foreach ($files as $file) {
        $name = basename($file);

        if (isset($applied[$name])) {
            out("SKIP   {$name} (already applied)");
            continue;
        }

        $sql = file_get_contents($file);
        if ($sql === false) {
            fail("Could not read {$file}");
        }

        $statements = split_statements($sql);

        try {
            // DDL statements (CREATE TABLE, etc.) cause an implicit commit in
            // MySQL/MariaDB, so these run outside an explicit transaction.
            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }

            $stmt = $pdo->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
            $stmt->execute(['migration' => $name]);

            out("OK     {$name}");
            $ran++;
        } catch (Throwable $e) {
            fail("Migration {$name} failed: " . $e->getMessage());
        }
    }

    out('---');
    out($ran > 0 ? "Done. {$ran} migration(s) applied." : 'Done. Nothing to apply, schema is up to date.');
}

main($argv);
