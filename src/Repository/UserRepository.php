<?php

declare(strict_types=1);

namespace App\Repository;

use InvalidArgumentException;
use PDO;

/**
 * User persistence. Users are identified by a token/username (no login); created on first use.
 */
final class UserRepository
{
    private const MAX_IDENTIFIER_LENGTH = 255;

    public function __construct(private PDO $pdo) {}

    /** Find user by id; returns null if not found. */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, identifier, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Find user by identifier without creating one; returns null if not found. */
    public function findByIdentifier(string $identifier): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, identifier, created_at FROM users WHERE identifier = ?');
        $stmt->execute([$identifier]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Find or create user by identifier (e.g. token or username); returns user row.
     *
     * @throws InvalidArgumentException if identifier is empty or is not valid UTF-8, or exceeds the max length
     */
    public function findOrCreateByIdentifier(string $identifier): array
    {
        if ($identifier === '') {
            throw new InvalidArgumentException('User identifier must not be empty');
        }
        if (!mb_check_encoding($identifier, 'UTF-8')) {
            throw new InvalidArgumentException('User identifier must be valid UTF-8');
        }
        if (mb_strlen($identifier) > self::MAX_IDENTIFIER_LENGTH) {
            throw new InvalidArgumentException(
                'User identifier must not exceed ' . self::MAX_IDENTIFIER_LENGTH . ' characters'
            );
        }

        $user = $this->findByIdentifier($identifier);
        if ($user !== null) {
            return $user;
        }

        $this->pdo->prepare('INSERT INTO users (identifier) VALUES (?)')->execute([$identifier]);
        $id = (int) $this->pdo->lastInsertId();
        return [
            'id'         => $id,
            'identifier' => $identifier,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ];
    }
}
