<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $connection = null;

    private static function loadEnv(): void
    {
        $envFile = dirname(__DIR__) . '/.env';
        if (!is_file($envFile) || !is_readable($envFile)) {
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if (getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
            }
        }
    }

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        self::loadEnv();

        $host = getenv('HOA_DB_HOST') ?: '127.0.0.1';
        $port = getenv('HOA_DB_PORT') ?: '3306';
        $database = getenv('HOA_DB_NAME') ?: 'greenside_hoa';
        $username = getenv('HOA_DB_USER') ?: 'root';
        $password = getenv('HOA_DB_PASSWORD');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $database
        );

        self::$connection = new PDO($dsn, $username, $password === false ? '' : $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        self::ensureRegistrationColumns(self::$connection);
        self::ensurePayMongoColumns(self::$connection);

        return self::$connection;
    }

    private static function ensureRegistrationColumns(PDO $db): void
    {
        $column = $db->query("SHOW COLUMNS FROM users LIKE 'occupancy_type'")->fetch();
        if ($column === false) {
            $db->exec(
                "ALTER TABLE users
                 ADD COLUMN occupancy_type ENUM('homeowner', 'tenant')
                 NOT NULL DEFAULT 'homeowner' AFTER role"
            );
        }

        $column = $db->query("SHOW COLUMNS FROM users LIKE 'ownership_proof'")->fetch();
        if ($column === false) {
            $db->exec(
                'ALTER TABLE users
                 ADD COLUMN ownership_proof VARCHAR(512) NULL AFTER occupancy_type'
            );
        }

        $column = $db->query("SHOW COLUMNS FROM users LIKE 'ownership_proof_name'")->fetch();
        if ($column === false) {
            $db->exec(
                'ALTER TABLE users
                 ADD COLUMN ownership_proof_name VARCHAR(255) NULL AFTER ownership_proof'
            );
        }
    }

    private static function ensurePayMongoColumns(PDO $db): void
    {
        $columns = $db->query("SHOW COLUMNS FROM payments LIKE 'provider'")->fetch();
        if ($columns === false) {
            $db->exec("ALTER TABLE payments ADD COLUMN provider VARCHAR(20) NULL AFTER proof_image");
        }

        $columns = $db->query("SHOW COLUMNS FROM payments LIKE 'provider_ref'")->fetch();
        if ($columns === false) {
            $db->exec("ALTER TABLE payments ADD COLUMN provider_ref VARCHAR(150) NULL AFTER provider");
        }

        $index = $db->query("SHOW INDEX FROM payments WHERE Key_name = 'idx_payments_provider_ref'")->fetch();
        if ($index === false) {
            $db->exec("CREATE INDEX idx_payments_provider_ref ON payments (provider_ref)");
        }
    }
}
