# Architecture

> Status legend: **Built** = implemented and tested · **Planned** = agreed, not yet built.

## 1. System overview

```mermaid
flowchart LR
  B[Browser / mobile web] -->|HTTPS| W[Next.js web app<br/>apps/web]
  B -->|HTTPS, Sanctum session cookie| A[Laravel REST API<br/>apps/api /api/v1]
  W -->|server-side fetch| A
  A --> P[(PostgreSQL)]
  A --> R[(Redis<br/>cache, queues, rate limits)]
  A --> S[(S3-compatible storage<br/>MinIO locally)]
  A --> M[Mail<br/>Mailpit locally]
  A -. adapters, deferred .-> G[Payment providers]
  A -. adapter, deferred .-> AI[AI provider]
```

| Component | Technology | Status |
|---|---|---|
| Web frontend | Next.js 16, React 19, TypeScript, Tailwind CSS 4, shadcn/ui | **Built** (public pages) |
| API | Laravel (current stable), PHP in Docker | Planned (M0 Docker phase) |
| Database | PostgreSQL | Planned |
| Cache / queues | Redis | Planned |
| Object storage | S3-compatible (MinIO locally) | Planned |
| Local mail | Mailpit | Planned |
| Container runtime | Docker Desktop with WSL2 | Planned (installation pending) |

## 2. Repository structure (monorepo)

```
apps/web                 Next.js frontend
apps/api                 Laravel API
infrastructure/docker    Dockerfiles, nginx config, bucket bootstrap
infrastructure/scripts   Helper scripts
documentation            Project documentation
docker-compose.yml       Local service orchestration (planned)
```

The two applications are deployed independently and communicate only over
the versioned HTTP API. A generated TypeScript API client
(`packages/api-client`, from the API's OpenAPI spec) is planned for M1.

## 3. Frontend (apps/web) — Built for M0

- **App Router**, server components by default; client components only where
  interaction needs them (currently only the site header for the mobile menu).
- **Cache Components** and **Partial Prefetching** are enabled (Next.js 16 defaults).
  All eight public pages are statically prerendered.
- **Styling:** Tailwind CSS 4 with shadcn/ui design tokens; YTP brand tokens
  (`brand-navy`, `brand-navy-700`, `brand-blue`, `brand-sky`) in `globals.css`.
- **Components:** shadcn/ui `base-nova` style on Base UI primitives.
- **Security headers:** `X-Content-Type-Options`, `X-Frame-Options: DENY`,
  `Referrer-Policy`, `Permissions-Policy`; `X-Powered-By` disabled.
  A full Content-Security-Policy is planned once the API origin is fixed.
- **Tests:** Vitest + Testing Library (jsdom).

Public routes: `/`, `/about`, `/opportunities`, `/marketplace`, `/mentorship`,
`/learning`, `/login`, `/register`. Login and registration forms are disabled
placeholders until M1.

## 4. Backend (apps/api) — Planned

### 4.1 Modular structure

```
app/Modules/<Module>/
  Http/Controllers   Http/Requests (validation)   Http/Resources
  Models   Policies   Services   Events   Jobs
  Database/Migrations   routes.php   Tests/
```

Modules: Identity, Talent, Jobs, Marketplace, Mentorship, AiAssistant,
Learning, Subscriptions, Credits, Payments, Admin, Audit.
Modules interact through service interfaces and domain events, never by
writing to another module's tables.

### 4.2 API conventions

- Base path `/api/v1`; JSON only; consistent error envelope.
- FormRequest validation on every endpoint.
- API Resources for output (no raw models).
- `GET /api/v1/health` reports app, database, Redis and storage status (M0).

### 4.3 Authentication and authorisation

- **Laravel Sanctum** SPA cookie authentication for the web app (requires the
  web and API to share a parent domain in production). Token auth reserved for
  future mobile clients. Sanctum is installed in M0; auth endpoints arrive in M1.
- **Roles:** youth, employer, client, mentor, IAZ staff, IAZ admin, super-admin.
- **Policies** on every resource; deny by default.
- Rate limiting backed by Redis.

### 4.4 Data

- **UUID** primary keys (time-ordered) on every table.
- PostgreSQL with migrations only; no manual schema changes.
- Money stored as **integer minor units** (ngwee) with an explicit currency (`ZMW`). No floats.

### 4.5 Documents

- Private bucket; files never publicly addressable.
- Access only through short-lived signed URLs issued after a policy check.
- MIME-type and size validation; virus-scanning hook.

### 4.6 Audit

Append-only `audit_logs`: actor, action, subject, before/after, IP, user agent,
timestamp. Covers admin actions, role changes, financial operations and
document access.

## 5. Financial architecture — Planned (M4–M6)

Two **separate** ledgers that link only by reference:

| Ledger | Tables (indicative) | Rules |
|---|---|---|
| Payments | `payment_intents`, `payment_transactions`, `webhook_events` | Paid status only after server-side provider verification; webhooks signature-checked and idempotent |
| Credits | `credit_accounts`, `credit_entries` | Append-only double-entry; balance changes under row locks in DB transactions; idempotency keys |

- **Commission:** rate held in versioned platform settings (default 10%);
  the rate is **snapshotted on each order**; commission is posted only when an
  order completes.
- **Payment adapters:** `PaymentGateway` interface (`initiate`, `verify`,
  `refund`, `parseWebhook`). A `FakeGateway` is used for development and tests.
  Real providers are implemented only from official documentation and sandbox
  credentials supplied by IAZ.
- **Entitlements service** decides whether a feature is free, plan-gated or
  credit-metered. Essential youth services are always free.

## 6. AI Career Assistant — Planned (M9, deferred)

Provider interface with server-held API key; queued jobs, rate limiting,
credit metering and minimal personal data in prompts. No provider is called
until IAZ approves the integration and costs.

## 7. Local environment — Planned (M0 Docker phase)

Docker Compose services: `postgres`, `redis`, `minio`, `mailpit`, `api`
(PHP-FPM + nginx), `queue`, `web`. Named volumes for persistence, health checks
on every service, an internal network, and published ports bound to `127.0.0.1` only.
