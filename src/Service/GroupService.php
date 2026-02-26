<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\GroupNotFoundException;
use App\Repository\GroupRepository;

/**
 * Group use cases: create, list, join.
 * Throws typed exceptions instead of returning null so callers have clear, typed contracts.
 */
final class GroupService
{
    public function __construct(private GroupRepository $groupRepository) {}

    /** Create a group; creator is automatically added as member. Returns group row. */
    public function create(string $name, int $userId): array
    {
        $group = $this->groupRepository->create($name, $userId);
        $this->groupRepository->addMember((int) $group['id'], $userId);
        return $group;
    }

    /** List all groups. */
    public function listAll(): array
    {
        return $this->groupRepository->listAll();
    }

    /**
     * Join a group. Returns group row.
     *
     * @throws GroupNotFoundException if group does not exist
     */
    public function join(int $groupId, int $userId): array
    {
        $group = $this->groupRepository->findById($groupId);
        if ($group === null) {
            throw new GroupNotFoundException($groupId);
        }
        $this->groupRepository->addMember($groupId, $userId);
        return $group;
    }

    /**
     * Get group by id.
     *
     * @throws GroupNotFoundException if group does not exist
     */
    public function getById(int $groupId): array
    {
        $group = $this->groupRepository->findById($groupId);
        if ($group === null) {
            throw new GroupNotFoundException($groupId);
        }
        return $group;
    }

    public function isMember(int $groupId, int $userId): bool
    {
        return $this->groupRepository->isMember($groupId, $userId);
    }
}
