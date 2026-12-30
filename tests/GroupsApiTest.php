<?php

declare(strict_types=1);

namespace App\Tests;

use App\App;
use App\Database;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * API tests for groups and messages.
 * Each test gets a fresh in-memory SQLite database via Database::reset().
 */
final class GroupsApiTest extends TestCase
{
    private const USER_ALICE = 'alice';
    private const USER_BOB   = 'bob';

    protected function setUp(): void
    {
        Database::reset();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function request(
        string  $method,
        string  $path,
        ?string $userId = null,
        ?string $body   = null,
    ): \Psr\Http\Message\ResponseInterface {
        $app     = App::create();
        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        if ($userId !== null) {
            $request = $request->withHeader('X-User-Id', $userId);
        }
        if ($body !== null) {
            $request = $request
                ->withBody((new StreamFactory())->createStream($body))
                ->withHeader('Content-Type', 'application/json');
        }
        return $app->handle($request);
    }

    /** Create a group and return the decoded body. */
    private function createGroup(string $user, string $name): array
    {
        $response = $this->request('POST', '/groups', $user, json_encode(['name' => $name]));
        $this->assertSame(201, $response->getStatusCode());
        return json_decode((string) $response->getBody(), true);
    }

    // ── Auth ──────────────────────────────────────────────────────────────────

    public function test_create_group_requires_user(): void
    {
        $response = $this->request('POST', '/groups', null, '{"name":"Test"}');
        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_identifier_too_long_returns_400(): void
    {
        $response = $this->request('POST', '/groups', str_repeat('a', 256), '{"name":"Test"}');
        $this->assertSame(400, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertStringContainsString('identifier', strtolower($data['error']));
    }

    // ── Create group ──────────────────────────────────────────────────────────

    public function test_create_group_success(): void
    {
        $data = $this->createGroup(self::USER_ALICE, 'Devs');
        $this->assertArrayHasKey('id', $data);
        $this->assertSame('Devs', $data['name']);
    }

    public function test_create_group_missing_name_returns_400(): void
    {
        $response = $this->request('POST', '/groups', self::USER_ALICE, '{}');
        $this->assertSame(400, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertArrayHasKey('error', $data);
    }

    public function test_create_group_empty_name_returns_400(): void
    {
        $response = $this->request('POST', '/groups', self::USER_ALICE, '{"name":"   "}');
        $this->assertSame(400, $response->getStatusCode());
    }

    // ── List groups ───────────────────────────────────────────────────────────

    public function test_list_groups_without_auth(): void
    {
        $this->createGroup(self::USER_ALICE, 'A');
        $response = $this->request('GET', '/groups');
        $this->assertSame(200, $response->getStatusCode());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($data);
        $this->assertGreaterThanOrEqual(1, count($data));
    }

    public function test_list_groups_with_auth(): void
    {
        $this->createGroup(self::USER_ALICE, 'B');
        $response = $this->request('GET', '/groups', self::USER_ALICE);
        $this->assertSame(200, $response->getStatusCode());
    }

    // ── Join ──────────────────────────────────────────────────────────────────

    public function test_join_nonexistent_group_returns_404(): void
    {
        $response = $this->request('POST', '/groups/9999/join', self::USER_BOB);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_join_is_idempotent(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'Idempotent');
        $groupId = $group['id'];

        $r1 = $this->request('POST', "/groups/{$groupId}/join", self::USER_BOB);
        $r2 = $this->request('POST', "/groups/{$groupId}/join", self::USER_BOB);
        $this->assertSame(200, $r1->getStatusCode());
        $this->assertSame(200, $r2->getStatusCode());
    }

    // ── Messages ──────────────────────────────────────────────────────────────

    public function test_join_and_send_and_list_messages(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'Chat');
        $groupId = $group['id'];

        $join = $this->request('POST', "/groups/{$groupId}/join", self::USER_BOB);
        $this->assertSame(200, $join->getStatusCode());

        $send = $this->request('POST', "/groups/{$groupId}/messages", self::USER_BOB, '{"body":"Hello"}');
        $this->assertSame(201, $send->getStatusCode());
        $msg = json_decode((string) $send->getBody(), true);
        $this->assertSame('Hello', $msg['body']);
        $this->assertSame(self::USER_BOB, $msg['user_identifier']);

        $list     = $this->request('GET', "/groups/{$groupId}/messages", self::USER_BOB);
        $messages = json_decode((string) $list->getBody(), true);
        $this->assertSame(200, $list->getStatusCode());
        $this->assertCount(1, $messages);
        $this->assertSame('Hello', $messages[0]['body']);
    }

    public function test_send_message_without_join_returns_403(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'Private');
        $groupId = $group['id'];
        $response = $this->request('POST', "/groups/{$groupId}/messages", self::USER_BOB, '{"body":"Hi"}');
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_list_messages_without_join_returns_403(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'Members only');
        $groupId = $group['id'];
        $response = $this->request('GET', "/groups/{$groupId}/messages", self::USER_BOB);
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_send_empty_body_returns_400(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'Validators');
        $groupId = $group['id'];
        $response = $this->request('POST', "/groups/{$groupId}/messages", self::USER_ALICE, '{"body":""}');
        $this->assertSame(400, $response->getStatusCode());
    }

    public function test_creator_is_automatically_a_member(): void
    {
        $group   = $this->createGroup(self::USER_ALICE, 'AutoMember');
        $groupId = $group['id'];
        // Alice created the group — she should be able to send without explicit join
        $response = $this->request('POST', "/groups/{$groupId}/messages", self::USER_ALICE, '{"body":"Hi"}');
        $this->assertSame(201, $response->getStatusCode());
    }

    public function test_send_message_to_nonexistent_group_returns_404(): void
    {
        $response = $this->request('POST', '/groups/9999/messages', self::USER_ALICE, '{"body":"Hi"}');
        $this->assertSame(404, $response->getStatusCode());
    }

    // ── Regressions ───────────────────────────────────────────────────────────

    public function test_messages_sent_in_the_same_second_are_newest_first(): void
    {
        $group = $this->createGroup(self::USER_ALICE, 'Order');
        $this->request('POST', "/groups/{$group['id']}/join", self::USER_ALICE);
        foreach (['one', 'two', 'three'] as $text) {
            $this->request('POST', "/groups/{$group['id']}/messages", self::USER_ALICE, json_encode(['body' => $text]));
        }
        Database::get()->exec("UPDATE messages SET created_at = '2026-01-01 00:00:00'");

        $response = $this->request('GET', "/groups/{$group['id']}/messages", self::USER_ALICE);
        $bodies   = array_column(json_decode((string) $response->getBody(), true), 'body');
        $this->assertSame(['three', 'two', 'one'], $bodies);
    }

    public function test_non_string_name_returns_400(): void
    {
        $response = $this->request('POST', '/groups', self::USER_ALICE, '{"name":["x"]}');
        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString('must be a string', (string) $response->getBody());
    }

    public function test_error_details_are_hidden_unless_debug_is_on(): void
    {
        foreach (['' => false, 'false' => false, '0' => false, 'true' => true] as $value => $visible) {
            putenv($value === '' ? 'APP_DEBUG' : "APP_DEBUG={$value}");
            try {
                $app = App::create();
                $app->get('/boom', static fn () => throw new \RuntimeException('secret'));
                $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/boom'));
            } finally {
                putenv('APP_DEBUG');
            }
            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame($visible, str_contains((string) $response->getBody(), 'secret'), "APP_DEBUG={$value}");
        }
    }
}
