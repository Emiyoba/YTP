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
| API | Laravel 13.44, PHP 8.5 FPM + nginx 1.29 in Docker | **Built** (skeleton, `/api/v1/health`) |
| Database | PostgreSQL 18 | **Built** (local) |
| Cache / queues / sessions | Redis 8 | **Built** (local) |
| Object storage | S3-compatible (MinIO locally, D-014) | **Built** (local buckets) |
| Local mail | Mailpit 1.34 | **Built** |
| Container runtime | Docker Desktop 4.100 with WSL2 | **Built** |

## 2. Repository structure (monorepo)

```
apps/web                 Next.js frontend
apps/api                 Laravel API
infrastructure/docker    Dockerfiles, nginx config, bucket bootstrap
infrastructure/scripts   Helper scripts
documentation            Project documentation
docker-compose.yml       Local service orchestration
```

The two applications are deployed independently and communicate only over
the versioned HTTP API. A generated TypeScript API client
(`packages/api-client`, from the API's OpenAPI spec) is planned for M1.

## 3. Frontend (apps/web) — Built (M0 public shell, M1 application)

- **App Router**, server components by default; client components only for forms
  and interactive controls (workspace switcher, admin actions).
- **Cache Components** and **Partial Prefetching** are enabled (Next.js 16 defaults).
  Public pages are static; signed-in pages prerender a static shell and stream
  the session-dependent part behind `<Suspense>`.
- **Route groups:** `(public)` (entry, auth pages; public header) and `(app)`
  (`/app/*`; application header with workspace switcher).
- **Styling:** Tailwind CSS 4 with shadcn/ui design tokens; YTP brand tokens
  (`brand-navy`, `brand-navy-700`, `brand-blue`, `brand-sky`) in `globals.css`.
- **Components:** shadcn/ui `base-nova` style on Base UI primitives.
- **Security headers:** `X-Content-Type-Options`, `X-Frame-Options: DENY`,
  `Referrer-Policy`, `Permissions-Policy`; `X-Powered-By` disabled.
  A full Content-Security-Policy is planned once the API origin is fixed.
| Area | Routes |
|---|---|
| Entry and account | `/` (Log in / Register), `/login`, `/register`, `/forgot-password`, `/reset-password`, `/verify-email`, `/verify-email/confirm` |
| Workspaces | `/app` (routes to the user's workspace), `/app/talent`, `/app/employer`, `/app/client`, `/app/mentor`, `/app/partner`, `/app/admin` |
| Administration | `/app/admin/users`, `/app/admin/users/[id]`, `/app/admin/role-requests`, `/app/admin/audit` |
| Account | `/app/account` (roles, role applications, name, email, password) |
| Unlinked (Phase A, D-024) | `/about`, `/opportunities`, `/marketplace`, `/mentorship`, `/learning`, `/status` |

**Access control in the web app** (D-022). `src/proxy.ts` redirects requests
without a session cookie to `/login?next=…`. Every `/app` page then calls the API
server-side (`lib/auth/session.ts`, forwarding the browser's cookies) and redirects
guests, unverified and suspended users, or shows *Access denied* for workspaces
the user has no role for. Links and buttons follow the API's permissions and
`can` flags, but **the API enforces every rule itself**.

**Tests:** Vitest + Testing Library (unit and component); Playwright end-to-end
against the running stack (`apps/web/e2e`, D-028).

## 4. Backend (apps/api) — Skeleton built in M0; modules from M1

### 4.1 Modular structure

```
app/Modules/<Module>/
  Http/Controllers   Http/Requests (validation)   Http/Resources
  Models   Policies   Services   Events   Jobs
  Database/Migrations   routes.php   Tests/
```

Modules: Identity, Talent, Jobs, Marketplace, Mentorship, AiAssistant,
Learning, Subscriptions, Credits, Payments, Admin, Audit.
**Built in M1:** `Identity` (auth, account, roles, user administration) and
`Audit`. **M2 (in progress):** `Talent` (personal profile, privacy and consent,
reference data; see M2_PLAN.md). Migrations and tests stay in Laravel's standard folders (D-029).
Modules interact through service interfaces and domain events, never by
writing to another module's tables.

### 4.2 API conventions

- Base path `/api/v1`; JSON only; consistent error envelope.
- FormRequest validation on every endpoint.
- API Resources for output (no raw models).
- `GET /api/v1/health` reports app, database, Redis and storage status. **Built**; contract in DECISIONS_LOG D-019.

### 4.3 Authentication and authorisation

**Built in M1.**

- **Laravel Sanctum** SPA cookie sessions in Redis (requires the web app and API
  to share a parent domain in production). CSRF token required on every
  state-changing request. Token auth is reserved for future mobile clients (D-022).
- **Passwords:** argon2id; 10–128 characters; breached-password check in production (D-023).
- **Email verification** is required before any workspace (D-025).
- **Roles and workspaces** (`config/rbac.php`, D-020/D-021):

| Role | Workspace | Permissions beyond its workspace | Self-registration |
|---|---|---|---|
| `youth` | Talent | — | Yes, immediate |
| `client` | Client | — | Yes, immediate |
| `employer` | Employer | — | Request + IAZ approval (D-030) |
| `mentor` | Mentor | — | Request + IAZ approval (D-030) |
| `training_partner` | Training Partner | — | Request + IAZ approval (D-030) |
| `iaz_staff` | IAZ Administration | `users.view`, `audit.view` | No |
| `iaz_admin` | IAZ Administration | + `users.manage`, `roles.assign` (non-staff roles), `role_requests.review` | No |
| `super_admin` | IAZ Administration | everything, including staff roles | No (`ytp:create-super-admin`) |

- **Enforcement:** `auth:sanctum` → `active` (suspended users are signed out) →
  `verified` → `can:<permission>` route middleware → `UserPolicy` per action
  (rank rules, no self-management, last super admin protected). Deny by default.
- **Rate limits** (Redis): see D-026.

| Endpoint (`/api/v1`) | Access |
|---|---|
| `POST auth/register`, `auth/login`, `auth/forgot-password`, `auth/reset-password`, `auth/email/verify` | Public, rate-limited, CSRF |
| `POST auth/logout`, `auth/email/resend`; `GET me`; `PATCH me/profile`; `PUT me/email`, `me/password` | Signed in |
| `PUT me/workspace` | Signed in + verified |
| `GET admin/users`, `admin/users/{id}`, `admin/roles` | `users.view` |
| `POST admin/users/{id}/suspend`, `…/reactivate` | `users.manage` + policy |
| `PUT admin/users/{id}/roles` | `roles.assign` + policy |
| `GET admin/audit-logs` | `audit.view` |
| `GET me/role-requests` / `POST me/role-requests` | Signed in / signed in + verified |
| `GET admin/role-requests`, `POST admin/role-requests/{id}/approve`, `…/reject` | `role_requests.review` + rank rule |

### 4.4 Data

- **UUID** primary keys (time-ordered) on every **domain** table (users, profiles,
  jobs, orders, ledgers, …). Laravel framework infrastructure tables (queue jobs,
  failed jobs, job batches, cache, sessions, Sanctum token IDs, migrations) keep
  their required/default key types (DECISIONS_LOG D-018).
- PostgreSQL with migrations only; no manual schema changes.
- Money stored as **integer minor units** (ngwee) with an explicit currency (`ZMW`). No floats.

### 4.5 Documents

**Built in M2 Stage 6** (D-038 to D-040, D-088; module `app/Modules/Documents`):

- Private bucket (`ytp-private`); keys are `users/{user}/documents/{document}`, built from UUIDs only.
  Files are never publicly addressable.
- Upload: extension, detected type and byte-0 signature must agree (PDF, JPG, PNG; 5 MB each,
  50 MB per user, reserved before storage). Nothing is decoded or decompressed on the server.
- Every file starts `pending`; a queued ClamAV scan makes it `clean` or `infected` (file deleted at
  once), and scanner errors end in `failed`. Only `clean` files can be downloaded or attached as
  evidence (fail closed). The database enforces the state rules with triggers.
- Download: a 5-minute signed API link that also requires the owner's session; the stream is an
  attachment with `nosniff`, a sandbox CSP and `no-store`.
- Deletion and account deletion keep tombstones without personal data, so audit entries resolve.
  Scheduled sweeps re-queue stalled scans, fail scans pending for 24 hours, and remove orphaned or
  expired files.
- Evidence links (`talent_evidence`) attach a user's clean documents to their own education,
  certification, experience and project records; a linked document cannot be deleted.

### 4.5a CVs

**Built in M2 Stage 7** (D-033, D-041, D-090, D-094, D-095, D-096, D-097; module `app/Modules/Cvs`):

- A CV series is built from the profile (a draft that selects sections and items, with its own
  headline, summary and opt-in contact details) or holds uploaded PDF or DOCX files.
- Saved versions are immutable copies: the database refuses every update, assigns version numbers
  in order and never reuses them; content is stored as exact `json` text with its SHA-256.
- PDFs are rendered on download from the saved copy with dompdf (Classic and Modern templates;
  no remote resources, PHP or JavaScript; every value escaped), through a signed, session-bound link.
- Uploaded files go through the Stage 6 scanning lifecycle; only a clean file becomes a version.
  DOCX files with macros are refused. CV files never appear in the Documents tab or as evidence.
- The primary CV is a pointer to one of the user's own versions, cleared (never moved) when that
  version is deleted.

### 4.6 Audit

Append-only `audit_logs`: actor, action, subject, before/after, IP, user agent,
timestamp. Covers admin actions, role changes, financial operations and
document access. **Built in M1**: a PostgreSQL trigger rejects UPDATE, DELETE and
TRUNCATE; the M1 events are listed in D-027 and viewable at `/app/admin/audit`.

**Built in M2 Stage 8** (D-091, D-098, D-099; module `app/Modules/Registry`; guide:
`REGISTRY_GOVERNANCE.md`): registry roles (`registry_officer`, `verification_officer`) assigned only
by a super administrator; an append-only `registry_access_log` (every registry search, profile
access and document access with a reason, granted or denied), mirrored to `audit_logs`;
`registry.*` events visible only with `registry.audit.view`; viewing protected records is itself
recorded (`audit.protected_viewed`); the role sync records `rbac.synced`; young people see accesses
to their own data by role, time and reason; and a JSON export of the user's own data
(`GET me/data-export`).

### 4.7 Employer organisations

**Built in M3.1** (D-102, D-103; module `app/Modules/Opportunities`): organisations with members
(owner or recruiter) and email-addressed invitations, accepted by the person signed in with that
verified address. Database guards keep an owner in every organisation and limit a person to 3
organisations. Logos go through the document scanning pipeline and are served publicly only when
clean. Non-members get 404. Account deletion hands ownership on.

**Built in M3.2** (D-104): organisation verification. Owners upload evidence by kind (document
purpose `organisation_evidence`, scanned like every upload) and submit with the representative and
a declaration; staff holding `organisations.verify` (YTP Staff, YTP Administrator, Super
Administrator) who are not members decide: verified (12 months), changes requested or rejected,
with a reason. Database triggers allow only the defined status changes, fix decided requests and
keep the history append-only. Evidence opens through signed, session-bound links for owners and
reviewers only, and every reviewer opening is audited. A daily command expires old verifications.

**Built in M3.3** (D-105): job and internship postings. Members prepare drafts; only a verified
organisation publishes complete postings, with a recorded confirmation that applicants are never
asked for money. Database triggers enforce the lifecycle (draft, published, closed, archived),
completeness at publication, a fixed type and a future closing date after publication, and frozen
closed postings. Changes to core terms after publication go to an append-only revision table. A
command closes postings at their closing date every five minutes.

**Built in M3.4** (D-106): public discovery without signing in. PostgreSQL full-text search over a
generated vector (title, skills, description) with filters; closed postings remain viewable for 30
days; verified organisations have public pages; young people keep private saved lists. No new
search service; young people's profiles are never searched.

**Built in M3.5** (D-107): applications. A fixed copy of what was sent (builder CV content, or the
uploaded CV file; documents; cover note; answers; profile snapshot as third parties see it).
Database triggers allow sending only to open postings, freeze the content, move the status only
forward, keep sent files from being deleted, and keep the history and file-view log append-only.
Organisations open files through signed, session-bound links; each opening is shown to the
applicant. A daily command anonymises applications 12 months after closing, except selected ones.

**Built in M3.6** (D-110): reporting and moderation. Signed-in people report postings and
organisations (anonymous to the organisation); automatic flags catch money requests and contact
details in titles, without pre-approval. Moderators (`opportunities.moderate`) hide, remove or
restore postings and suspend organisations, each with a reason shown to the organisation in its
"YTP notices". Suspension is a separate field, so verification history is untouched. Actions are
append-only; an appeal is decided once by a different moderator. Database triggers refuse
applications to hidden or removed postings and to suspended organisations.

**Built in M3.7** (D-112): employer talent discovery, consented profiles only. A profile can be
found only while it is discoverable and the latest consent record grants the current statement
version (`PrivacyService::findable()`), checked on every query, so withdrawal is immediate. Members
of verified, unsuspended organisations search by skill wording, province, availability and
education level. Profiles show third-party content through `visibleToOthers()`, labelled
self-declared, with no contact details. Each opening is recorded (append-only) and shown to the
young person by organisation name. Contact goes through invitations to apply to open postings: one
per posting and person, 20 a day per organisation, guarded by database triggers, and reportable into
the M3.6 queue.

**Built in M3.8** (D-113): notifications and the M3 security suite. One Laravel notification class
(`OpportunityNotice`), queued after commit, goes by email and into the `notifications` table
(migration 900800). Each row names its workspace (talent or employer), so each workspace shows its
own list (`me/notifications?workspace=`); only the recipient can read or mark it. `OpportunityNotifier`
decides who is told: applicants (sent, status changes, invitations) and owners plus a posting's
creator (verification, daily digests, closing, moderation). A daily command
(`ytp:opportunity-reminders`) sends digests and once-only reminders, de-duplicated by a key in the
row. Notices never name staff or reporters, approval notes stay internal, and rows go with the
account. `M3SecurityTest` reads the M3 routes from the route table and checks each for signed-out
and wrong-permission callers, cross-organisation 404s, and the duplicate, last-owner and closing-time
races.

**Built in M3.9** (D-128, `M3_9_PLAN.md`): job alerts, advertising again, interviews and search
listing. Saved searches (`saved_searches`, migration 900910) keep the public search's filters; a
daily command (`ytp:job-alerts`) reuses `Discovery::search`, records each posting alerted to a
person once (`job_alert_deliveries`, unique per person and posting) and sends one `JobAlertNotice`
per person per day (keyed by day). The email part is skipped when the person turned it off
(`job_alert_preferences`); every email carries a token link to a public one-button unsubscribe page.
Limits (10 searches, 5 with alerts) hold in a trigger under a lock on the person. Postings can be
copied (new draft), extended (a terms change) and reopened once (migration 900920 replaces
`postings_guard()` to allow exactly one move from closed back to published for a posting closed by
hand within 30 days, still visible, of a verified organisation, changing only the closing fields).
Interviews (`interviews`, migration 900930) belong to an application: proposed only while it is
shortlisted, never changed (a new time is a new row, the old one "replaced"), one open per
application (partial unique index), statuses forward-only in a trigger, cancelled automatically
when the application is decided or withdrawn, and deleted with it or on anonymisation. The web app
adds `JobPosting` JSON-LD to open public opportunities, and `sitemap.xml` and `robots.txt` (from
`NEXT_PUBLIC_SITE_URL` and a public `sitemap-entries` API list of ids and dates).

**Built in M3.10** (D-134, `M3_10_PLAN.md`): alerts straight away and recommended opportunities
(migration 901010). Publishing a posting queues `MatchNewOpportunity` after commit; a five-minute
sweep (`ytp:opportunity-matches`) catches postings that open later or whose job was lost, and
`opportunity_match_runs` records that each posting was matched once. `OpportunityMatcher` finds the
saved searches that match (through `Discovery::search`, so the public-list rules hold) and the Talent
Profiles that match (kind of work, province or remote, and at least one skill compared by name key or
career interest against the posting's `search_vector`); `JobAlerts::instant()` sends one
`JobAlertNotice` per person and posting, recorded in `job_alert_deliveries` (now with `source`,
`channel`, `emailed` and `email_pending`), under a lock on the person so the 10-emails-a-day limit
holds; held-back emails go in the 07:30 run, which also serves people who chose once a day
(`job_alert_preferences.frequency`). Sending an application queues `NotifyNewApplication`:
`ApplicationNotices` writes or updates the unread grouped list entry in the same transaction under an
advisory lock per person and posting, emails the first application of an hour and counts the rest in
`application_email_batches` (one per person, posting and hour; count only grows; sent once), which
`ytp:application-emails` emails when the hour ends. `employer_notice_preferences` keeps each member's
choice; the 07:00 digest goes only to those who chose it. `OpportunityNotice` gained explicit
channels and extra list data. The web header has a notifications link with unread counts
(`me/notifications/unread`, refreshed every 60 seconds while visible). The list follows links into
the workspaces (`/app/...`) and, since M3.10 (D-135, updating D-113), to one posting's public page
(`/opportunities/{id}`), where job alerts and recommendations lead; anything else is shown as text.

## 5. Financial architecture — In progress (M4, `M4_PLAN.md`); M5–M6 planned

**Built in M4.1 to M4.7** (D-117 to D-123; module `app/Modules/Payments`): money as `Money` (whole minor units,
`ZMW` or `USD` only, F2); `PaymentStatus` (only pending moves, to a final status) and
`RefundStatus`; the `PaymentGateway` interface (`name`, `initiate`, `verify`, `refund`,
`parseWebhook`) with normalised results (`PaymentResult`, `RefundResult`, `GatewayEvent`) and safe
error codes. A timeout gives an *uncertain pending* result, never a failure. `FakeGateway` keeps its
"provider side" in the cache, simulates nine scenarios (success, failure, pending, cancel, expire,
timeout, wrong amount, wrong currency, late success), refunds (idempotent per refund id, never more
than paid), and HMAC-signed callbacks checked for signature and a 5-minute time window. It runs only
when `APP_ENV` is `local` or `testing`; the API refuses to boot with `PAYMENT_GATEWAY=fake` anywhere
else, and with no gateway configured payments are unavailable. Only gateway folders and
`PaymentsServiceProvider` may name a provider (`PaymentProviderIsolationTest`). The tables below are
the plan's indicative design; M4_PLAN §4 has the current table list. M4.2 adds `payments` and `payment_events` (migration 400100) and `PaymentLedger`: a success is accepted only when the confirmed amount and currency match (otherwise the payment is flagged for staff); every change runs under a row lock; each provider event id is recorded once; late answers about final payments are recorded and change nothing; `ytp:expire-payments` expires pending payments after 30 minutes and a last verification. M4.3 adds the credits ledger (module `Credits`, migration 400200): `credit_accounts` (one per person plus four platform accounts), `credit_journals` and `credit_entries`, double-entry and append-only. The database applies each entry under a row lock, refuses a person's balance below zero, and checks at commit that each journal has two or more lines adding up to zero; `CreditLedger` adds idempotency, lock order and the F5 partial reversal with a reported shortfall. M4.4 (migration 400300) adds credit packages with fixed, versioned prices per currency (kwacha in Zambia, US dollars elsewhere; billing country chosen at checkout), the purchase API, a payment outbox that hands each success to the fulfiller for its purpose (`payments.fulfillers`), and `payment_refunds` for error refunds (two people) and provider reversals. M4.5 (module `Finance`, migration 400400) adds the YTP Finance Officer role, staff finance endpoints under `admin/finance`, two-person `credit_requests` for awards and adjustments, and read-only daily reconciliation with stored findings. M4.6 adds the web screens (wallet, buying credits and payment status for people while `PAYMENTS_USER_FEATURES` is on; YTP Administration → Finance for staff), and `GET me` reports `features.payments`. M4.7 adds payments and credit history to the personal data download, the M4 security suite (route-table permissions, ownership, tampering and callbacks), recovery tests, and concurrency tests that fork separate processes with their own database connections (`M4ConcurrencyTest`, group `concurrency`); staff procedures are in `FINANCE_OPERATIONS.md`. M4.8 (migration 400500, D-124, D-125) adds the packages and prices screen: `credit_price_requests` (new packages and changes of name, prices or back on sale, approved by a second person with `finance.approve`; each request records the prices it was based on, so a stale approval is refused), the permission `credits.prices.manage`, a one-person emergency withdrawal, and a database guard that keeps a package's code and credits fixed; prices are still set only through `CreditPrices::set()`.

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

**Built in M5a** (D-139, `M5A_PLAN.md`; module `app/Modules/Entitlements`, migration 500100): the
entitlements service without selling. `entitlement_definitions` is the feature catalogue (boolean or
limit, for a person or an organisation, the free value, a period such as any 24 hours, the highest
grant); a guard lets only migrations change it. `Entitlements::limit/can/remaining/explain` answer for a
holder: the free value, or the highest current grant (a suspended organisation gets the free value).
`entitlement_grants` are time-bounded (at most 12 months), sponsored (under an approved
`partner_agreements` row and its `partner_agreement_terms`), complimentary or staff corrections;
individual grants and agreements are approved by a second person, and database guards refuse a
self-approval, a value outside the definition, a sponsored grant outside its agreement's terms, dates or
number of organisations, and any change after a decision except a single revocation.
`entitlement_requests` hold organisations' requests for more (one open, 3 in 30 days);
`entitlement_refusals` count refusals per organisation and hour for the usage report (`UsageReport`, also
CSV). `ytp:entitlement-notices` (daily 07:15) sends ending notices. The first and only limited feature
is `employer.invitations` (20 in any 24 hours, free), read by `TalentDiscovery`. Grants and requests are in
the personal data download. Selling plans (M5b) is not built.

## 6. AI Career Assistant — Planned (M9, deferred)

Provider interface with server-held API key; queued jobs, rate limiting,
credit metering and minimal personal data in prompts. No provider is called
until IAZ approves the integration and costs.

## 7. Local environment — Built (M0 Phase B)

Docker Compose services: `postgres`, `redis`, `minio` (+ one-shot `minio-init`),
`mailpit`, `api` (PHP-FPM), `nginx`, `queue`, `web`. Named volumes for data and
for dependencies (D-015), health checks on every service, one bridge network,
and published ports bound to `127.0.0.1` only. Secrets come only from the root
`.env` (D-016). Details: `documentation/DEVELOPMENT_SETUP.md`.

```mermaid
flowchart LR
  H[Browser on host] -->|127.0.0.1:3000| WEB[web<br/>Next.js dev]
  H -->|127.0.0.1:8000| NG[nginx]
  WEB -->|API_INTERNAL_URL<br/>http://nginx/api/v1| NG
  NG -->|FastCGI :9000| API[api<br/>PHP-FPM / Laravel]
  Q[queue worker] --> R
  API --> PG[(postgres)]
  API --> R[(redis)]
  API --> MI[(minio)]
  API --> MP[mailpit]
  Q --> MP
```
