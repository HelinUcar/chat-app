<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * SQLite connection factory. Runs schema once if tables are missing.
 * Set CHAT_DB_DSN env var to override the default path (useful for tests: sqlite::memory:).
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function dsn(): string
    {
        $env = getenv('CHAT_DB_DSN');
        if ($env !== false && $env !== '') {
            return $env;
        }
        $dir = dirname(__DIR__) . '/data';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return 'sqlite:' . $dir . '/chat.sqlite';
    }

    public static function get(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = new PDO(self::dsn(), null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::migrateIfNeeded(self::$pdo);
        }
        return self::$pdo;
    }

    /** Run schema DDL if the tables do not yet exist. */
    private static function migrateIfNeeded(PDO $pdo): void
    {
        $exists = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
        if ($exists) {
            return;
        }
        $pdo->exec(file_get_contents(dirname(__DIR__) . '/data/schema.sql'));
    }

    /** Reset the singleton — required between tests that use :memory: DSN. */
    public static function reset(): void
    {
        self::$pdo = null;
    }
}
