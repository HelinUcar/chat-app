<?php

declare(strict_types=1);

namespace App;

use App\Controller\GroupsController;
use App\Handler\JsonErrorHandler;
use App\Middleware\OptionalUserMiddleware;
use App\Middleware\RequireUserMiddleware;
use App\Repository\GroupRepository;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use App\Service\GroupService;
use App\Service\MessageService;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

/**
 * Application factory: wires dependencies, registers middleware and routes.
 * Route handlers live in GroupsController — this class is kept intentionally thin.
 */
final class App
{
    public static function create(): \Slim\App
    {
        $app = AppFactory::create();
        $app->addBodyParsingMiddleware();
        // ── Error handling ───────────────────────────────────────────────────────
        // Custom handler ensures every error response is JSON, never HTML.
        $displayErrors   = filter_var(getenv('APP_DEBUG'), FILTER_VALIDATE_BOOLEAN);
        $errorMiddleware = $app->addErrorMiddleware($displayErrors, true, true);
        $errorMiddleware->setDefaultErrorHandler(new JsonErrorHandler($displayErrors));

        // Dependency wiring
        $pdo               = Database::get();
        $userRepository    = new UserRepository($pdo);
        $groupRepository   = new GroupRepository($pdo);
        $messageRepository = new MessageRepository($pdo);
        $groupService      = new GroupService($groupRepository);
        $messageService    = new MessageService($messageRepository, $groupService);
        $controller        = new GroupsController($groupService, $messageService);
        $requireUser       = new RequireUserMiddleware($userRepository);

        // ── Static / utility routes ──────────────────────────────────────────────

        $landingPath = dirname(__DIR__) . '/public/landing.html';
        $rootHandler = static function ($request, $response) use ($landingPath) {
            $response->getBody()->write(file_get_contents($landingPath));
            return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        };
        $app->get('/', $rootHandler);
        $app->get('', $rootHandler);

        $app->get('/health', static function ($request, $response) {
            $response->getBody()->write(json_encode(['status' => 'ok'], JSON_THROW_ON_ERROR));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $app->get('/chat', static function ($request, $response) {
            return $response->withHeader('Location', '/chat.html')->withStatus(302);
        });

        // ── Public group routes (user optional) ────────────────────────────────────────

        $app->get('/groups', [$controller, 'index'])->add(new OptionalUserMiddleware($userRepository));

        // ── Authenticated group routes ────────────────────────────────────────────

        $app->group('/groups', function (RouteCollectorProxy $group) use ($controller) {
            $group->post('', [$controller, 'create']);

            $group->post('/{id}/join', [$controller, 'join']);
            $group->get('/{id}/join',  [$controller, 'join']);

            $group->post('/{id}/leave',  [$controller, 'leave']);
            $group->get('/{id}/members', [$controller, 'listMembers']);
            $group->post('/{id}/read',   [$controller, 'markRead']);

            $group->get('/{id}/messages',  [$controller, 'listMessages']);
            $group->post('/{id}/messages', [$controller, 'sendMessage']);
        })->add($requireUser);

        return $app;
    }
}
