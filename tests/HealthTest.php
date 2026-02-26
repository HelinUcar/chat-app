<?php

declare(strict_types=1);

namespace App\Tests;

use App\App;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Smoke test: ensures the app boots and the health endpoint returns 200 with expected JSON.
 */
final class HealthTest extends TestCase
{
    public function test_health_returns_ok(): void
    {
        $app = App::create();
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/health');
        $response = $app->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $this->assertSame('ok', $data['status'] ?? null);
    }
}
