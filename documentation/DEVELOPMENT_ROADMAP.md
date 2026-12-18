# Development Roadmap

Each milestone is small, testable and approved before work starts.
Monetised modules are built only after the payment and credit ledgers (M4).

| # | Milestone | Scope | Status |
|---|---|---|---|
| M0 | Project foundation | Monorepo, web app, Docker services, Laravel API skeleton, docs | **Done** (11bff85, 185ffa2) |
| M1 | Identity, RBAC, audit | Registration, email verification, Sanctum auth, roles, policies, audit log | **Done** (11134a7) |
| M2 | Talent Registry | Profiles, skills taxonomy, education, private document uploads | **Done**: Stages 1 to 8 accepted (D-087, D-093, D-097, D-100; plan `M2_PLAN.md`) |
| M3 | Jobs and Internships | Employer organisations, verification, postings, applications, moderation | **Done**: M3.1 to M3.8 accepted (D-103 to D-110, D-112, D-113); M3 accepted (D-114); plan `M3_PLAN.md`. M3.9 job alerts, advertising again, interviews and search listing accepted (plan `M3_9_PLAN.md`, D-128 to D-130). M3.10 alerts straight away and recommended opportunities accepted (plan `M3_10_PLAN.md`, D-134 to D-136) |
| M4 | Payments and Credits core | Payment adapter interface, FakeGateway, payments ledger, credits ledger | **Done**: M4.1 to M4.7 accepted (D-117 to D-123); M4 accepted (D-126); plan `M4_PLAN.md`. M4.8 packages and prices screen (plan `M4_8_PLAN.md`, D-124) accepted (D-125); `400500` on `ytp` (D-127) |
| M5 | Subscriptions | Plans, entitlements service | Split (D-139): **M5a** entitlements service, partner agreements and grants accepted (`M5A_PLAN.md`, D-139 to D-141); M5b (selling plans, `M5_PLAN.md`) proposed, not approved (D-133) |
| M6 | Skills Marketplace | Listings, orders, completion, configurable commission (default 10%) | Plan v1.2 proposed (`M6_PLAN.md`), not approved; **deferred** pending stakeholder engagement (D-144) |
| M7 | Mentorship | Mentor profiles, requests, sessions | Brought forward (D-144); plan approved with decisions H1–H30 (`M7_PLAN.md` v1.1, D-145, 2026-12-10); M7.1 accepted (`M7_1_DESIGN.md`, D-146); M7.2 accepted (D-148) and `770100` on `ytp` (D-150); M7.3 plan approved (`M7_3_PLAN.md`, D-151); M7.3 accepted (D-153) and `770200` on `ytp` (D-155); M7.4 plan approved (`M7_4_PLAN.md`, D-156); M7.4 accepted (D-158) and `770300` on `ytp` (D-160); M7.5 plan approved (`M7_5_PLAN.md`, D-161); M7.5a accepted (D-163), 770400 on ytp batch 31 (D-165); M7.5b accepted (D-167), 770410 on ytp batch 32 (D-169); M7.5 complete; M7.6 plan approved (`M7_6_PLAN.md`, D-170); M7.6a accepted (D-172), 770500 on ytp batch 33 (D-174); M7.6b accepted (D-176), 770510 on ytp batch 34 (D-178); M7.6 complete; M7.7 plan approved (`M7_7_PLAN.md`, D-179); M7.7a accepted (D-181), 770600 on ytp batch 35 (D-183); M7.7b accepted (D-185), 770610 on ytp batch 36 (D-187); M7.7 complete; M7.8 plan approved (`M7_8_PLAN.md`, D-189); M7.8a accepted (D-191), 770700 on ytp batch 37 (D-193); M7.8b accepted (D-195), 770710 on ytp batch 38 (D-198); M7.8 complete; standing approval to finish M7 (D-196); M7.9 plan approved (`M7_9_PLAN.md`, D-199); M7.9a accepted under D-196 (D-199), 770800 on ytp batch 39 with role sync (D-201); M7.9b accepted under D-196 (D-202), 770810 on ytp batch 40 with role sync (D-204); M7.9 complete; M7.10 plan approved (`M7_10_PLAN.md`) and built under D-196, no migration (D-205); M7.11 security, regression and acceptance built under D-196, no migration (`M7_11_PLAN.md`, D-206); **M7 complete (D-207) and accepted by the product owner (D-208)** |
| M8 | Learning Centre | Courses, resources, progress, certificates | Plan approved with decisions X1–X30 (`M8_PLAN.md` v1.0, D-210, 2026-12-14); M8.1 design accepted with Z1–Z10 (`M8_1_DESIGN.md`, D-214); M8.2 providers, roles and categories accepted (D-224, D-225), `800100` on `ytp` batch 41 with role sync (D-227); M8.3 course authoring plan approved (D-228), accepted (D-230), `800200` on `ytp` batch 42 (D-232); M8.4 review and publishing plan approved (D-233), built and tested (D-234), accepted (D-235), `800300` on `ytp` batch 43 (D-237); M8.5 catalogue plan approved with B1–B13 (D-238), built and tested (D-239), accepted (D-240), `800400` on `ytp` batch 44 (D-242); M8.6 enrolment, learning and progress built and tested (D-244), accepted with A16 as built (D-245), `800500` on `ytp` batch 45 (D-247); M8.7 quizzes plan approved with K1–K15 (D-248), built and tested (D-249), accepted (D-250), `800600` on `ytp` batch 46 (D-252); M8.8 certificates plan approved with L1–L16 (D-253), built and tested (D-254), accepted (D-255), `ytp` backed up for `800700` (D-256), `800700` on `ytp` batch 47 (D-257); M8.9 cohorts plan approved with S1–S16 (D-258), built and tested (D-259); standing approval for the rest of M8 (D-260); M8.9 accepted and `800800` on `ytp` batch 48 (D-261); M8.10 notices, administration and moderation plan approved with N1–N16 under D-260 (D-262), built and tested (D-263), accepted and `800900` on `ytp` batch 49 (D-264) |
| UI | UI modernisation (visual only) | Logo, app shell, component kit, dashboards | Plan approved with decisions Y1–Y10 (`UI_MODERNISATION_PLAN.md` v1.0, D-211, 2026-12-14); U1, U2 and U4 approved to build; U1 done (D-212), U2 done (D-213), U5 done (D-216), U4 done (D-217); M8.2 paused until the UI is settled (D-215) |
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
