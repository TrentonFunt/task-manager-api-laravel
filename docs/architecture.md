# System Architecture

## High-Level Components

Client (Postman / Frontend)
    ↓
Laravel API
    ↓
MySQL Database
    ↓
Redis (Cache + Queue)
    ↓
Queue Worker

---

## Responsibilities

### Laravel API
- Handles HTTP requests
- Runs middleware (auth, throttle)
- Validates input
- Executes business logic
- Wraps multi-table writes in transactions
- Dispatches queue jobs
- Returns structured JSON responses

### MySQL Database
- Stores persistent data:
  - Users
  - Projects
  - Tasks
  - Labels
  - Pivot tables
  - Activity logs

### Redis
- Cache store for read-heavy endpoints
- Queue backend for asynchronous jobs

### Queue Worker
- Processes background jobs
- Handles retries
- Logs failures

---

## Data Flow (Hero Endpoint)

1. Authenticated user sends POST /api/projects
2. Middleware authenticates via Sanctum
3. FormRequest validates nested JSON
4. Controller opens DB transaction
5. Project + Tasks + Pivots + Labels created
6. Activity log inserted
7. Transaction commits
8. Notification job dispatched
9. Cache invalidated
10. Structured JSON response returned
