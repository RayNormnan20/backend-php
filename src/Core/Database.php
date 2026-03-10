<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static $instance = null;
    private static $columnsCache = [];
    private $pdo;

    private function __construct()
    {
        $useSupabase = self::envBool('SUPABASE_ENABLED', false) || self::envBool('USE_SUPABASE', false);

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if ($useSupabase) {
            if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
                throw new \RuntimeException("Database connection failed: falta el driver PDO para PostgreSQL (pdo_pgsql). Habilítalo en tu php.ini o pon SUPABASE_ENABLED=false para usar MySQL.");
            }

            $databaseUrl = $_ENV['SUPABASE_DATABASE_URL'] ?? ($_ENV['DATABASE_URL'] ?? '');
            $sslmode = $_ENV['DB_SSLMODE'] ?? 'require';

            $host = null;
            $port = null;
            $db = null;
            $user = null;
            $pass = null;

            if (is_string($databaseUrl) && trim($databaseUrl) !== '') {
                $parsed = self::parseDatabaseUrl($databaseUrl);
                $host = $parsed['host'] ?? null;
                $port = $parsed['port'] ?? null;
                $db = $parsed['db'] ?? null;
                $user = $parsed['user'] ?? null;
                $pass = $parsed['pass'] ?? null;
            } else {
                $host = $_ENV['DB_HOST'] ?? null;
                $port = $_ENV['DB_PORT'] ?? null;
                $db = $_ENV['DB_NAME'] ?? null;
                $user = $_ENV['DB_USER'] ?? null;
                $pass = $_ENV['DB_PASSWORD'] ?? null;
            }

            if ((!is_string($host) || trim($host) === '') && (!is_string($databaseUrl) || trim($databaseUrl) === '')) {
                throw new \RuntimeException("Database connection failed: SUPABASE_ENABLED=true pero falta SUPABASE_DATABASE_URL (o DATABASE_URL) y también faltan DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASSWORD");
            }

            if (!is_string($host) || $host === '') $host = 'localhost';
            if (!is_string($port) || $port === '') $port = '5432';
            if (!is_string($db) || $db === '') $db = 'postgres';
            if (!is_string($user) || $user === '') $user = 'postgres';
            if (!is_string($pass)) $pass = '';

            $dsn = "pgsql:host={$host};port={$port};dbname={$db};sslmode={$sslmode}";
            if (strpos($host, '.pooler.supabase.com') !== false || $port === '6543') {
                $options[PDO::ATTR_EMULATE_PREPARES] = true;
            }

            try {
                $this->pdo = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                throw new \RuntimeException("Database connection failed: " . $e->getMessage());
            }
            return;
        }

        $host = $_ENV['DB_HOST'] ?? 'localhost';
        $port = $_ENV['DB_PORT'] ?? 3306;
        $db   = $_ENV['DB_NAME'] ?? 'test';
        $user = $_ENV['DB_USER'] ?? 'root';
        $pass = $_ENV['DB_PASSWORD'] ?? '';
        $charset = 'utf8mb4';

        if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
            throw new \RuntimeException("Database connection failed: falta el driver PDO para MySQL (pdo_mysql). Habilítalo en tu php.ini.");
        }

        $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $this->pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            throw new \RuntimeException("Database connection failed: " . $e->getMessage());
        }
    }

    public static function getConnection()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance->pdo;
    }

    public static function getDriverName(): string
    {
        $pdo = self::getConnection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return is_string($driver) ? $driver : 'unknown';
    }

    public static function tableHasColumn(string $table, string $column): bool
    {
        $driver = self::getDriverName();
        $schema = $_ENV['DB_SCHEMA'] ?? 'public';
        $cacheKey = $driver . '|' . $schema . '|' . $table;

        if (!isset(self::$columnsCache[$cacheKey])) {
            $db = self::getConnection();
            $cols = [];

            if ($driver === 'pgsql') {
                $stmt = $db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = ? AND table_name = ?');
                $stmt->execute([(string) $schema, (string) $table]);
                $rows = $stmt->fetchAll();
                foreach ($rows as $row) {
                    if (!empty($row['column_name'])) {
                        $cols[(string) $row['column_name']] = true;
                    }
                }
            } else {
                $stmt = $db->prepare("SHOW COLUMNS FROM `$table`");
                $stmt->execute();
                $rows = $stmt->fetchAll();
                foreach ($rows as $row) {
                    if (!empty($row['Field'])) {
                        $cols[(string) $row['Field']] = true;
                    }
                }
            }

            self::$columnsCache[$cacheKey] = $cols;
        }

        return !empty(self::$columnsCache[$cacheKey][$column]);
    }

    private static function envBool(string $key, bool $default): bool
    {
        $raw = $_ENV[$key] ?? null;
        if (!is_string($raw)) return $default;
        $v = strtolower(trim($raw));
        if ($v === '1' || $v === 'true' || $v === 'yes' || $v === 'on') return true;
        if ($v === '0' || $v === 'false' || $v === 'no' || $v === 'off' || $v === '') return false;
        return $default;
    }

    private static function parseDatabaseUrl(string $url): array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            if (preg_match('~^(?<scheme>postgres(?:ql)?)://(?:(?<user>[^:/?#]+)(?::(?<pass>[^@/?#]*))?@)?(?<host>[^:/?#]+)(?::(?<port>\d+))?(?:/(?<db>[^?#]*))?~', $url, $m)) {
                return [
                    'host' => $m['host'] !== '' ? $m['host'] : null,
                    'port' => $m['port'] !== '' ? (string) $m['port'] : null,
                    'db' => $m['db'] !== '' ? (string) $m['db'] : null,
                    'user' => $m['user'] !== '' ? (string) $m['user'] : null,
                    'pass' => array_key_exists('pass', $m) && $m['pass'] !== '' ? (string) $m['pass'] : null,
                ];
            }
            return [];
        }

        $db = null;
        if (isset($parts['path'])) {
            $path = ltrim((string) $parts['path'], '/');
            if ($path !== '') $db = $path;
        }

        return [
            'host' => $parts['host'] ?? null,
            'port' => isset($parts['port']) ? (string) $parts['port'] : null,
            'db' => $db,
            'user' => $parts['user'] ?? null,
            'pass' => $parts['pass'] ?? null
        ];
    }
}
