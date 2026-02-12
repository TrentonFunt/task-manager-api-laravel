# Caching Strategy

## Cache Store
Redis

---

## What Is Cached

1. GET /api/projects (per user + pagination)
2. GET /api/projects/{id}
3. GET /api/search?q=

---

## Cache Keys

projects:list:{userId}:{page}:{search}
projects:detail:{projectId}
search:{userId}:{query}

---

## TTL Strategy

- Short-lived (60–300 seconds)
- Prefer expiration over complex invalidation

---

## Invalidation Rules

On project creation:
- Flush user project list cache

On task update:
- Flush project detail cache

---

## Risks

- Stale reads
- Inconsistent UI
- Race conditions if invalidation happens before commit
