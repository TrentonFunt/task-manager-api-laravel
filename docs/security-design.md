# Security Design

## SQL Injection

Mitigation:
- Use Eloquent ORM
- Avoid raw SQL
- Use parameter binding if necessary

---

## XSS

Backend:
- Return JSON only

Frontend:
- Escape dynamic content
- Avoid innerHTML injection

---

## CSRF

Not required for token-based API.
If using cookies:
- Enable CSRF middleware.

---

## Rate Limiting

Use throttle middleware:
- Per user
- Per IP

---

## Token Theft

Mitigation:
- HTTPS only
- Store tokens securely
- Allow token revocation
- Rotate tokens on compromise

---

## Configuration Hardening

- APP_DEBUG=false in production
- Proper CORS configuration
- Hide stack traces
