<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Thrown when a user tries to act on a group they have not joined.
 */
final class NotMemberException extends RuntimeException
{
    public function __construct(int $groupId, int $userId)
    {
        parent::__construct("User {$userId} is not a member of group {$groupId}");
    }
}
