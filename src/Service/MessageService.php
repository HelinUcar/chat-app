<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\GroupNotFoundException;
use App\Exception\NotMemberException;
use App\Repository\MessageRepository;

/**
 * Message use cases: send and list. Both require group membership.
 * Throws typed exceptions rather than returning null/false.
 */
final class MessageService
{
    public function __construct(
        private MessageRepository $messageRepository,
        private GroupService      $groupService,
    ) {}

    /**
     * Send a message to a group.
     *
     * @throws GroupNotFoundException if group does not exist
     * @throws NotMemberException     if user is not a member
     */
    public function send(int $groupId, int $userId, string $body): array
    {
        $this->groupService->getById($groupId); // throws GroupNotFoundException if missing
        if (!$this->groupService->isMember($groupId, $userId)) {
            throw new NotMemberException($groupId, $userId);
        }
        return $this->messageRepository->add($groupId, $userId, $body);
    }

    /**
     * List messages in a group (newest first).
     *
     * @return array<int, array<string, mixed>>
     * @throws GroupNotFoundException if group does not exist
     * @throws NotMemberException     if user is not a member
     */
    public function listInGroup(int $groupId, int $userId, int $limit = 100, int $offset = 0): array
    {
        $this->groupService->getById($groupId); // throws GroupNotFoundException if missing
        if (!$this->groupService->isMember($groupId, $userId)) {
            throw new NotMemberException($groupId, $userId);
        }
        return $this->messageRepository->listByGroup($groupId, $limit, $offset);
    }
}
