<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repository\UserRepository;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Requires X-User-Id header; resolves or creates user and sets request attribute 'user'.
 * Returns 401 if header is missing/empty, 400 if identifier is invalid (e.g. too long or not UTF-8).
 */
final class RequireUserMiddleware implements MiddlewareInterface
{
    public function __construct(private UserRepository $userRepository) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $identifier = UserIdentifier::fromRequest($request);

        if ($identifier === '') {
            return $this->jsonResponse(401, 'Missing or empty X-User-Id header');
        }

        try {
            $user = $this->userRepository->findOrCreateByIdentifier($identifier);
        } catch (InvalidArgumentException $e) {
            return $this->jsonResponse(400, $e->getMessage());
        }

        return $handler->handle($request->withAttribute('user', $user));
    }

    private function jsonResponse(int $status, string $error): ResponseInterface
    {
        $response = new Response($status);
        $response->getBody()->write(json_encode(['error' => $error], JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
