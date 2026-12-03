# Development Roadmap

Each milestone is small, testable and approved before work starts.
Monetised modules are built only after the payment and credit ledgers (M4).

| # | Milestone | Scope | Status |
|---|---|---|---|
| M0 | Project foundation | Monorepo, web app, Docker services, Laravel API skeleton, docs | **Done** (11bff85, 185ffa2) |
| M1 | Identity, RBAC, audit | Registration, email verification, Sanctum auth, roles, policies, audit log | **Done** (11134a7) |
| **M2** | **Talent Registry** | Profiles, skills taxonomy, education, private document uploads | **In progress**: Stages 1–8 of 8 done and approved (M2 complete, D-100) (Stage 4 accepted with two documented accessibility exceptions, D-087): Stage 4 checkpoints 4.1, 4.2 and 4.3 P1–P8 (custom-entry moderation, moderator screens, browser, accessibility and concurrency tests); Stage 5 experience, projects and links (D-084). All migrations to date are applied to the development database `ytp`. Stage 6 (private documents, virus scanning and evidence links) implemented through checkpoints 6.1 to 6.5 (D-088, implementation record D-092), accepted (D-093); its migrations 600100 and 600200 are applied to `ytp` (D-085); Stage 7 (CVs, immutable versions, PDF and referees) implemented through checkpoints 7.1 to 7.6 (D-094, D-096, implementation record D-095), accepted (D-097); its migrations 700100, 700200 and 700300 are applied to `ytp` (D-085); Stage 8 (registry governance: roles, access log, audit visibility, data export, accessibility and documentation) not started; implemented through checkpoints 8.1 to 8.7 (D-098, implementation record D-099, guide REGISTRY_GOVERNANCE.md), accepted (D-100). Each stage is accepted before the next starts (M2_PLAN.md) |
| M3 | Jobs and Internships | Employer organisations, verification, postings, applications, moderation | **In progress**: plan accepted (D-102, `M3_PLAN.md`); M3.1 organisations and membership accepted (D-103); M3.2 organisation verification accepted (D-104); M3.3 postings accepted (D-105); M3.4 discovery accepted (D-106); M3.5 applications accepted (D-107); display improvements accepted (D-109); M3.6 moderation built (D-110, awaiting acceptance); stages M3.7 and M3.8 to follow |
| M4 | Payments and Credits core | Payment adapter interface, FakeGateway, payments ledger, credits ledger | Not started |
| M5 | Subscriptions | Plans, entitlements service | Not started |
| M6 | Skills Marketplace | Listings, orders, completion, configurable commission (default 10%) | Not started |
| M7 | Mentorship | Mentor profiles, requests, sessions | Not started |
| M8 | Learning Centre | Courses, resources, progress, certificates | Not started |
| M9 | AI Career Assistant | Provider adapter, queued requests, credit metering (needs approval) | Not started |
| M10 | IAZ Administration and Analytics | Admin console, moderation queues, reporting | Not started |
| M11 | Hardening and launch | Security review, CSP, backups, load testing, deployment | Not started |

## M0 progress

### Phase A — no Docker required (2026-11-28)

| Item | Status | Verified by |
|---|---|---|
| Git repository initialised (`main`) | Done | `git status` |
| Monorepo directories | Done | File listing |
| Root `.gitignore`, `.gitattributes`, `.editorconfig` | Done | Secret scan / `git check-ignore` |
| `.env.example` (root and web) | Done — placeholders only | Manual review + secret scan |
| Next.js 16 + TypeScript + Tailwind 4 + shadcn/ui | Done | Build |
| Eight public pages with YTP branding | Done | Vitest, HTTP smoke test, screenshots |
| Responsive layout | Done | 390 px emulated viewport (no horizontal overflow) and 1280 px desktop |
| Baseline security headers | Done | HTTP response headers checked |
| Vitest test suite (21 tests) | Done | `npm test` |
| README, Makefile (web targets), Windows check script | Done | Check script run end to end (pass). Makefile untested: `make` not installed |
| Documentation (6 documents) | Drafted | Review by IAZ pending |

### Phase B — Docker services and Laravel API (2026-11-28) — awaiting IAZ review, not committed

| Item | Status | Verified by |
|---|---|---|
| WSL2 and Docker Desktop installed | Done | `docker run --rm hello-world` |
| `docker-compose.yml`: PostgreSQL, Redis, MinIO (+ init), Mailpit, API, nginx, queue, web | Done | `docker compose config`; all 8 long-running services healthy |
| Persistent volumes, health checks, one network, ports on 127.0.0.1 only | Done | `docker compose ps`; `down`/`up` cycle kept migrations |
| PHP 8.5 FPM image (pdo_pgsql, redis, intl, zip, gd, bcmath, pcntl, OPcache, Composer) | Done | `php -m` in image |
| Laravel 13.44.1 with PostgreSQL 18 and Redis 8 | Done | Migrations on PostgreSQL; integration tests |
| Sanctum 4.5 configured (stateful API, CORS with credentials, CSRF cookie); no auth endpoints | Done | Feature tests |
| `/api/v1` routing, JSON errors, JSON logs to stderr | Done | Feature tests |
| `GET /api/v1/health` with database, Redis and storage checks + tests | Done | Feature + integration tests; Redis-stopped test returns 503 |
| MinIO buckets (private/public) + least-privilege app user | Done | Integration tests (private 403 anonymous, public readable) |
| Mailpit wiring and test mail (direct and through the queue) | Done | Integration test; queued mail arrived in Mailpit |
| Queue worker (Redis) | Done | Queued mailable processed |
| Next.js API configuration (`src/lib/api.ts`) and `/status` page | Done | 9 new Vitest tests; `/status` shows Operational end to end |
| Makefile Docker targets, `check-stack.ps1` | Done | Script run end to end (pass). Makefile untested: `make` not installed |
| CI workflow (GitHub Actions) | Pending — requires the IAZ GitHub repository |
| M0 completion report | Delivered in chat 2026-11-28; pending IAZ review |

#### Phase B test results (2026-11-28)

| Suite | Result |
|---|---|
| API (PHPUnit 12, PostgreSQL `ytp_test`) | 18 passed (61 assertions): 6 configuration, 4 health, 8 integration |
| API code style (Pint) | Pass |
| Web (Vitest) | 30 passed (21 Phase A + 9 new) |
| Web lint / typecheck / production build | Pass |
| `check-stack.ps1` | Pass |

## M1 progress (2026-11-28) — complete, committed as 11134a7

| Stage | Item | Status | Verified by |
|---|---|---|---|
| 1 | Users: names, status, workspace; roles, permissions, role_user; append-only audit_logs | Done | Migrations up/down/up on dev DB; RBAC + audit tests |
| 1 | Roles/permissions from config, idempotent seeder; `ytp:create-super-admin` | Done | Seeder run twice; command tests |
| 2 | Register (self-service roles), login, logout, `/me`, workspace switch | Done | API feature tests |
| 2 | Email verification (signed link to web app), password reset (emailed link) | Done | API tests + E2E through Mailpit |
| 2 | CSRF, session regeneration, suspension, rate limits, enumeration-safe errors | Done | API tests + real-HTTP E2E (419 without token) |
| 3 | Account self-service: name, email (re-verification), password (other sessions signed out) | Done | API tests |
| 3 | IAZ admin: user search, suspend/reactivate, roles with rank rules, audit log viewer | Done | API security tests + E2E |
| 4 | Entry page; auth pages; protected `/app`; role-based routing; workspace switcher; dashboard shells; account; admin pages | Done | Vitest + E2E |
| 5 | Playwright end-to-end and security suite | Done | E2E tests |
| Review | Role requests (D-030): Youth/Client immediate; Employer, Mentor, Training Partner by IAZ approval | Done | API, Vitest and E2E tests |

#### M1 test results (2026-11-28)

| Suite | Result |
|---|---|
| API (PHPUnit, PostgreSQL `ytp_test`) | 99 passed (578 assertions) |
| API code style (Pint) | Pass |
| Web (Vitest) | 67 passed |
| Web lint / typecheck / production build | Pass |
| End-to-end (Playwright, Chromium, real stack + Mailpit) | 16 passed |

#### Deferred from M1 (recorded, not built)

- Self-service account deletion: needs an IAZ data-retention policy (suspension covers abuse today).
- Two-factor authentication: proposed for M11 hardening.
- Notifying the old address when an email address changes.
- Audit-log retention period: IAZ to decide (D-027).

## M11 — Production hardening checklist (open items)

The M0 Docker stack is **local development only** and must not be deployed
as-is. Items recorded so far; each must be closed before launch:

| # | Item | Local (M0) setting | Production requirement |
|---|---|---|---|
| H-1 | PHP-FPM environment exposure | `clear_env = no` (`infrastructure/docker/php/fpm/zz-ytp.conf`) passes every container env var, including DB/Redis/S3 credentials, into PHP's `$_SERVER` | Production image sets `clear_env = yes` and passes only required variables explicitly (`env[NAME] = $NAME`), or reads them from a secret manager; verify no secret is reachable through error pages, logs or `phpinfo()` |
| H-2 | Debug mode | `APP_DEBUG=true`, `LOG_LEVEL=debug` (`apps/api/.env.example`) | `APP_DEBUG=false`, `APP_ENV=production`, log level `info` or higher; a deployment check that fails if debug is on |
| H-3 | Secret handling | Random local passwords in git-ignored `.env` files; visible to `docker inspect` | Secrets only in the hosting platform's secret manager; unique per environment; rotation procedure; never baked into images; `APP_KEY` generated per environment and backed up securely |
| H-4 | Production environment configuration | Dev servers (`next dev`, Composer dev dependencies, OPcache timestamp validation), HTTP, `SESSION_SECURE_COOKIE=false`, `localhost` domains, Mailpit, MinIO | Production images (`next build`/`start`, `composer install --no-dev -o`, `config:cache`/`route:cache`, OPcache without timestamp validation); HTTPS only; secure cookies on the real parent domain; real SMTP provider; managed S3 storage; CORS and Sanctum stateful domains limited to production origins |
| H-5 | Exposed services | Ports published on `127.0.0.1` for local tools | Only the HTTPS entry point is public; database, Redis and storage on private networks |
| H-7 | Authentication hardening | No 2FA; login throttling per email+IP and per IP | Consider 2FA for staff roles; review lockout thresholds and alerting on `auth.login_throttled` |
| H-6 | Image pinning | MinIO pinned by digest; other images on minor-version tags | All production images pinned by digest and scanned for vulnerabilities |
