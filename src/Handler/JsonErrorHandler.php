<?php

declare(strict_types=1);

namespace App\Handler;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Interfaces\ErrorHandlerInterface;
use Slim\Psr7\Response;
use Throwable;

/**
 * Global error handler: always returns a consistent JSON error response.
 *
 * Slim HTTP exceptions (404, 405, etc.) are mapped to their status code.
 * All other exceptions return 500. Details are hidden in production
 * (displayErrorDetails = false) but logged via PSR-3 when a logger is provided.
 */
final class JsonErrorHandler implements ErrorHandlerInterface
{
    public function __construct(
        private bool                $displayErrorDetails,
        private ?LoggerInterface    $logger = null,
    ) {}

    public function __invoke(
        ServerRequestInterface $request,
        Throwable              $exception,
        bool                   $displayErrorDetails,
        bool                   $logErrors,
        bool                   $logErrorDetails,
    ): ResponseInterface {
        $status  = $exception instanceof HttpException
            ? $exception->getCode()
            : 500;

        if ($logErrors && $this->logger !== null) {
            $this->logger->error($exception->getMessage(), [
                'exception' => $exception,
                'url'       => (string) $request->getUri(),
                'method'    => $request->getMethod(),
            ]);
        }

        $payload = ['error' => $exception instanceof HttpException
            ? $exception->getMessage()
            : 'An unexpected error occurred',
        ];

        // Expose details only in development mode.
        if ($displayErrorDetails && !$exception instanceof HttpException) {
            $payload['detail'] = $exception->getMessage();
            $payload['trace']  = array_slice(explode("\n", $exception->getTraceAsString()), 0, 10);
        }

        $response = new Response($status);
        $response->getBody()->write(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
