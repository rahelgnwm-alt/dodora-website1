<?php
declare(strict_types=1);

define('DB_HOST', getenv('DODORA_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DODORA_DB_PORT') ?: '3306');
define('DB_NAME', getenv('DODORA_DB_NAME') ?: 'dodora_db');
define('DB_USER', getenv('DODORA_DB_USER') ?: 'root');
define('DB_PASS', getenv('DODORA_DB_PASS') !== false ? getenv('DODORA_DB_PASS') : '');

/**
 * Returns a shared PDO connection to dodora_db, creating the database and tables if needed.
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
    } catch (PDOException $e) {
        // Database may not exist yet — connect without dbname and initialize schema
        $dsnRoot = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
        $rootPdo = new PDO($dsnRoot, DB_USER, DB_PASS, $opts);
        $rootPdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $rootPdo->exec('USE `' . DB_NAME . '`');
        $pdo = $rootPdo;
    }

    ensure_schema_and_seed($pdo);
    return $pdo;
}

function ensure_schema_and_seed(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
    if (!$stmt->fetchColumn()) {
        $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
        if ($schemaSql !== false) {
            // Execute statements one by one (ignoring USE/CREATE DATABASE lines if already selected)
            $statements = array_filter(array_map('trim', explode(';', $schemaSql)));
            foreach ($statements as $sql) {
                if ($sql === '' || str_starts_with($sql, '--')) {
                    continue;
                }
                if (preg_match('/^(CREATE DATABASE|USE)\b/i', $sql)) {
                    continue;
                }
                $pdo->exec($sql);
            }
        }
    }

    require_once __DIR__ . '/seed.php';
    seed_database($pdo);
}
