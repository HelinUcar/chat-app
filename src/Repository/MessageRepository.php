<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Message persistence: add message, list messages in a group (newest first).
 */
final class MessageRepository
{
    public function __construct(private PDO $pdo) {}

    public function add(int $groupId, int $userId, string $body): array
    {
        $stmt = $this->pdo->prepare('INSERT INTO messages (group_id, user_id, body) VALUES (?, ?, ?)');
        $stmt->execute([$groupId, $userId, $body]);
        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.group_id, m.user_id, m.body, m.created_at, u.identifier AS user_identifier
             FROM messages m JOIN users u ON m.user_id = u.id WHERE m.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** List messages in group; newest first. Supports pagination via limit/offset, or only messages older than $beforeId. */
    public function listByGroup(int $groupId, int $limit = 100, int $offset = 0, ?int $beforeId = null): array
    {
        $before = $beforeId === null ? '' : 'AND m.id < ?';
        $params = $beforeId === null ? [$groupId, $limit, $offset] : [$groupId, $beforeId, $limit, $offset];
        $stmt = $this->pdo->prepare(
            "SELECT m.id, m.group_id, m.user_id, m.body, m.created_at, u.identifier AS user_identifier
             FROM messages m JOIN users u ON m.user_id = u.id
             WHERE m.group_id = ? {$before} ORDER BY m.created_at DESC, m.id DESC LIMIT ? OFFSET ?"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
