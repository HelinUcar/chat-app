<?php

declare(strict_types=1);

namespace App\Controller;

use App\Exception\GroupNotFoundException;
use App\Exception\NotMemberException;
use App\Service\GroupService;
use App\Service\MessageService;
use App\Validation\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles group and message routes. Catches domain exceptions and maps them to HTTP responses.
 * Input is validated via Validator before reaching the service layer.
 */
final class GroupsController
{
    public function __construct(
        private GroupService   $groupService,
        private MessageService $messageService,
    ) {}

    /** GET /groups — public; with X-User-Id it also reports that user's membership and unread counts */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $request->getAttribute('user');
        return $this->json($response, $this->groupService->listAll($user === null ? null : (int) $user['id']));
    }

    /** POST /groups — requires X-User-Id */
    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];

        $v = Validator::make($body)
            ->string('name')
            ->required('name')
            ->maxLength('name', 200);

        if ($v->fails()) {
            return $this->json($response->withStatus(400), ['error' => $v->firstMessage()]);
        }

        $user  = $request->getAttribute('user');
        $group = $this->groupService->create(trim((string) $body['name']), (int) $user['id']);
        return $this->json($response->withStatus(201), $group);
    }

    /** GET|POST /groups/{id}/join — requires X-User-Id */
    public function join(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $user = $request->getAttribute('user');
        try {
            $group = $this->groupService->join((int) $args['id'], (int) $user['id']);
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        }
        return $this->json($response, $group);
    }

    /** POST /groups/{id}/leave — requires X-User-Id */
    public function leave(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $user = $request->getAttribute('user');
        try {
            $group = $this->groupService->leave((int) $args['id'], (int) $user['id']);
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        }
        return $this->json($response, $group);
    }

    /** GET /groups/{id}/members — requires X-User-Id and membership */
    public function listMembers(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $user = $request->getAttribute('user');
        try {
            $members = $this->groupService->listMembers((int) $args['id'], (int) $user['id']);
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        } catch (NotMemberException) {
            return $this->json($response->withStatus(403), ['error' => 'Not a member of this group']);
        }
        return $this->json($response, $members);
    }

    /** POST /groups/{id}/read — requires X-User-Id and membership */
    public function markRead(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $messageId = ($request->getParsedBody() ?? [])['message_id'] ?? null;
        if (!is_int($messageId) || $messageId < 1) {
            return $this->json($response->withStatus(400), ['error' => "'message_id' must be a positive integer"]);
        }

        $user = $request->getAttribute('user');
        try {
            $this->groupService->markRead((int) $args['id'], (int) $user['id'], $messageId);
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        } catch (NotMemberException) {
            return $this->json($response->withStatus(403), ['error' => 'Not a member of this group']);
        }
        return $response->withStatus(204);
    }

    /** GET /groups/{id}/messages — requires X-User-Id and membership */
    public function listMessages(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $user   = $request->getAttribute('user');
        $params = $request->getQueryParams();
        $limit  = min(200, max(1, (int) ($params['limit'] ?? 100)));
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $before = isset($params['before_id']) ? (int) $params['before_id'] : null;

        try {
            $messages = $this->messageService->listInGroup((int) $args['id'], (int) $user['id'], $limit, $offset, $before);
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        } catch (NotMemberException) {
            return $this->json($response->withStatus(403), ['error' => 'Not a member of this group']);
        }
        return $this->json($response, $messages);
    }

    /** POST /groups/{id}/messages — requires X-User-Id and membership */
    public function sendMessage(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $parsed = $request->getParsedBody() ?? [];

        $v = Validator::make($parsed)
            ->string('body')
            ->required('body')
            ->maxLength('body', 4000);

        if ($v->fails()) {
            return $this->json($response->withStatus(400), ['error' => $v->firstMessage()]);
        }

        $user = $request->getAttribute('user');
        try {
            $message = $this->messageService->send(
                (int) $args['id'],
                (int) $user['id'],
                trim((string) $parsed['body']),
            );
        } catch (GroupNotFoundException) {
            return $this->json($response->withStatus(404), ['error' => 'Group not found']);
        } catch (NotMemberException) {
            return $this->json($response->withStatus(403), ['error' => 'Not a member of this group; join first']);
        }
        return $this->json($response->withStatus(201), $message);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function json(ResponseInterface $response, mixed $data): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
