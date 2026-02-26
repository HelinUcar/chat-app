<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Thrown when a requested group does not exist.
 */
final class GroupNotFoundException extends RuntimeException
{
    public function __construct(int $groupId)
    {
        parent::__construct("Group {$groupId} not found");
    }
}
