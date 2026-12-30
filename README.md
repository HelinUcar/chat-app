# Chat Application Backend

RESTful JSON API for a simple chat application: create groups, join groups, send and list messages.
Built with **PHP 8.1+**, **Slim 4**, and **SQLite**.

![Chat screen with two groups and a short conversation](docs/screenshot.png)

This is a learning project: `X-User-Id` only names the user, it is not a real login.

## Requirements

- PHP 8.1+
- Composer

## Setup

```bash
composer install
```

## Run the API

```bash
php -S localhost:8080 -t public public/router.php
```

- `http://localhost:8080/` — landing page with API info
- `http://localhost:8080/health` — health check (JSON)
- `http://localhost:8080/chat` — web UI (create groups, join, send messages, polling every 5s)

Exception details are hidden from error responses by default. Set `APP_DEBUG=true` during development to see them.

## API reference

`X-User-Id` (any username or token, **max 255 chars**) is required for all routes except **GET /groups** and the utility routes.

| Method   | Endpoint                | Auth | Description                                                |
|----------|-------------------------|------|------------------------------------------------------------|
| GET      | `/health`               | No   | Health check                                               |
| GET      | `/groups`               | No   | List all groups                                            |
| POST     | `/groups`               | Yes  | Create group. Body: `{"name": "…"}` (max 200 chars)        |
| GET/POST | `/groups/{id}/join`     | Yes  | Join a group (idempotent)                                  |
| GET      | `/groups/{id}/messages` | Yes  | List messages (must be member). `?limit=100&offset=0` (max limit: 200) |
| POST     | `/groups/{id}/messages` | Yes  | Send message. Body: `{"body": "…"}` (max 4000 chars)       |

### Error responses

All errors — including unexpected server errors — are returned as JSON:

```json
{ "error": "Human-readable message" }
```

Validation errors (400) include the specific field problem. In development mode (`APP_DEBUG=true`), 500 responses also include a `detail` field and a shortened stack trace.

### Example curl calls

```bash
# List groups (no auth)
curl http://localhost:8080/groups

# Create group
curl -X POST http://localhost:8080/groups \
  -H "X-User-Id: alice" -H "Content-Type: application/json" \
  -d '{"name":"Devs"}'

# Join group (replace {id} with the actual group id)
curl -X POST http://localhost:8080/groups/{id}/join -H "X-User-Id: bob"

# Send message
curl -X POST http://localhost:8080/groups/{id}/messages \
  -H "X-User-Id: bob" -H "Content-Type: application/json" \
  -d '{"body":"Hello!"}'

# List messages with pagination
curl "http://localhost:8080/groups/{id}/messages?limit=50&offset=0" -H "X-User-Id: bob"
```

## Run tests

```bash
./vendor/bin/phpunit
```

Tests use an in-memory SQLite database (`CHAT_DB_DSN=sqlite::memory:` in `phpunit.xml`).

## Project structure

```
├── public/
│   ├── index.php          # HTTP entry point
│   ├── router.php         # PHP built-in server router (with path-traversal guard)
│   ├── landing.html       # API info page
│   └── chat.html          # Single-page chat UI (polling every 5s)
├── src/
│   ├── App.php            # Slim app factory — thin, delegates to controller
│   ├── Database.php       # SQLite PDO singleton; runs schema on first boot
│   ├── Controller/
│   │   └── GroupsController.php       # Route handlers; catches domain exceptions
│   ├── Exception/
│   │   ├── GroupNotFoundException.php # Thrown when group id does not exist
│   │   └── NotMemberException.php     # Thrown when user is not a group member
│   ├── Handler/
│   │   └── JsonErrorHandler.php       # Global error handler; always returns JSON
│   ├── Middleware/
│   │   └── RequireUserMiddleware.php  # Enforces X-User-Id; validates identifier length
│   ├── Repository/
│   │   ├── GroupRepository.php
│   │   ├── MessageRepository.php
│   │   └── UserRepository.php        # findOrCreate; max 255-char identifier guard
│   ├── Service/
│   │   ├── GroupService.php           # Throws typed exceptions (no null/false returns)
│   │   └── MessageService.php
│   └── Validation/
│       └── Validator.php              # Fluent input validator (string, required, maxLength, minLength)
├── data/
│   ├── schema.sql         # Table definitions + indexes
│   └── chat.sqlite        # Created automatically on first run (git-ignored)
└── tests/
    ├── bootstrap.php
    ├── HealthTest.php
    ├── GroupsApiTest.php  # 18 integration tests: auth, CRUD, membership, edge cases
    └── ValidatorTest.php  # 10 unit tests for the Validator class
```

## Database schema

| Table           | Key columns                                                           |
|-----------------|-----------------------------------------------------------------------|
| `users`         | `id`, `identifier` (unique, ≤ 255 chars), `created_at`               |
| `groups`        | `id`, `name`, `created_by_user_id`, `created_at`                     |
| `group_members` | `(group_id, user_id)` PK — `INSERT OR IGNORE` makes join idempotent  |
| `messages`      | `id`, `group_id`, `user_id`, `body`, `created_at`                    |
