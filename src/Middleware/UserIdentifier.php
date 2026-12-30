<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Reads the X-User-Id header. Browsers only allow Latin-1 in headers, so clients percent-encode
 * the value (e.g. "Do%C4%9Fa" for "Doğa"); plain ASCII values work unchanged.
 */
final class UserIdentifier
{
    /** Decoded, trimmed identifier; empty string when the header is missing. */
    public static function fromRequest(ServerRequestInterface $request): string
    {
        return trim(rawurldecode($request->getHeaderLine('X-User-Id')));
    }
}
