<?php
/**
 * Database connection.
 * Reads configuration from environment variables (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS)
 * or from gitignored config.local.php / .env. Never falls back to hardcoded default passwords.
 */

date_default_timezone_set('Asia/Kolkata');

function load_db_config(): array {
    $localFile = __DIR__ . '/../config.local.php';
    $fileCfg = [];
    if (is_file($localFile)) {
        $loaded = require $localFile;
        if (is_array($loaded)) {
            $fileCfg = $loaded;
        }
    }

    // Optional .env file support (simple KEY=VALUE lines)
    $envFile = __DIR__ . '/../.env';
    if (is_file($envFile)) {
        $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v, " \t\n\r\0\x0B\"'");
                if (!isset($fileCfg[$k])) {
                    $fileCfg[$k] = $v;
                }
            }
        }
    }

    $resolve = static function (string $key) use ($fileCfg): ?string {
        $env = getenv($key);
        if ($env !== false) {
            return $env;
        }
        if (array_key_exists($key, $fileCfg) && $fileCfg[$key] !== null) {
            return (string)$fileCfg[$key];
        }
        return null;
    };

    return [
        'host'    => $resolve('DB_HOST'),
        'port'    => $resolve('DB_PORT') ?? '3306',
        'name'    => $resolve('DB_NAME'),
        'user'    => $resolve('DB_USER'),
        'pass'    => $resolve('DB_PASS'),
        'charset' => $resolve('DB_CHARSET') ?? 'utf8mb4',
    ];
}

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $cfg = load_db_config();
    if (empty($cfg['host']) || empty($cfg['name']) || empty($cfg['user']) || $cfg['pass'] === null) {
        error_log('[DB] Missing database configuration (DB_HOST, DB_NAME, DB_USER, DB_PASS).');
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code(503);
        }
        die('Database configuration is missing. Set DB_* environment variables or create config.local.php from config.local.php.example.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'], $cfg['port'], $cfg['name'], $cfg['charset']
    );

    try {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        if (!in_array($cfg['host'], ['localhost', '127.0.0.1'], true)) {
            $caFile = __DIR__ . '/cacert.pem';
            if (is_file($caFile)) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
            }
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        $pdo->exec("SET time_zone = '+05:30'");
    } catch (PDOException $e) {
        error_log('[DB] Connection failed: ' . $e->getMessage());
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code(503);
        }
        die('A database error occurred. Please try again later.');
    }

    return $pdo;
}
