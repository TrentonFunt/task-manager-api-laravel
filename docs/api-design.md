# API Design

## Authentication

All protected endpoints use:
- auth:sanctum middleware
- Bearer token authentication

---

## Core Endpoints

### POST /api/projects (Hero Endpoint)

Creates:
- A project
- Nested tasks
- Assignee relationships
- Labels
- Activity log
- Dispatches notification job

---

### GET /api/projects

Returns paginated list.
Cached per user.

---

### GET /api/projects/{id}

Returns project with tasks.
Cached per project ID.

---

### GET /api/search?q=

Used by frontend live search.
Returns matching projects/tasks.
Short TTL cache.

---

## Example Request Payload (Hero Endpoint)

{
  "name": "Q1 Launch",
  "description": "Marketing push",
  "tasks": [
    {
      "title": "Design landing page",
      "priority": "high",
      "assignee_user_ids": [2,3],
      "labels": ["design","frontend"]
    }
  ]
}

---

## Response Format

Success:
{
  "ok": true,
  "data": {...}
}

Error:
{
  "ok": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "...",
    "details": {...}
  }
}
