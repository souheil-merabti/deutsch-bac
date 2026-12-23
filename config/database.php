<?php
/**
 * Database connection (PDO) for Deutsch Bac.
 * Reads credentials from .env (never commit .env to Git).
 */

declare(strict_types=1);

function db_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value);
        $value = trim($value, "\"'");

        // .env hat immer Vorrang (putenv ist auf manchen Hostern deaktiviert,
        // z. B. InfinityFree - dann liefert getenv() falsche/leere Werte).
        if (function_exists('putenv')) {
            @putenv("{$key}={$value}");
        }
        $_ENV[$key]    = $value;
        $_SERVER[$key] = $value;
    }
}

db_load_env(__DIR__ . '/../.env');

function db_env(string $key, ?string $default = null): ?string
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string) $_SERVER[$key];
    }
    $value = getenv($key);
    return $value !== false && $value !== '' ? $value : $default;
}

/**
 * Returns a shared PDO connection (created once per request).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host    = db_env('DB_HOST', 'localhost');
    $port    = db_env('DB_PORT', '3306');
    $dbname  = db_env('DB_DATABASE', 'deutsch_bac');
    $user    = db_env('DB_USERNAME', 'root');
    $pass    = db_env('DB_PASSWORD', '');
    $charset = db_env('DB_CHARSET', 'utf8mb4');

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        // Never leak credentials; log message only.
        throw new RuntimeException('Database connection failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
    }

    return $pdo;
}

/**
 * Basis-Pfad der App im Browser: '' online (Domain-Wurzel),
 * '/Application' lokal unter XAMPP (localhost/Application/...).
 * Wird aus dem Dateisystem abgeleitet (config/ liegt im App-Ordner),
 * NICHT aus der gerade aufgerufenen Seite - so bleibt er richtig,
 * egal ob die Seite im Hauptordner oder in einem Unterordner liegt.
 */
function appBasePath(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $norm = static fn (string $p): string => rtrim(str_replace('\\', '/', $p), '/');
    $appRoot = $norm((string) (realpath(__DIR__ . '/..') ?: dirname(__DIR__)));

    $docRootRaw = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($docRootRaw !== '') {
        $docRoot = $norm((string) (realpath($docRootRaw) ?: $docRootRaw));
        if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
            $rest = substr($appRoot, strlen($docRoot));
            if ($rest === '' || str_starts_with($rest, '/')) {
                return $base = $rest;
            }
        }
    }

    // Rueckfall: aus SCRIPT_FILENAME + SCRIPT_NAME ableiten.
    $scriptFile = $norm((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if ($scriptFile !== '' && $scriptName !== '') {
        $scriptDir = $norm(dirname($scriptFile));
        if (strcasecmp($scriptDir, $appRoot) === 0 || stripos($scriptDir, $appRoot . '/') === 0) {
            $sub = trim(substr($scriptDir, strlen($appRoot)), '/');
            $urlDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($sub !== '' && strcasecmp(substr($urlDir, -strlen($sub) - 1), '/' . $sub) === 0) {
                $urlDir = substr($urlDir, 0, -strlen($sub) - 1);
            }
            return $base = ($urlDir === '/' ? '' : $urlDir);
        }
    }
    return $base = '';
}

/** Absolute App-URL fuer Weiterleitungen, z. B. appUrl('login.php'). */
function appUrl(string $path): string
{
    if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $path) === 1) {
        return $path;
    }
    return appBasePath() . '/' . ltrim($path, '/');
}
