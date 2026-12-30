# Chat Application

Group chat with a RESTful JSON API and a small web UI: create and join groups, send messages, and see what is unread.
Built with **PHP 8.1+**, **Slim 4**, and **SQLite**.

![The chat on a desktop and on a phone, each group in its own color](docs/screenshot.png)

This is a learning project: `X-User-Id` only names the user, it is not a real login.

## Features

- Every group has its own color, used for its header and your messages
- Unread counts and last-message previews in the group list
- Message times, day separators, and older messages loaded as you scroll up
- Member list, joining and leaving groups, group search
- Light and dark theme, following the device unless you choose one
- On phones, the group list and the chat are separate full screens
- No build step: the UI is one HTML file with plain JavaScript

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
- `http://localhost:8080/chat` — web UI (polls every 5s)

Exception details are hidden from error responses by default. Set `APP_DEBUG=true` during development to see them.

## API reference

`X-User-Id` (any username or token, **max 255 chars**) is required for all routes except **GET /groups** and the utility routes.
HTTP headers cannot carry every character, so percent-encode names that are not plain ASCII (`Do%C4%9Fa` for `Doğa`); the server decodes them.

| Method   | Endpoint                | Auth     | Description |
|----------|-------------------------|----------|-------------|
| GET      | `/health`               | No       | Health check |
| GET      | `/groups`               | Optional | List all groups with `member_count`. With `X-User-Id`, also your `is_member`, `unread_count` and `last_message` (first 140 chars) |
| POST     | `/groups`               | Yes      | Create group. Body: `{"name": "…"}` (max 200 chars) |
| GET/POST | `/groups/{id}/join`     | Yes      | Join a group (idempotent) |
| POST     | `/groups/{id}/leave`    | Yes      | Leave a group (idempotent). Messages already sent stay |
| GET      | `/groups/{id}/members`  | Yes      | List members in join order (must be member) |
| GET      | `/groups/{id}/messages` | Yes      | List messages, newest first (must be member). `?limit=100&offset=0` (max limit: 200), or `?before_id=42` for messages older than #42 |
| POST     | `/groups/{id}/messages` | Yes      | Send message (must be member). Body: `{"body": "…"}` (max 4000 chars) |
| POST     | `/groups/{id}/read`     | Yes      | Mark messages as read up to one (must be member). Body: `{"message_id": 42}`. Returns 204 |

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

# Mark everything up to message 42 as read
curl -X POST http://localhost:8080/groups/{id}/read \
  -H "X-User-Id: bob" -H "Content-Type: application/json" \
  -d '{"message_id":42}'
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
│   ├── Database.php       # SQLite PDO singleton; runs schema on first boot, upgrades older files
│   ├── Controller/
│   │   └── GroupsController.php       # Route handlers; catches domain exceptions
│   ├── Exception/
│   │   ├── GroupNotFoundException.php # Thrown when group id does not exist
│   │   └── NotMemberException.php     # Thrown when user is not a group member
│   ├── Handler/
│   │   └── JsonErrorHandler.php       # Global error handler; always returns JSON
│   ├── Middleware/
│   │   ├── OptionalUserMiddleware.php # Recognizes a known user on public routes
│   │   ├── RequireUserMiddleware.php  # Enforces X-User-Id; validates identifier length
│   │   └── UserIdentifier.php         # Reads and decodes the X-User-Id header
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
    ├── DatabaseTest.php   # Upgrade of databases from before unread counts
    ├── GroupsApiTest.php  # 28 integration tests: auth, CRUD, membership, unread, edge cases
    └── ValidatorTest.php  # 10 unit tests for the Validator class
```

## Database schema

| Table           | Key columns                                                           |
|-----------------|-----------------------------------------------------------------------|
| `users`         | `id`, `identifier` (unique, ≤ 255 chars), `created_at`               |
| `groups`        | `id`, `name`, `created_by_user_id`, `created_at`                     |
| `group_members` | `(group_id, user_id)` PK, `joined_at`, `last_read_message_id` — `INSERT OR IGNORE` makes join idempotent |
| `messages`      | `id`, `group_id`, `user_id`, `body`, `created_at`                    |
