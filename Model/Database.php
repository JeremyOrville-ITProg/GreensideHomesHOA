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
        self::ensureDemoPaymentsAwaitReview(self::$connection);
        SubdivisionRepository::syncInventory(self::$connection);
        self::ensureSubdivisionLotRelation(self::$connection);
        self::ensureRegistrationCodes(self::$connection);
        self::ensureActionableAnnouncements(self::$connection);
        self::ensureExpenseReceiptSharing(self::$connection);

        return self::$connection;
    }

    private static function ensureSubdivisionLotRelation(PDO $db): void
    {
        $column = $db->query("SHOW COLUMNS FROM users LIKE 'subdivision_lot_id'")->fetch();
        if ($column === false) {
            $db->exec('ALTER TABLE users ADD COLUMN subdivision_lot_id VARCHAR(16) NULL AFTER house_no');
        }

        $inventory = $db->query(
            'SELECT svg_id, block_no, lot_no FROM subdivision_lots'
        )->fetchAll();
        $lotIdsByAddress = [];
        foreach ($inventory as $lot) {
            $lotIdsByAddress[$lot['block_no'] . ':' . $lot['lot_no']] = $lot['svg_id'];
        }

        $residents = $db->query(
            "SELECT id, house_no FROM users
             WHERE subdivision_lot_id IS NULL AND role = 'resident' AND house_no IS NOT NULL"
        )->fetchAll();
        $linkResident = $db->prepare(
            'UPDATE users SET subdivision_lot_id = :lot_id
             WHERE id = :id AND subdivision_lot_id IS NULL'
        );
        foreach ($residents as $resident) {
            if (!preg_match('/\b(?:block|blk)\s*(\d+)\b.*?\blot\s*(\d+)\b/i', $resident['house_no'], $match)) {
                continue;
            }
            $address = (int) $match[1] . ':' . (int) $match[2];
            if (isset($lotIdsByAddress[$address])) {
                $linkResident->execute([
                    'lot_id' => $lotIdsByAddress[$address],
                    'id' => $resident['id'],
                ]);
            }
        }

        $index = $db->query(
            "SHOW INDEX FROM users WHERE Key_name = 'idx_users_subdivision_lot'"
        )->fetch();
        if ($index === false) {
            $db->exec('CREATE INDEX idx_users_subdivision_lot ON users (subdivision_lot_id)');
        }

        $foreignKey = $db->query(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
               AND COLUMN_NAME = 'subdivision_lot_id'
               AND REFERENCED_TABLE_NAME = 'subdivision_lots'
             LIMIT 1"
        )->fetch();
        if ($foreignKey === false) {
            $db->exec(
                'ALTER TABLE users
                 ADD CONSTRAINT fk_users_subdivision_lot
                 FOREIGN KEY (subdivision_lot_id) REFERENCES subdivision_lots (svg_id)
                 ON UPDATE CASCADE ON DELETE SET NULL'
            );
        }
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

    private static function ensureRegistrationCodes(PDO $db): void
    {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS registration_codes (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                lot_id VARCHAR(16) NOT NULL,
                issued_by BIGINT UNSIGNED NOT NULL,
                code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                revoked_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_registration_codes_hash (code_hash),
                KEY idx_registration_codes_lot_created (lot_id, created_at),
                KEY idx_registration_codes_expiry (expires_at, used_at, revoked_at),
                CONSTRAINT fk_registration_codes_lot
                    FOREIGN KEY (lot_id) REFERENCES subdivision_lots (svg_id)
                    ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT fk_registration_codes_issuer
                    FOREIGN KEY (issued_by) REFERENCES users (id)
                    ON UPDATE CASCADE ON DELETE RESTRICT
            ) ENGINE=InnoDB"
        );
    }

    private static function ensureActionableAnnouncements(PDO $db): void
    {
        $columns = [
            'announcement_due_date' => 'DATE NULL',
            'announcement_audience' => "ENUM('all', 'homeowners', 'tenants', 'block') NOT NULL DEFAULT 'all'",
            'announcement_block' => 'SMALLINT UNSIGNED NULL',
            'announcement_action' => "ENUM('none', 'acknowledge', 'rsvp') NOT NULL DEFAULT 'none'",
            'linked_fee_id' => 'BIGINT UNSIGNED NULL',
        ];
        foreach ($columns as $name => $definition) {
            $column = $db->query("SHOW COLUMNS FROM posts LIKE '$name'")->fetch();
            if ($column === false) {
                $db->exec("ALTER TABLE posts ADD COLUMN $name $definition");
            }
        }

        $index = $db->query(
            "SHOW INDEX FROM posts WHERE Key_name = 'idx_posts_announcement_due'"
        )->fetch();
        if ($index === false) {
            $db->exec(
                'CREATE INDEX idx_posts_announcement_due
                 ON posts (is_announcement, announcement_due_date, announcement_action)'
            );
        }

        $foreignKey = $db->query(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts'
               AND COLUMN_NAME = 'linked_fee_id'
               AND REFERENCED_TABLE_NAME = 'fees'
             LIMIT 1"
        )->fetch();
        if ($foreignKey === false) {
            $db->exec(
                'ALTER TABLE posts
                 ADD CONSTRAINT fk_posts_announcement_fee
                 FOREIGN KEY (linked_fee_id) REFERENCES fees (id)
                 ON UPDATE CASCADE ON DELETE SET NULL'
            );
        }

        $db->exec(
            "CREATE TABLE IF NOT EXISTS announcement_responses (
                post_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                response ENUM('acknowledged', 'attending', 'not_attending') NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (post_id, user_id),
                KEY idx_announcement_responses_user (user_id, post_id),
                CONSTRAINT fk_announcement_responses_post
                    FOREIGN KEY (post_id) REFERENCES posts (id)
                    ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT fk_announcement_responses_user
                    FOREIGN KEY (user_id) REFERENCES users (id)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
        $db->exec(
            "CREATE TABLE IF NOT EXISTS announcement_reminder_deliveries (
                post_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                reminder_type ENUM('three_days', 'deadline') NOT NULL,
                sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (post_id, user_id, reminder_type),
                KEY idx_announcement_reminders_user (user_id, sent_at),
                CONSTRAINT fk_announcement_reminders_post
                    FOREIGN KEY (post_id) REFERENCES posts (id)
                    ON UPDATE CASCADE ON DELETE CASCADE,
                CONSTRAINT fk_announcement_reminders_user
                    FOREIGN KEY (user_id) REFERENCES users (id)
                    ON UPDATE CASCADE ON DELETE CASCADE
            ) ENGINE=InnoDB"
        );
    }

    private static function ensureExpenseReceiptSharing(PDO $db): void
    {
        $column = $db->query(
            "SHOW COLUMNS FROM expenses LIKE 'receipt_shared_with_residents'"
        )->fetch();
        if ($column === false) {
            $db->exec(
                'ALTER TABLE expenses
                 ADD COLUMN receipt_shared_with_residents BOOLEAN NOT NULL DEFAULT FALSE
                 AFTER receipt_image'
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

    private static function ensureDemoPaymentsAwaitReview(PDO $db): void
    {
        $statement = $db->prepare(
            "UPDATE payments
             SET status = 'pending', verified_by = NULL, verified_at = NULL,
                 remarks = 'Demo payment submitted for admin review. No money was charged.'
             WHERE provider = 'demo' AND status = 'verified'
               AND remarks = 'Demo only. No money was charged.'"
        );
        $statement->execute();
    }
}
