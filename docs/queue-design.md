# Queue & Async Design

## Queue Backend
Redis

---

## What Runs Async

Notification job:
- Notify task assignees
- Log activity if needed

---

## Why Async?

- Keeps API response fast
- Prevents slow email/notification logic from blocking
- Enables retries on failure

---

## Critical Rule

Jobs must not run before database transaction commits.

Risk:
- Job queries DB before rows exist
- Causes intermittent failures

Mitigation:
- Dispatch after commit
- Ensure idempotent job handling

---

## Idempotency Strategy

- Avoid duplicate notifications
- Use unique constraint or log table
