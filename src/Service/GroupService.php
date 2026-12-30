<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\GroupNotFoundException;
use App\Exception\NotMemberException;
use App\Repository\GroupRepository;

/**
 * Group use cases: create, list, join, leave, list members, mark as read.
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

    /** List all groups; pass a user id to include that user's membership, unread count and last message. */
    public function listAll(?int $userId = null): array
    {
        return $this->groupRepository->listAll($userId);
    }

    /**
     * Join a group. Returns group row.
     *
     * @throws GroupNotFoundException if group does not exist
     */
    public function join(int $groupId, int $userId): array
    {
        $group = $this->getById($groupId);
        $this->groupRepository->addMember($groupId, $userId);
        return $group;
    }

    /**
     * Leave a group. Messages already sent stay in the group. Returns group row.
     *
     * @throws GroupNotFoundException if group does not exist
     */
    public function leave(int $groupId, int $userId): array
    {
        $group = $this->getById($groupId);
        $this->groupRepository->removeMember($groupId, $userId);
        return $group;
    }

    /**
     * List the members of a group; only members may see them.
     *
     * @throws GroupNotFoundException if group does not exist
     * @throws NotMemberException     if user is not a member
     */
    public function listMembers(int $groupId, int $userId): array
    {
        $this->requireMember($groupId, $userId);
        return $this->groupRepository->listMembers($groupId);
    }

    /**
     * Mark messages up to and including $messageId as read.
     *
     * @throws GroupNotFoundException if group does not exist
     * @throws NotMemberException     if user is not a member
     */
    public function markRead(int $groupId, int $userId, int $messageId): void
    {
        $this->requireMember($groupId, $userId);
        $this->groupRepository->markRead($groupId, $userId, $messageId);
    }

    /**
     * @throws GroupNotFoundException if group does not exist
     * @throws NotMemberException     if user is not a member
     */
    public function requireMember(int $groupId, int $userId): void
    {
        $this->getById($groupId);
        if (!$this->isMember($groupId, $userId)) {
            throw new NotMemberException($groupId, $userId);
        }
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
