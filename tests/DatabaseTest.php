<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Databases created before unread counts existed must keep working.
 */
final class DatabaseTest extends TestCase
{
    public function test_old_database_gets_the_read_marker_and_old_messages_count_as_read(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'chat');
        $old  = new PDO("sqlite:{$file}");
        $old->exec(str_replace(
            '    last_read_message_id INTEGER NOT NULL DEFAULT 0,',
            '',
            file_get_contents(dirname(__DIR__) . '/data/schema.sql'),
        ));
        $old->exec("INSERT INTO users (identifier) VALUES ('alice')");
        $old->exec("INSERT INTO groups (name, created_by_user_id) VALUES ('Old', 1)");
        $old->exec('INSERT INTO group_members (group_id, user_id) VALUES (1, 1)');
        $old->exec("INSERT INTO messages (group_id, user_id, body) VALUES (1, 1, 'a'), (1, 1, 'b')");
        $old = null;

        $dsn = getenv('CHAT_DB_DSN');
        putenv("CHAT_DB_DSN=sqlite:{$file}");
        Database::reset();
        try {
            $marker = Database::get()->query('SELECT last_read_message_id FROM group_members')->fetchColumn();
            $this->assertSame(2, $marker);
        } finally {
            Database::reset();
            putenv("CHAT_DB_DSN={$dsn}");
            unlink($file);
        }
    }
}
