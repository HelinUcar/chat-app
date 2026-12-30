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

    /** Run schema DDL if the tables do not yet exist; otherwise bring older tables up to date. */
    private static function migrateIfNeeded(PDO $pdo): void
    {
        $exists = $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
        if ($exists) {
            self::addLastReadColumn($pdo);
            return;
        }
        $pdo->exec(file_get_contents(dirname(__DIR__) . '/data/schema.sql'));
    }

    /** Upgrade databases created before unread counts existed; their old messages count as read. */
    private static function addLastReadColumn(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(group_members)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (in_array('last_read_message_id', $columns, true)) {
            return;
        }
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE group_members ADD COLUMN last_read_message_id INTEGER NOT NULL DEFAULT 0');
        $pdo->exec(
            'UPDATE group_members SET last_read_message_id =
             (SELECT COALESCE(MAX(id), 0) FROM messages WHERE group_id = group_members.group_id)'
        );
        $pdo->commit();
    }

    /** Reset the singleton — required between tests that use :memory: DSN. */
    public static function reset(): void
    {
        self::$pdo = null;
    }
}
