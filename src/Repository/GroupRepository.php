<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Group persistence: groups, their members, and how far each member has read.
 */
final class GroupRepository
{
    public function __construct(private PDO $pdo) {}

    public function create(string $name, int $createdByUserId): array
    {
        $stmt = $this->pdo->prepare('INSERT INTO groups (name, created_by_user_id) VALUES (?, ?)');
        $stmt->execute([$name, $createdByUserId]);
        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id);
    }

    /** Get group by id; null if not found. */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, created_by_user_id, created_at FROM groups WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * List all groups, newest first, as seen by one user (null for an anonymous caller).
     * unread_count and last_message are filled in only for groups the user is a member of.
     */
    public function listAll(?int $userId = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.name, g.created_by_user_id, g.created_at,
                    (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) AS member_count,
                    gm.user_id IS NOT NULL AS is_member,
                    (SELECT COUNT(*) FROM messages m
                     WHERE m.group_id = g.id AND m.id > gm.last_read_message_id AND m.user_id <> gm.user_id) AS unread_count,
                    lm.id AS last_id, substr(lm.body, 1, 140) AS last_body, lm.created_at AS last_created_at,
                    lu.identifier AS last_user
             FROM groups g
             LEFT JOIN group_members gm ON gm.group_id = g.id AND gm.user_id = ?
             LEFT JOIN messages lm ON gm.user_id IS NOT NULL
                                  AND lm.id = (SELECT MAX(id) FROM messages WHERE group_id = g.id)
             LEFT JOIN users lu ON lu.id = lm.user_id
             ORDER BY g.created_at DESC, g.id DESC'
        );
        $stmt->execute([$userId]);

        return array_map(static fn (array $row): array => [
            'id'                 => $row['id'],
            'name'               => $row['name'],
            'created_by_user_id' => $row['created_by_user_id'],
            'created_at'         => $row['created_at'],
            'member_count'       => $row['member_count'],
            'is_member'          => (bool) $row['is_member'],
            'unread_count'       => $row['unread_count'],
            'last_message'       => $row['last_id'] === null ? null : [
                'id'              => $row['last_id'],
                'body'            => $row['last_body'],
                'user_identifier' => $row['last_user'],
                'created_at'      => $row['last_created_at'],
            ],
        ], $stmt->fetchAll());
    }

    /** Add member; ignored if already a member (idempotent). Messages sent before joining count as read. */
    public function addMember(int $groupId, int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT OR IGNORE INTO group_members (group_id, user_id, last_read_message_id)
             VALUES (?, ?, (SELECT COALESCE(MAX(id), 0) FROM messages WHERE group_id = ?))'
        );
        $stmt->execute([$groupId, $userId, $groupId]);
    }

    /** Remove member; does nothing if the user is not a member (idempotent). */
    public function removeMember(int $groupId, int $userId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM group_members WHERE group_id = ? AND user_id = ?');
        $stmt->execute([$groupId, $userId]);
    }

    /** List members in the order they joined. */
    public function listMembers(int $groupId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.identifier, gm.joined_at
             FROM group_members gm JOIN users u ON u.id = gm.user_id
             WHERE gm.group_id = ? ORDER BY gm.joined_at, gm.rowid'
        );
        $stmt->execute([$groupId]);
        return $stmt->fetchAll();
    }

    /** Move the read marker forward, never back, and never past the newest message in the group. */
    public function markRead(int $groupId, int $userId, int $messageId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE group_members SET last_read_message_id = MAX(
                 last_read_message_id,
                 MIN(CAST(? AS INTEGER), (SELECT COALESCE(MAX(id), 0) FROM messages WHERE group_id = group_members.group_id))
             ) WHERE group_id = ? AND user_id = ?'
        );
        $stmt->execute([$messageId, $groupId, $userId]);
    }

    public function isMember(int $groupId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ?');
        $stmt->execute([$groupId, $userId]);
        return $stmt->fetch() !== false;
    }
}
