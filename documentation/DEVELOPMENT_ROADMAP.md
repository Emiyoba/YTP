# Development Roadmap

Each milestone is small, testable and approved before work starts.
Monetised modules are built only after the payment and credit ledgers (M4).

| # | Milestone | Scope | Status |
|---|---|---|---|
| **M0** | **Project foundation** | Monorepo, web app, Docker services, Laravel API skeleton, docs | **In progress** |
| M1 | Identity, RBAC, audit | Registration, email verification, Sanctum auth, roles, policies, audit log | Not started |
| M2 | Talent Registry | Profiles, skills taxonomy, education, private document uploads | Not started |
| M3 | Jobs and Internships | Employer organisations, verification, postings, applications, moderation | Not started |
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

### Phase B — requires WSL2 and Docker Desktop (pending)

| Item | Status |
|---|---|
| WSL2 and Docker Desktop installed | **Blocked — needs administrator installation** |
| `docker-compose.yml`: PostgreSQL, Redis, MinIO, Mailpit, API, queue, web | Pending |
| Persistent volumes, health checks, internal network, localhost-only ports | Pending |
| PHP Dockerfile (pdo_pgsql, redis, intl, zip, gd, bcmath, opcache, Composer) | Pending |
| Laravel install with PostgreSQL and Redis | Pending |
| Sanctum installed and configured (no auth endpoints) | Pending |
| `/api/v1` routing, JSON exceptions, logging | Pending |
| `GET /api/v1/health` with dependency checks + tests | Pending |
| MinIO buckets (private/public) bootstrap | Pending |
| Mailpit wiring and test mail | Pending |
| Makefile Docker targets | Pending |
| CI workflow (GitHub Actions) | Pending — requires a remote repository decision |
| M0 completion report | Pending |
