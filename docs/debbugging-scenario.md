# Debugging Scenario

## Intermittent Bug

Symptom:
Some task assignees are not notified.

Occurs:
- Under high load
- When multiple queue workers are running
- When cache is warm

---

## Reproduction Strategy

- Run multiple workers
- Add artificial DB delay
- Clear cache and retry
- Send rapid duplicate requests

---

## Logging Strategy

- Add request correlation ID
- Log transaction commit time
- Log job execution time
- Log cache hit/miss

---

## Root Cause

Job dispatched before transaction commit.

Queue worker processes job immediately.
Task rows not yet committed.
Intermittent "task not found" errors.

---

## Fix

- Dispatch job after commit
- Ensure cache invalidation runs after commit
- Add idempotency guard in job
