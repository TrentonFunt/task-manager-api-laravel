# Task Manager API

A Laravel backend that demonstrates deeply nested JSON validation, multi-table
database transactions, Redis caching, and queue-based async processing — all through
a single, well-structured "hero endpoint."

---

## 1. Overview

This project is a **Task Manager API** built as a take-home assessment.

### Why this domain?

A task manager naturally requires:

- **Nested data** — projects contain tasks, tasks have assignees and labels.
- **Multi-table writes** — creating a project touches 5–6 tables at once.
- **Async side effects** — notifying assignees should not slow down the API response.
- **Caching** — listing projects is a read-heavy operation that benefits from Redis.
- **Auth** — every endpoint belongs to a specific user.

These requirements create a small but realistic surface area for demonstrating
backend fundamentals without unnecessary complexity.

---

## 2. Architecture

```
Client (Postman / Frontend)
        │
        ▼
   Laravel API  ──▶  MySQL (persistent storage)
        │
        ├──▶  Redis (cache store)
        │
        └──▶  Redis (queue backend) ──▶ Queue Worker
```

| Component        | Role                                                                        |
| ---------------- | --------------------------------------------------------------------------- |
| **Laravel API**  | Auth (Sanctum), validation (FormRequest), business logic, JSON responses    |
| **MySQL**        | Stores users, projects, tasks, labels, pivots, activity logs                |
| **Redis**        | Cache store for read endpoints + queue backend for async jobs               |
| **Queue Worker** | Processes background jobs (notifications) with retries                      |

### Request lifecycle (hero endpoint)

1. Client sends `POST /api/projects` with Bearer token
2. Sanctum middleware authenticates the request
3. `StoreProjectRequest` validates the nested JSON payload
4. Controller opens a DB transaction
5. Project → tasks → assignee pivots → label pivots → activity log are created
6. Transaction commits
7. Notification job is dispatched (after commit)
8. User's list cache is invalidated via Redis SCAN
9. `201 Created` JSON response is returned

---

## 3. Database Schema

Seven tables, three relationship types:

| Table                      | Purpose                        | Key relationships                    |
| -------------------------- | ------------------------------ | ------------------------------------ |
| `users`                    | Authentication + ownership     | Has many projects                    |
| `projects`                 | Logical container for tasks    | Belongs to user, has many tasks      |
| `tasks`                    | Individual work items          | Belongs to project                   |
| `task_assignees` (pivot)   | Many-to-many: tasks ↔ users   | Composite unique (task_id, user_id)  |
| `labels`                   | Reusable tags (unique name)    | —                                    |
| `task_labels` (pivot)      | Many-to-many: tasks ↔ labels  | Composite unique (task_id, label_id) |
| `project_activity_logs`    | Audit trail per project        | Belongs to project + actor           |

Cascade rules:

- Deleting a **project** cascades to tasks and activity logs.
- Deleting a **user** nullifies `actor_user_id` on activity logs.

Full schema details: [`docs/database-schema.md`](docs/database-schema.md)

---

## 4. API Endpoints

All project endpoints require `Authorization: Bearer <token>` and `Accept: application/json`.

| Method | URI                    | Description                      | Auth |
| ------ | ---------------------- | -------------------------------- | ---- |
| POST   | `/api/projects`        | Create project with nested tasks | ✅    |
| GET    | `/api/projects`        | List user's projects (paginated) | ✅    |
| GET    | `/api/projects/{id}`   | Single project with task detail  | ✅    |
| GET    | `/api/user`            | Current authenticated user       | ✅    |
| POST   | `/api/dev/token`       | Generate dev token (local only)  | ❌    |

### Response envelope

Every response follows a consistent shape:

```json
{
  "ok": true,
  "data": { "..." }
}
```

Errors use the same envelope:

```json
{
  "ok": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The given data was invalid.",
    "details": { "..." }
  }
}
```

---

## 5. Hero Endpoint Deep Dive: `POST /api/projects`

### Example request payload

```json
{
  "name": "Q1 Launch",
  "description": "Marketing push for Q1",
  "tasks": [
    {
      "title": "Design landing page",
      "priority": "high",
      "assignee_user_ids": [2, 3],
      "labels": ["design", "frontend"]
    },
    {
      "title": "Write copy",
      "priority": "medium",
      "due_at": "2026-03-15T00:00:00Z",
      "assignee_user_ids": [2],
      "labels": ["content"]
    }
  ]
}
```

### Success response (201)

```json
{
  "ok": true,
  "data": {
    "project_id": 1,
    "task_ids": [1, 2]
  }
}
```

### Error: validation failure (422)

If `tasks` is empty or a required field is missing:

```json
{
  "ok": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The given data was invalid.",
    "details": {
      "tasks.0.title": ["The tasks.0.title field is required."]
    }
  }
}
```

### Error: server failure (500)

If something unexpected breaks inside the transaction:

```json
{
  "ok": false,
  "error": {
    "code": "INTERNAL_ERROR",
    "message": "Failed to create project. Please try again."
  }
}
```

The transaction is automatically rolled back — no partial data is written.

### What is inside the DB transaction and why

All writes happen inside a single `DB::transaction()`:

1. Create **project** row
2. Create **task** rows (loop)
3. Attach **assignee pivots** per task
4. Resolve + attach **label pivots** per task (`firstOrCreate`)
5. Insert **activity log** row

**Why a single transaction?** If step 4 fails (e.g., duplicate label race condition),
steps 1–3 are rolled back automatically. The user never sees a project with missing
tasks, and the database stays consistent.

### Why after-commit queue dispatch matters

The `NotifyTaskAssigneesJob` is dispatched **outside** the transaction block:

```
DB::transaction(function () { ... });   // ← commit happens here

NotifyTaskAssigneesJob::dispatch(...);  // ← dispatched only after commit
```

If the job were dispatched *inside* the transaction, the queue worker could pick it
up before MySQL commits the rows. The job would query for a project that doesn't
exist yet — an intermittent, hard-to-debug failure.

As a safety net, the job also calls `$this->afterCommit()` in its constructor.

---

## 6. Caching Strategy

**Store:** Redis

| Endpoint                   | Cache key pattern                              | TTL  |
| -------------------------- | ---------------------------------------------- | ---- |
| `GET /api/projects`        | `projects:list:{userId}:{page}:{md5(search)}`  | 60s  |
| `GET /api/projects/{id}`   | `projects:detail:{projectId}`                  | 300s |

### Invalidation

On **project creation**, all list cache keys for that user are flushed using a
Redis `SCAN` over the prefix `projects:list:{userId}:*`. This avoids tracking
every page/search combination manually.

### Trade-offs

- Short TTLs (60–300s) mean stale reads self-heal quickly.
- `SCAN`-based invalidation is safe for moderate key counts; for very high traffic,
  tag-based invalidation (Laravel cache tags) would be more efficient.

Full details: [`docs/caching-strategy.md`](docs/caching-strategy.md)

---

## 7. Queue Strategy

**Backend:** Redis

### Job: `NotifyTaskAssigneesJob`

| Property         | Value                                              |
| ---------------- | -------------------------------------------------- |
| **Purpose**      | Notify users when they are assigned to tasks        |
| **Trigger**      | Dispatched after `POST /api/projects` commits       |
| **Payload**      | `project_id` + map of `task_id → [user_ids]`       |
| **Retries**      | Default 3 attempts (configurable via `--tries`)     |
| **afterCommit**  | Enabled via `$this->afterCommit()` as safety net    |

### Idempotency idea

To prevent duplicate notifications on retries, the job could:

- Check a `notifications_sent` log table before sending
- Use a unique constraint on `(user_id, task_id, notification_type)`
- Skip the send if the row already exists

Currently the job logs intent via `Log::info()` — a placeholder for real
notification logic (email, push, etc.).

Full details: [`docs/queue-design.md`](docs/queue-design.md)

---

## 8. Security Overview

Key protections implemented:

- **Authentication** — Sanctum token auth on all project endpoints
- **SQL injection** — Eloquent ORM with parameter binding (no raw queries)
- **JSON-only responses** — no HTML rendering reduces XSS surface
- **Ownership checks** — `show()` returns 403 if the user doesn't own the project
- **Consistent error envelopes** — no stack traces leak in structured error responses

Production checklist: set `APP_DEBUG=false`, configure CORS, enable rate limiting,
enforce HTTPS.

Full details: [`docs/security-design.md`](docs/security-design.md)

---

## 9. Debugging Overview

The architecture is designed to make debugging straightforward:

- **Activity logs** — every project creation is recorded with actor, action, and metadata
- **Structured errors** — consistent `{ok, error: {code, message}}` shape across all failure modes (401, 403, 404, 422, 500)
- **Queue logging** — jobs log their intent before executing, making worker failures traceable in `storage/logs/laravel.log`
- **Transaction safety** — if anything fails mid-write, the entire operation rolls back cleanly

Full details: [`docs/debugging-scenario.md`](docs/debugging-scenario.md)

---

## 10. Local Setup

### Requirements

| Tool     | Version |
| -------- | ------- |
| PHP      | ≥ 8.2   |
| Composer | ≥ 2.x   |
| MySQL    | ≥ 8.0   |
| Redis    | ≥ 6.x   |

### Step 1 — Clone and install

```bash
git clone <repo-url> && cd backend
composer install
```

### Step 2 — Configure environment

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` with your local credentials:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=task_manager
DB_USERNAME=root
DB_PASSWORD=

CACHE_STORE=redis
QUEUE_CONNECTION=redis

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

### Step 3 — Create the database

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS task_manager;"
```

### Step 4 — Run migrations

```bash
php artisan migrate
```

### Step 5 — Start the server

```bash
php artisan serve
```

The API will be available at `http://localhost:8000`.

### Step 6 — Start the queue worker (separate terminal)

```bash
php artisan queue:work redis --tries=3
```

### Step 7 — Generate a dev token

```bash
curl -s -X POST http://localhost:8000/api/dev/token \
  -H "Accept: application/json" | python3 -m json.tool
```

This creates a `dev@example.com` user (if one doesn't exist) and returns a Bearer token.
Use it in subsequent requests as `Authorization: Bearer <token>`.

### Step 8 — Test the hero endpoint

```bash
curl -s -X POST http://localhost:8000/api/projects \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <your-token>" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "My First Project",
    "tasks": [
      {
        "title": "Hello world",
        "priority": "high",
        "labels": ["test"]
      }
    ]
  }' | python3 -m json.tool
```

Expected: `201 Created` with `{"ok": true, "data": {"project_id": ..., "task_ids": [...]}}`.

---

## Project Structure

```
app/
├── Http/
│   ├── Controllers/
│   │   └── ProjectController.php        # store, index, show + cache helpers
│   └── Requests/
│       └── StoreProjectRequest.php      # nested validation rules
├── Jobs/
│   └── NotifyTaskAssigneesJob.php       # async assignee notification
├── Models/
│   ├── User.php
│   ├── Project.php
│   ├── Task.php
│   ├── Label.php
│   └── ProjectActivityLog.php
bootstrap/
│   └── app.php                          # exception handlers (401, 404 → JSON)
routes/
│   └── api.php                          # all API routes
docs/                                    # design documents
│   ├── overview.md
│   ├── architecture.md
│   ├── api-design.md
│   ├── database-schema.md
│   ├── caching-strategy.md
│   ├── queue-design.md
│   ├── security-design.md
│   └── debugging-scenario.md
database/
│   └── migrations/                      # 6 migration files
```
