<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Group persistence: create group, list all, get one, add member, check membership.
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

    /** List all groups ordered newest first. */
    public function listAll(): array
    {
        $stmt = $this->pdo->query('SELECT id, name, created_by_user_id, created_at FROM groups ORDER BY created_at DESC');
        return $stmt->fetchAll();
    }

    /** Add member; silently ignored if already a member (idempotent). */
    public function addMember(int $groupId, int $userId): void
    {
        $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO group_members (group_id, user_id) VALUES (?, ?)');
        $stmt->execute([$groupId, $userId]);
    }

    public function isMember(int $groupId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM group_members WHERE group_id = ? AND user_id = ?');
        $stmt->execute([$groupId, $userId]);
        return $stmt->fetch() !== false;
    }
}
