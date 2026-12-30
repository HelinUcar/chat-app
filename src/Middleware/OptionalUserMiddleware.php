<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repository\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Sets request attribute 'user' when X-User-Id names a known user; otherwise the request
 * continues as anonymous. Never creates users, so public reads stay free of side effects.
 */
final class OptionalUserMiddleware implements MiddlewareInterface
{
    public function __construct(private UserRepository $userRepository) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $identifier = UserIdentifier::fromRequest($request);
        $user       = $identifier === '' ? null : $this->userRepository->findByIdentifier($identifier);

        return $handler->handle($request->withAttribute('user', $user));
    }
}
