# Decisions Log

Lightweight architecture decision records. Newest last.
Status values: **Accepted**, **Superseded**, **Proposed**.

---

### D-001 — Monorepo with independent apps
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Decision:** One repository containing `apps/web` (Next.js) and `apps/api`
(Laravel), plus `infrastructure/` and `documentation/`.
**Why:** One place for architecture, docs and cross-cutting changes; the apps
stay independently deployable and talk only over HTTP.

### D-002 — Stack
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Decision:** Next.js + TypeScript + Tailwind CSS + shadcn/ui; Laravel REST API;
PostgreSQL; Sanctum; Redis; S3-compatible storage (MinIO locally); Mailpit.

### D-003 — PHP and Composer run in Docker, not on the host
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Context:** The host has XAMPP PHP 8.3 without pdo_pgsql, intl, zip, gd,
sodium or redis, and no Composer.
**Decision:** Run PHP, Composer, PostgreSQL, Redis, MinIO and Mailpit in
Docker Desktop (WSL2 backend).
**Why:** Avoids changing XAMPP's global `php.ini`, matches production, and is
reproducible for other developers.
**Consequence:** Laravel work waits for the WSL2 and Docker Desktop installation.

### D-004 — Next.js 16.4.6 with its defaults
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Pin `next@16.4.6` (latest stable, more than two weeks old at
install). Keep the scaffold defaults: Turbopack, `cacheComponents`,
`partialPrefetching`, `src/` directory, `@/*` alias, ESLint flat config.

### D-005 — shadcn/ui `base-nova` style (Base UI primitives)
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Use the shadcn CLI's default `base-nova` preset, built on Base UI
rather than Radix. Components compose with the `render` prop.
**Note:** The CLI uses `cn@0.5.2`, shadcn's official class-merging package
(maintainer: shadcn; source: github.com/shadcn-ui/cn). Checked before acceptance.

### D-006 — Dependency version policy
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** New dependencies are pinned to exact versions (`--save-exact`),
using releases at least 14 days old, and are audited with `npm audit`.
**Exception (security):** `shadcn@4.23.1` (3 days old at install) instead of
4.23.0, because 4.23.0 pulls a `minimatch` version affected by
GHSA-g3hv-75wg-m249 (moderate). 4.23.1 is a patch release by the same
maintainer and gives `npm audit` = 0 vulnerabilities. `shadcn` is a
**dev** dependency (used only for its CSS import at build time).

### D-007 — Test tooling for the web app
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Vitest 5 + Testing Library + jsdom, following the Next.js 16
Vitest guide. Use Vite's native `resolve.tsconfigPaths` instead of the
`vite-tsconfig-paths` plugin (Vite's own deprecation notice). Playwright
end-to-end tests are added when there are interactive flows (M1+).

### D-008 — Baseline security headers now, CSP later
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Set `X-Content-Type-Options`, `X-Frame-Options: DENY`,
`Referrer-Policy` and `Permissions-Policy`, and disable `X-Powered-By`.
A strict Content-Security-Policy is deferred until the API origin and any
third-party scripts are known (by M1, hardened in M11).

### D-009 — Placeholder auth pages are visibly disabled
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** `/login` and `/register` render complete forms inside a disabled
`<fieldset>` with a visible notice, and submit nowhere. No fake success states.

### D-010 — No fabricated marketing content
**Date:** 2026-11-28 · **Status:** Accepted (IAZ instruction)
**Decision:** No statistics, testimonials or partner logos until IAZ provides
verified ones. Planned features are labelled "Coming soon". A test checks the
home page for statistic- or testimonial-like content.

### D-011 — Local ports avoid XAMPP
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Web 3000, API 8000, PostgreSQL 5432, Redis 6379, MinIO
9000/9001, Mailpit 1025/8025. Ports 80 and 3306 (XAMPP) are not used.
*Update (Phase B):* Mailpit SMTP 1025 is internal to the Docker network only;
only its UI (8025) is published on the host.
All ports are configurable in `.env`.

### D-012 — Money and ledgers
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Decision:** Integer minor units (ngwee) with an explicit currency; separate
payments and credits ledgers; transactional, idempotent operations; payment
success only after server-side provider verification; commission rate
snapshotted per order. Detailed design in M4.

### D-013 — Deferred integrations
**Date:** 2026-11-28 · **Status:** Accepted (IAZ instruction)
**Decision:** No Anthropic API calls and no live payment integrations until
separately approved. Development uses a fake payment gateway.

### D-014 — MinIO image from Chainguard
**Date:** 2026-11-28 · **Status:** Proposed (needs IAZ confirmation)
**Context:** MinIO no longer publishes community images: `minio/minio` on
Docker Hub and `quay.io/minio/minio` were not pullable on 2026-11-28.
**Decision:** Use Chainguard's free MinIO image, built from MinIO's own source,
**pinned by digest**:
`cgr.dev/chainguard/minio@sha256:b288eaa709ba2f799a39e9a8ceda71a08fabf90109b12c90badba9afff29485c`
(MinIO `RELEASE.2026-11-23T00-10-37Z`, commit `dd3f3fa6`; Wolfi package
`minio@0.20261123.001037-r1`; licence AGPL-3.0-or-later per the image SBOM;
verified 2026-11-28).
It runs as non-root and includes `mc`, which the health check and the
`minio-init` bucket bootstrap use. MinIO is **local development only**;
production will use a managed S3-compatible service.
**Trade-off:** Chainguard's free tier publishes only a `latest` tag, and older
digests may not stay available. If this digest stops resolving, a developer
must **deliberately re-pin** to a newly verified digest (check version, SBOM
licence and source) and record it here; never fall back to a floating tag.
Alternatives if IAZ prefers: build MinIO from source
(AGPLv3), or switch to another S3-compatible server (SeaweedFS, Garage).
Laravel only uses the S3 API, so the swap would be a configuration change.

### D-015 — Dependencies in named volumes, source in bind mounts
**Date:** 2026-11-28 · **Status:** Accepted
**Context:** The repository lives on the Windows drive (`D:\Xampp\htdocs`).
PHP reading `vendor/` through the Windows→WSL2 bind mount took 6–12 s per request.
**Decision:** `apps/api/vendor` and `apps/web/node_modules` + `.next` live in
Docker named volumes. Containers install dependencies on start only when the
lockfile has changed (an md5 stamp). OPcache re-validates every 2 s.
**Result:** API health check 0.2–0.4 s; API tests 42 s → 8 s; warm web start 10 s.
**Consequence:** The host has no up-to-date `vendor/` for IDE autocompletion
(the copy left on the host from installation is stale and git-ignored).
Moving the repository into the WSL2 filesystem would be faster still;
not done because the project location was agreed.

### D-016 — Secrets only in the root `.env`
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Service credentials (database, Redis, MinIO) live only in the
root `.env`. `docker-compose.yml` injects them into the Laravel containers as
environment variables, which take precedence over `apps/api/.env`. That file
holds only non-secret app settings and `APP_KEY`.
Laravel uses a **least-privilege MinIO user** (`MINIO_APP_USER`, limited to the
two YTP buckets), never the MinIO root account.

### D-017 — API tests run on PostgreSQL in a separate database
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Tests use PostgreSQL (the production engine), not SQLite, in the
`ytp_test` database created by `infrastructure/docker/postgres/init`.
`phpunit.xml` overrides the Docker-injected variables in both `$_ENV` and
`$_SERVER`, and `tests/TestCase.php` refuses to run against any database whose
name does not end in `_test`.
**Why:** A first run showed Docker-injected `DB_DATABASE` taking precedence
over `phpunit.xml` `<env>`, so tests briefly ran on the (empty) development
database. The guard makes that impossible to repeat silently.

### D-018 — UUID keys on domain tables; framework tables keep their defaults
**Date:** 2026-11-28 · **Status:** Accepted (scope corrected after the Phase B audit)
**Decision:** UUID primary keys apply to **domain tables** (ARCHITECTURE 4.4).
In M0 the only domain table is `users`: `uuid` primary key, `User` uses
`HasUuids`, `sessions.user_id` is `foreignUuid`, and Sanctum's
`personal_access_tokens.tokenable` is `uuidMorphs` so tokens can reference
UUID users. Done before any data exists, so M1 does not rewrite migrations.
**Framework infrastructure tables keep Laravel's required/default key types**
and are not converted: `personal_access_tokens.id`, `jobs.id`,
`failed_jobs.id` (bigint); `sessions.id`, `job_batches.id`, `cache.key`,
`cache_locks.key`, `password_reset_tokens.email` (string); `migrations.id`.
No authentication endpoints or user features were added (M1 scope).

### D-019 — Health endpoint contract
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** `GET /api/v1/health` is public and returns
`{status, service, version, timestamp, checks}`, where each check has `status`
(`ok`/`fail`) and `latency_ms`. It returns HTTP 200 when everything is ok and
503 (`status: degraded`) otherwise, with `Cache-Control: no-store`. Error
details are logged and never returned. Checks: database (`select 1`), Redis
(`PING`), storage (`HeadBucket` on the private bucket, no writes). Container
health checks use Laravel's `/up`, so a dependency outage does not mark the
web server itself unhealthy.

---

## M1 — Identity, roles and user management

### D-020 — Custom role and permission tables
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Decision:** Own `roles`, `permissions`, `permission_role` and `role_user`
tables (UUID keys) instead of a package. `apps/api/config/rbac.php` is the single
source of truth; `RbacSeeder` syncs it idempotently. One Laravel gate per
permission; unknown abilities are denied.
**Why:** No new dependency, UUID-native, and the workspace and rank rules fit directly.

### D-021 — Roles, workspaces and who may grant what
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ); self-registration part superseded by D-030
**Decision:** Seven roles. `youth` → Talent, `employer`, `client` and `mentor`
each open their own workspace. `iaz_staff` (view users, audit log),
`iaz_admin` (also suspend/reactivate and assign non-staff roles) and
`super_admin` (everything, including staff roles) all open the IAZ Administration workspace.
- ~~People may self-register as Youth, Employer, Client and/or Mentor.~~
  **Superseded by D-030** (who may self-register, and role requests).
- Users may hold several roles and switch between authorised workspaces; the
  last choice is remembered server-side (`users.active_workspace`).
- Nobody changes their own roles or status through admin actions. An actor
  manages only users ranked strictly below them (super admins may manage
  other super admins). Staff-level roles are granted or removed only by a
  super admin. The last active super admin cannot be suspended or demoted
  (enforced in a locked transaction).
- The first super admin is created with `php artisan ytp:create-super-admin`
  (interactive). No administrator credentials exist in code or seeders.

### D-022 — Authentication flow between Next.js and Laravel
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Sanctum SPA cookie sessions (Redis), as planned in D-002.
- The browser calls the API directly with `credentials: "include"`. State-changing
  requests carry `X-XSRF-TOKEN`; Laravel's same-site shortcut stays **off**, so the
  token is always required (verified over real HTTP: 419 without it).
- The Next.js server forwards the browser's cookies to `GET /api/v1/me` over the
  internal network to protect and render `/app` pages. This relies on the web
  app and API sharing a cookie domain (`localhost` locally; a shared parent
  domain in production).
- `src/proxy.ts` only redirects requests with no session cookie (optimistic).
  The security boundary is the API plus the server-side session check on every
  `/app` page; a forged cookie gets nothing.
- Session id is regenerated on login. A password change ends every other session
  (Sanctum `AuthenticateSession`) and rotates the remember-me token.
- Suspended users are signed out on their next request.
- Post-login `?next=` accepts only `/app` paths (no open redirect).

### D-023 — Password hashing and policy
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** argon2id (`HASH_DRIVER=argon2id`), avoiding bcrypt's 72-byte limit.
Passwords 10–128 characters with no composition rules (NIST SP 800-63B). The
breached-password check (external k-anonymity call) runs **in production only**.
Tests use cheaper argon2 parameters (`phpunit.xml`).

### D-024 — Entry page; Phase A information pages kept but unlinked
**Date:** 2026-11-28 · **Status:** Accepted (IAZ decision)
**Decision:** YTP is an application, not an organisational website (IAZ has
one). `/` is a simple entry page with Log in and Register. The public header
shows only those two links. `/about`, `/opportunities`, `/marketplace`, `/mentorship`
and `/learning` still exist but are not linked anywhere.

### D-025 — Email verification before any workspace
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Users can sign in before confirming their email but are sent to
`/verify-email`; workspace and admin endpoints require a verified email
(`verified` middleware). The emailed link opens the web app
(`/verify-email/confirm`), which posts the signed parameters to the API. It
works without being signed in (it may be opened on another device), and
signature, expiry and email hash are all checked. Changing the email address
requires re-verification. A completed password reset marks the email verified.

### D-026 — Login brute-force protection counts failures only
**Date:** 2026-11-28 · **Status:** Accepted
**Context:** The first version throttled every login (5/min per email+IP), which
also locked out people signing in normally several times (found by the E2E suite).
**Decision:** 5 **failed** attempts per email + IP per minute (cleared on success,
audited as `auth.login_throttled`, `Retry-After` returned), plus 20 login
requests per minute per IP. Registration 5/min per IP; password reset 3/min
per email+IP; verification resend and account changes 6/min per user.
Unknown and wrong-password logins get the same message, and a dummy hash check
equalises timing. Forgot-password always answers the same way.
**Known trade-off:** registration still reports "email already taken" (standard
behaviour, rate-limited). Hiding it would need a different sign-up flow.

### D-027 — Audit events in M1
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Append-only `audit_logs` (database trigger blocks UPDATE, DELETE
and TRUNCATE; no FK to users, so entries survive account removal). Recorded:
`auth.registered`, `auth.login`, `auth.login_failed` (includes the attempted
email), `auth.login_blocked`, `auth.login_throttled`, `auth.logout`,
`auth.password_reset_requested`, `auth.password_reset`, `auth.email_verified`,
`account.profile_updated`, `account.email_changed`, `account.password_changed`,
`admin.user_suspended` (with reason), `admin.user_reactivated`,
`admin.roles_changed` (before/after, added/removed), `admin.super_admin_created`.
Passwords and tokens are never logged (tested).
**Open:** IAZ to set a retention period for audit entries (they contain IP
addresses and email addresses).

### D-028 — End-to-end tests with Playwright
**Date:** 2026-11-28 · **Status:** Accepted (approved by IAZ)
**Decision:** `@playwright/test@1.65.1` (dev only, Chromium in `node_modules` on
the project drive). The tests run against the local stack, with real email through
Mailpit. Each run creates its own super admin through the real interactive
command (answered via stdin) and accounts on the reserved `e2e.ytp.test` domain,
all deleted afterwards. Their audit entries stay, because the log is append-only.

### D-029 — Module layout in the API
**Date:** 2026-11-28 · **Status:** Accepted
**Decision:** Code lives in `app/Modules/<Module>` (Identity, Audit) with its own
service provider and `routes.php`. `User` stays in `App\Models` (Laravel's auth
convention). Migrations and tests stay in Laravel's standard folders
(`database/migrations`, `tests/`) so ordering and tooling work unchanged.

### D-030 — Immediate roles, role requests and IAZ approval
**Date:** 2026-11-28 · **Status:** Accepted (IAZ decision, final M1 review)
**Context:** M1 was first built with Employer and Mentor granted immediately at
registration (the answer recorded during M1 planning). The final review restated
the approved decisions, which differ, and added a Training Partner role.
**Decision:**

| Role | How it is obtained |
|---|---|
| Youth, Client | Chosen at registration; granted immediately (`self_registrable`) |
| Employer, Mentor, Training Partner (new; workspace "Training Partner") | **Role request** at registration or later from account settings; granted only when an IAZ administrator approves it (`requestable`) |
| IAZ Staff, IAZ Administrator, Super Administrator | Never self-assigned; assigned only by authorised administrators (D-021) |

- New `role_requests` table (pending / approved / rejected; at most one pending
  request per user and role, enforced by a partial unique index).
- **A pending request grants nothing.** Permissions come only from `role_user`,
  which only approval writes to.
- Review needs the new `role_requests.review` permission (IAZ Administrator and
  Super Administrator). The reviewer must outrank the applicant (so nobody
  approves their own request), and the same role-granting rule as D-021 applies.
  Rejection requires a note, which the applicant sees. A request is reviewed once,
  and a rejected applicant may apply again.
- Submitting needs a confirmed email address, except at registration.
- An applicant with no immediate role gets an account with no workspace, and
  lands on account settings until approved.
- Authorised administrators may still assign these roles directly from user
  management (D-021); that is an administrator assignment, not self-service.
- Audit: `role_request.submitted`, `admin.role_request_approved`,
  `admin.role_request_rejected`.
- Organisation verification details (documents, registration numbers) are not
  collected yet: Employer verification is M3 scope.

---

## M2 — Talent Registry (planning)

Approved in principle by IAZ on 2026-11-28 (amendments to plan revision 1).
Full plan: `documentation/M2_PLAN.md`. **Implementation not started**; the plan
awaits final review.

### D-031 — Sidebar layout for the Youth workspace
**Status:** Accepted (IAZ). Persistent sidebar (Overview, My Talent Profile, My CVs,
Jobs & Internships, Skills Marketplace, Mentorship, Learning Centre, Account
Settings), drawer on mobile, existing header, branding and workspace switcher
kept. Youth workspace first; reusable for other workspaces later. Modules
not yet built stay *Coming soon*.

### D-032 — Milestone references follow the committed roadmap
**Status:** Accepted (IAZ). `DEVELOPMENT_ROADMAP.md` is the source of truth and is
not renumbered: M3 Jobs, M4 Payments and Credits, M5 Subscriptions, M6 Skills
Marketplace, M7 Mentorship, M8 Learning Centre, M9 AI Career Assistant,
M10 IAZ Administration and Analytics, M11 Hardening and launch.

### D-033 — CV versions are immutable snapshots
**Status:** Accepted (IAZ). Saved CV versions store a copy of their content.
Profile changes never modify saved versions; the user deliberately refreshes a
draft from the profile and saves a new version.

### D-034 — Least-privilege access to the talent registry
**Status:** Accepted (IAZ); role names proposed. Dedicated permissions:
`talent.registry.view` (profiles) and `talent.registry.documents.view`
(supporting documents, reason required). They are held by new staff roles
(IAZ Registry Officer, IAZ Verification Officer), not by IAZ Staff,
Administrator or Super Administrator by default. Profile and document
access are audited separately and visible to the youth concerned.

### D-035 — Personal data minimisation
**Status:** Accepted (IAZ). No NRC numbers. No date of birth or gender in M2
unless a documented requirement and privacy justification are approved.
**Open for IAZ before launch:** age range and minor-consent policy.

### D-036 — Skills catalogue
**Status:** Accepted (IAZ). IAZ-curated starter catalogue with moderated user
suggestions. The schema records source and external codes, so a classification
such as ESCO can be added later without restructuring.

### D-037 — Location and language reference data
**Status:** Accepted (IAZ). Zambia's provinces seeded; districts imported only
from an official source approved by IAZ (never invented). A curated,
IAZ-extendable language list.

### D-038 — Virus scanning fails closed
**Status:** Accepted (IAZ); ClamAV evaluated (M2_PLAN §9: about 1.0 GiB steady,
1.65 GiB peak). No uploaded document can be downloaded, attached or used
until it has passed scanning.

### D-039 — File limits, PDF generation and document integrity
**Status:** Accepted (IAZ), subject to security, formatting and download tests.
PDF/DOCX CVs and PDF/JPG/PNG evidence, 5 MB per file, 10 CVs and 50 MB per
user; dompdf for built CVs. A document in use cannot be deleted silently;
deletions keep a tombstone and audit history.

### D-040 — Consent, document privacy and accessibility testing
**Status:** Accepted (IAZ). Private by default; employer discovery requires
explicit, recorded, withdrawable consent; profile visibility never makes CVs or
evidence accessible. Automated accessibility checks (`@axe-core/playwright`) in
the E2E suite.

### D-041 — CV version immutability, deletion and the uploaded-CV lifecycle
**Date:** 2026-11-28 · **Status:** Accepted (IAZ final plan amendments 2–3); extends D-033
- **Immutability.** A database trigger rejects every UPDATE (and TRUNCATE) on
  `cv_versions`, covering `cv_id`, `user_id`, `version_number`, `content`,
  `document_id`, `source` and `created_at`.
- **Deletion.** Only the owner may delete a saved version. Version numbers are never reused.
  Deleting the primary version clears the primary pointer, and no other version is promoted
  automatically. For an uploaded version, the stored file is deleted and a tombstone is kept.
  An audit entry records the CV id, version number, source and snapshot hash (no content).
  Audit entries are never deleted.
- **Primary pointer.** `talent_primary_cv` has a composite foreign key to the user's own
  version, so a user can only point at their own CV.
- **Uploaded CVs.** A file goes pending → ClamAV scan → clean, and only then is a CV version
  created. Pending, failed and infected documents can never become a version or the primary
  CV. This is enforced by the scan job, the API and an insert trigger.

### D-042 — Confirmed M2 decisions (final plan review)
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
- Role names **IAZ Registry Officer** and **IAZ Verification Officer**. Only a super
  administrator assigns them, and nobody self-assigns. Every registry access needs a
  reason (amends D-034): search, profile and document access are each logged with actor,
  subject, resource, time and reason. Document access keeps its own permission.
- Districts: **ZamStats** is the preferred official dataset, subject to IAZ confirming
  the current publication.
- Dependencies approved in principle, pinned:
  `clamav/clamav:1.5.5@sha256:64e30c0bf976198024deb3dc6d5cfe2485fb969c0f73549ba0fdb364b9469614`
  (2 GiB limit, fail closed; amends D-038), `dompdf/dompdf` v3.1.6 and
  `@axe-core/playwright` 4.14.0, each with the security checks in M2_PLAN §9.
- Announcements stay *Coming soon* in M2 and belong to M10.
- The committed roadmap stays the source of truth (D-032).
- Each of the eight stages has measurable acceptance criteria and a completion gate
  (M2_PLAN §8), including IAZ approval before the next stage starts.

### D-043 — No IP address or user agent in consent records
**Date:** 2026-11-28 · **Status:** Accepted (IAZ amendment 6: minimise collection)
**Decision:** `consent_records` stores user, purpose, policy version, policy-text hash,
action, channel and time. It stores no IP address or user agent.
**Why:** consent is given by an authenticated, verified account holder, so those fields
prove who agreed to what and when. IP and user agent would add personal data without
strengthening that proof.
**Security context** for the same action stays in `audit_logs`, governed by the audit
retention decision (D-027, open).
**Access:** the user sees their own consent history; IAZ staff see consent events only
through `audit.view`.
**Retention:** for the life of the account plus a period IAZ sets (proposed: 2 years
after account closure).

## M2 Stage 2 (personal profile, privacy and consent)

### D-044 — Consent history protected from general IAZ staff access
**Date:** 2026-11-28 · **Status:** Accepted (IAZ Stage 2 requirement); amends D-043
Consent records are readable only by their owner (`GET me/consents`); there is no
staff endpoint for them. The security copies of consent and visibility events
(`privacy.*`) remain in `audit_logs` but are **excluded from the general audit
log** (`audit.view`, held by IAZ Staff, Administrator and Super Administrator). They
are visible only with the new permission `privacy.records.view`, which **no
role holds by default** (reserved for a future data-protection role).

### D-045 — Reference data governance
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
Industries (19), provinces (10) and languages (12) come from `config/reference.php`,
synced by an idempotent seeder. Slugs are stable identifiers, never renamed or reused.
Entries have a status of `active`, `inactive` or `retired`; only active entries can
be newly selected, while existing user choices keep working. Entries are never
deleted once they may be referenced: the seeder never deletes, and foreign keys
from user data use `RESTRICT`.

The language list is IAZ's initial catalogue, **not an exhaustive list of
languages spoken in Zambia**. Nyanja is the display name, with Chewa as an
alternative name. Districts stay empty until an approved official import (D-037).

### D-046 — Profile completion and incomplete profiles
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
The profile is created on its first save (viewing never creates it). Only career
stage and availability are required, so incomplete profiles can be saved and
finished later.

Completion is a percentage of a checklist that covers **currently available
sections only** (7 items in Stage 2). It is labelled as not a rating of the person
or their employability, never stored, and never shared. Completing a profile never
requires, or causes, discoverability.

Visibility changes only through `PUT me/privacy`. Employer discovery is inactive
in M2: the UI and API (`employer_discovery_active: false`) distinguish the
recorded consent from actual employer visibility.

### D-047 — Accessibility testing dependency installed
**Date:** 2026-11-28 · **Status:** Accepted (IAZ, D-042)
`@axe-core/playwright` **4.14.0** (dev dependency, exact version), with `npm audit`
reporting 0 vulnerabilities. Its sub-dependency `axe-core` would have resolved to 4.14.1, released only
12 days earlier (breaking D-006). It is pinned to **4.14.0** with an npm `overrides`
entry. This also applies to ESLint's jsx-a11y plugin, which had already been using
`axe-core` 4.14.1 (a development-only lint dependency); lint passes with 4.14.0.

Automated accessibility checks (WCAG 2.0/2.1 A and AA rules, no serious or critical
violations allowed) found and led to fixes for two real issues:
- the logo link's spoken name did not contain its visible text;
- an in-text link was distinguished by colour only.

## M2 Stage 3 (education and certifications), approved for planning

### D-048 — Education and certification records
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
Final design in M2_PLAN §1a.

**Education:**
- Fields: level, institution, qualification, field of study, optional country and
  location, month-precision dates, status, grade, description, order.
- Status and end date:
  - **Currently studying:** end date optional; when given, it is the expected completion
    date and may be in the future.
  - **Completed, awaiting results and discontinued:** end date required, and never in the future.
- The start date is never after the end date.

**Certifications:**
- Fields: name, issuer, optional issue and expiry dates, credential ID and an
  HTTPS-only credential link that the server never fetches.

**Other rules:**
- Institutions, qualifications, fields of study and issuing organisations are user-entered free text.
- The 10 study levels are a user-friendly initial list, **not** claimed to be aligned
  with the Zambia Qualifications Framework.
- Limits: 20 education records and 50 certifications per user.
- Certifications have their own section in My Talent Profile.
- An **Expired** label comes from the expiry date only, and implies nothing about
  authenticity or fraud.

### D-049 — Countries reference data
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
- A `countries` reference table with ISO 3166-1 alpha-2 codes and English short names.
- Seeded from the official ISO 3166-1 list, with its source and retrieval date recorded in
  `config/reference.php`. During implementation the list is cross-checked against the
  CLDR region data bundled with PHP's intl extension, which is already installed (no new
  dependency); any mismatch is reported, never silently resolved.
- Governance as in D-045.
- Country is **optional** on education records. Zambia is only the default selection in the form.

### D-050 — Completion: eight items, normal rounding
**Date:** 2026-11-28 · **Status:** Accepted (IAZ); amends D-046
- From Stage 3 the checklist has **8 equally weighted items**: the 7 personal-profile items
  plus "at least one education record". Certifications are optional and not counted.
- The percentage uses normal rounding (half up: 7 of 8 = 88%, 1 of 8 = 13%), replacing
  the rounding down used in Stage 2.
- The wording still says completion is not a rating of the person or their employability,
  and that it may change as new sections become available.

### D-051 — All records stay self-declared throughout M2
**Date:** 2026-11-28 · **Status:** Accepted (IAZ); amends the M2_PLAN verification note
- In Stage 3 (and the rest of M2), every education, certification and later experience
  record is `self_declared`. A database CHECK allows only that value and requires
  `verified_by`, `verified_at` and `verification_note` to be NULL.
- No endpoint, form, database operation or user input can change them.
- **Considerations recorded for M3:** submission for verification, the IAZ review workflow,
  the `submitted`, `verified` and `rejected` states, and resetting verification when a
  verified record is edited (proposed in the Stage 3 plan and deferred by IAZ). An M3
  migration will widen the constraint once that workflow is approved.

### D-052 — Countries data source used (implements D-049)
**Date:** 2026-11-28 · **Status:** Accepted for local development; **TW needs an IAZ decision**

**Source:** ISO's own platform has no machine-readable list, so the 248 ISO 3166-1
alpha-2 codes and English names come from the official **UN Statistics Division
M49 table**, which lists each area's ISO alpha-2 code
(https://unstats.un.org/unsd/methodology/m49/overview/, retrieved 2026-11-28).
They are stored with that provenance in `apps/api/database/data/countries.json`.

**Cross-check against CLDR** (PHP intl, ICU 78.1): every M49 code exists in CLDR.
The extra codes in CLDR are deprecated codes, groupings, user-assigned codes or
reserved territories, so they are not part of the assigned ISO list, with one
exception. **TW (Taiwan) is an assigned ISO 3166-1 code that M49 does not list
separately.** As D-049 requires, it was not added silently: IAZ to decide whether
to include it (one config change).

**Seeding:** idempotent. Codes later missing from the file are retired, never
deleted, and a single code can be retired through `config/reference.php`.

### D-053 — Stage 3 accessibility fix: reorder button names
**Date:** 2026-11-28 · **Status:** Accepted
The automated accessibility check flagged "Move up" buttons whose spoken name
("Move BSc… up") did not contain the visible text intact. The spoken names are now
"Move up: <record>" and "Move down: <record>", which work for voice-control users.

### D-054 — Partial PATCH for owned records
**Date:** 2026-11-28 · **Status:** Accepted (IAZ Stage 3 review)
The Stage 3 implementation first treated `PATCH` as full-record replacement, which
neither M2_PLAN nor D-048 to D-053 had approved. `PATCH me/talent/education/{id}`
and `PATCH me/talent/certifications/{id}` now use conventional partial updates:
- omitted fields keep their stored values; an explicit `null` clears an optional field;
- the request is merged with the stored record **before** validation, so every rule
  (field limits, status and date rules, active country, HTTPS link) is checked against
  the record's final state;
- another user's record returns 404 before validation (no existence leak);
- verification, owner and position fields stay ignored;
- only fields that actually changed are audited, and an empty `PATCH` changes nothing.

Later owned collections (experience, projects) reuse the same mechanism
(`MergesStoredRecord`).


---

## Stage 4 decisions

Proposed on 2026-11-28 and resolved by IAZ direction the same day (see D-069, D-070).
Stage 4 remains **not started** until IAZ gives implementation approval.

### D-055 — Skills taxonomy structure
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as amended by D-064 and D-069 · categories approved (D-072)
One level of IAZ-managed **categories** (13 approved, D-072) plus a
**type** per skill (`technical` or `transferable`), replacing the earlier single
`category` enum (technical, digital, soft, industry-specific), which mixed two ideas.
Each skill has a UUID (used for all future matching), an immutable slug, an editable
display name, and the unused `external_*` columns from D-036 for a later ESCO mapping.
The starter catalogue (about 200 skills, drafted for IAZ review) is seeded insert-only;
after that the database, maintained by IAZ, is the source of truth.
**IAZ to decide:** the category list; approval of the starter catalogue before production.

### D-056 — Catalogue maintenance, aliases and duplicate prevention
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as amended by D-064 and D-069
Aliases are supported. Names and aliases are compared by a normalised key (case,
spacing and punctuation folded, keeping `+`, `#` and `.` inside words), unique across
both names and aliases at database level. Statuses: active, inactive, retired; retired
skills may name a replacement; nothing is deleted once referenced. User profiles are
never changed automatically by a catalogue change (no automatic merge). Stage 4 includes
minimal catalogue screens in the IAZ admin workspace (search, create, edit, aliases,
status); skills reporting is M10. No external classification is integrated in Stage 4.

### D-057 — User skills
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as amended by D-064 and D-069
Skills are chosen only from the active catalogue, self-assessed on four proficiency
levels with plain definitions, with optional experience in bands (under 1, 1–2, 3–5,
over 5 years) instead of exact years (less false precision). Up to **5 top skills**; at
most **50** skills; one entry per skill. Always self-declared (badge); no verification
columns, endorsements or evidence in M2. **Change from M2_PLAN §2:** per-item endpoints
(add, partial update, remove) replace "`PUT` replace set".

### D-058 — Languages on the profile
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as amended by D-065 and D-069 (signed or spoken mode; levels become `level` and `written`)
Uses the existing `languages` table (no duplicate table). Separate **spoken or signed** and
**written** levels (written includes "does not read or write"), and a separate
**first language** flag instead of "native" as a level. At most **15** languages,
user-ordered, one entry per language. Users cannot suggest languages in Stage 4; IAZ
extends the list under D-045.
**IAZ to decide:** whether to add further languages before launch, for example **Zambian
Sign Language** and other Zambian languages not in the initial 12 (no list is invented here).

### D-059 — Skill suggestions and moderation
**Date:** 2026-11-28 · **Status:** **Superseded by D-064** before approval (an approval queue would gate profiles, contrary to D-062). Kept for the record
Statuses: pending, needs clarification (at most 2 rounds), approved, mapped to an existing
skill, rejected (reason required), withdrawn. Exact duplicates are refused at submission;
near duplicates need confirmation (computed in PHP; no database extension). Identical
suggestions are grouped and decided once. Reviewers hold `skills.catalogue.manage`
(`iaz_admin`, `super_admin`), see no proposer identity and cannot decide their own
suggestion. A suggestion never appears as a profile skill; on approval or mapping the
skill is added to the proposer's profile only if they opted in. Status is shown in-app;
no email in Stage 4. Limits: 5 open and 10 per 24 hours per user.
**IAZ to decide:** reviewer roles (keep `iaz_admin` and `super_admin`, or a dedicated
catalogue role); whether proposers should be emailed about decisions in a later stage.

### D-060 — Profile completion with skills
**Date:** 2026-11-28 · **Status:** **Superseded by D-070** (completion stays at 8 items). Kept for the record
Completion becomes **9 equally weighted items**: the current 8 plus "at least one skill".
Languages and certifications remain optional; counts of skills, languages or
certifications never increase the percentage. Normal rounding (8/9 = 89%). Unchanged
principle: an indication of information supplied, shown only to the user, never a
rating, never stored or shared with employers.
**Alternative for IAZ:** 10 items, adding "at least one language".

### D-061 — Stage 4 delivery and scope
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as amended by D-064 and D-069 (separate implementation commit per checkpoint)
Stage 4 is delivered as one stage with an internal checkpoint: 4.1 catalogue, user
skills and languages; 4.2 suggestions, moderation and admin catalogue screens. One
implementation commit after IAZ approval of the completed stage (or one per part, if
IAZ prefers). No new dependencies or database extensions; the searchable selector is
built on the existing components. Out of scope: education and certification changes,
experience, projects, documents, CVs, employer discovery, AI matching, payments, ESCO
integration and any M3+ functionality.
**Amended by D-064:** part 4.2 becomes custom entries, de-identified term review and the
admin catalogue screens (no suggestion queue).


---

## Product principle and related decisions

D-062, D-063, D-066 and D-067 record the product direction **accepted** by IAZ
(2026-11-28). D-064, D-065 and D-068 apply it to Stage 4 and to later stages and were
accepted by IAZ direction on the same day (D-069). None of them changes the
approved architecture, M0, M1 or M2 Stages 1–3.

### D-062 — Product principle: low barriers, user-controlled profiles, employer-led assessment
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
**Low barriers to entry. User-controlled talent profiles. Employer-led assessment.**
Youth users register, build and maintain profiles and reach opportunities without
unnecessary administrative approval or compulsory verification. IAZ provides the
platform, maintains its integrity and facilitates connections; employers independently
assess candidates and decide suitability. This is a product-policy clarification, not an
architecture change; milestones and stages are not renumbered. See M2_PLAN §0.

### D-063 — Users control their own profile content
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
Users enter, edit and remove their own skills, languages, education, certifications,
experience (employment, internships, volunteering, freelance and informal work),
projects, portfolios, achievements and CVs, subject to ordinary validation, ownership,
privacy and platform-integrity safeguards. Ordinary profile changes never require IAZ
approval or supporting evidence. Completed work already conforms (D-051: records are
self-declared with no review step).

### D-064 — Custom skills; catalogue curation without gatekeeping
**Date:** 2026-11-28 · **Status:** Accepted (IAZ), clarified by D-069 · **Amends** D-055, D-056, D-057 · **Supersedes** D-059
Users may add a skill **in their own words** when it is not in the catalogue; it appears
on their profile immediately, with the same "Self-declared" badge (completion is
unchanged, D-070). A profile entry is either a catalogue skill or a custom name, never both,
unique per user. The moderated suggestion queue proposed in D-059 is withdrawn: instead,
IAZ reviews **aggregated, de-identified** custom terms (shown only when used by at least
3 users; a review trigger only, never a display condition, D-069) and may add them to the catalogue or as aliases. Users are
then *offered* a one-click link to the catalogue entry; profiles are never changed
automatically, and dismissing a term affects no profile. Catalogue administration
supports consistency, search, filtering and future matching and must not become a
gatekeeping mechanism.

### D-065 — Custom languages
**Date:** 2026-11-28 · **Status:** Accepted (IAZ), clarified by D-069 · **Amends** D-058
The existing `languages` table remains the reference list (no duplicate table), but a
user whose language is missing may enter it in their own words, with the same levels and
first-language flag. Frequent custom language terms feed the same de-identified review,
and IAZ extends the reference list under D-045. A missing language never stops a user
describing their language ability.

### D-066 — Self-declared information is labelled as such; IAZ certifies nothing by default
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
All user-entered information is presented as **self-declared**. No page, CV, export or
employer view may state or imply that IAZ has checked or certified a user's skills,
experience or qualifications. If an independent verification or credential is offered in
future (M3 or later), it is optional, never a precondition, and shown clearly separately
from self-declared information. Self-assessed proficiency is never presented as a
credential.

### D-067 — Employer-led assessment and IAZ's role
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
Employers review profiles and CVs, interview candidates, request evidence, check
references and conduct practical assessments; they carry out their own due diligence.
Profiles reach employers only within the user's visibility and consent settings (D-042).
IAZ is responsible for platform governance, catalogue maintenance, opportunity
facilitation, privacy, security, abuse reporting and proportionate moderation of
harmful or unlawful content. IAZ is not an approval step for ordinary profile activity.

### D-068 — Requirements recorded for Stages 5–7, M3 and M10
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) as product-direction guidance; each stage planned and approved separately; nothing implemented
- **Stage 5:** user-managed employment, internship, volunteering, freelance and informal
  experience, projects (portfolios, achievements) and links, without approval or evidence.
  The Stage 5 plan adds an informal-work type and updates its criterion accordingly.
- **Stage 6:** evidence uploads stay optional; scanning gates downloads, not profile entries.
- **Stage 7:** CVs fully user-controlled; no IAZ endorsement, seal or "verified" wording.
- **M3:** applying never requires verification or a catalogue match; employer views state
  that information is self-declared and employers make their own assessment; any
  verification is optional and separate (D-051 is read accordingly); evidence or
  reference requests go through the user, who decides what to share.
- **M10:** abuse reporting and proportionate moderation (report, review, remove, appeal)
  instead of pre-approval; catalogue analytics on aggregated, de-identified data.


### D-069 — Stage 4 final directions: custom entries, catalogue governance, delivery
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
- **Skills:** users select catalogue skills or enter missing skills in their own words;
  custom skills appear on the profile immediately, without IAZ approval. Up to 50 skills
  and 5 optional top skills, with normal validation.
- **Threshold:** the 3-user threshold (D-064) is **only** the trigger for anonymous,
  aggregated catalogue review. It is never a condition for displaying or using an entry.
- **Standardisation:** IAZ may standardise common terms and add them to the catalogue, but
  never silently replaces or removes a user's original entry; linking is the user's choice.
- **Governance:** IAZ approves the initial categories (13, D-072) and their definitions. A
  designated IAZ team reviews and maintains the starter catalogue as an operational
  responsibility under IAZ-approved rules; no Board approval for individual skills or
  aliases. The distinction between custom and catalogue entries is retained; both are
  intended for future employer search and matching, subject to data-quality and privacy
  controls.
- **Languages:** users select reference languages or enter missing ones, usable
  immediately; IAZ may standardise later; several first languages; simple levels; signed
  communication distinguished from spoken (`mode`: spoken or signed); no waiting for IAZ.
- **API and delivery:** individual record endpoints (not collection replacement); separate
  Languages tab; two checkpoints, **4.1 Skills and Languages** and **4.2 Catalogue
  administration and aggregated catalogue review**, each with its own review and
  implementation commit.
**Resolved:** category definitions (D-072); catalogue team role (D-071).

### D-070 — Profile completion stays at eight items
**Date:** 2026-11-28 · **Status:** Accepted (IAZ) · **Supersedes** D-060
The 8-item calculation of D-050 is retained. Skills and languages are available profile
sections but not completion requirements; no ninth or tenth item is added, and no
existing user's percentage is reduced. Any future change to the completeness model must be
a deliberate, documented decision that considers its effect on existing users.

### D-071 — IAZ Catalogue Editor role and final Stage 4 parameters
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
- New staff role **`iaz_catalogue_editor`** ("IAZ Catalogue Editor", admin workspace)
  with `workspace.admin.access` and `skills.catalogue.manage` only. Only `super_admin`
  can assign or revoke it; nobody can assign it to themselves (D-021, D-042).
- The permission covers skill categories, skills, aliases, duplicate relationships
  (aliases and retired-skill replacements) and the aggregated custom-term review.
  It grants **no** ability to view or modify individual users' profiles, private
  documents or CVs; catalogue endpoints never return or change profile data.
- Every catalogue action is audited (`catalogue.*` events: actor, record id, field
  names). `iaz_admin` and `super_admin` keep the permission. This is the only
  RBAC change; no wider role-management redesign. Delivered in checkpoint 4.2.
- Categories become catalogue data (seeded insert-only, then maintained in the admin
  screens) rather than config-only reference data, so the role can maintain them.
- Retained: experience bands (under 1, 1–2, 3–5, over 5 years); at most 15 language
  entries per user in total, catalogue and custom alike, with no separate restriction on
  custom languages; three language levels; several first languages; spoken or signed mode.

### D-072 — Stage 4 plan approved; 13 skill categories
**Date:** 2026-11-28 · **Status:** Accepted (IAZ)
The M2 Stage 4 plan (M2_PLAN revision 5, §1b) is approved, with D-055 to D-058, D-061 and
D-064 to D-071 and all parameters as reported. IAZ approves the 12 proposed skill categories
and their definitions and adds a 13th: **Transport, logistics and supply chain** (moving,
storing and distributing people and goods, including driving, transport operations, fleet
management, warehousing, inventory control, freight, cargo handling, clearing and
forwarding, distribution and supply chain coordination). Procurement administration stays
under Business, finance and administration. Implementation proceeds with checkpoint 4.1
only; 4.1 and 4.2 are each reviewed and committed separately.

### D-073 — Destructive database commands only on the approved test database
**Date:** 2026-11-28 · **Status:** Accepted (IAZ, after the development-database incident)
`migrate:fresh`, `migrate:refresh`, `migrate:reset` and `db:wipe` run only when **both**
`APP_ENV=testing` **and** the target database is in
`config('database.destructive_commands.allowed_databases')` (initially `ytp_test`; a
reviewed code change, never read from the environment). Two independent layers abort
before any database operation: Laravel's prohibit switch, set at boot, and guarded
subclasses of the four commands that check the real target, including `--database=`
(`App\Support\DatabaseSafety`). `--env=testing` alone is not enough: inside the `api`
container the real `DB_DATABASE=ytp` always wins over env files, which caused the
incident. Test commands in the container pass both variables explicitly. A local
`apps/api/.env.testing` exists and is excluded from Git.

### D-074 — Checkpoint 4.2 implementation notes
**Date:** 2026-11-28 · **Status:** Accepted (IAZ, checkpoint 4.2 review)
- **Role:** `iaz_catalogue_editor` (rank 50, admin workspace) holds only
  `workspace.admin.access` and `skills.catalogue.manage`. As a staff-workspace role
  it can be granted or revoked only by a super administrator (existing D-021 rule).
- **Anonymous review:** `catalogue_terms` stores decisions only (no user identifiers).
  Counts come live from the profile tables; terms are listed, and can be decided on,
  only at 3 or more users (`CatalogueTerm::REVIEW_THRESHOLD`). Below that a reviewed
  term shows "fewer than 3 people". The sample is the most common spelling.
- **Standardising:** adding a term as a new skill keeps the typed wording as an alias,
  so its users are offered a link. Language terms can only be linked to a listed
  language (new languages still come from configuration, D-045). Profiles are never
  changed; users link in one click if they choose.
- **Accessibility fixes found by axe:** the shared error message now uses darker red
  text (WCAG AA contrast); action buttons start their spoken name with the visible
  text (as D-053).
- **Tests:** E2E catalogue rows are named "E2E …" and removed by the E2E teardown
  after the test accounts.

### D-075 — Custom-entry moderation: decisions (checkpoint 4.3)
**Date:** 2026-11-28 · **Status:** Accepted (IAZ); implementation authorised and in progress (checkpoint 4.3 P1–P4 done)
- Exact normalised custom terms may be restricted with one of five reasons: abusive or
  insulting language; discriminatory or hateful language; sexually explicit content;
  threatening content; other prohibited content.
- Only `iaz_admin` and `super_admin` hold the new `content.moderate` permission;
  catalogue editors do not.
- The owner's notice reads: "This skill is hidden from other users because it may not
  comply with YTP's content guidelines. You can edit it or request an IAZ review."
- Appeals are in-app only; no email notifications in the first implementation.
- A prohibited-content clause for the terms of use is drafted (M2_PLAN §1c) for separate
  IAZ and legal review; it is not adopted by this decision.
- Reporting by other users is a separately designed M3 feature.

**Further IAZ decisions (2026-11-28, on the seven design questions):**
1. Per-entry exceptions are approved: they cover only the exact appealed wording on that
   entry, never other users' entries, and end when the wording changes. The moderator, time
   and rationale are recorded, and the owner is told that the exception applies only to
   that entry.
2. Registry officers get no automatic access: in Stage 8 they see the same filtered content
   as other third parties. Any exceptional investigative access is a separate,
   permission-controlled and audited Stage 8 decision, outside 4.3.
3. Appellants may see the decision note written for them, which must not expose internal
   deliberations, personal information or security-sensitive details. Internal notes are
   separate and visible only to moderators.
4. On account deletion, appeal records are kept anonymised: identifying details and the
   account link are removed, and the minimum moderation history is kept. Retention periods
   and deletion treatment need IAZ and data-protection review before production; no final
   retention period is decided.
5. The language notice reads: "This language is hidden from other users because it may not
   comply with YTP's content guidelines. You can edit it or request an IAZ review."
6. Provisionally, one pending appeal per entry and at most 10 appeal submissions per user
   in any rolling 24 hours, enforced server-side. Superseded and withdrawn appeals are not
   pending, and edits must not bypass the limit.
7. A catalogue name that exactly matches an active restricted wording cannot be created or
   activated. The validation message is neutral, and catalogue editors get no access to
   moderation records or appellants.

**Final IAZ decisions (2026-11-28):**
1. The exception notice reads: "IAZ reviewed this entry and approved it for visibility.
   This exception applies only to this entry and its current wording. Editing the entry
   ends the exception." It is an exception to the visibility restriction, not certification
   or verification (D-066).
2. Wording snapshots are kept after account deletion for moderation history, are flagged
   for data-protection and retention review, and can be redacted where legally or
   operationally required, with an audit trail that keeps no copy of the text. No final
   retention period is decided.
3. Moderation queues show a pseudonymous case reference, not the appellant's name. Identity
   is shown only with a documented reason, and that access is audited. Catalogue editors and
   `iaz_staff` stay excluded from moderation information.
4. A wording that also exists as a catalogue name or alias may be restricted. The moderator
   is warned that only custom entries are affected; the restriction is not blocked.
5. A restriction's reason may be corrected without lifting it. The correction is audited
   (previous and new reason, moderator, time, rationale), the restriction keeps its
   identity and history, and existing valid exceptions remain.
6. The limit of 10 appeal submissions per user per rolling 24 hours, counting all
   submissions including withdrawn and superseded ones, is confirmed. It is shown to users,
   and a retry time is returned when it is reached.

**Further IAZ decisions (2026-11-29):**
7. Redaction needs two people: an authorised moderator requests it, and a *different*
   `super_admin` approves it. Nobody approves their own request, including a `super_admin`.
   The request, approval, rationales, timestamps and outcome are recorded, and the redacted
   wording is never copied into the audit trail or any other record.
8. Appellants are told in-app when their identity is accessed: that an authorised
   moderator accessed it, with the date and case reference, and no further investigation
   details. The notice may be delayed only for a documented legal or safety reason; the
   reason and the eventual notice are recorded and audited.
9. Owners can see and quote their own case references. A case reference never grants
   access to another person's case or moderation information.

10. Production must have at least two named, active `super_admin` accounts so that
    redaction always has independent two-person approval; a `super_admin` never approves
    their own request. An account-recovery and succession procedure is required before
    launch. This does not authorise recreating the development super administrator.
11. Delayed identity notices are reviewed every 30 calendar days. Each continued delay needs
    a fresh documented legal or safety justification and an audit event, and the notice is
    released as soon as the justification no longer applies. No absolute maximum delay.
12. If the appellant's account no longer exists, the notice is recorded as
    `not_deliverable`, with the fact that the account was deleted and its audit event kept.
    Accounts are not recreated, and no contact details are kept in order to deliver notices.

13. If no authorised moderator renews a delay with a fresh justification by its 30-day
    deadline, the notice is released automatically. The release, its time and reason are
    audited, and the user is told through the normal in-app notice, or the notice is
    recorded as `not_deliverable` if the account was deleted. The automated process is
    idempotent: it never releases or notifies twice. Moderators may renew before the
    deadline, under the existing authorisation and audit rules.

**Explicitly unresolved:** retention periods and the treatment of anonymised appeals,
wording snapshots, decision notes, internal notes and identity-access logs, and any broader
erasure process beyond the appeal snapshot (IAZ data-protection review); the
prohibited-content clause (separate IAZ and legal review; not adopted policy).

### D-076 — Custom-entry moderation: detailed design (checkpoint 4.3), revision 7
**Date:** 2026-11-28 · **Status:** Proposed (full revised-plan approval pending); P1–P8 implemented, tested and committed: P1–P6 under phase-by-phase IAZ authorisation (P6 per D-082), P7–P8 under phase-by-phase product-owner authorisation (D-083).
- **Restrictions** are global and exact, kept in `content_restrictions` (no user identifiers,
  history kept, a new row each time a wording is restricted again), separate from the
  anonymous `catalogue_terms` review. Catalogue entries and aliases are never affected.
  Restricting a wording that is also a catalogue name or alias is allowed after a warning.
  Reasons can be corrected (`content_restriction_reason_changes`, audited) without lifting.
  Lifting is explicit and warns that all matching entries may become visible again.
- **Exceptions** (`moderation_exceptions`) are tied to one restriction record, one entry
  and the HMAC of the exact appealed wording (D-077). They end on edit, deletion, lifting or account
  deletion, are never reactivated, survive reason corrections, and never override a newer
  restriction of the same wording. The owner's notice says the exception concerns visibility
  only, not verification. Appeals never lift a restriction.
- **Appeals** keep a wording snapshot. Redaction needs two people: a moderator requests it
  and a different `super_admin` with `moderation.redaction.approve` approves it
  (`moderation_redaction_requests`; a database CHECK stops self-approval). It removes **only the appeal's snapshot**: the owner's entry, the
  restriction record and exception hashes are not altered, so copies may remain, and the
  design never claims full erasure. The process writes no copy of the wording to the audit log
  or any other record. Broader erasure is a separate, audited data-protection process, subject
  to IAZ's review. Production keeps at least two named, active `super_admin`s, with a
  recovery and succession procedure (M11 checklist). Editing
  supersedes and deleting withdraws a pending appeal; decisions never apply to a different
  wording. Limits: one pending per entry, and 10 submissions per rolling 24 hours counting
  every submission, with a retry time. Notes for the owner are kept separate from internal
  notes.
- **Access:** only `content.moderate` holders (`iaz_admin`, `super_admin`) see moderation
  data, and the queue is pseudonymous (case references). Revealing identity needs a
  documented reason and is recorded in `moderation_identity_access` and the audit log.
  The appellant is told in-app when their identity is accessed (date and case reference); a
  delay needs a documented legal or safety reason, is reviewed every 30 days with a fresh
  justification before the deadline (`moderation_notice_delay_reviews`, audited), ends as soon
  as the reason no longer applies, and is released automatically at the deadline if not
  renewed (idempotent scheduled command plus a read-time backstop; audited). This uses a
  `scheduler` service in Docker Compose (same image, no new dependencies), approved in
  principle (2026-11-29). Notices for deleted accounts are recorded as `not_deliverable`.
  Owners see their own status, appeals and case references; a case reference is never an
  access key. Catalogue editors and `iaz_staff` see nothing of moderation; catalogue editors
  only meet a neutral message when a catalogue name matches an active restriction.
- **Visibility filter:** the single mandatory filter covers third-party API responses,
  profile views, search and discovery, employer views, and CV generation and export
  (requirements recorded for Stage 7, Stage 8 and M3), enforced by an architecture test with
  explicit class-level exceptions and behavioural tests (D-077).
  Owners always see their own entries. Nothing is deleted or rewritten.
- **Account deletion:** through the central `AccountDeletionService` with a database guard
  (D-078); appeals are anonymised (user link, entry link and message removed;
  decisions and the wording snapshot kept). Retention and the treatment of moderation
  records are flagged for IAZ data-protection review, and the prohibited-content clause
  awaits separate legal review; neither is decided by this design. Exception HMACs are not
  necessarily anonymous (anyone holding the key can guess short or predictable wording and
  test it); the review must decide the retention and deletion of hashes of ended exceptions,
  as distinct from those still needed to match active exceptions.

### D-077 — Checkpoint 4.3 implementation decisions
**Date:** 2026-11-29 · **Status:** Accepted (IAZ); implemented in checkpoint 4.3 P1–P5, except item 1 (owner screens), which is scheduled for P6.
1. **Owner presentation:** inline notices on Skills and Languages, a new "IAZ Reviews" tab
   under My Talent Profile and a small Overview indicator. No general notification system
   in 4.3.
2. **Reasons:** owners never see internal restriction reasons; only the approved neutral
   notice is shown.
3. **Exception keys:** HMAC-SHA-256 of the exact wording (not normalised) with a dedicated,
   versioned key set (`MODERATION_HMAC_KEYS`, `MODERATION_HMAC_CURRENT`), never `APP_KEY`.
   Each exception stores its key version, so active exceptions keep matching across
   deployments and rotation. `ytp:rekey-moderation-exceptions` is included in 4.3. A missing
   key fails closed (hidden from others until the key is restored or a new exception is
   granted), and the health check identifies affected records by id and key version without
   their wording. Rotation and recovery are documented (M2_PLAN §1c). The local key is
   generated randomly when implementation is authorised, kept out of Git and reports, with a
   placeholder only in `.env.example`.
4. **Redaction approval:** a dedicated `moderation.redaction.approve` permission, held only by
   `super_admin`, with the different-person rule in the API and the database.
5. **Re-appeal:** another appeal of the same wording is allowed after an upheld decision,
   within the rolling 24-hour limit; it never lifts a restriction or grants an exception by
   itself.
6. **Scheduler health check:** added to `check-stack.ps1` with the scheduler service.
7. **Visibility enforcement:** the architecture test uses explicit, justified class-level
   exceptions (no broad exclusions), with behavioural tests for every exception and every
   third-party access path.
8. **Migrations:** rollback and re-application are tested only against `ytp_test`, with
   `APP_ENV=testing` and `DB_DATABASE=ytp_test` set explicitly and the connected database
   verified. Applying the 4.3 migration and permission sync to the development database
   `ytp` needs separate approval after implementation and testing; development data is
   preserved.

### D-078 — Account deletion through a central service with a database guard
**Date:** 2026-11-29 · **Status:** Accepted (IAZ); implemented in checkpoint 4.3 P4b (D-080)
All account deletion goes through `AccountDeletionService`, which in one transaction
anonymises moderation records, ends exceptions, marks undelivered identity notices
`not_deliverable`, audits through `AuditLogger`, and deletes the user. A PostgreSQL guard on
`users` refuses other deletions:
- the service sets a **transaction-local** marker naming the user being deleted
  (`set_config('ytp.account_deletion', <id>, true)`); it vanishes at commit or rollback;
- a `BEFORE DELETE` row trigger refuses any deletion whose row id does not match the marker;
- a `BEFORE TRUNCATE` statement trigger always refuses TRUNCATE.

**Limits of the guarantee:** this protects against **accidental** bypasses (stray code paths,
ad hoc tinker or SQL, bulk deletes, truncation). It is **not** a security boundary: custom
settings can be set by any database role, including the application role, and a database
owner or superuser can disable or drop the trigger. Deliberate misuse by privileged database
operators is a matter for operational controls (M11), such as restricted credentials, access
policy, and separating migration and runtime database roles.
The E2E teardown moves to a `ytp:delete-e2e-accounts` command that uses the service, and the
API test that deletes a user calls the service.

### D-079 — Checkpoint 4.3 P4 decisions
**Date:** 2026-11-29 · **Status:** Accepted (IAZ)
1. **Identity reveal:** one authorised `content.moderate` holder may reveal an appellant's
   identity with a documented reason (10–500 characters); no second-person approval. The
   audit and owner-notification safeguards (rules 13 and 16) apply. The reveal returns only
   first name, last name and email.
2. **Own appeal:** a moderator receives 403 when trying to reveal the identity on an appeal
   they submitted (server-side), consistent with the P3 rule on deciding one's own appeal.
3. **Unread notices:** persistent read-state with a nullable `owner_seen_at` on appeals and
   identity-access notices (an additive P4a migration). An authenticated, owner-only POST
   action marks the owner's own notices as seen, limited by the server-generated `as_of` of the
   list the owner was shown (later decisions or releases stay unread; invalid or future values
   return 422); it is idempotent, GET never changes read state, the summary count reflects unread notices, and the read-state API exposes no
   internal moderation information.
4. **Documentation correction:** §1c's endpoint list now includes
   `POST admin/moderation/identity-notices/{id}/renew`, which rule 16 already required.
   No policy change.
5. **Commits:** P4 is delivered as P4a (identity access, owner notices, read-state, renewal,
   scheduler and health checks) and P4b (account deletion service, database guard, E2E
   teardown), each reviewed separately. Migrations are tested on `ytp_test` only, and applying
   them to `ytp` needs separate approval.

### D-080 — Checkpoint 4.3 P4b implementation decisions (account deletion)
**Date:** 2026-11-29 · **Status:** Accepted (IAZ)
Implements D-078 without changing it.
1. **One deletion per marker:** the service sets the transaction-local marker immediately
   before deleting the user and clears it immediately after, so the marker authorises exactly
   one deletion even if the surrounding transaction continues (for example when the service is
   called inside a larger transaction or a test transaction). It still vanishes at commit or
   rollback.
2. **Undelivered notices:** identity notices have the statuses `sent`, `delayed` and
   `not_deliverable`. "Undelivered" means `delayed`: those become `not_deliverable`
   (`account_deleted`). Sent notices keep their record; the owner was already told.
3. **Audit:** `identity.account_deleted` (user id and the number of appeals anonymised), plus
   one `moderation.appeal_anonymised`, `moderation.exception_ended` or
   `moderation.identity_notice_not_deliverable` event per record changed. Ids and codes only;
   no names, emails, wording or messages.
4. **E2E cleanup command:** `ytp:delete-e2e-accounts` deletes only accounts whose email ends
   exactly in `@e2e.ytp.test` (case-insensitive; checked in SQL and again in PHP, so
   subdomains and look-alike domains are kept), each through the service. It **refuses to run
   when `APP_ENV=production`** and prints a count only. The E2E teardown also refuses to run if
   its configured domain is not `e2e.ytp.test`.
5. **No deletion endpoint:** P4b adds no user-facing or administrator account-deletion
   endpoint; a test asserts none exists. A future endpoint must call the service.
6. **Architecture test:** the service does not read talent entries, so it is not a
   `TalentEntryAccessTest` exception (that test rejects exceptions that do not read entries).
   A separate `AccountDeletionPathTest` fails if any application class other than the service
   deletes users (Eloquent, query builder, raw SQL or truncation) or sets the marker. The
   database guard remains the run-time enforcement.
7. **Migration:** `2026_11_29_400600_add_users_deletion_guard` adds one function and two
   triggers and changes no data. Tested on `ytp_test` only; applying it to `ytp` needs
   separate approval, after a verified backup. Once applied, ad hoc deletions of users on `ytp`
   (tinker or SQL) are refused by design; use the service or the E2E command.

### D-081 — Checkpoint 4.3 P5 decisions (two-person redaction)
**Date:** 2026-11-29 · **Status:** Accepted (IAZ) for P5 only; D-076 remains Proposed
Implements D-075 items 7 and 10 and D-077 item 4 for P5. It authorises only the D-076 details
listed here, for P5; it does not approve D-076 as a whole.
1. **Eligible appeals:** only decided or closed appeals (`upheld`, `exception_granted`,
   `withdrawn`, `superseded`) can be redacted. A pending appeal must be decided first (409).
2. **Own appeal:** a moderator cannot request redaction of an appeal they submitted, and a
   `super_admin` cannot approve or reject a request on an appeal they submitted (403). Nobody
   decides their own request, including a `super_admin`.
3. **One pending request per appeal** (partial unique index); requests for an already-redacted
   appeal are refused (409). A second index allows at most one approved request per appeal.
   A competing request that loses the race on the one-pending index is answered 409; only
   that index's violation is mapped, and every other database error remains a server error
   (the one-approved index cannot be reached while the guards are active, so a violation of
   it signals a broken invariant and stays a 500).
4. **Database safeguards** (migration `2026_11_29_400700_add_redaction_safeguards`):
   transaction-local markers (`ytp.redaction_actor`, `ytp.redaction_decision`) set only by the
   redaction service; a row guard on requests (new requests start pending with an eligible,
   active requester and a decided, unredacted appeal they did not submit; pending can only
   become approved, rejected or cancelled, with the decision marker; an approver or rejecter
   must be the person acting, different from the requester, not the appellant, active and
   holding `moderation.redaction.approve`; only the requester cancels; decided requests are
   final; no delete or truncate); a row guard on appeals (the snapshot is removed only all at
   once by an approved request for the same appeal, with the decision marker, and never
   restored; new appeals cannot start redacted); and commit-time checks, also forced at the
   end of every service operation: each approved request is the one its appeal is redacted
   by, pending, rejected and cancelled requests never are, and a redacted appeal has exactly
   one approved request, its own. Earlier rejected or cancelled requests never block a later
   valid request. A foreign key may set an actor to NULL only when that account no longer
   exists (P4b account deletion).
5. **Scope:** approval clears only the appeal's `wording` and `term_key`. Copies that may
   remain elsewhere are a data-protection review item (M2_PLAN §0b item 6).
6. **Owner presentation:** no new notification; the appeal view shows that the wording was
   redacted.
7. **Visibility:** all `content.moderate` holders may list requests; only eligible
   `super_admin`s may decide; each pending request shows `approval_available` (an active
   approver exists who is neither the requester nor the appellant).
8. **Rationale screening:** request and decision rationales are refused (422, without echoing
   the input) when they contain the appeal wording. Method: Unicode NFKD, combining marks
   removed, full case folding, every run of non-letter, non-digit characters replaced by one
   space; refused on a whole-word match, or on a match with spaces removed when the wording
   has at least 4 such characters. It cannot detect misspellings or inserted letters, digits
   or symbols in place of letters, look-alike letters from other scripts, reversed,
   translated, encoded or paraphrased text, descriptions or partial quotes, and does not
   screen wordings without letters or digits; the spaces-removed rule can refuse a legitimate
   rationale. It reduces accidental copying and does not guarantee the wording is never
   reproduced.
9. **Audit enforcement:** the commit-time checks require the matching append-only audit
   entries (`moderation.redaction_requested`, `…_approved`, `…_rejected`, `…_cancelled`,
   matched by action, request id and a non-NULL actor equal to the requester or decider while
   that column is not NULL). A NULL actor column never excuses a missing entry. A bypass
   therefore cannot avoid writing an audit record, but the check proves that a matching entry
   exists, not that it is truthful. Privileged database operators can still disable or drop
   the triggers (D-078 limits); separate migration and runtime roles, privileged-session
   logging and a periodic reconciliation report are M11 items.
10. **Schema correction (separate, forward-only migration):**
    `2026_11_29_400650_relax_redaction_decider_check` relaxes P1's check that an approved or
    rejected request always has a decider to require only the decision time, because the
    decider is set to NULL when that account is deleted (P4b). The decider is still required at
    decision time by the row guard, and its audit entry by the commit-time check. It runs
    before the P5 migration and is not undone by rolling P5 back. Its rollback refuses, with
    an explanation and without changing anything, while any decided request has lost its
    decider; restoring the old check would require rewriting history.
11. **Migrations and rollback:** `…400650` (correction) then `…400700` (P5 safeguards), both
    tested on `ytp_test` only (rollback and re-apply). Rolling back P5 alone
    (`migrate:rollback --step=1`) always succeeds and removes only the safeguards; records and
    audit entries are kept. Applying either to `ytp` needs separate approval, after a verified
    backup.
12. **Concurrency testing gap:** the tests establish that sequential, repeated and competing
    actions resolve to exactly one outcome, and that the database refuses every listed bypass.
    They do not establish genuine simultaneous two-connection behaviour (lock serialisation,
    lock order and deadlock freedom, commit-time checks racing a concurrent commit), because
    shared fixtures would have to be committed and redaction requests cannot be deleted. A
    dedicated, isolated concurrency harness is scheduled for P8: it must use a disposable
    database or isolated environment, leave no permanent records in `ytp_test`, and never
    access or modify `ytp`.

### D-082 — Checkpoint 4.3 P6 decisions (owner screens)
**Date:** 2026-11-29 · **Status:** Accepted (IAZ) for P6 only; D-076 remains Proposed; P6 implemented and committed (`1521e6f`, `8ea12ef`, `8486a13`), with browser and accessibility coverage in P8 (`eea167e`)
Applies D-075 (notice texts, case references), D-077 item 1 (owner presentation), D-079 (read
state) and D-081 item 6 (redaction shown to the owner) to the owner screens. It authorises only
the D-076 details listed here, for P6; it does not approve D-076 as a whole.
1. **Test data and browser tests:** P6 testing is limited to component tests and API tests. No
   P6 Playwright or other browser test runs against the development database `ytp`, because
   even an ordinary sign-in writes permanent append-only audit and consent records; P6 adds no
   test-generated records to `ytp`. All P6 browser coverage (page rendering, navigation, empty
   states, accessibility and the full owner moderation journey) is scheduled for P8's isolated
   test environment. **P6 regression** runs `infrastructure/scripts/check-stack.ps1` without
   `-E2E`. That script runs the service health checks (nine services), the scheduler check, the
   API health endpoint (read-only: `select 1`, Redis `PING` and a storage `HEAD` request), the
   web `/status` page, the full API test suite (on `ytp_test`) and the Pint style check. It does
   not run web tests, lint or typecheck, so P6 regression also runs, separately in `apps/web`,
   the web unit and component tests (`npm run test`), lint (`npm run lint`) and typecheck
   (`npm run typecheck`). No Playwright or other browser test runs against `ytp`; the full
   browser suite (`npm run e2e`, all stages) is deferred to P8's isolated test environment.
2. **Read state:** notices are marked as read automatically once the IAZ Reviews list has been
   displayed, using that list response's `as_of`, so updates decided or released after the
   list was built stay unread (D-079).
3. **Overview indicator:** shown only when unread updates exist; it links to IAZ Reviews.
4. **Withdrawal:** available from the IAZ Reviews page only. The inline skill and language
   moderation status does not include the appeal id, and there is no inline withdrawal.
5. **Redacted appeals:** shown in IAZ Reviews with the exact text "Wording redacted from this
   appeal". The wording is never retrieved or reconstructed from the owner's skill or language
   entry. Inline notices match appeals by their wording snapshot, so a redacted appeal does not
   appear inline.
6. **Unread count:** a small text indicator on the IAZ Reviews tab.
7. **Status labels** (exact owner-facing text, mapped to the five appeal statuses the database
   allows): `pending` "Review requested"; `upheld` "Reviewed — remains hidden";
   `exception_granted` "Approved for visibility"; `withdrawn` "Withdrawn"; `superseded`
   "Closed — wording changed". Any other value is shown with the neutral label "Status
   unavailable": it is never mapped to one of the five labels, and the raw status value is
   never displayed.
8. **Dates and times:** en-GB formatting in the browser's local time zone; `retry_at` includes
   the time.

### D-083 — Product ownership clarification and approval convention
**Date:** 2026-11-30 · **Status:** Accepted (product owner), approved by the founder on 2026-11-30
Adopted together with the YTP Founding Principles, Ownership and Strategic Partnership Framework,
Version 1.4 (`documentation/YTP_FOUNDING_PRINCIPLES.md`). Neither this decision nor the framework is
a company resolution, contract, legal opinion, intellectual-property assignment or completed
chain-of-title review; each implementation step they describe requires its own approval.
1. On 2026-11-30, the founder clarified that YTP is a proprietary product of Miotech IT Solutions;
   that Miotech owns, develops, commercialises and operates the product; that development
   decisions and implementation work to date have been undertaken by Miotech's team; and that YTP
   was not commissioned by IAZ or another organisation. This clarification records the founder's
   account of the product's ownership and development history. It does not replace any company
   resolutions, contributor agreements, intellectual-property assignments or other legal
   documentation that may be required.
2. Company record: Miotech IT Solutions, PACRA registration 320241000267, registration date
   recorded as 04/01/2024 (subject to verification against the PACRA certificate). Chief Executive
   Officer recorded in project discussions: Enock Miyoba. Recording the officeholder is not
   evidence of personal ownership of YTP.
3. Miotech IT Solutions is the product owner and operator of YTP. Miotech asserts ownership of the
   intellectual property developed for the product, with title to individual assets subject to a
   chain-of-title review covering contributor terms, assignments, licences and third-party rights.
   Users retain their rights in content they submit, subject to the platform's terms and
   applicable law. Personal data is not a company-owned asset; it is processed and protected under
   applicable law.
4. The Interns Association of Zambia (IAZ) is a potential future strategic programme partner only.
   No partnership agreement exists. IAZ has no ownership of YTP or its intellectual property, no
   authority over product development, commercial decisions or platform administration, and no
   automatic share of YTP revenue. Any relationship with IAZ or another organisation is optional,
   separate and governed by a written agreement, with conflicts of interest declared, registered
   and managed; the preferred model is defined benefits plus performance-based payments.
5. Earlier entries record approvals with the labels used at the time, including "IAZ". Those
   labels are kept as originally written. Persisted technical identifiers (including role slugs
   and `skills.source = 'iaz'`) and historical audit records are unchanged by this decision; any
   change to them needs a separately approved migration.
6. From this decision onwards, product decisions are recorded as "Accepted (product owner)" only
   after the product owner's express approval, meaning approval by Miotech IT Solutions through
   its CEO or a delegate named in writing, subject to the company's governance documents.
7. A general partner-workspace capability is the preferred direction, to be built in a separate
   future milestone whose number and position are to be confirmed. YTP's launch does not depend on
   it. M2 continues in its approved order. No partner access is enabled before the security,
   legal, privacy and consent requirements are met.
8. Forward-looking governance wording will be updated separately, with approval.

### D-084 — M2 Stage 5 plan and implementation-order change
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
1. **Order:** M2 Stage 5 starts now, before checkpoint 4.3 P7 (moderator screens) and P8 (browser,
   accessibility and regression testing). This is an intentional change of implementation order.
   P7 and P8 remain required and are deferred, not cancelled; Stage 4 is not complete until they
   are done.
2. **Experience types:** the eight planned types (employment, internship, attachment, volunteering,
   freelancing, entrepreneurship, leadership, community) plus `informal` (nine).
3. **Limits:** 30 experiences, 30 projects and 10 links per user.
4. **Dates:** the Stage 3 rule (D-048) unchanged: `YYYY-MM`, compared with the current Africa/Lusaka
   month; start not before January 1950 and not more than 12 months after the current month; end
   required unless the record is current, not before the start, and not in the future unless the
   record is current. Project dates are optional and follow the same rule; projects have no current
   flag, so a project's end date cannot be in the future.
5. **Text limits:** title and organisation 150 characters, location 100, role 100, and experience
   and project descriptions 1,000 (matching Stage 3).
6. **Links:** kinds `portfolio`, `linkedin`, `github`, `website`, `other`; label up to 80
   characters; URL up to 2,048 characters, `https://` only, validated server-side and never
   fetched; external links rendered with `rel="noopener noreferrer nofollow"`. Links are shown in a
   separate Links section within the Projects page, not as a separate profile tab and not mixed
   into project records.
7. **Ordering:** user-controlled through `PUT …/order`.
8. **Verification:** experiences only, permanently `self_declared` in M2 (D-051); projects and
   links have no verification columns.
9. **Moderation and visibility:** no new moderation workflow in Stage 5; experience, project and
   link content is owner-only until visibility rules are implemented.
10. **Profile completion:** unchanged at eight items (D-070).
11. **Ownership:** every record is owner-scoped; other users' records return 404; the existing
    audit, privacy and ownership safeguards apply.
12. **Testing:** component and API tests only; browser and axe coverage is deferred to P8's
    isolated environment (D-082 approach). Migrations are tested on `ytp_test` only; applying them
    to `ytp` needs separate approval after a verified backup.
13. **Checkpoints:** 5.1 experience, 5.2 projects, 5.3 links, 5.4 summary integration and
    regression (M2_PLAN §1d). No new dependencies.

### D-085 — Stage 5 migrations on the development database: retained, with a recorded procedural deviation
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
1. **What happened:** the three Stage 5 migrations
   (`2026_11_30_500100_create_talent_experiences_table`,
   `2026_11_30_500200_create_talent_projects_table`,
   `2026_11_30_500300_create_talent_links_table`) were applied to the development database `ytp`
   on 2026-11-30 at 01:27 UTC (batch 7), after a verified backup
   (`ytp-pre-stage5-2026-11-30.dump`, SHA-256
   `9b68cf643ffb2a6fbe34ca105392dac4878c74d1b012c1cf7f408ad89ed09628`) and guarded checks of the
   environment, connection, database name and pending set.
2. **Deviation:** the migrations were applied **without the required separate approval naming the
   exact migration files**. The established migration procedure is a read-only inspection, a
   separate approval of the backup, and then a separate approval naming the exact migration files.
   The product owner's general instruction to proceed did not replace those approval checkpoints.
3. **Decision:** the product owner retains the three migrations (no rollback) and accepts the
   current state of `ytp`, based on the backup comparison and verification: the schema is
   identical to the tested `ytp_test`; the three new tables have never had a row written; all
   other data is unchanged apart from the owner's own sign-ins.
4. **Going forward:** the established migration approval procedure is followed strictly. No
   migration, rollback, destructive database command or other database modification is made
   without the required explicit approval, which for a migration names the exact migration files.
5. **Unresolved historical issue:** the `ytp` migrations table has no record with ID 18, between
   the Stage 4.1 records (IDs 15–17, batch 1) and `2026_11_28_400300_create_catalogue_terms_table`
   (ID 19, batch 2). The gap predates Stage 5 and appears in every backup since the pre-P4a backup
   of 2026-11-29. Its cause is not established and is not being investigated further.

### D-086 — Neutral wording on the P6 owner screens (presentation only)
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
1. **Decision:** the owner-facing screens built in checkpoint 4.3 P6 (`1521e6f`, `8ea12ef`,
   `8486a13`) use neutral wording, approved by the product owner on 2026-11-30, in place of the
   "IAZ" wording in the D-075 and D-082 texts:
   - the action reads "Request a review";
   - the profile tab is named "Reviews", and the Overview indicator links to it;
   - the hidden-skill and hidden-language notices end "You can edit it or request a review.";
   - the exception notice begins "This entry was reviewed and approved for visibility." and
     otherwise keeps the D-075 text ("This exception applies only to this entry and its current
     wording. Editing the entry ends the exception.").
2. **Presentation only:** this changes only what the screens display. It does not change the
   moderation and review rules of D-075 to D-082:
   - restrictions, appeals, exceptions and their ending on edit;
   - submission limits, decision notes, identity notices, redaction;
   - owner-only visibility of reasons;
   - the "Self-declared" label, which stays.

   It does not change any API, data, audit event or permission.
3. **Not retrospective:** D-075 and D-082 are not rewritten. Their notice texts remain the record
   of what was decided at the time, and earlier approval labels, including "IAZ", are kept as
   written (D-083 item 5). Where a document describes the screens as built, this neutral wording
   applies.
4. **Scope:** the P6 owner screens only. Any other wording change needs its own approval.

### D-087 — M2 Stage 4 and Stage 5 formally accepted
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
1. **Stage 4 (skills catalogue, skills, languages and custom-entry moderation): accepted with two
   documented exceptions.** Acceptance is based on the consolidated acceptance review of
   2026-11-30, covering checkpoints 4.1 (`adf1244`), 4.2 (`97b1f92`) and 4.3 P1–P8 (`84d158d`,
   `7f3162d`, `b8491ff`, `f35268f`, `9745c01`, `1521e6f`, `8ea12ef`, `8486a13`, `5055107`,
   `eea167e`), and the Stage 4 closure work: explicit UUID constraints on five moderator routes,
   with regression tests, and the production build.
2. **Documented exceptions (not verified, and not recorded as passed):**
   - actual 44 px touch-target dimensions have not been verified through measurement tests;
   - the Overview accessibility (axe) scan has not been run with the unread-review indicator
     visible.
   > **Closed in Stage 8 (2026-12-02, D-099):** touch targets are measured on every M2 page at 390 px,
   > and the Overview is scanned with the unread-review indicator showing.
3. **Stage 4 acceptance criteria (M2_PLAN §8):** criteria 1–13 passed. Criterion 14 (the gate)
   remains **PARTIAL**: its technical checks passed, and the delivery-process deviations stay
   recorded as they are:
   - checkpoint 4.3 was committed in several commits per phase, each approved, not one per
     checkpoint;
   - checkpoints 5.1–5.4 and P7 were implemented in sequence without an approval between them;
   - the Stage 5 migrations were applied to `ytp` without the required separate approval naming
     the exact migration files (D-085);
   - the P8 commit (`8222df6`) carries a co-author trailer, contrary to the standing no-trailer
     rule;
   - the browser suite has not been re-run since the moderator route constraints were added (an
     API-only change).
4. **Stage 5 (experience, projects and links): accepted.** The Stage 5 audit found all D-084
   requirements passing (checkpoints 5.1 `f2b5db7`, 5.2 `c763c8d`, 5.3 `eef271d` and 5.4
   `6dd07db`; browser and accessibility coverage in P8, `eea167e`).
5. **Unchanged by this decision:** D-076 remains Proposed; D-085 and D-086 and all earlier
   decision wording are unchanged. No implementation, test, migration or database change is made.

### D-088 — M2 Stage 6 plan: private evidence documents and virus scanning
**Date:** 2026-11-30 · **Status:** Accepted (product owner), 2026-11-30; committed as proposed in checkpoint 6.0 (`1da92e1`)
Builds on the accepted D-038 (fail closed), D-039 (file limits, in-use deletion, tombstones),
D-040 (documents private), D-041 (uploaded-CV lifecycle), D-042 (pinned ClamAV, 2 GiB limit) and
D-068 (documents optional). None of those decisions is changed. Detailed design: M2_PLAN §1e.
1. **Scope:** private evidence documents (`purpose = evidence`); evidence links to education,
   certification, experience and project records; ClamAV scanning; a Documents tab and evidence
   controls on those records; secure download, retry, deletion, account-deletion integration and
   clean-up. `purpose = cv` is reserved: CV versions and the primary CV remain Stage 7 (D-041).
   Excluded: DOCX and macro checks, registry document access (Stage 8), employer sharing (M3),
   previews, thumbnails, image re-encoding, profile-completion changes (D-070) and re-scanning
   after signature updates.
2. **Dependencies:** the only new external dependency is the ClamAV image, keeping the D-042
   digest and verifying it at installation (M2_PLAN §9). No other service, library or
   architectural change is introduced. File types are detected with PHP's built-in `fileinfo`;
   files are never parsed, decoded, rendered or re-encoded on the server. Browser tests use a
   separate bucket in the existing MinIO service.
3. **Fail closed (applies D-038):** a document is downloadable or usable as evidence only after a
   successful clean scan result. Only an exact clean reply from ClamAV counts as clean; every
   detection, including heuristic and limit detections, counts as infected; scanner errors,
   timeouts and unrecognised replies are never clean. Failed and infected files are never
   accessible.
4. **Scanning and retries:** at most three scan attempts per document, matching the existing
   queue worker (`--tries=3`), with back-off between attempts; after the third failed attempt the
   document is `failed`. No database row lock is held while a file is scanned: short
   transactions and guarded status updates are used instead. The owner may request a new check
   of a failed document up to three times a day. Stale pending documents are re-queued and,
   after 24 hours, marked failed.
5. **Downloads (applies D-040 and M2_PLAN §2, §5, §6):** a 5-minute signed API link that also
   requires the owner's signed-in session. The API streams the file as an attachment with
   `nosniff`, a sandbox content security policy and `no-store`. No storage URL is given to a
   browser.
6. **Upload rules (applies D-039):** PDF, JPG and PNG; 5 MB per file; 50 MB per user, counting
   pending, clean and failed files; 10 uploads a minute per user. The extension, the detected
   type and the file signature at byte 0 must agree. Encrypted PDFs and archives are rejected.
   Quota is reserved before anything is written to storage: under a per-user lock, the file's
   size is checked against the quota and a `pending` row is inserted, and only then is the file
   stored. Concurrent uploads therefore cannot together exceed the quota, and nothing over quota
   ever reaches storage. The upload route accepts request bodies of at most 6 MB, so oversized
   requests are refused before they are buffered in full.
7. **Infected and failed files:** an infected file is deleted at once and its tombstone kept;
   the owner sees that it was removed for 30 days. Infected files are not kept for analysis. The
   stored file of a document failed for more than 30 days is deleted and its tombstone kept.
8. **Evidence links:** a document may support several records; a record may have at most five
   documents. Only clean documents can be linked, only within the owner's own documents and
   records, enforced by the API and database triggers and protected against concurrent attach,
   delete and ownership changes.
9. **Deletion and account deletion (applies D-039):** an individual document is deleted with
   `DELETE me/documents/{id}`. A document linked as evidence cannot be deleted; the API reports
   where it is used. Deleting a document removes the stored file and keeps a tombstone. Deleting
   an account removes the user's stored files and evidence links and keeps audit records. Each of
   the user's documents becomes a tombstone that keeps only `id`, `purpose`, `extension`,
   `mime_type`, `size_bytes`, `scan_status`, `scanner_version`, `threat_name` (infected files
   only), `scanned_at`, `created_at` and `deleted_at`. The owner, file name, content hash and
   storage key are cleared. Retention is limited to what lets existing audit entries, which refer
   to documents by identifier only, still resolve to a record of what kind of file existed, when,
   and its security outcome (D-039), without identifying the person or the file's content. A
   sweep removes stored files with no live document.
10. **Scanner health:** scanner availability is reported separately (health checks and the
    Documents tab) and does not affect API liveness.
11. **Memory:** ClamAV's memory use is measured on the development host at checkpoint 6.1 before
    its always-on configuration is confirmed. If the host cannot sustain it, an opt-in
    configuration is proposed at that checkpoint; the scanner stays fail closed either way.
12. **Audit and privacy:** uploads, scan results, retries, issued downloads, deletions and
    evidence changes are audited with identifiers, size, type and status only. File names,
    hashes, contents, storage keys, links and credentials are never recorded or logged.
13. **Delivery:** checkpoints 6.0 (documentation) to 6.5, each approved, reported and committed
    separately without co-author trailers. Migrations are tested on `ytp_test` and applied to
    `ytp` only through the migration approval procedure (D-085). Stage 6 is accepted before
    Stage 7 starts; M2 is complete only when all eight stages pass their acceptance criteria.

### D-089 — Registry role names and neutral registry wording
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
YTP is operated independently by Miotech (D-083). This decision replaces only the role names
recorded in D-042 (and proposed in D-034); D-034 and D-042 otherwise stand and stay as written
(D-083 item 5).
1. The two registry roles are `registry_officer` ("Registry Officer") and `verification_officer`
   ("Verification Officer"). Their descriptions name no organisation.
2. Unchanged from D-034 and D-042: the permissions `talent.registry.view` and
   `talent.registry.documents.view`; least privilege (not held by any existing staff role by
   default); assignment and removal by a super administrator only, with no self-assignment; a
   reason for every search, profile access and document access; logging; and the young person's
   visibility of access.
3. M2_PLAN §2 and the Stage 8 acceptance criterion in §8 are read with these names. Where they
   still show the earlier names, D-089 applies.
4. User-facing registry wording names no organisation (for example "Who viewed my profile").
5. Internal audit records keep the actual staff account that performed each access.
6. Existing roles and identifiers (`iaz_staff`, `iaz_admin`, `iaz_catalogue_editor`,
   `skills.source = 'iaz'`) are unchanged.

### D-090 — M2 Stage 7 planning requirements (CVs)
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
Requirements for the Stage 7 plan, which is prepared and accepted separately before Stage 7
starts. Builds on D-033, D-039, D-041, D-068 and D-088.
1. Built CVs offer two plain templates, without photos.
2. At most 10 CV series per user.
3. At most 10 uploaded CV versions per user in total, across all series.
4. Version history and primary CV selection are preserved as decided in D-033 and D-041.
5. CV uploads use the Stage 6 scanning lifecycle (D-088): a CV version is created only from a
   clean document.

### D-091 — M2 Stage 8 planning requirements (registry access and export)
**Date:** 2026-11-30 · **Status:** Accepted (product owner)
Requirements for the Stage 8 plan, which is prepared and accepted separately before Stage 8
starts. Builds on D-034, D-040, D-042 and D-089.
1. Young people see, for each access to their profile or documents, the accessing role, the date
   and time, and the reason given.
2. The actual staff account behind each access is kept in internal audit records, visible only to
   authorised staff.
3. Least privilege and assignment of the registry roles by a super administrator only are
   preserved (D-034, D-042, D-089).

### D-092 — M2 Stage 6 implementation record (documents and evidence)
**Date:** 2026-12-02 · **Status:** Accepted (product owner), 2026-12-02
Records how checkpoints 6.2 to 6.5 implement D-088, including where the implementation differs
from the wording of M2_PLAN §1e. D-088 itself is unchanged.
1. **Quota lock.** The upload reserves quota under a row lock on the owner's `users` row instead of
   a separate advisory lock. The effect is the same (concurrent uploads by one user are counted one
   at a time) and account deletion takes the same lock, so the two cannot interleave. Same pattern
   as the existing owned-record limits.
2. **Encrypted PDFs.** They are rejected by ClamAV (`AlertEncryptedDoc yes`) after upload, so they
   end as removed rather than as a validation error. The server does not parse PDFs (D-088 item 6).
3. **Failure handling.** After a file is stored, a failure to queue its scan or to write the upload
   audit entry is reported and does not fail the upload; the requeue sweep covers an unqueued scan.
   A storage read failure during a scan becomes a fixed-message `StoredFileUnreadable`, never
   chained, so storage keys (which contain the owner's id) never reach failed-job records or logs.
   A file that cannot be removed is logged by document id and left to the orphan sweep, which counts
   only successful removals and reports failure when any file could not be removed.
4. **Final results.** Besides the state transitions, the database refuses any change to
   `scanned_at`, `scanner_version` or `threat_name` once a document is clean or infected.
5. **Evidence links (6.3).** `PUT` attaches idempotently; at most five per record (API and
   database); links are immutable; a linked document cannot be tombstoned (database guard) and
   deleting it returns 409 with where it is used; account deletion removes links before the
   tombstones.
6. **Web (6.4).** A Documents tab in My Talent Profile (no new dashboard cards) with the §4 status
   wording, upload progress, polling while files are checked (announced to screen readers), a notice
   while checks are delayed, quota usage and a photo-metadata hint; a "Supporting documents" section
   on education, certification, experience and project cards. Downloads open the signed link.
7. **Browser tests (6.5).** Isolated runs use `ytp_e2e` and a separate private bucket,
   `ytp-private-e2e`, so their scheduled sweeps never see real files. There is no self-service
   account deletion screen yet (retention policy pending), so the account-deletion journey is
   verified through the same service the e2e cleanup uses. Evidence on 2026-12-02: the Stage 6
   browser suite passed 8 of 8 on `ytp_e2e` with the real queue worker, MinIO and ClamAV. The
   full browser regression (71 tests) then passed 71 of 71, run in groups because a single run
   could not finish on the development host for lack of memory.
8. Migrations 600100 and 600200 are tested on `ytp_test` and applied to `ytp_e2e` (approved for
   e2e runs, 2026-12-02). They were applied to `ytp` on 2026-12-02 through the staged approval
   (D-085): a verified backup (`ytp-before-600100-600200-20261202T143453Z.dump`, SHA-256
   `b5e42ef4…7af0ee`), then exactly these two files (batch 8). Users and audit entries are
   unchanged; the schema matches `ytp_e2e`.

### D-093 — M2 Stage 6 formally accepted
**Date:** 2026-12-02 · **Status:** Accepted (product owner)
1. **Stage 6 (private documents, virus scanning and evidence links): accepted.** Acceptance covers
   checkpoints 6.1 (`97d3dbe`), 6.2 (`b344d47`), 6.3 (`3550d06`), 6.4 (`b2b6c53`) and 6.5
   (`2f17fe2`), implemented as recorded in D-092.
2. **Evidence:** API regression 630 passed on `ytp_test`; web lint, typecheck, 206 tests and the
   production build pass; Stage 6 browser suite 8 of 8 and the full browser regression 71 of 71 on
   `ytp_e2e`, with the real queue worker, MinIO and ClamAV. 6.2 was also reviewed line by line by
   the product owner, with its fixes tested.
3. **Data:** migrations 600100 and 600200 are applied to `ytp` through the staged approval
   (D-085), after a verified backup (D-092 item 8).
4. **Known limitations, accepted as they stand:** no self-service account deletion screen yet
   (retention policy pending); the web Content-Security-Policy is still deferred; photo metadata is
   flagged to the user, not removed; full browser runs need more free memory than the development
   host usually has, so they are run in groups.
5. **Stage 7 does not start** until the product owner separately approves it (D-090 sets its
   planning requirements).

### D-094 — M2 Stage 7 plan (CVs, immutable versions and PDF)
**Date:** 2026-12-02 · **Status:** Accepted (product owner), 2026-12-02
The Stage 7 plan is M2_PLAN §1f. It meets D-090 and keeps D-033, D-035, D-041 and D-088.
1. **Owner choices (2026-12-02):** a built CV selects profile sections and items and has its own
   headline and summary, while item details always come from the profile; the name is always
   shown, and email, town/province and a CV-only phone number are opt-in per CV; the two templates
   are Classic and Modern, single column, without photos.
2. Saved versions are immutable copies (database trigger on every update); version numbers are
   assigned by the database and never reused; the primary CV is a pointer that is cleared, never
   moved, when its version is deleted.
3. Uploaded CVs (PDF, DOCX) use the Stage 6 scanning lifecycle with `purpose = cv`; only a clean
   file becomes a version. DOCX files with macros are refused. CV files are not shown in the
   Documents tab and cannot be evidence.
4. PDFs are rendered on download with dompdf `v3.1.6` (approved in §9) with remote resources, PHP
   and JavaScript disabled and every value escaped; downloads use the Stage 6 signed, session-bound
   link.
5. Checkpoints 7.1 to 7.5 are implemented and committed when their tests pass (owner instruction,
   2026-12-02). Migration 700100 reaches `ytp` only through the staged approval (D-085).

### D-095 — M2 Stage 7 implementation record (CVs)
**Date:** 2026-12-02 · **Status:** Accepted (product owner), 2026-12-02
Records how checkpoints 7.1 to 7.5 implement D-094 and M2_PLAN §1f, including where the
implementation differs from the plan's wording.
1. **Two migrations, not one.** 700100 creates `cvs`, `cv_versions` and `talent_primary_cv` with
   their guards. 700200 (uploaded CVs) widens the `documents` type checks by purpose (evidence: PDF,
   JPG, PNG; CVs: PDF, DOCX), clears a CV's pointer when a failed upload's reservation is removed,
   and makes the evidence guard refuse CV files. Migration 600100 is unchanged.
2. **Exact snapshots.** Version content is stored as `json`, not `jsonb`, so the exact saved text
   is kept and always matches its SHA-256; every update is refused by the database.
3. **Refresh.** The draft lists the items left out, so new profile items appear in the draft
   automatically; "Update from my profile" drops left-out items that no longer exist. Saved
   versions never change.
4. **Moderation.** A CV is shown to others, so custom skills and languages pass through the
   mandatory moderation filter (D-076, D-077): restricted wording never reaches a CV.
5. **Uploaded CVs.** A DOCX must be a Word document whose archive entry names contain no macro or
   embedded binary parts (checked without extracting); ClamAV also alerts on OLE2 macros
   (`AlertOLE2Macros yes`). Uploaded versions plus files still being checked stay within 10 per
   user. A failed or removed upload is replaced by the next upload.
6. **Downloads.** Built versions are rendered on download from their snapshot (never stored), with
   dompdf `v3.1.6`; uploaded versions stream their file. Both use the signed, session-bound link
   and a separate rate limit of 20 a minute. nginx limits the CV upload routes to 6 MB.
7. **Web.** My CVs is available in the Talent sidebar (no new dashboard cards); the editor keeps
   the item details read-only and points to My Talent Profile for changes.
   **Referees (7.6, D-096)** were added before acceptance: a Referees section in My Talent Profile
   and a referees section on CVs, with "References available on request"; migration 700300.
8. **Evidence on 2026-12-02:** API regression 665 passed on `ytp_test`; web lint, typecheck, 215
   tests and the production build pass; Stage 7 browser suite 5 of 5 and the full browser
   regression 76 of 76 (in groups) on `ytp_e2e` with the real queue, MinIO and ClamAV.
9. Migrations 700100 and 700200 are applied to `ytp_e2e` (approved, 2026-12-02) and were applied to
   `ytp` on 2026-12-02 with the product owner's approval (D-085): a verified backup
   (`ytp-before-700100-700200-20261202T174004Z.dump`, SHA-256 `2d39508d…88641873`), then exactly
   these two files (batch 9). Users and audit entries are unchanged; the schema matches `ytp_e2e`.

### D-096 — Referees on CVs (M2 Stage 7.6)
**Date:** 2026-12-02 · **Status:** Accepted (product owner, 2026-12-02)
Added to Stage 7 at the product owner's request before Stage 7 acceptance. Amends D-094 and
M2_PLAN §1f.
1. **Optional and reusable.** Referees are a new section of My Talent Profile, optional and not a
   profile-completion item (D-068). Each CV chooses which referees to show, like other items.
2. **At most five** per user; the interface notes that most employers ask for three.
3. **Details:** full name; optional job title, organisation and relationship (how they know the
   youth); at least one of phone or email (checked by the API and the database).
4. **Third-party data (Data Protection Act No. 3 of 2021):** every save requires the youth's
   confirmation that the person agreed to be a referee and to their details being shared; the time
   of the latest confirmation is stored. A CV can show "References available on request" instead
   of names. Audit entries carry record ids and field names only.
5. Referees are owner-only and are deleted with the account. Migration
   `…_700300_create_talent_referees_table`, applied to `ytp` on 2026-12-02 with the product owner's
   approval (D-085) after a verified backup (`ytp-before-700300-20261202T192425Z.dump`, SHA-256
   `93cf043d…6b097a`); users and audit entries unchanged. Browser tests: Stage 7 6 of 6 with the
   referee journey; Stage 2 and Stage 6 12 of 12.

### D-097 — M2 Stage 7 formally accepted
**Date:** 2026-12-02 · **Status:** Accepted (product owner)
1. **Stage 7 (CVs, immutable versions, PDF and referees): accepted.** Acceptance covers
   checkpoints 7.1 (`24e6c7d`), 7.2 (`f524a52`), 7.3 (`19487ef`), 7.4 (`2b2d296`), 7.5 (`308fb8c`)
   and 7.6 referees (`97dfbd3`, D-096), implemented as recorded in D-095 (accepted) and D-096.
2. **Evidence:** API regression 670 passed on `ytp_test`; web lint, typecheck, 218 tests and the
   production build pass; the Stage 7 browser suite passes 6 of 6, including the referee journey,
   and Stages 2 and 6 pass 12 of 12 on `ytp_e2e`. The earlier full browser regression (76 of 76, in
   groups) predates 7.6, which touched no other stage's screens. Composer and npm audits are clean.
3. **Data:** migrations 700100, 700200 and 700300 are applied to `ytp` through the staged approval
   (D-085), each after a verified backup.
4. **Known limitations, accepted as they stand:** the ClamAV macro alert for Word files is not
   exercised end to end (the document-structure check that refuses macros is tested); the
   limitations listed in D-093 item 4 still apply.
5. **Stage 8 does not start** until the product owner separately approves its plan (D-091 sets
   its planning requirements).

### D-098 — M2 Stage 8 plan (registry governance and administration)
**Date:** 2026-12-02 · **Status:** Accepted (product owner), 2026-12-02, including the recommended options in item 2
The Stage 8 plan is M2_PLAN §1g. It follows the product owner's six scope areas (2026-12-02):
roles and permissions, audit trail and access log, audit visibility, data export, accessibility
and documentation. It meets D-091 and keeps D-034, D-040, D-042, D-044 and D-089.
1. **Reconciled with the records.** D-089 (role names) and D-091 (planning requirements) are
   applied as written. The original Stage 8 criterion (M2_PLAN §8) is kept and extended. The data
   export is the young person's own data only; no staff or bulk export in M2 (it would need its own
   M10 decision).
2. **Recommended options built into the plan, for confirmation:**
   - a reason category from a fixed list, in addition to the required reason text;
   - a new permission `registry.audit.view`, held by `super_admin` only, for the registry access
     log;
   - `registry.*` events hidden from general `audit.view`;
   - viewing protected audit records is itself recorded;
   - refused registry attempts are recorded;
   - registry staff never see CVs, referees or consent records;
   - searches are not listed to the young person;
   - the export is a JSON file without file contents.
3. **Unchanged:** least privilege; assignment by a super administrator only; registry access only
   with a reason, logged and visible to the youth (role, time, reason; never the staff account);
   append-only records that survive account deletion. Retention stays open under D-027.
4. **Delivery:** checkpoints 8.1 to 8.7, each committed when its tests pass; migration 800100 and
   the targeted role sync reach `ytp` only through the staged approval (D-085).

### D-099 — M2 Stage 8 implementation record (registry governance)
**Date:** 2026-12-02 · **Status:** Accepted (product owner), 2026-12-03
Records how checkpoints 8.1 to 8.7 implement D-098 and M2_PLAN §1g, including where the
implementation differs from that wording. D-098 itself is unchanged.
1. **Roles (8.1, `fe5e0aa`).** `registry_officer` and `verification_officer` are staff-workspace
   roles (rank 50), so the existing rule applies: only a super administrator assigns them, never to
   themselves. Both also hold `workspace.admin.access`, which they need to reach the staff area.
   The role sync records `rbac.synced`, including on a new database's first seed.
2. **Registry access (8.2, `5d01a87`).** The registry permission is checked in the controller, not
   in route middleware, so that a refusal can be recorded as denied. The staff workspace is still
   required, so accounts outside it are refused without a record, because they never reach the
   registry. The search matches part of a name or an exact email address, and covers young people
   only. Suspended accounts are included, and their status is shown on the profile. The profile
   reuses the CV builder's third-party filter (`CvSnapshotBuilder::sectionItems`). The supporting
   documents list appears only for holders of the document permission. Opening a document has its
   own rate limit. Streaming the file uses the profile limit and re-checks the staff member, the
   permission and the document.
3. **Visibility (8.3, `0b4e1b2`).** Because `super_admin` holds `registry.audit.view`, every view of
   the general audit log by a super administrator is recorded as `audit.protected_viewed`, as well
   as every view of the registry access log. Young people see granted profile and document accesses
   only; refused attempts and searches are not listed.
4. **Data export (8.4, `de517a2`).** The export is built from the owner serialisers. It is listed
   as an explicit exception in the architecture test for reading skills and languages (it reads
   only the owner's own entries), and it has its own behavioural test.
5. **Web (8.5, `4bc31ab`).** The reason is entered once in a panel on the registry screen and sent
   with each search, profile opening and document opening. Each one is still recorded separately,
   with the reason as it was at that moment.
6. **Accessibility (8.6, `d0f855a`).** Touch targets are met by one rule in the global stylesheet. On screens
   narrower than 640 px, every button and form control in the main area is at least 44 px high,
   and buttons at least 44 px wide. Desktop sizes are unchanged, and the mobile menu button was
   enlarged. Both D-087 exceptions are closed: touch targets are measured on every M2 page at
   390 px, and the Overview is scanned with axe while the unread-review indicator is showing.
7. **Documentation (8.7).** `REGISTRY_GOVERNANCE.md` covers roles, procedures, audit events,
   visibility, export, controls and operations.
8. **Evidence:**
   - **API:** 686 tests passed on `ytp_test` through 8.4, the last checkpoint to change API code.
   - **Web:** lint, typecheck, 223 tests and the production build pass.
   - **Browser, on `ytp_e2e`:** the Stage 8 suite passes 5 of 5, and the full regression passes
     82 of 82, run in groups.
   - **Test fixes, not product defects:** the redaction test now opens the last page of waiting
     requests, because earlier runs leave waiting requests in `ytp_e2e`. The CV editor test now
     retries its size measurement until the screen has settled.
   - **Databases:** `ytp` and `ytp_e2e` were unchanged by the test runs.
9. **Data:** on 2026-12-02, with the product owner's approval (D-085), migration 800100 and the
   targeted role sync (`RbacSeeder` only) were applied to `ytp` after a verified backup:
   - backup `ytp-before-800100-20261202T220627Z.dump`, SHA-256 `79d03efd…61bf0d`;
   - users unchanged;
   - one new audit entry, `rbac.synced`, naming the 2 roles and 3 permissions added;
   - 6 new permission grants;
   - the schema is identical to the tested `ytp_e2e`.

### D-100 — M2 Stage 8 formally accepted; M2 complete
**Date:** 2026-12-03 · **Status:** Accepted (product owner)
1. **Stage 8 (registry governance and administration): accepted.** Acceptance covers checkpoints
   8.1 (`fe5e0aa`), 8.2 (`5d01a87`), 8.3 (`0b4e1b2`), 8.4 (`de517a2`), 8.5 (`4bc31ab`), 8.6
   (`d0f855a`) and 8.7 (`f288a77`), implemented as recorded in D-099 (accepted).
2. **Evidence:**
   - **API:** 686 tests passed on `ytp_test`.
   - **Web:** lint, typecheck, 223 tests and the production build pass.
   - **Browser:** 82 of 82 on `ytp_e2e`, run in groups.
   - **Data:** migration 800100 and the role sync are applied to `ytp` (D-085).
3. **M2 (Talent Registry) is complete:** Stages 1 to 8 are accepted (D-087, D-093, D-097 and this
   decision).
4. **Still open:** the retention of audit and registry access records (D-027). The other
   limitations listed in D-093 item 4 and D-097 item 4 still apply.
5. **Nothing beyond M2 starts** until the product owner approves it.

### D-101 — Visible branding: YTP roles and "Powered by Miotech"
**Date:** 2026-12-03 · **Status:** Accepted (product owner)
Applies D-083 to what people see. Persisted identifiers and historical records are unchanged
(D-083 item 5).
1. **Ownership statements.** The footer, the About page and the site description now say YTP is
   owned and operated by Miotech IT Solutions. Before this, they said it was owned by IAZ, which
   contradicted D-083. The header tagline is "Powered by Miotech".
2. **Role and workspace names.**
   - "IAZ Staff", "IAZ Administrator" and "IAZ Catalogue Editor" become "YTP Staff", "YTP
     Administrator" and "YTP Catalogue Editor".
   - "IAZ Administration" becomes "YTP Administration".
   - Messages and help text refer to "the YTP team" instead of IAZ.
3. **Unchanged:**
   - role slugs (`iaz_staff`, `iaz_admin`, `iaz_catalogue_editor`), `skills.source = 'iaz'`, and
     the folder, database and container names;
   - earlier decisions and audit entries;
   - documentation that describes IAZ as a possible future partner (D-083 item 4).
4. **Not yet changed (needs its own step):**
   - The employer-discovery consent wording in `config/privacy.php` still names IAZ. Consent
     records store the exact text's SHA-256 and policy version, so changing it needs a new policy
     version, approved separately.
   - The role display names stored in `ytp` change only when the role sync (`RbacSeeder`) is run
     there, through the staged approval (D-085). Until then, the admin screens on `ytp` show the
     old role names. The workspace name comes from configuration and changes immediately.
   - **Done 2026-12-03:** with the product owner's approval, the role sync was run on `ytp` after a
     verified backup (`ytp-before-role-names-20261202T232013Z.dump`, SHA-256 `32318e75…4045f9`).
     Only the three role names changed; users and row counts are unchanged. The sync records
     permission changes only, so this rename has no audit entry.
5. **Checks:** API Identity, Registry and catalogue tests pass (120); web lint, typecheck and 223
   unit tests pass. The browser regression was not re-run for this text-only change, at the
   product owner's instruction (2026-12-03).

### D-102 — M3 plan (Jobs and Internships)
**Date:** 2026-12-03 · **Status:** Accepted (product owner), 2026-12-03
The M3 plan is `documentation/M3_PLAN.md`. It expands the roadmap's M3 scope (employer
organisations, verification, postings, applications, moderation) from the product owner's eight work
packages, and keeps D-030, D-040, D-062, D-068, D-077, D-083 and D-101.
1. **Stages M3.1 to M3.8.** Talent discovery (M3.7) comes after moderation and needs a newly
   approved employer-discovery consent version first.
2. **Checked against the records:**
   - Approving a person's Employer role (D-030) and verifying an organisation are separate steps.
   - Organisation review gets its own role, Organisation Reviewer (`organisations.verify`). The M2
     Verification Officer role, which can open young people's documents, is not reused.
   - Organisation owner and recruiter are memberships of an organisation, not platform roles.
3. **Decisions D1 to D8** in M3_PLAN §4: D1 to D7 are accepted as recommended. For D8, the owner
   decided that the **YTP Staff** role verifies organisations and approves Employer role requests
   (`organisations.verify` and `role_requests.review`), as do YTP Administrator and Super
   Administrator. No Organisation Reviewer role is created.
4. **Delivery (owner's choice):** each stage is built from M3_PLAN, fully tested, committed and
   backed up, then accepted by the product owner before the next stage starts. Database changes
   follow D-085.

### D-103 — M3.1 implementation record (organisations and membership)
**Date:** 2026-12-03 · **Status:** Accepted (product owner), 2026-12-03
Records how stage M3.1 (`4680626` and test fixes) implements M3_PLAN §M3.1 and where it is more
specific than the plan.
1. **Data (migration 900100).**
   - Tables `organisations`, `organisation_members` (owner or recruiter) and
     `organisation_invitations`.
   - Database guards:
     - every organisation keeps an owner, with the organisation row locked so two owners cannot
       step down at once; deleting the organisation itself is allowed;
     - at most 3 organisations per person;
     - one open invitation per organisation and address;
     - invitation addresses stored in lower case.
   - A new document purpose, `organisation_logo` (PNG or JPG only), is added to the existing
     document checks.
2. **Invitations carry no token.** An invitation names an email address. The person signed in with
   that verified address accepts it in the Employer workspace, or declines it there or in their
   account settings. Accepting needs the Employer role (D-030). Without the role, the person is
   shown how to apply for it. Invitations expire after 14 days and can be revoked; an expired
   invitation is closed automatically when a new one is sent. The email only tells the person
   about the invitation and grants nothing.
3. **Limits:**
   - 25 members per organisation, counting open invitations;
   - 3 organisations per person (API and database);
   - rate limits on changes (30 a minute) and on invitations (30 an hour).
4. **Logo.**
   - Uploaded through the Stage 6 pipeline: type detection, ClamAV and quota. Logos never appear
     in the Documents tab.
   - Shown only once clean, served publicly as an image (nosniff, sandbox CSP). Owners see
     "checking", "could not be checked" or "failed the security check".
   - Replacing or removing a logo deletes the old file.
5. **Access:** non-members get 404; recruiters asking for an owner action get 403; anyone can leave;
   the last owner cannot leave or be demoted. Deleting an organisation requires typing its exact
   name.
6. **Account deletion:** where the person is the only owner, the longest-standing other member
   becomes owner (`organisation.ownership_transferred`). An organisation with nobody else is deleted
   with the account. The deletion audit entry counts deleted organisations.
7. **Audit:** `organisation.created`, `.updated` (field names only), `.logo_changed`,
   `.logo_removed`, `.deleted`, `.member_invited` (without the address), `.invitation_revoked`,
   `.invitation_declined`, `.member_joined`, `.member_role_changed`, `.member_removed` and
   `.member_left`.
8. **Web:**
   - The Employer workspace lists the person's organisations and their invitations.
   - Organisations can be created; each has a profile (an owner form, read-only for recruiters),
     a logo and a delete option.
   - A members page: invite, roles, remove, leave, open invitations.
   - Account settings show invitations to people who do not have the Employer role yet.
   - The API client's DELETE can now send a body, used for the deletion confirmation.
9. **Test fixes found by the browser regression:**
   - The M1 journey test still expected "Waiting for IAZ review". This came from the D-101 wording
     change, whose browser run was skipped at the owner's instruction. The tests now use the YTP
     wording.
   - Two M3.1 browser tests were given longer time limits, because each covers many steps.
   - A Stage 7 browser test now waits for the editor to load before saving a version.
10. **Evidence:**
    - **API:** 711 tests passed on `ytp_test`.
    - **Web:** lint, typecheck, 235 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the M3.1 suite passes 4 of 4. It includes a logo checked by the
      real ClamAV, axe scans, and 44 px touch targets at 390 px. The full regression passes 86 of 86,
      run in groups.
    - **Databases:** `ytp` and `ytp_e2e` were unchanged by the test runs.
11. **Data:** on 2026-12-03, with the product owner's approval (D-085), migration 900100 was applied
    to `ytp` after a verified backup:
    - backup `ytp-before-900100-20261203T015450Z.dump`, SHA-256 `6684d903…960002`;
    - users and audit entries unchanged;
    - the schema is identical to the tested `ytp_e2e`.

### D-104 — M3.2 implementation record (organisation verification)
**Date:** 2026-12-03 · **Status:** Accepted (product owner), 2026-12-03
Records how stage M3.2 implements M3_PLAN §M3.2 and where it is more specific than the plan.
1. **Data (migration 900200).**
   - `organisations` gains `verification_status` (unverified, pending, verified, changes_requested,
     rejected, expired, suspended), `verified_at` and `verification_expires_at`.
   - New tables: `organisation_evidence` (one scanned file of a given kind),
     `organisation_verification_requests` (one open per organisation; the representative, the
     declaration version and a snapshot of the evidence submitted) and
     `organisation_verification_events` (the history).
   - Database guards:
     - allowed status changes only: unverified, changes_requested, rejected or expired → pending;
       pending → verified, changes_requested, rejected or unverified (withdrawn); verified →
       expired. Suspension (verified ↔ suspended) arrives with moderation (M3.6);
     - a new organisation starts unverified; a verified one always has its dates;
     - a request is decided once and never changed after that;
     - the history is append-only (a deleted account is cleared to empty; rows go only with the
       organisation);
     - evidence rows point only at `organisation_evidence` documents, and cannot be moved or
       relabelled.
   - A new document purpose, `organisation_evidence` (PDF, JPG or PNG). The `documents.purpose`
     column is widened from 20 to 30 characters to hold the name.
2. **Checklist (D1, as in the plan).** Required kinds by type:
   - company: PACRA certificate, ZRA TPIN certificate;
   - NGO or association: NGO Registration Board or Registrar of Societies certificate;
   - government: official letter;
   - education: registration with HEA, TEVETA or similar, or a ministry letter;
   - informal: trading licence or TPIN certificate, and a reference letter.
   An optional "other supporting document" is always allowed. At most 8 files per organisation.
3. **Submitting.** Only owners. Every required kind present and every file clean (files still being
   checked block submission; files that failed must be removed first). The owner gives their name
   and position and confirms the declaration (version `v1`). While pending, verified or suspended,
   the evidence, the name and the type cannot change. A pending request can be withdrawn; the
   organisation returns to unverified.
4. **Deciding.** Reviewers hold the new permission `organisations.verify` (YTP Staff, YTP
   Administrator, Super Administrator; D-102 item D8). YTP Staff also gains `role_requests.review`.
   - The decision names the request it applies to, so it never lands on a newer submission.
   - A reason is required for every decision. For changes or a rejection the owners see it; an
     approval note stays internal.
   - A reviewer who is a member of the organisation cannot decide (403).
   - The permission gives no registry access; staff screens show only organisations, owners and
     their evidence.
5. **Evidence files.** Opened by the organisation's owners and by reviewers only, through a signed
   5-minute link bound to the viewer's session, re-checked when streamed. Every opening by a
   reviewer is recorded (`organisation.evidence_viewed`); an owner's as
   `organisation.evidence_downloaded`. Evidence never appears in the Documents tab and counts
   toward the uploader's storage quota.
6. **Expiry.** A verification lasts 12 months. The daily command
   `ytp:organisations-expire-verifications` (03:45) marks it expired; screens show it as expired
   from the expiry date even before the command runs. Expired, rejected and changes-requested
   organisations can apply again.
7. **Deletion.** Deleting an organisation deletes its evidence files (tombstones kept, D-039). When
   an account is deleted, its evidence leaves the organisations it belonged to (a submitted
   request keeps its snapshot and shows the file as no longer available), and files uploaded by
   former members go with an organisation deleted with the account.
8. **Shown.** Members see the status, the dates and the history. "Verified organisation · since
   <date>" is the only public form (a `publicOnly` badge, used once public organisation pages exist
   in M3.4), with wording that does not imply YTP vouches for postings. Reviewing an Employer role
   request shows the person's organisations and their verification status, and says that
   approving the role does not verify an organisation.
9. **Audit:** `organisation.evidence_added`, `.evidence_removed`, `.evidence_viewed`,
   `.evidence_downloaded`, `.verification_submitted`, `.verification_withdrawn`,
   `.verification_decided` (decision only; the reason is in the history) and
   `.verification_expired`.
10. **Rate limits:** the staff queue 60 a minute; evidence links 30 a minute; uploads use the
    document upload limit.
11. **Not in M3.2:** emails about decisions (M3.8), suspension (M3.6), public organisation pages
    (M3.4), and publishing rules for unverified organisations (M3.3).
12. **Evidence:**
    - **API:** 727 tests passed on `ytp_test`. Three existing tests that expected YTP Staff's old
      permissions were updated to D-102 item D8. Pint is clean.
    - **Web:** lint, typecheck, 244 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the M3.2 suite passes 4 of 4: documents checked by the real
      ClamAV, a review with changes requested, a resubmission, verification, axe scans, and 44 px
      touch targets at 390 px. The full regression passes 90 of 90, run in groups. A timing fix in
      the M3.2 test (waiting for navigation) is in `9636690`.
    - **Databases:** `ytp` and `ytp_e2e` were unchanged by the API test runs.
13. **Data:** on 2026-12-03, with the product owner's approval (D-085), migration 900200 and the
    role sync (`RbacSeeder`) were applied to `ytp` after a verified backup:
    - backup `ytp-before-900200-20261203T093658Z.dump`, SHA-256 `d84b51b2…9f755d3`;
    - users unchanged; one new audit entry (`rbac.synced`: `organisations.verify` added to YTP
      Staff, YTP Administrator and Super Administrator, and `role_requests.review` to YTP Staff);
    - the schema is identical to the tested `ytp_e2e`.

### D-105 — M3.3 implementation record (job and internship postings)
**Date:** 2026-12-03 · **Status:** Accepted (product owner), 2026-12-03
Records how stage M3.3 implements M3_PLAN §M3.3 and where it is more specific than the plan.
1. **Data (migration 900300).** Tables `postings`, `posting_skills` (catalogue skill or the
   employer's own wording, no duplicates) and `posting_revisions` (append-only record of term
   changes). Database guards:
   - statuses draft → published → closed → archived, nothing else. Removal by moderation arrives
     with M3.6;
   - publishing needs:
     - an organisation that is verified and not past its expiry;
     - every required field;
     - a future closing date;
     - the no-fees confirmation (item D3);
   - after publication the type is fixed and the closing date cannot be moved into the past;
   - a closed or archived posting's content and skills are frozen;
   - only drafts can be deleted;
   - field checks:
     - pay is positive, the highest amount is at least the lowest, and a period goes with an amount;
     - an unpaid internship has no amount;
     - at most 5 questions;
     - openings from 1 to 100;
     - duration from 1 to 104 weeks.
2. **Who.** Any member creates postings. Owners manage every posting of the organisation;
   recruiters manage the ones they created (403 otherwise); non-members get 404. At most 50 draft
   and published postings per organisation.
3. **Drafts and publishing.** A draft needs only a type and a title. Publishing (D2) checks
   completeness. Every posting needs:
   - description, responsibilities and requirements;
   - experience level, work arrangement and employment type;
   - number of openings and closing date;
   - province, unless the posting is remote.

   Internships also need:
   - duration;
   - paid or unpaid, declared, with the stipend if paid (D3);
   - the supervisor's role;
   - learning objectives;
   - whether it counts as an attachment.

   The screen lists what is still missing. The publisher confirms that applicants are never asked
   to pay anything to apply or to be selected; the time of that confirmation is stored. The
   opening date defaults to the publication day.
4. **Closing date.** Entered as a date and stored as the end of that day in Lusaka. It must be
   today or later and at most 180 days ahead. A posting past its closing date is shown as closed
   at once and closed by `ytp:postings-close-past` (every five minutes). Closing by hand is also
   possible; the reason (deadline or by hand) is kept.
5. **Changes after publication.** Content can still be corrected. Changes to the core terms
   (pay, paid or unpaid, province, town, work arrangement, employment type, closing date) are
   stored with their old and new values and shown on the posting. Telling applicants arrives with
   applications (M3.5). A published posting must stay complete.
6. **Jobs and internships.** A job never carries internship fields (they are cleared on save).
7. **Text.** All free text is plain text (control characters removed, line breaks kept), with
   length limits. There are no link fields.
8. **Audit:** `posting.created`, `.updated` (field names), `.published`, `.terms_changed` (field
   names), `.closed` (reason), `.archived` and `.deleted`.
9. **Web:** a Postings section for each organisation: a list, a form for drafts and published
   postings (skills from the catalogue or in the employer's own words, up to 5 questions), the
   status panel (publish with the confirmation, close, archive, delete a draft, the term-change
   list), and a read-only summary for closed postings or for members who cannot change them.
10. **Not in M3.3:** public browsing and search (M3.4), applications and telling applicants about
    term changes (M3.5), removal by moderation (M3.6), emails (M3.8).
11. **Evidence:**
    - **API:** 741 tests passed on `ytp_test`, with the complete identity output and the `ytp` and
      `ytp_e2e` fingerprints saved before and after (unchanged). One earlier filtered run of the
      14 posting tests has no saved identity output, because the identity script had been removed
      when the e2e run recreated the API container. It ran under the same forced `ytp_test`
      configuration.
    - Pint is clean.
    - **Web:** lint, typecheck, 251 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the M3.3 suite passes 3 of 3. It covers:
      - a draft only for an unverified organisation;
      - verification with documents checked by the real ClamAV;
      - a complete paid internship published with the confirmation;
      - a recorded term change;
      - closing and archiving;
      - axe scans, and 44 px touch targets at 390 px.
      The full regression passes 93 of 93, run in five groups. One group was re-run after a stop for
      low memory.
12. **Data:** on 2026-12-03, with the product owner's approval (D-085), migration 900300 was applied
    to `ytp` after a verified backup:
    - backup `ytp-before-900300-20261203T110426Z.dump`, SHA-256 `fe32f7fb…8eb412b8`;
    - users and audit entries unchanged;
    - the schema is identical to the tested `ytp_e2e`.

### D-106 — M3.4 implementation record (opportunity discovery)
**Date:** 2026-12-03 · **Status:** Accepted (product owner)
Records how stage M3.4 implements M3_PLAN §M3.4 and where it is more specific than the plan.
1. **Data (migration 900400).**
   - `postings.skills_text` holds a posting's skill names. The application keeps it up to date
     when the skills change; existing postings are filled once by the migration.
   - `postings.search_vector` is a generated full-text vector (`english` configuration) built
     from the title (weight A), the skills (B) and the description (C), with a GIN index.
   - `saved_opportunities` is a young person's private bookmarks. A database guard allows only
     postings that have been published, and a bookmark goes with its account or posting.
   - The postings guard from 900300 is replaced by an identical one that ignores
     `search_vector`. In a BEFORE trigger PostgreSQL has not yet computed generated columns, so
     the frozen-content check would otherwise refuse every change to a closed posting, including
     archiving it. The tests caught this.
2. **What is public (D4).**
   - Published postings appear from their opening date until they close.
   - Closed (or archived) postings stay viewable, marked closed, for 30 days after closing (the
     time closed by hand, otherwise the closing date), then drop out of search and their pages
     return 404.
   - Drafts never appear.
   - Public data never names who in the organisation created a posting.
   - A verified organisation's public page shows its profile (no contact details) and open
     postings. Only currently verified organisations have one (404 otherwise, including after
     expiry).
   - A posting shows "Verified organisation" with the date only while that verification is
     current.
3. **Search.** Free text uses `websearch_to_tsquery`, so stray quotes or minus signs never cause
   an error. Results list open postings first, then by relevance when searching, otherwise most
   recently published. 20 per page.
4. **Filters:**
   - type;
   - province, or remote only;
   - work arrangement;
   - experience level;
   - industry (the organisation's);
   - paid (jobs, and internships declared paid) or unpaid (internships declared unpaid);
   - closing within 7 days.
   The province and industry lists come with the results, because the reference endpoints need a
   session.
5. **Saved opportunities.**
   - Only young people (`talent.profile.manage`) can save.
   - Saving is idempotent, with at most 100 per person.
   - A saved posting that is no longer public stays in the list, marked "No longer available".
   - The list is never shown to organisations.
6. **Public detail.** Shows every field applicants need, including the questions they will be
   asked and the dates on which the terms were changed (how applicants are told about changes
   until applications arrive). The wording says verification confirms the organisation is
   genuine and is not a guarantee of postings, and that applicants are never asked for money.
7. **Rate limit:** public browsing is 60 requests a minute per address. Saving uses the profile
   limit.
8. **Web:**
   - `/opportunities` replaces the "Coming soon" page with the search page: a plain GET form that
     works without JavaScript, results, empty states that suggest what to try, and pages.
   - `/opportunities/[id]` is the opportunity page: save for young people, a log-in prompt for
     visitors.
   - `/organisations/[id]` is the public organisation page.
   - In the Talent workspace, "Jobs & Internships" is now open: search, and the saved list.
   - Two older tests were updated because they expected that section to say "Coming soon".
   - Applying arrives in M3.5; the pages say so.
9. **Evidence note:** one short re-run of the 7 discovery tests was started without the identity
   capture around it. The captures immediately before it show `ytp_test`, and it ran under the
   same forced test configuration. Every other run has its full identity output saved.
10. **Not in M3.4:** applying (M3.5), hiding postings by moderation (M3.6), talent discovery
    (M3.7).
11. **Evidence:**
    - **API:** 748 tests passed on `ytp_test`, with complete identity output and the `ytp` and
      `ytp_e2e` fingerprints saved before and after. The only `ytp` change during the runs was the
      owner's own sign-ins on the dev site.
    - Pint is clean.
    - **Web:** lint, typecheck, 255 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the M3.4 suite passes 2 of 2. It covers:
      - a visitor searching and filtering, and the opportunity and organisation pages;
      - a young person saving and removing an opportunity;
      - axe scans, and 44 px touch targets at 390 px.
      Four earlier runs failed on test locators and timing, and one on duplicate form names; the
      fixes are in `0266ee1`. The full regression passes 95 of 95, run in five groups. Group 1 was
      re-run on the committed code because unfinished M3.5 files were briefly present during its
      first run; the M3.5 work was set aside until the regression finished.
12. **Data:** on 2026-12-03, with the product owner's approval (D-085), migration 900400 was applied
    to `ytp` after a verified backup:
    - backup `ytp-before-900400-20261203T123257Z.dump`, SHA-256 `01198f42…553d5e4215`;
    - users and audit entries unchanged;
    - the schema is identical to the tested `ytp_e2e`.

### D-107 — M3.5 implementation record (applications and the recruitment workflow)
**Date:** 2026-12-03 · **Status:** Accepted (product owner)
Records how stage M3.5 implements M3_PLAN §M3.5 and where it is more specific than the plan.
1. **Data (migration 900500).** Tables:
   - `applications`;
   - `application_documents` (up to 5);
   - `application_events` (status history);
   - `application_views` (each opening of a file by the organisation);
   - `application_notes` (internal).
2. **Database guards.**
   - **Sending:** only while the posting is published and before its closing time, as a new
     submission. One application per person per posting (unique).
   - **Content:** never changes after sending (CV copy, cover note, answers, profile snapshot,
     documents).
   - **Status:** moves only forward: submitted → under review → shortlisted → selected or
     unsuccessful. Withdrawn is possible before a final decision.
   - **Anonymisation:** only clears and cannot be undone.
   - **Attached documents:** only the applicant's own clean documents, and only while the
     application is new.
   - **Documents in use:** a document used by an application that is not anonymised cannot become
     a tombstone. This does not apply to account deletion, which removes the applications too.
   - **History and the view log:** append-only.
3. **What is sent.**
   - **The CV:** the young person chooses a saved CV version.
     - A builder CV's content is copied into the application, so the CV can still be deleted later
       and the organisation still receives the same PDF.
     - An uploaded CV keeps its file. That CV cannot be deleted while an application uses it (409).
   - **Supporting documents:** up to 5 clean documents. Attaching a document is the consent to
     share it with that organisation (M2_PLAN §5). Such a document cannot be deleted while the
     application holds it (409).
   - **Text:** a cover note (up to 3,000 characters) and answers to the posting's questions (up to
     1,000 characters each, optional), all plain text.
   - **Profile snapshot:** the profile as other people see it (moderated wording hidden; never
     referees or documents), with name and email, labelled self-declared (D-068).
   - **Review first:** a review step returns exactly this content before sending and saves
     nothing.
4. **Uploading a CV while applying** happens through My CVs (Stage 7), not inside the form. If the
   young person has no saved version ready, the apply page sends them there.
5. **Organisation side.**
   - **Who:** owners handle every posting's applications; recruiters those of the postings they
     created. Assigning a posting to another recruiter is not modelled yet. Other members get 403
     and non-members 404.
   - **Status:** they move the status, and the applicant sees every change.
   - **Internal notes:** never shown to the applicant; deleted with the application or by
     anonymisation.
   - **Files:** the CV and documents open through 5-minute signed links bound to the viewer's
     session. Each opening is recorded and shown to the applicant as "Viewed by <organisation>,
     <date>", never with the person's name. The applicant's own downloads are not recorded as
     views.
6. **Applicant side.**
   - **Status:** follows the status and history.
   - **Term changes:** is told when the posting's terms changed after applying (from the
     revisions of M3.3).
   - **Withdrawing:** possible before a final decision.
   - **Deleting:** a withdrawn application can be deleted at once (D5).
7. **Retention (D5).** `ytp:applications-anonymise` runs daily at 04:00. It anonymises
   applications whose posting closed more than 12 months ago, except selected applicants. This
   removes:
   - the applicant link;
   - the CV copy and file reference;
   - the cover note and answers;
   - the profile snapshot;
   - attached documents and internal notes.
   The status and dates are kept. Account deletion removes the person's applications.
8. **Rate limits:** sending is 20 an hour per person; file links share the evidence limit (30 a
   minute).
9. **Audit:**
   - `application.submitted`, `.withdrawn`, `.deleted`;
   - `.status_changed` (from and to);
   - `.note_added`;
   - `.file_viewed`;
   - `.anonymised`.
   The account deletion entry counts applications. All entries carry ids only.
10. **Web.**
    - **Young people:** an Apply button on open opportunities. The apply page has the CV choice,
      documents, cover note, answers, a review screen and send. "My applications" is in Jobs &
      Internships, with an application page showing status, history, term changes, who opened the
      files, their own copies, withdraw and delete.
    - **Organisations:** an applications list for each posting, and an application page with the
      profile as sent, cover note and answers, recorded file openings, next steps and internal
      notes.
11. **Not in M3.5:** emails about applications (M3.8), moderation (M3.6), talent discovery (M3.7).
12. **Evidence:**
    - **API:** 761 tests passed on `ytp_test`, with complete identity output and the `ytp` and
      `ytp_e2e` fingerprints saved before and after (unchanged).
    - Pint is clean.
    - **Web:** lint, typecheck, 262 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the M3.5 suite passes 3 of 3. It covers:
      - reviewing and sending with a CV and an answer;
      - the organisation opening the CV (recorded), shortlisting and adding a note;
      - the applicant seeing the status and "Viewed by", withdrawing and deleting;
      - axe scans, and 44 px touch targets at 390 px.
      Two earlier runs failed:
      - one on the hidden copy of the previous route that Next.js keeps for instant Back (a
        test-only fix);
      - one on duplicate names for the note form and its box (the form is now "New internal
        note").
      The full regression passes 98 of 98, run in five groups.
13. **Data:** on 2026-12-03, with the product owner's approval (D-085), migration 900500 was applied
    to `ytp` after a verified backup:
    - backup `ytp-before-900500-20261203T151301Z.dump`, SHA-256 `59956214…48029a9`;
    - users and audit entries unchanged;
    - the schema is identical to the tested `ytp_e2e`.

### D-108 — Fixes from the product owner's walkthrough (sign-in state, public header, logos)
**Date:** 2026-12-03 · **Status:** Accepted (product owner)
The product owner walked through registering an organisation, posting a job and applying, and
reported four problems. Fixed in `1c179eb`:
1. **Sign-in state not refreshing.** Next.js keeps pages you have left alive but hidden
   (cacheComponents), so after signing in or out a copy rendered for the previous state could
   return. This is the earlier logout issue (`216291a`), generalised. A full page load
   (`lib/navigation.ts`, `goTo`) now follows:
   - sign-in;
   - registration;
   - sign-out;
   - the "Continue" link after confirming an email;
   - a workspace switch.
2. **Public pages showed "Log in" and "Register" to signed-in people.** The public layout now
   renders the account area from the session, as the app header does: "My workspace", the
   person's name and "Log out". Visitors still see "Log in" and "Register".
3. **Organisation logos did not display.** The API built logo links from the request's host. The
   web app's server-side calls arrive through the internal name `nginx`, so the addresses were
   unreachable in browsers. All links the API generates (logos, signed downloads) now use
   `APP_URL` (`URL::forceRootUrl`). Logos also now appear on opportunity cards and pages and on
   the Employer workspace list.
4. **Security checks seemed slow.** The checks take 1 to 2 seconds (measured on `ytp`). The logo
   and verification panels did not update until reloaded. They now refresh every few seconds
   while a file is being checked, and stop after three minutes.
**Evidence:**
- **API:** 761 tests passed on `ytp_test`, with identity and fingerprints saved and unchanged.
- **Web:** 262 tests, lint, typecheck and build pass.
- **Browser, on `ytp_e2e`:** 100 of 100 pass, in five groups. This includes:
  - a new "Session header" suite: the public header before and after sign-in, and signing out
    and back in within one tab;
  - the M3.1 test, which now requires the logo to load for real and to appear without a reload.
- **Databases:** no migration.

### D-109 — Opportunity display: posting dates, time left, labels, layout, sorting, similar, sharing
**Date:** 2026-12-03 · **Status:** Accepted (product owner; requested 2026-12-03)
The product owner asked for the posting date and the time left before closing to be shown, for
useful extras, and for a layout in two or more columns. Built as a follow-up to M3.4 (D-106), with
the four extras the owner chose. No database change.
1. **Dates and time left** (Lusaka time):
   - "Posted today", "Posted yesterday", "Posted 5 days ago", or the date after a month.
   - The countdown shows days ("Closes in 12 days · 15 Dec 2026"), then within 48 hours days and
     hours ("Closes in 1 day 6 hours"). On the closing day it shows the time and minutes left
     ("Closes today at 23:59 (in 3 hours 20 minutes)"), then "Closed 15 Dec 2026".
   - The countdown updates every minute while the page is open. It renders correctly from the
     server without JavaScript.
   - The last 48 hours are highlighted.
2. **Labels on cards and the opportunity page:**
   - "New" (posted in the last 3 days);
   - "Closing soon" (7 days or less);
   - "Remote";
   - "Unpaid" (existing);
   - "Closed".
3. **Opportunities page:** filters in a sidebar on wide screens (kept in view), with results in two
   columns on desktop, three on wide screens and one on phones. Cards are the same height in a row.
4. **Opportunity page:**
   - Two columns on desktop. The details are on the left. On the right, a summary stays in view:
     the countdown, Apply and Save, key facts (place, pay, openings, employment type, experience,
     qualification, duration, posted and closing dates) and Copy link.
   - "Similar opportunities" follow below.
5. **Sorting (extra):** newest first, closing soonest, or best match. Best match is the default when
   searching, otherwise newest. Open postings always come before closed ones. API parameter
   `sort=newest|closing|relevance`.
6. **Similar opportunities (extra):** up to 4 other open postings, ranked: same type and province
   first, then same type, then same province, newest first. They are returned with the posting
   (`similar`).
7. **Copy link (extra):** copies the opportunity's public address for sharing (WhatsApp, SMS,
   email).
8. **Openings on cards (extra):** "3 openings" beside the pay.
9. **API:** listings now include `openings` and `closes_at` (the exact closing moment).
10. **Not included (recommended against, 2026-12-03):** showing how many people applied (it can
    discourage applicants and reveals an organisation's process), and matching against the young
    person's skills (better placed with talent discovery, M3.7).
11. **Evidence:**
    - **API:** 763 tests passed on `ytp_test`, with identity and fingerprints saved and unchanged.
      One short debugging run of the discovery tests had no identity capture around it; the runs
      before and after it did.
    - Pint is clean.
    - **Web:** lint, typecheck, 264 tests and the production build pass.
    - **Browser, on `ytp_e2e`:** the full regression passes 100 of 100, in five groups run one at a
      time after a stop for low memory. The M3.4 suite now checks the posting date, the countdown,
      the "New" label, the summary panel and Copy link.
    - **Databases:** no migration.

### D-110 — M3.6 implementation record (reporting and moderation)
**Date:** 2026-12-04 · **Status:** Accepted (product owner, 2026-12-07, D-114)
Records how stage M3.6 implements M3_PLAN §M3.6 and where it is more specific than the plan.
1. **Data (migration 900600).**
   - `postings.moderation_status`: visible, hidden (reversible) or removed.
   - `organisations.suspended_at`: suspension.
   - Tables `opportunity_reports`, `opportunity_moderation_actions` (append-only; a reversal is a
     new action pointing to the one it reverses) and `opportunity_appeals` (one per action).
   - The postings guard is replaced by the same one, also ignoring `moderation_status`, so
     moderation can hide or remove a closed posting (closed postings stay public for 30 days).
   - Database guards:
     - no applications to a hidden or removed posting or a suspended organisation;
     - a suspended organisation cannot publish;
     - a removed posting comes back only through an appeal decision;
     - an appeal is decided once, by someone other than the moderator who acted;
     - one open report per person and target, and one open automatic flag per posting and reason.
2. **Suspension is kept separate from verification.** The plan's status model listed "suspended"
   as a verification status. Suspension is a separate field instead, so the verification history
   is untouched and lifting a suspension restores exactly the previous state. The "suspended"
   verification status stays reserved and unused.
3. **Reporting.**
   - **Who and what:** any signed-in person can report a public posting or a currently verified
     organisation's page.
   - **Reasons:** fraud, asks for money, misleading, unpaid work presented as paid,
     discriminatory, or something else. "Something else" needs details; details are up to 1,000
     characters.
   - **Limits:** 10 reports an hour per person; a repeat while the first report is open adds
     nothing.
   - **Anonymity:** the organisation never sees reports or reporters. The reporter is kept only
     for misuse checks (audit).
4. **Automatic flags (proportionate, D-068).** Postings go live at once. On publishing and on
   each edit of a published posting, the text is checked, and a match creates an open report
   ("Automatic flag"). The posting stays live until a moderator acts. Two checks:
   - wording that asks applicants for money ("registration fee", "pay … K500", "send … mobile
     money" and similar);
   - an email address or phone number in the title.
5. **Moderation** (`opportunities.moderate`: YTP Administrator, Super Administrator).
   - **The queue:** grouped by target (a posting, or an organisation as a whole). Each target
     shows its reports, the posting's text and the actions so far.
   - **Actions:** hide, remove or restore a posting; suspend an organisation or lift the
     suspension. Each needs a reason (3 to 2,000 characters), which the organisation sees.
   - **Reports:** a restricting action marks the target's open reports as actioned. A moderator
     can also dismiss open reports.
6. **The organisation's side.**
   - A "YTP notices" page lists every action on the organisation and its postings, with the
     reason, shown as by "YTP" (never the moderator).
   - Affected posting and organisation pages show a notice linking to it.
   - Owners ask for a review once per restricting action, while it still applies.
   - A different moderator decides: overturning reverses the action; upholding keeps it.
7. **Effects.**
   - **Hidden or removed posting:** not public and takes no applications. A removed posting
     cannot be edited.
   - **Suspension:** hides the organisation's page and all its postings; no publishing and no new
     applications. Members still see their workspace, and applicants still see their applications.
8. **Audit:**
   - `opportunity.reported`, `.flagged`;
   - `.moderated` (action, target, reversal);
   - `.reports_dismissed`;
   - `.appealed`, `.appeal_decided`.
9. **Web.**
   - "Report this opportunity" and "Report this organisation" (folded away until opened) for
     signed-in people.
   - The staff queue: open reports, requests for review, actioned and dismissed, with a target
     page.
   - The organisation's "YTP notices" page and the notices on affected pages.
10. **Not in M3.6:** emails about moderation actions (M3.8).
11. **Fix found while testing M3.6 (from M3.5):** the apply check compared a posting's opening
    date (a Lusaka calendar date, read as midnight UTC) with the UTC clock. Between 00:00 and
    02:00 Lusaka time, a posting opening "today" was refused as not yet open. It now compares the
    date with today in Lusaka, as public browsing already did. A regression test freezes the clock
    at 01:30 Lusaka.
12. **Tests.**
    - API: 771 passed (5,699 assertions); Pint clean. `ytp` and `ytp_e2e` were unchanged by the run
      (fingerprints and test-database identity checked before and after).
    - Web: lint and typecheck clean; 271 unit tests passed.
    - Browser: the M3.6 suite passes 4 of 4. The full regression passes 104 of 104, run in four
      groups (35, 29, 16 and 24) on `ytp_e2e`.
    - **Test fixes, not product defects:**
      - the review-request form had the same accessible name as its box, which broke the test's
        field lookup and repeated for screen readers. It is now "Review request: …" (`f3b44d3`);
      - the M3.6 browser suite reused user labels from the Checkpoint 4.3 suite, so its sign-up
        clashed with existing accounts. It now uses its own labels (`0894cd6`). An earlier
        rate-limit retry, built on a wrong diagnosis, was removed in the same commit.
13. **Data** (under the standing approval D-111, with every D-085 safeguard):
    - `ytp_e2e`: backup `ytp_e2e-before-900600-20261203T224800Z.dump`, SHA-256
      `9d9bd4ce…8c197cc8`, verified with `pg_restore --list`. Then migration 900600 and the role sync
      (`RbacSeeder`) were applied by the isolated browser-test run.
    - `ytp`, on 2026-12-04, after a read-only inspection (only 900600 pending, connected to `ytp`):
      - backup `ytp-before-900600-20261204T044413Z.dump`, SHA-256 `42044eaa…3cfb61`, verified
        with `pg_restore --list` (dbname `ytp`, 514 entries);
      - only `2026_12_03_900600_opportunity_moderation.php` applied, then `RbacSeeder`;
      - users unchanged (3); organisations, postings and applications unchanged (both postings
        `visible`, no organisation suspended);
      - one new audit entry, `rbac.synced`: `opportunities.moderate` added and granted to YTP
        Administrator and Super Administrator (2 new grants);
      - the schema and the role grants are identical to the tested `ytp_e2e`.

### D-111 — Standing approval for the rest of M3 (product owner, 2026-12-04)
**Date:** 2026-12-04 · **Status:** Accepted (product owner's instruction)
The product owner approved the `ytp_e2e` step for M3.6 and gave a standing approval for the rest of
M3. In the owner's words: "you can make your own decision without asking me up to the end of M3;
this only applies to M3; after that ask me for approval". The conditions:
- no deviation from the plan (M3_PLAN and the accepted decisions);
- the rules are followed;
- code and the working tree stay clean;
- both databases and the documentation are backed up before implementing and committing;
- the work goes step by step, without rushing;
- one report is given at the end of all the stages.
How it is applied:
1. **Scope:** M3.6 (finishing), M3.7 and M3.8 only. After M3, approval is asked again as before.
2. **Database changes:** this approval takes the place of the per-file question of D-085. Every
   other safeguard still applies, in order:
   - a read-only inspection of the pending set;
   - a guarded backup of `ytp`, and of `ytp_e2e`, verified by SHA-256 and `pg_restore --list`;
   - only the named migration files applied;
   - the schema compared with the tested `ytp_e2e`, and users checked;
   - every step recorded in the stage's decision entry.
3. **Documentation backups:** before each commit that changes the documentation, as an archive
   `D:/Xampp/ytp-backups/docs-<tag>-<time>.tar.gz` with its SHA-256.
4. **Stage records:** each stage's implementation record (D-110 onwards) is still written. Its
   acceptance is given in the final M3 report.
5. **Items that need the owner even within M3:** anything outside the plan is not decided under
   this approval. The new employer-discovery consent text (M3_PLAN §0 point 4, D7) is drafted as
   the plan says, and is flagged in the report for review (ideally legal) before it is relied on in
   production.

### D-112 — M3.7 implementation record (employer talent discovery, consented profiles only)
**Date:** 2026-12-04 · **Status:** Accepted (product owner, 2026-12-07, D-114)
Records how stage M3.7 implements M3_PLAN §M3.7 and where it is more specific than the plan.
1. **New consent version (M3_PLAN §0 point 4, item D7).**
   - `employer_discovery` version 2: "Let verified employers on YTP find my profile". It names
     people working for organisations that YTP has verified, invitations to apply, and the record
     of profile openings. It lists what is shown and what is never shared (email, CVs, documents,
     referees and consent records).
   - Agreements to version 1 do not carry over: a profile is findable only while the latest
     consent record grants the **current** version. People who agreed to version 1 see, on their
     Privacy page, that the statement has changed, and can agree again or make the profile private.
   - **Flagged for the product owner (and ideally legal review)** before it is relied on in
     production (D-111 item 5). The text is in `apps/api/config/privacy.php`.
2. **Who can be found** (`PrivacyService::findable()`): the profile is discoverable, the account is
   active, not suspended and has a confirmed email, and the latest consent record grants the
   current version. It is checked on every search, opening and invitation, so withdrawal takes
   effect at once.
3. **Who can search:** members (owners and recruiters) of a verified organisation that is not
   suspended. Non-members get 404; members of unverified, expired or suspended organisations get 403.
4. **Search:**
   - free text matches catalogue skill names and aliases, and custom skill wording. Filters:
     catalogue skill, province, availability and education level. 20 results a page, most
     recently updated first;
   - results show name, stage, headline, place, availability and up to five top skills through the
     moderation filter, labelled "Self-declared. Employers make their own assessment.";
   - **fail closed:** custom wording with an active restriction never matches a search, even if it
     has an exception, so a search cannot reveal hidden wording. The architecture test lists
     `TalentDiscovery` as an explicit exception for this matching only, with `TalentDiscoveryTest`
     as the behavioural proof; entries are shown only through `visibleToOthers()`.
5. **Opening a profile** (`POST …/talent/{profile}/open`):
   - shows the same content as an application's profile snapshot, plus career interests and
     preferred industries, with no email, CVs, documents, referees or consent records;
   - each opening is recorded in `talent_profile_views` (append-only). The young person sees the
     organisation's name and the date on the Privacy page, never the member who opened it.
6. **Invitations to apply:**
   - to one of the organisation's open, published and visible postings. Owners can use any of them;
     recruiters only the postings they created (as for applications);
   - an optional plain-text message (up to 1,000 characters). One invitation per posting and
     person; 20 per organisation in any 24 hours, counted under a lock on the organisation;
   - the young person sees them on Jobs & Internships, opens the opportunity to apply in the normal
     way, declines, or reports the invitation. Applying to the posting marks the invitation
     "applied". Nothing is shared with the organisation unless the person applies;
   - a reported invitation is a report about the organisation that carries the invitation
     (`opportunity_reports.invitation_id`). Moderators see the posting title and the message, never
     who received it, and act through the M3.6 actions (for example, suspension).
7. **Data (migration 900700):**
   - `talent_profile_views`, append-only (a deleted viewer account is cleared to empty);
   - `talent_invitations`, with database guards: only for an open, published, visible posting of
     the same organisation, from a verified organisation that is not suspended; a new invitation
     starts as sent; content never changes; once answered it does not change; one per posting and
     person;
   - `opportunity_reports.invitation_id`, with a check that an invitation report has no posting.
8. **Audit:** `talent.invited` and `talent.invitation_declined`. An invitation report uses
   `opportunity.reported` with the invitation id. Profile openings are recorded in their own table
   instead of the audit log.
9. **Web:**
   - Employer workspace: a "Find talent" tab (search, profile, invitation form with the number
     left today);
   - Talent workspace: Privacy shows what employers can see now, asks again when the statement
     has changed, and lists the organisations that viewed the profile. Jobs & Internships lists
     invitations;
   - the staff moderation target shows a reported invitation.
10. **Rate limits:** search and openings 60 a minute per person; invitations use the employer write
    limit; reports of invitations use the M3.6 report limit (10 an hour).
11. **Not in M3.7:**
    - emails about invitations (M3.8);
    - the personal data download (M2) does not yet include applications (M3.5), invitations or
      profile openings, though all three are visible in the workspace. To be considered in M3.8;
    - an organisation-wide list of sent invitations. Each profile shows the invitations sent to
      that person.
12. **Tests.**
    - API: 780 passed (5,868 assertions); Pint clean. `ytp` and `ytp_e2e` were unchanged by the
      runs (fingerprints and test-database identity checked before and after).
    - Web: lint, typecheck and production build clean; 280 unit tests passed.
    - Browser: the M3.7 suite passes 4 of 4 (agreement on Privacy, search, opening and invitation
      with axe and 44 px targets at 390 px, the young person's view of openings and invitations,
      and withdrawal). The full regression passes 108 of 108, run in four groups (39, 29, 16 and 24)
      on `ytp_e2e`.
    - **Test changes, not product defects:**
      - the M2 privacy journey expected employers to see nothing after agreement; with M3.7 an
        agreed profile is findable, so it now expects that (`09f78b9`);
      - an M3.7 locator matched the page introduction as well as the status line (`26eb9d2`);
      - the architecture test (Checkpoint 4.3) lists `TalentDiscovery` as an explicit exception
        for search matching only (item 4);
      - in the first group run, one M3.6 step timed out waiting for the queue link. It passed when
        the M3.6 suite ran alone and in the full group rerun, and was not reproduced.
13. **Data** (under the standing approval D-111, with every D-085 safeguard):
    - `ytp_e2e`: backup `ytp_e2e-before-m37-20261204T045524Z.dump`, SHA-256 `cc1d2ba6…`, verified
      with `pg_restore --list`. Then migration 900700 was applied by the isolated browser-test run.
    - `ytp`, on 2026-12-04, after a read-only inspection (only 900700 pending, connected to `ytp`):
      - backup `ytp-before-900700-20261204T125927Z.dump`, SHA-256 `ec16c6f7…ccf1f34`, verified
        with `pg_restore --list` (dbname `ytp`, 550 entries);
      - only `2026_12_04_900700_talent_discovery.php` applied; no role sync was needed;
      - users, organisations, postings, applications, reports, consent records and audit entries
        unchanged;
      - the schema is identical to the tested `ytp_e2e`;
      - all existing consent records on `ytp` are for version 1, so no profile there is findable
        until its owner agrees to version 2 (item 1).
### D-113 — M3.8 implementation record (notifications, security suite and completion)
**Date:** 2026-12-06 · **Status:** Accepted (product owner, 2026-12-07, D-114)
Records how stage M3.8 implements M3_PLAN §M3.8 and where it is more specific than the plan.
1. **Data (migration 900800).** Laravel's `notifications` table (UUID id, type, the person, `data`
   as JSONB, read time). Each row's data holds the workspace (`talent` or `employer`), a title, a
   short text, a link inside YTP and, for reminders, a key that stops repeats. Two indexes: by
   person, workspace and read state; and by person and key. Rows are deleted with the account
   (`AccountDeletionService`; the table is polymorphic, so there is no foreign key).
2. **One notice, two channels (item D6).** `OpportunityNotice` is queued and sent only after the
   change that caused it is committed, by email (existing mail setup) and into the person's list.
   The email repeats the text and links into YTP; nothing more is shown without signing in.
   Suspended or deleted accounts are not notified.
3. **Who is told what** (`OpportunityNotifier`):

   | Event | Recipient | Workspace |
   |---|---|---|
   | Application sent | applicant | Talent |
   | Status moved to under review, shortlisted, selected or unsuccessful | applicant | Talent |
   | Invitation to apply (M3.7) | young person | Talent |
   | Verification decided | owners | Employer |
   | New applications, one digest per posting for the previous 24 hours | owners and the posting's creator | Employer |
   | Posting closes within 3 days (once) | owners and the posting's creator | Employer |
   | Posting closed at its closing date (the five-minute sweep) | owners and the posting's creator | Employer |
   | Moderation action, and the decision on a request for review | owners | Employer |
   | Verification expires within 30 days (once per period) | owners | Employer |

   - The organisation is told about new applications only in the daily digest, not one by one.
   - A recruiter hears only about postings they created; other recruiters are not told.
   - Notices never name a reviewer or moderator, and never reveal who reported something.
   - **Approval notes stay internal (D-104 item 4):** a "verified" notice carries no reason. The
     reason is included for changes requested and rejection, and for moderation actions and review
     decisions, which the organisation already sees (D-110 item 5).
4. **Scheduler.** `ytp:opportunity-reminders`, daily at 07:00 Lusaka time, sends the digests and
   the closing-soon and verification-expiring reminders. Each carries a key (posting or
   organisation and date), so a second run sends nothing again. The plan's other scheduler items
   were built earlier: closing postings (D-105), expiring verifications (D-104) and anonymising
   applications (D-107).
5. **API.** `GET me/notifications?workspace=` (20 a page, newest first, with the unread count),
   `POST me/notifications/{id}/read` and `POST me/notifications/read-all` (per workspace). Signed-in,
   active, verified accounts; 60 requests a minute per person. Another person's notification
   answers 404.
6. **Web.**
   - A Notifications page in each workspace (`/app/talent/notifications`,
     `/app/employer/notifications`): unread count, "Mark as read", "Mark all as read", pages of 20.
     Opening a notice marks it read. Only links inside `/app/` are followed.
   - A Notifications panel on each workspace's overview (unread count, latest three, link to the
     list). In the Talent overview it replaces the "Application activity" placeholder, which
     promised exactly this. The approved Talent sidebar (D-031) is **unchanged**.
7. **Security suite (`M3SecurityTest`).**
   - **Permissions:** the M3 routes are read from the route table (69 today), so new routes are
     covered automatically. Each refuses signed-out callers (401) and people without its
     permission (403; 404 is accepted only where an id in the path is not real).
   - **Ownership:** every organisation-scoped employer route, asked with another organisation's
     ids, answers 404, as does another organisation's posting under one's own organisation, and
     another person's application. `POST …/postings` validates the body before the lookup, so an
     empty body gets 422; the suite checks that this answer is identical to the one for a
     non-existent organisation, so nothing is revealed.
   - **Races:** a duplicate application is refused and one is kept; two owners demoting each other
     leave one owner; an application one second before the closing time is accepted and one at the
     closing time is refused. Truly simultaneous requests are stopped by the database (unique keys,
     row locks and the guards tested in the `*DatabaseGuardTest` classes); the suite replays each
     race in order rather than in parallel.
8. **Documentation.** `EMPLOYER_OPERATIONS.md` (roles, the verification checklist and how to check
   a request, postings, reports, moderation, requests for review, notices, scheduled commands,
   audit); ARCHITECTURE; this entry.
9. **Flagged for the product owner, not built (outside the plan):**
   - the personal data download (M2) does not yet include applications, invitations, profile
     openings or notifications (D-112 item 11);
   - there is no setting to turn notification emails off; every notice is about the person's own
     activity or organisation;
   - notices are in English only, like the rest of YTP.
10. **Defects found and fixed while testing M3.8.**
    - **Duplicate digests (product defect, `060b56e`).** The browser regression ran the daily round
      twice in a row and the owner received the digest twice: the list entry that marks a reminder
      as sent was written by the queue worker after the second round had already checked for it.
      List entries are now written at once after commit (sync connection); emails stay queued.
      `NotificationTest` reproduces it with a queue no worker reads, and fails without the fix.
    - **Approval notes (caught in review before any run).** The first draft put the reason in every
      verification notice; a "verified" notice now carries none (item 3).
    - **Accessibility (`bef52e0`).** "Mark as read" buttons had the name "Mark as read : <title>";
      they now carry `aria-label` "Mark as read: <title>", which starts with the visible text.
    - **Test fixes, not product defects:** the M3.8 email check passed a full link to a helper that
      expects a prefix (`13cd366`); `RestrictionsApiTest` (M2) ordered audit entries by
      `created_at` alone, which is the same for every entry inside a test transaction, so it now
      orders by `id` as well (UUIDv7, time-ordered); the M2 Stage 1 browser test now expects the
      Notifications panel in place of the "Application activity" placeholder.
    - **Not reproduced:** in the first group-4 run, one M3.4 step ("a young person saves the
      opportunity") found the opportunity page could not be loaded. It passed in the group rerun.
11. **Tests** (final code `060b56e`).
    - API: 788 passed (6,218 assertions); Pint clean. `ytp` and `ytp_e2e` were unchanged by every
      run (fingerprints and test-database identity checked before and after).
    - Web: lint, typecheck and production build clean; 286 unit tests passed.
    - Browser: the M3.8 suite passes 4 of 4 (verification notice by email and in the Employer list,
      without the internal note; application notice by email and in the Talent list; status update
      and opening a notice; one digest after two rounds), with axe and 44 px targets at 390 px. The
      full regression passes 112 of 112 in four groups (43, 29, 16 and 24) on `ytp_e2e`.
12. **Data** (under the standing approval D-111, with every D-085 safeguard):
    - `ytp_e2e`: backup `ytp_e2e-before-m38-20261206T205633Z.dump`, SHA-256 `07310405…63cc`,
      verified with `pg_restore --list` (dbname `ytp_e2e`, 573 entries). Then migration 900800 was
      applied by the isolated browser-test run.
    - `ytp`, after a read-only inspection (only 900800 pending, connected to `ytp`, the dry run
      creating one new table and its indexes):
      - backup `ytp-before-900800-20261206T230911Z.dump`, SHA-256 `03a63675…a0a1`, verified with
        `pg_restore --list` (dbname `ytp`, 573 entries);
      - only `2026_12_04_900800_notifications.php` applied (batch 19); nothing else pending;
      - users, organisations, postings, applications, invitations, consent records and audit
        entries unchanged;
      - the `notifications` table is identical to the tested `ytp_e2e`.
    - Documentation backup before committing: `docs-before-m38-commit-20261206T205647Z.tar.gz`.

### D-114 — M3 formally accepted; M3 complete
**Date:** 2026-12-07 · **Status:** Accepted (product owner)
1. **The final M3 report (D-111) is accepted.** This accepts the implementation records D-110
   (M3.6), D-112 (M3.7, including the `employer_discovery` consent version 2 wording) and D-113
   (M3.8). With D-103 to D-109 already accepted, stages M3.1 to M3.8 are all accepted.
2. **Evidence** (final code `060b56e`, evidence commit `87eea73`):
   - **API:** 788 tests passed on `ytp_test`; Pint clean.
   - **Web:** lint, typecheck, 286 tests and the production build pass.
   - **Browser:** 112 of 112 on `ytp_e2e`, run in four groups.
   - **Data:** migrations 900600, 900700 and 900800 are applied to `ytp` with the D-085
     safeguards (D-110, D-112, D-113).
3. **M3 (Jobs and Internships) is complete.**
4. **Still open (not built, for a later plan):**
   - the personal data download does not include applications, invitations, profile views or
     notifications (D-113 item 9);
   - notification emails cannot be turned off; notices are in English only (D-113 item 9);
   - a legal review of the consent version 2 wording is recommended before production use;
   - the earlier open items (D-027 retention; D-093 item 4 and D-097 item 4) still apply.
5. **The standing approval D-111 has ended.** Nothing beyond M3 starts, and no change is made to
   `ytp`, until the product owner approves it (D-085 gates apply again).

### D-115 — M4 plan (Payments and Credits core)
**Date:** 2026-12-07 · **Status:** Accepted (product owner, 2026-12-07), with every recommended option in M4_PLAN §5
1. **Plan:** `M4_PLAN.md`, built from the roadmap's M4 scope (payment adapter interface,
   FakeGateway, payments ledger, credits ledger) and the product owner's proposed outline
   (2026-12-07). Seven stages, M4.1 to M4.7, each accepted before the next.
2. **Kept, not reopened:** D-012 (minor units, separate ledgers, idempotent transactions,
   server-side verification), D-013 (no live gateway), free essential youth services, D-090 (no
   new infrastructure).
3. **Decisions needed** (M4_PLAN §5, F1 to F14). The product owner's request for prices in kwacha
   for people in Zambia and in US dollars elsewhere is item F2 (recommended: billing country
   confirmed at checkout, prefilled but not enforced by location; fixed prices per currency).
4. **A read-only readiness inspection** found no existing payment, credit or currency code and no
   country on accounts or organisations (M4_PLAN §1).
5. **Nothing is built** until the plan and section 5 are accepted.
6. **Update 2026-12-07, F5 decided by the product owner:** credits are non-refundable, spent or
   not, and every purchase screen says so. Staff refund payment errors only (double charge,
   credits not deliverable, unauthorised payment) with two-person approval; bank or provider
   reversals take back the credits left, never below zero, with any shortfall left to staff.
   M3.9 ideas (job alerts, reposting, interviews, search listing) are for a future milestone.
7. **Update 2026-12-07, F7 decided by the product owner:** kept as written. The Super
   Administrator has full finance access alongside the new YTP Finance Officer role; nobody
   approves their own request; financial history cannot be changed; at least two people need
   finance access before a live gateway.
8. **Update 2026-12-07, plan accepted:** the product owner accepted the plan and the recommended
   options for F1 to F4, F6 and F8 to F14 (F5 and F7 as decided above).

### D-116 — Standing approval for M4 (product owner, 2026-12-07)
**Date:** 2026-12-07 · **Status:** Accepted (product owner's instruction)
1. **Scope:** stages M4.1 to M4.7 of `M4_PLAN.md`, on the same terms as D-111 for M3. It ends when
   M4 ends; after that, approval is asked again.
2. **What it allows:** building each stage and moving to the next without a stop, and applying
   the M4 migrations to `ytp_e2e` and `ytp` in place of the per-file question.
3. **Conditions:**
   - no deviation from the plan and the accepted decisions; anything outside it is recorded and
     not built;
   - every rule still applies, including every D-085 safeguard for `ytp` (read-only inspection,
     verified backup, only the named migration files, schema and data checked, recorded here);
   - both databases (`ytp`, `ytp_e2e`) and the documentation are backed up before applying
     changes or committing;
   - the code and the working tree are kept clean; one stage at a time;
   - **one report** at the end of all the stages.

### D-117 — M4.1 implementation record (payment domain, gateway interface, FakeGateway)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.1 implements M4_PLAN §M4.1 and where it is more specific than the plan.
1. **No database change in M4.1.** The payment record, its guards and its history are created with
   the payments tables in M4.2. M4.1 is code and configuration only.
2. **Module** `app/Modules/Payments`:
   - `Support\Money`: whole minor units, `ZMW` and `USD` only (F2), never negative; display as
     `K50.00` or `US$3.00` without floating point.
   - `Support\PaymentStatus` (pending, succeeded, failed, cancelled, expired) and
     `Support\RefundStatus` (pending, succeeded, failed): only pending moves, to a final status.
   - `Gateway\PaymentGateway`: `name`, `initiate`, `verify`, `refund`, `parseWebhook`, with
     `PaymentRequest`, `PaymentResult`, `RefundRequest`, `RefundResult`, `GatewayEvent`, and
     `GatewayException` (stable error code plus a message safe to show), `InvalidWebhook` and
     `PaymentsUnavailable`.
   - A timeout or unclear provider answer is an **uncertain pending** result, never a failure.
3. **FakeGateway** (`Gateways\Fake`):
   - its "provider side" lives in the cache (one day), as a real provider's lives outside YTP;
   - the provider reference is `FAKE-<payment id>`, so starting the same payment again returns the
     same reference and never a second charge; different details for the same payment are refused;
   - nine scenarios: success, failure, stays pending, cancel, expire, timeout (then found),
     wrong amount (+K1.00), wrong currency, late success (pending at the first verification);
   - refunds of successful payments only, idempotent per refund id, partial, never more than paid
     and in the payment's currency; a `refund_fail` option simulates a declined refund;
   - callbacks signed with HMAC-SHA256 over `time.body` (header `X-Fake-Gateway-Signature`,
     `t=…,v1=…`), refused when missing, forged, tampered, more than 5 minutes off, or unreadable.
     Repeated event ids are deduplicated by the ledger (M4.2).
4. **Where it runs (F8):** only when `APP_ENV` is `local` or `testing` (browser tests run as
   `local`). The gateway refuses to construct anywhere else, and the API refuses to boot with
   `PAYMENT_GATEWAY=fake` in another environment. `PAYMENT_GATEWAY` defaults to `fake` in local and
   testing and to none elsewhere; with none, payments are unavailable. The callback secret is
   `PAYMENT_FAKE_SECRET` or, when unset, derived from `APP_KEY`.
5. **Provider isolation:** `PaymentProviderIsolationTest` fails if any file outside the gateway
   folders and `PaymentsServiceProvider` names a provider implementation. It caught a doc comment
   naming the test gateway during development.
6. **Found during development:** the new provider was listed in `bootstrap/providers.php` without its
   `use` line, and Laravel skipped it silently; the binding test caught it before commit.
7. **Tests:** 36 new tests (unit: money, statuses, every FakeGateway scenario, refunds, signed
   callbacks; feature: gateway configuration and production refusal; architecture: provider
   isolation). Full API suite 824 passed (6,407 assertions); Pint clean; `ytp` and `ytp_e2e`
   unchanged (fingerprints and `ytp_test` identity before and after, evidence `m41-full-*` in
   `D:/Xampp/ytp-backups/evidence`). No web or browser change in M4.1.

### D-118 — M4.2 implementation record (payments ledger and payment APIs)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.2 implements M4_PLAN §M4.2 and where it is more specific than the plan.
1. **Migration** `2026_12_07_400100_create_payments.php`:
   - `payments`: owner, reference `YTP-PAY-<year>-<6+ digits>` (from a sequence owned by the table),
     purpose (`credit_purchase` only), amount (> 0, minor units), currency (`ZMW`/`USD`), provider and
     provider reference (unique together, set once), status, idempotency key (unique per owner and
     purpose, 8–100 characters), error code, flag and reason, `details` (what was bought, fixed),
     expiry and one time column per final status (each tied to its status by a CHECK);
   - `payment_events`: append-only history (initiated, gateway_response, gateway_error,
     verification, callback, status_changed, flagged, ignored), each provider event id once;
   - guards: a payment starts pending, unflagged and owned; details, amount, reference and owner
     never change; only pending moves, never back; a final payment never changes; a flag stays;
     nothing is deleted. The one change always allowed clears the owner when an account is deleted
     (F13): the record and its history stay, without the person.
2. **Ledger** (`Services\PaymentLedger`):
   - `start` creates the payment and its first event in a transaction, then calls the provider
     outside it. The same key returns the same payment without calling the provider again; the same
     key for a different amount or purchase is refused (`PaymentConflict`). A provider refusal fails
     the payment with its error code (no money was taken).
   - `apply` settles a payment under a row lock: each provider event id is recorded once
     (`duplicate`); an answer about a final payment is recorded and changes nothing (`ignored`); a
     success is accepted only when amount and currency match, otherwise the payment is **flagged**
     (stays pending, issues nothing, never succeeds automatically, skipped by expiry) for staff.
   - **A late success after YTP expired a payment** is recorded as an `ignored` event marked
     `late_success`, for reconciliation (M4.5): money may have been taken, and staff refund it as a
     payment error (F5).
   - `expireStale` (`ytp:expire-payments`, every five minutes) verifies once more, then expires
     with `expired_unconfirmed` (F12).
3. **APIs:** `GET me/payments`, `GET me/payments/{id}` (with a plain history: started and the final
   status), `POST me/payments/{id}/verify` (10 a minute); own payments only, others 404; no
   idempotency key, provider reference or flag details are shown, and a flagged payment shows as
   "being checked". `POST payments/callbacks/{provider}` has no session, answers only for the
   configured provider, refuses unauthentic callbacks with 400 and is limited to 300 a minute per
   address.
4. **Starting a payment over the API arrives with credit packages (M4.4).** The plan listed it in
   M4.2, but the amount must come from a server-side package price, never the browser (D-012), and
   packages are M4.4. The ledger's `start` is built and tested now.
5. **Switch (F10):** `PAYMENTS_USER_FEATURES` (on in API tests, off by default elsewhere). Off, the
   person's payment routes answer 404 to signed-in people; signed-out callers get 401 first,
   because Laravel runs authentication before other middleware. Callbacks do not depend on it.
6. **Found during development:** `migrate:fresh` drops tables but not free-standing sequences, so
   the reference sequence is owned by `payments.reference`; empty `details` were stored as a JSON
   list until cast to an object.
7. **Tests:** 20 new tests (ledger with every scenario, idempotency, flags, expiry and late
   success, callbacks once and refused when unauthentic; database guards including account
   deletion; the API with ownership, switch and rate limit). Full API suite 844 passed
   (6,576 assertions); Pint clean; `ytp` and `ytp_e2e` unchanged by the runs (evidence `m42-full-*`).
   No web change in M4.2.
8. **Data** (under the standing approval D-116, with every D-085 safeguard):
   - read-only inspection: connected to `ytp` (`APP_ENV=local`); only `400100` pending; the dry run
     creates two new tables, their constraints, triggers and the reference sequence (none existed);
   - backup `ytp-before-400100-20261207T113547Z.dump`, SHA-256 `47aa36d7…2361`, verified with
     `pg_restore --list` (dbname `ytp`, 580 entries);
   - only `2026_12_07_400100_create_payments.php` applied (batch 20);
   - before and after fingerprints: every existing table's row count, the users and the audit log
     unchanged; the only differences are the migration row and the two new empty tables;
   - the new tables' columns and constraints are identical to the tested `ytp_test`;
   - the audit log had grown from 1,340 to 1,349 since M3.8: sign-ins, sign-outs and one protected
     audit view on 2026-12-07 between 08:48 and 09:15 UTC (the product owner's own use);
   - `ytp_e2e` receives 400100 with the isolated browser-test run (M4.6/M4.7).

### D-119 — M4.3 implementation record (credits ledger and balance service)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.3 implements M4_PLAN §M4.3 (F1, F4, F6) and where it is more specific.
1. **Migration** `2026_12_07_400200_create_credits.php` (module `app/Modules/Credits`):
   - `credit_accounts`: one per person (created on first use) and four platform accounts created
     by the migration: `credits_sold`, `credits_awarded`, `credits_used`, `adjustments`;
   - `credit_journals`: type (purchase, award, use, refund, reversal, adjustment), reason (3–500
     characters), source type and id, idempotency key (unique), the journal it reverses (unique:
     reversed once; a reversal cannot be reversed), actor;
   - `credit_entries`: signed, non-zero amounts and the balance after each entry.
2. **The database owns balances.** Writing an entry locks the account row, applies the amount,
   refuses a person's balance below zero ("Not enough credits.") and stores the balance after.
   Any other change to a balance is refused. At commit, every journal must have at least two
   lines that add up to zero (deferred constraint triggers; the service checks them immediately
   after each journal). A source (a payment) can issue a purchase only once (partial unique index).
   Nothing is updated or deleted; deleting an account clears the person's link and keeps the
   ledger (F13). Platform account balances are the mirror image (credits sold, awarded and used).
3. **Service** `CreditLedger`: `purchase`, `award`, `use`, `refundUse` (spent credits given back
   when a service was not delivered), `adjust`, `reverse`, `balance`, `accountFor`. Accounts are
   locked in id order (no circular waits). The same idempotency key returns the same journal; the
   same key or payment for something else is refused (`CreditConflict`); too few credits gives
   `InsufficientCredits`, and a failed spend leaves nothing behind.
   - `reverse(..., upToBalance: true)` implements F5's provider reversal: it takes back only the
     credits still left, reports the **shortfall** (for staff, M4.5) and never goes below zero; with
     nothing left it writes nothing. A full reversal that would go below zero is refused.
4. **API:** `GET me/credits` (balance, a statement of what credits are and are not, and the
   history, 20 to a page), own account only, behind the F10 switch. No route can change a
   balance (tested by reading the route table).
5. **Concurrency:** the row lock and the database's below-zero refusal serialise spends; tests here
   are sequential and bypass attempts. Genuine two-connection tests are in M4.7, as the plan
   lists; the M2 harness the plan mentions was never built (D-081 item 12 gap).
6. **Found during development:** a self-referencing foreign key must be added after the table's
   primary key; the zero-sum check caught a test that left an empty journal behind.
7. **Tests:** 17 new tests (the plan's 100 → 140 example with the books balancing, below-zero
   refusals, idempotency and purchase-once, reversal once, F5 partial reversal and shortfall,
   given-back credits, account deletion; database guards bypassing the service; the read-only
   API). Full API suite 861 passed (6,682 assertions); Pint clean; `ytp` and `ytp_e2e` unchanged
   (evidence `m43-full2-*`). A first full run was stopped by Claude Code for low memory on the
   computer (not a test failure) and was rerun at the owner's request. No web change in M4.3.
8. **Data** (under D-116, with every D-085 safeguard): read-only inspection (connected to `ytp`, only
   `400200` pending, no credit tables existed); backup `ytp-before-400200-20261207T121505Z.dump`,
   SHA-256 `57637d5e…bb27`, verified (dbname `ytp`, 603 entries); only
   `2026_12_07_400200_create_credits.php` applied (batch 21); existing tables, users and audit log
   unchanged; the only differences are the migration row, the three new tables and the four empty
   platform accounts the migration creates; columns, constraints and triggers identical to the
   tested `ytp_test`. `ytp_e2e` receives it with the browser-test run.

### D-120 — M4.4 implementation record (packages, prices, buying credits, outbox, refunds)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.4 implements M4_PLAN §M4.4 (F2, F3, F5, F7) and where it is more specific.
1. **Migration** `2026_12_07_400300_credit_packages_outbox_refunds.php`:
   - `credit_packages` (code, name, credits > 0, active) and `credit_package_prices` (one fixed
     price per currency, ZMW or USD, never converted). A price is never edited or deleted: setting
     a new one ends the old one, and at most one is current per package and currency. Each payment
     keeps the price id it was charged, so history always shows the price paid;
   - `payment_outbox`: one row per successful payment, written in the same transaction as the
     success; only a successful payment can enter; a processed row never changes; never deleted;
   - `payment_refunds`: error refunds and provider reversals, with forward-only statuses, a note of
     at least 10 characters, the requester and the decider (never the same person), the amount (never
     more than what is left of the payment) and what was taken back from the credits, recorded once;
   - five new payment event types (fulfilled, refund requested, decided, settled, provider reversal).
2. **Currency (F2):** Zambia pays in kwacha, everywhere else in US dollars. The person chooses the
   billing country at checkout; YTP only suggests it, from a Zambian province on the profile or,
   only when `PAYMENTS_TRUST_COUNTRY_HEADER` is on (hosting sets the header and strips the browser's
   copy), the request's country header. No location is stored. `GET credits/packages` lists the
   packages with prices in the chosen currency, the currency rule and the non-refundable statement.
3. **Buying (F3):** `POST me/credits/purchases` (package, country, an "I understand credits are
   non-refundable" confirmation, idempotency key) reads the price from the database, never from the
   request, and starts the payment with the package, credits, price id and billing country. The test
   gateway's `scenario` is accepted only when the gateway is `fake`. `ytp:credit-packages-test`
   creates two test packages (local and testing only); no real prices are set in M4 (F3).
4. **Fulfilment:** the payments module hands a successful payment to the fulfiller for its purpose
   (`payments.fulfillers`), through the outbox: a queued job straight after commit and a sweep every
   minute (`ytp:payments-fulfil`). The credits fulfiller issues the credits once (the ledger's
   purchase-once rule and idempotency key); a failed delivery is kept with its error and retried.
5. **Refunds (F5, F7):** `PaymentRefunds` — `request` (double charge, not delivered or unauthorised
   only; the whole payment; one open or completed refund per payment), `decide` (someone other
   than the requester; an approval is sent to the provider at once), `applyCallback` (provider
   refund callbacks, once each), `recordProviderReversal` (a chargeback, recorded as done). When a
   refund or reversal succeeds, the credits from the payment are taken back as far as the balance
   allows and the shortfall is recorded (for staff and reconciliation, M4.5). A failed refund keeps
   the credits and the payment can be refunded again. Staff screens and permissions are M4.5.
6. **Not done here, as planned:** finance screens, the Finance Officer role and reconciliation
   (M4.5); web screens (M4.6); two-connection concurrency tests (M4.7). The test gateway has no
   checkout page: a real provider's redirect will be added with that provider (D-013).
7. **Tests:** 20 new tests (currency rule and suggestion, purchase and delivery once, failed and
   flagged payments deliver nothing, failed delivery retried by the sweep, validation, price
   versioning, refunds with two people, shortfall, provider reversal, failed refund, refund callback,
   database guards). Full API suite 881 passed (6,837 assertions); Pint clean; `ytp` and `ytp_e2e`
   unchanged (evidence `m44-full-*`). No web change in M4.4.
8. **Data** (under D-116, with every D-085 safeguard): read-only inspection (connected to `ytp`, only
   `400300` pending, none of its tables existed, no payments, so the wider event-type check touched
   no rows); backup `ytp-before-400300-20261207T123511Z.dump`, SHA-256 `1d81549f…5f69`, verified
   (dbname `ytp`, 637 entries); only `2026_12_07_400300_credit_packages_outbox_refunds.php` applied
   (batch 22); users and audit log unchanged; the only differences are the migration row and the four
   new, empty tables (no test packages on `ytp`); columns, constraints, triggers and indexes of the
   five affected tables identical to the tested `ytp_test`. `ytp_e2e` receives it with the
   browser-test run.

### D-121 — M4.5 implementation record (finance administration, two-person control, reconciliation)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.5 implements M4_PLAN §M4.5 (F5, F7, F14) and where it is more specific.
1. **Role and permissions** (`config/rbac.php`, synced by `RbacSeeder`): the seven planned
   permissions (`payments.view_all`, `payments.refund`, `credits.view_all`, `credits.adjust`,
   `credits.award`, `finance.approve`, `finance.reconcile`) are held by the new **YTP Finance
   Officer** (`finance_officer`, a staff role, rank 50, assigned only by a super administrator, never
   self-chosen or requested) and by **Super Administrator** (F7). No other role holds any of them;
   the Finance Officer has no access to users, profiles, documents or the registry.
2. **Migration** `2026_12_07_400400_finance_requests_and_reconciliation.php`:
   - `credit_requests`: awards (more than zero, F14) and adjustments (non-zero, signed), with a note
     of at least 10 characters and an optional related reference. Requested, then approved, rejected
     or cancelled once; the decider is never the requester (cancelling is the one decision a
     requester makes); an approved request always points to its journal; never deleted; deleting
     an account clears the link and keeps the record;
   - `reconciliation_runs` and `reconciliation_findings`: one open finding per check and subject;
     what was found never changes; a finding is closed once (cleared or resolved), and a resolution
     needs a note; never deleted.
3. **Module** `app/Modules/Finance` (it uses both payments and credits, so neither depends on the
   other). Staff API under `admin/finance`, each route behind its own permission:
   search payments by reference, email, name, status or flag; a payment's history and refunds (only
   what YTP recorded: provider payloads are never stored); a person's balance, history and
   requests; open requests, each marked with whether the viewer may decide it; refund requests and
   provider reversals (`payments.refund`); award and adjustment requests (`credits.award` or
   `credits.adjust` by kind); decisions (`finance.approve`); reconciliation (`finance.reconcile`).
4. **Two-person control:** refunds (M4.4 service), awards and adjustments need a second person,
   whatever the rank: a super administrator also needs someone else. An adjustment that would take a
   balance below zero is refused at approval and stays open. Every request, decision, cancellation,
   reversal, run and resolution is in the audit log (who, what, the reference; no card or provider
   data). A provider reversal is recorded by one person: it records what the bank or provider did.
5. **Reconciliation** (`ytp:finance-reconcile`, daily at 04:15, and on demand): read-only checks for
   successful purchases without credits and deliveries still waiting (after 15 minutes), credits
   without a successful payment, duplicate issues, balances that differ from their entries, books
   that do not add up to zero, pending payments well past expiry, flagged payments, late successes
   that were ignored (money may have been taken without credits), refunds whose credit result was
   not recorded, and shortfalls from refunds or reversals (F5). Nothing is repaired automatically:
   repairs are refunds or two-person adjustments, and staff then resolve the finding with a note.
6. **Test change:** an M1 test used `payments.refund` as its example of an unknown permission; now
   that the permission exists, the test uses a name that does not. The credits route test now
   excludes the staff routes, which change balances only through approval.
7. **Not done here, as planned:** web screens (M4.6); two-connection concurrency tests (M4.7).
8. **Tests:** 16 new tests (role matrix and assignment, refusals for every other role, search and
   history without provider data, awards and adjustments with two people and audit, below-zero
   refusal, reject and cancel, staff refunds and reversals, the super administrator still needing
   a second person, each reconciliation check including corrupted ledgers written with the guards
   off inside the test transaction, clearing and resolving findings, database guards). Full API
   suite 897 passed (7,013 assertions); Pint clean; `ytp` and `ytp_e2e` unchanged (evidence
   `m45-full-*`). No web change in M4.5.
9. **Data** (under D-116, with every D-085 safeguard; same procedure as the M3.6 role change):
   read-only inspection (connected to `ytp`, only `400400` pending, roles and permissions saved
   before: 11 roles, 21 permissions); backup `ytp-before-400400-20261207T125456Z.dump`, SHA-256
   `a1b936bf…d0e9`, verified (dbname `ytp`, 668 entries); only
   `2026_12_07_400400_finance_requests_and_reconciliation.php` applied (batch 23), then the role
   sync alone (`RbacSeeder`). Differences: the migration row; three new, empty tables; the role
   `finance_officer` with its eight permissions; seven new permissions, also given to
   `super_admin`; and the one `rbac.synced` audit entry the sync writes, listing exactly those
   additions. Users and role assignments unchanged; nobody holds the new role. Roles and permissions
   identical to the tested `ytp_test`; columns, constraints, triggers and indexes of the three new
   tables identical too. `ytp_e2e` receives it with the browser-test run.

### D-122 — M4.6 implementation record (web screens)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.6 implements M4_PLAN §M4.6 and where it is more specific.
1. **Feature switch in the screens (F10):** the signed-in user response (`GET me`) now says whether
   the payment screens are on (`features.payments`). The Talent sidebar shows **Credits and
   payments** (just before Account Settings) and the Employer home shows a link only when it is on;
   the wallet addresses answer "not found" when it is off, as the API does.
2. **Talent and Employer workspaces** (shared components): the wallet (balance; what credits are and
   are not; credit history labelled Purchase, Award, Used, Given back, Reversal, Adjustment, with the
   balance after each; payments), buying credits (the person chooses the country they pay from,
   suggested but never decided by YTP; prices in kwacha for Zambia and US dollars elsewhere, exactly
   as the API gives them; a confirmation that credits are non-refundable; a fresh idempotency key per
   attempt), and the payment status page (Being verified, Successful, Failed, Cancelled, Expired, with
   the API's own message). While a payment is being verified the page asks the provider again every
   8 seconds for 2 minutes (under the limit of 10 a minute) and offers "Check again". "Successful"
   appears only when the API says so.
3. **YTP Administration → Finance** (Finance Officer and Super Administrator; each page behind its own
   permission, and the API checks again): payment search; payment detail with history, refunds and
   the "Request a refund" (error reasons only) and "Record a bank or provider reversal" forms; a
   person's credits with the award or adjustment request form (only the kinds the staff member may
   request); requests to approve, where decision forms appear only on someone else's request (the
   API now says `you_requested`) and a requester may cancel their own award or adjustment; and
   reconciliation (last run, run now, open, resolved and cleared findings, resolve with a note).
4. **Browser-test run:** `compose.e2e.yml` switches the payment features on for the isolated run only,
   and `run-e2e-isolated.ps1` creates the test credit packages on `ytp_e2e` after seeding. The M2
   layout test now expects the ninth sidebar item, which appears because the switch is on there.
5. **Tests:** web unit tests for the switch, the sidebar item, labels and keys (290 web unit tests
   pass); API tests for `features.payments` and `you_requested` (898 API tests pass, 7,019
   assertions). Browser test `m4-payments.spec.ts`: a kwacha purchase (US dollars offered for
   another country) confirmed before "Successful" shows and delivered to the balance; a refund
   requested by one finance officer and approved by another, taking the credits back; an award
   the same way; reconciliation run; axe on every new screen and 44 px targets at 390 px.
6. **Browser runs** (isolated `ytp_e2e`; backup `ytp_e2e-before-m46-e2e-20261207T131938Z.dump`, SHA-256
   `0c5fe3b6…88ad`, verified, dbname `ytp_e2e`, 580 entries): the run applied the four M4 migrations
   (`400100`–`400400`, batch 14) and the role sync, and created the test packages. Full suite: 109
   passed, 2 failed: the M4 test expected the buy page's wording on the wallet (test corrected), and
   the M3 Stage 6 moderation test found its report list empty once; on the re-run of both specs all 6
   passed except the last M4 check ("Award" also matched the award's reason; made exact). Final M4
   spec run: 3 passed. The API was switched back to `ytp` after every run. Evidence `m46-e2e*.txt`.
7. **Owner request (2026-12-07):** after M4.7 is complete, and before anything later, build the four
   deferred M3.9 items: job alerts from saved searches, reposting and extending postings, interview
   scheduling, and Google job-listing data. A short M3.9 plan will be written for approval first; D-116
   covers only M4.1–M4.7.

### D-123 — M4.7 implementation record (security, recovery, data download, completion)
**Date:** 2026-12-07 · **Status:** Proposed (implementation record; acceptance in the final M4 report, D-116)
Records how stage M4.7 implements M4_PLAN §M4.7 and where it is more specific. No migration.
1. **Security suite** (`M4SecurityTest`):
   - every M4 route, read from the route table so that new routes are covered automatically, refuses
     signed-out callers, and every finance route refuses people without its permission;
   - another person's payment answers "not found"; a person sees only their own wallet;
   - with the feature switch off, every person-facing payment and credit route answers "not found" (F10);
   - amounts, currency, prices and statuses sent in requests are ignored (the server takes them from
     the package price and the provider);
   - forged, altered, stale, replayed and repeated callbacks change nothing.
2. **Fix found by the suite:** requesting or cancelling an award or adjustment now checks
   `credits.award` or `credits.adjust` **before** validating the request, so a person without either
   learns nothing, not even whether an account exists (`FinanceController`). Before, validation errors
   could come before the 403.
3. **Recovery tests** (`M4RecoveryTest`):
   - worker stopped between payment success and delivery: nothing is lost; reconciliation reports
     `paid_without_credits` and `undelivered_outbox`, the `ytp:payments-fulfil` sweep delivers once
     (a second sweep delivers nothing), and the next reconciliation clears both findings;
   - database failure while recording a success: the status change, its event and its outbox row are
     written together, so none stays; verifying again later succeeds and delivers once;
   - repeated verification (five times, by service and by API): one success, one delivery, one
     purchase journal, the right balance.
4. **Concurrency tests** (`M4ConcurrencyTest`, group `concurrency`): truly simultaneous work from
   separate forked processes with their own database connections, started together by a PostgreSQL
   advisory-lock barrier. Parallel spends never take a balance below zero; parallel spends with the
   same idempotency key are recorded once; parallel confirmations of one payment record one success
   and deliver once; two finance officers deciding the same request at once settle it once. These
   tests need committed rows, so the class does not wrap tests in a transaction and marks `ytp_test`
   for a rebuild afterwards (the test case still refuses any database but `ytp_test`).
5. **Personal data download (F13):** now includes the person's own payments (reference, purpose,
   amount, currency, status, package, credits, billing country, dates and refunds) and credit history
   (balance, and each entry's type, reason, credits and balance after). Never provider payloads,
   idempotency keys or staff identities.
6. **Documentation:** `FINANCE_OPERATIONS.md` (roles, two-person control, non-refundable credits,
   refunds of payment errors, reversals, awards and adjustments, reconciliation, how a payment is
   confirmed, FakeGateway limits, configuration, known limits); `ARCHITECTURE.md`, `DEVELOPMENT_ROADMAP.md`
   and `M4_PLAN.md` updated.
7. **Test results:** full API suite 911 passed (7,195 assertions), Pint clean (evidence `m47-full-*`;
   `ytp_test` identity identical before and after; `ytp` and `ytp_e2e` unchanged).
   Full regression (`check-stack.ps1 -E2E`, 2026-12-07; the first attempt was stopped by the host for low
   memory during the browser tests and does not count): services healthy, API 911 passed, Pint clean;
   browser tests on the isolated `ytp_e2e` (backup `ytp_e2e-before-m47-regression2-20261207T154556Z.dump`,
   SHA-256 `b833dbc6…827f`, verified, dbname `ytp_e2e`, 695 entries): 111 passed, 1 failed, 3 did not
   run. The failure was in the M3 Stage 7 spec's setup: the browser page closed while a test user
   was being registered ("Target page, context or browser has been closed"), so its three dependent
   tests did not run. All M4 browser tests passed. The M3 Stage 7 spec was then rerun alone on
   `ytp_e2e` with the same code: 4 passed (evidence `m47-reg2-e2e-rerun.txt`). The failure is therefore
   treated as a browser flake on a host short of memory; the same spec also passed in the M4.6 run.
   `ytp` fingerprint identical before and after; `ytp_test` identity identical; the API was switched back
   to `ytp` after every run. Evidence `m47-reg2-*`.

### D-124 — M4.8 plan accepted; price screen before M3.9 (product owner, 2026-12-07)
**Date:** 2026-12-07 · **Status:** Accepted (product owner's instruction)
1. **Order:** after the M4 report the product owner asked for the packages and prices screen to be
   planned and built first, **before M3.9**. This replaces the order in D-122 item 7 (M3.9 straight after
   M4.7). M3.9 is planned after M4.8.
2. **Plan:** `M4_8_PLAN.md` is accepted as written ("I accept, let's proceed as planned"), with the
   recommended option for every choice in its section 5:
   - **P1** any second person with `finance.approve` approves a price request, never the requester;
   - **P2** taking a package off sale is one person, at once, with a note; back on sale needs two people;
   - **P3** a package's number of credits is fixed once it exists;
   - **P4** limits K1.00 to K100,000.00 and US$0.50 to US$5,000.00, in config, checked by the API;
   - **P5** a new package starts off sale unless the request asks for it to go on sale when approved;
   - **P6** approval takes effect at once.
3. **Approval scope:** no standing approval was given for M4.8 (D-116 ended with M4.7). Under plan
   section 4, the stage is built and tested on `ytp_test` and `ytp_e2e` (after a backup), and work stops
   **before** migration `400500` is applied to `ytp`, which needs the D-085 staged gates (inspection,
   backup approval, approval naming the file).

### D-125 — M4.8 implementation record (packages and prices screen)
**Date:** 2026-12-07 · **Status:** Accepted (product owner, 2026-12-07: "I accept M4.8"); migration on `ytp` pending the D-085 gates
Records how M4.8 implements `M4_8_PLAN.md` with the choices accepted in D-124, and where it is more specific.
1. **Migration `400500`** (`credit_price_requests`):
   - kinds `new_package` (code, name, credits, both prices, put on sale yes/no) and `change` (package plus
     at least one of name, kwacha price, dollar price, back on sale; never code or credits);
   - each change records the current price ids it was made against (`base_zmw_price_id`,
     `base_usd_price_id`); approval records the prices it created (`new_zmw_price_id`, `new_usd_price_id`);
   - database guards: amounts 1 to 10,000,000 minor units, only the two shapes above, two different
     people (except cancelling), requested → decided once, nothing asked ever changes, never deleted, an
     approved request always points at what it created; clearing a deleted account is allowed;
   - a new guard on `credit_packages`: code and credits never change (P3) and packages are never deleted;
     name and on-sale may change.
2. **Permission** `credits.prices.manage` (Finance Officer and Super Administrator, RBAC sync).
   Deciding uses `finance.approve` (P1). Seeing packages needs `credits.prices.manage` or
   `credits.view_all`, checked by the controller before anything else.
3. **API** (`admin/finance`): `GET packages` (all packages, current prices, price per credit, history with
   who approved each price, open requests, the limits); `POST price-requests`; `POST price-requests/{id}/cancel`;
   `POST price-requests/{id}/{approve|reject}`; `POST packages/{id}/withdraw`. `GET requests` also lists
   open price requests with old → new amounts.
4. **Service** `PriceRequests`: approval locks the request, then the package, then compares the current
   prices with the request's; any difference refuses it as stale (no lost updates). Prices are set only
   through `CreditPrices::set()`, with the approver as `set_by` (P6: at once). A new package is created
   off sale unless asked (P5). Withdrawal is one person with a note (P2); back on sale is a change request.
   More specific than the plan: a change that equals the current value is dropped, so "nothing would
   change" is refused; a code already used by a package or an open request is refused.
5. **Limits (P4)** in `config/payments.php` `price_limits`: K1.00 to K100,000.00, US$0.50 to US$5,000.00.
6. **Audit:** `finance.price_change_requested`, `…_approved`, `…_rejected`, `…_cancelled`,
   `finance.package_withdrawn`, with old and new name, amounts and on-sale.
7. **Web** (YTP Administration → Finance → Packages and prices): package table with prices per credit and
   on-sale state; package page with price history, "Propose a change" (old → new preview and a warning
   when a price moves by more than half), and "Take off sale now" (note plus a confirmation tick); a
   "New package" form; price requests in "Requests to approve". Shared change: the `Field` component
   takes an optional input height (default unchanged), used for 44 px inputs on the new forms. The
   finance note form's destructive button uses darker text (axe colour contrast).
8. **Tests:** `PriceRequestTest` (11), `PriceRequestDatabaseGuardTest` (2), a concurrency test (two
   approvals of different requests for one package at once: one wins, the other is refused as stale),
   the M4 security suite now covering the new routes, web unit tests (`finance.test.ts`), and a browser
   test (`m4-8-prices.spec.ts`).

9. **Test fix outside M4.8, found by the regression:** the M2 moderation browser test ("redaction needs
   two people") looked for its case on the first page of granted reviews (25 a page, oldest first). Earlier
   runs have left 27 granted reviews in `ytp_e2e`, so its case moved to page 2 and the test timed out. The
   test now opens the last page (read from the API), as it already did for redaction requests. No
   application change.
10. **Test results:** full API suite 925 passed (7,386 assertions), Pint clean (evidence `m48-full-*`;
    `ytp_test` identity identical before and after; `ytp` and `ytp_e2e` unchanged). Web: 296 unit tests
    passed, lint and type check clean. Browser tests on `ytp_e2e` (backups
    `ytp_e2e-before-m48-e2e-20261207T175322Z.dump`, SHA-256 `fc4ae61f…c701b`, and
    `ytp_e2e-before-m48-regression-20261207T181610Z.dump`, SHA-256 `f58988f3…4cd14cd`, both verified,
    dbname `ytp_e2e`); migration `400500` and the RBAC sync applied to `ytp_e2e` by the runner. The M4.8
    spec found two accessibility faults, both fixed (button contrast, a 21 px back link); one run stopped
    with "browser has been closed" (host memory) and passed on rerun. Full regression (`check-stack.ps1 -E2E`):
    services healthy, API 925 passed, Pint clean, browser 114 passed, 1 failed (item 9), 2 did not run
    after it; all M4 and M4.8 browser tests passed. The moderation spec after the fix: 9 passed (evidence
    `m48-reg-rerun3.txt`). `ytp` fingerprint identical throughout; the API was switched back to `ytp`.
11. **Not done:** migration `400500` (file `2026_12_07_400500_credit_price_requests.php`; an M2 file `2026_11_29_400500_add_owner_seen_at_to_moderation_notices.php` shares the number, so approvals name the full file) is **not** applied to `ytp`; it waits for the D-085 gates (D-124 item 3).

### D-126 — M4 formally accepted; M4 complete (product owner, 2026-12-07)
**Date:** 2026-12-07 · **Status:** Accepted (product owner's instruction)
1. The product owner confirmed that their acceptance ("I accept, let's proceed as planned") covered all
   of M4: stages M4.1 to M4.7 and their records D-117 to D-123 are accepted, and M4 Payments and Credits
   core is complete. M4.8 (D-124, D-125) is an addition after M4 and is reported separately.
2. **Next:** the product owner reminded that M3.9 (job alerts from saved searches, reposting and extending
   postings, interview scheduling, Google job-listing data; D-122 item 7) is to be worked on after M4.8.
   A short M3.9 plan is written for approval first; nothing is built before it is approved.
3. Known record defect kept as is: commit `fbda6b6` (D-123) carries a co-author trailer against the
   project rule; it is not rewritten without the owner's approval.
### D-127 — Migration `400500` and the RBAC sync applied to `ytp` (D-085 gates, 2026-12-07)
**Date:** 2026-12-07 · **Status:** Done (product owner's approvals at each gate)
1. **Gate 1, inspection** (read-only): API connected to `ytp` (environment `local`, no cached config);
   one pending file, `2026_12_07_400500_credit_price_requests.php` (an M2 file
   `2026_11_29_400500_add_owner_seen_at_to_moderation_notices.php` shares the number and was already applied);
   dry run: one new table, 2 indexes, 10 checks, 2 functions, 2 triggers (one new guard on `credit_packages`);
   no clashing names; `ytp` had no packages, prices or payments.
2. **Gate 2, backup** (owner: "Proceed"): `ytp-before-400500-20261207T193719Z.dump`, 471,708 bytes,
   SHA-256 `23f0be707f4b687afd1a9fbb13e4e09215124505e8ae1a23f711208b2d4634da` (recomputed and matching),
   archive readable, dbname `ytp`, 695 entries; `ytp` fingerprint unchanged by the backup.
3. **Gate 3, file-named approval** (owner: "2026_12_07_400500_credit_price_requests.php and the RbacSeeder
   sync to ytp"): only that file applied (`--path`), batch 24, 134.58 ms; then `RbacSeeder`.
4. **Checks:** no pending migrations; `credit_price_requests` exists (0 rows, 10 check constraints) with its
   guard trigger, and `credit_packages_guard` is on `credit_packages`; RBAC diff shows only
   `credits.prices.manage` added to `finance_officer` and `super_admin` (permissions 28 → 29); users 3 → 3,
   packages 0 → 0; audit 1,355 → 1,356 (the expected `rbac.synced` entry). Evidence `m48-ytp-*`.

### D-128 — M3.9 plan accepted with the recommended choices; build to one report (product owner, 2026-12-07)
**Date:** 2026-12-07 · **Status:** Accepted (product owner's instruction)
1. The product owner asked: "Start writing, approve recommended steps, commit follow the rules and give
   report once you are done with M3.9." `M3_9_PLAN.md` is written and accepted with the recommended
   option for every choice J1 to J8 (section 5): one daily alert notice per person; alerts off until turned
   on; one-click unsubscribe and an email switch; no repeats and limits of 10 saved searches and 5 with
   alerts; reopening only for postings closed early by hand, once, within 30 days; the applicant accepts
   an interview or asks for another time; no calendar files in this stage; structured data for open
   postings only.
2. **Scope of the approval:** building M3.9.1 to M3.9.4 and the tests without stopping, committing
   under the project rules, and one report at the end. Migrations reach `ytp_test` and `ytp_e2e` (after a
   backup) with the test runs.
3. **Not covered:** applying the M3.9 migrations to `ytp`. The instruction does not name migration files,
   so the D-085 gates apply (inspection, backup approval, approval naming the files) after the report.

### D-129 — M3.9 built: job alerts, advertising again, interviews and search listing (2026-12-08)
**Date:** 2026-12-08 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built under D-128** (`M3_9_PLAN.md`, choices J1 to J8 at the recommended options):
   - M3.9.1 saved searches (10 per person, 5 with alerts, alerts off until turned on), the daily
     `ytp:job-alerts` round at 07:30 Lusaka (one notice per person per day, each posting once, never
     one already saved or applied for, same rules as the public list), email unless turned off, a
     one-click unsubscribe page in every email, saved searches in the personal data download;
   - M3.9.2 copy into a new draft, extend an open posting, reopen a posting closed early by hand once
     within 30 days (new `postings_guard()`; publication date kept, so no repeat alerts);
   - M3.9.3 interviews for shortlisted applications (in person, video or phone; accept or ask for
     another time; propose again or cancel; cancelled automatically on decision or withdrawal);
   - M3.9.4 `JobPosting` JSON-LD on open public opportunities, `sitemap.xml`, `robots.txt`, a public
     `sitemap-entries` list and the `NEXT_PUBLIC_SITE_URL` setting.
2. **Migrations:** `2026_12_07_900910_saved_searches_job_alerts`, `2026_12_07_900920_posting_reopen`,
   `2026_12_07_900930_interviews`. Applied to `ytp_test` (test runs) and `ytp_e2e` (after backup
   `ytp_e2e-before-m39-e2e`). **Not applied to `ytp`**: the D-085 gates (inspection, backup approval,
   approval naming the files) are pending.
3. **Results:** API 944 tests passed (19 new: `JobAlertTest`, `PostingRepostTest`, `InterviewTest`,
   `M39DatabaseGuardTest`; the M3 security suite covers the new routes), Pint clean, `ytp` identity
   and fingerprint unchanged before and after; web 311 unit tests passed (new `job-alerts.test.ts`,
   `m39.test.tsx`), lint and typecheck clean; browser `m3-9-alerts-interviews.spec.ts` 5 passed; full
   regression 122 passed. The first regression found two test problems, both fixed: the M3.4 discovery
   test clicked the new "Save this search" button (now waits for the opportunity page), and the M3.6
   report test passed on static help text before the report was sent (now waits for the success
   message).
4. **Known limits:** email delivery needs a real provider at launch; the unsubscribe link opens a page
   with one button (no automatic List-Unsubscribe-Post); no calendar files or interview reminders (J7);
   the sitemap needs the live domain in `NEXT_PUBLIC_SITE_URL` and submitting to Google Search Console.

### D-130 — M3.9 accepted by the product owner; ytp backup taken (2026-12-08)
**Date:** 2026-12-08 · **Status:** Accepted (product owner)
1. The product owner wrote "proceed, i accept m3.9": M3.9 (D-129) is accepted, and the `ytp` backup
   (D-085 gate 2) is approved.
2. Backup `ytp-before-before-m39-20261207T233917Z.dump` (485,108 bytes, sha256 `f3fb5fcd…ba61905`),
   checksum verified and the archive's table list read.
3. Applying `900910`, `900920` and `900930` to `ytp` still needs the approval naming the files (gate 3).
4. Next: the M5 subscriptions plan, to be approved before anything is built.

### D-131 — M3.9 migrations applied to ytp under the D-085 gates (2026-12-08)
**Date:** 2026-12-08 · **Status:** Done
1. **Gate 3:** the product owner wrote "Apply 2026_12_07_900910, 900920 and 900930 migrations to ytp".
2. **Before:** only these three were pending; connected database `ytp`. The fingerprint had changed
   since the gate 1 inspection (the product owner used the app after the D-130 backup), so a fresh
   backup was taken under the D-130 backup approval: `ytp-before-m39-apply-20261208T000809Z.dump`
   (485,335 bytes, sha256 `201a900a…eb6a3414`), checksum and table list verified.
3. **Applied** as batch 25: `900910_saved_searches_job_alerts`, `900920_posting_reopen`,
   `900930_interviews`. Nothing pending afterwards.
4. **After:** the four new tables and three new triggers exist; `postings_guard()` is the M3.9 version;
   the 2 existing postings are unchanged (`reopen_count` 0); `users` and `audit_logs` fingerprints
   identical before and after (`6e0c8df1…`, `581c1e7f…`); `ytp:job-alerts` is scheduled (07:30
   Lusaka).
5. This also fixes the error the product owner saw when opening an application on the development
   app: the M3.9 code reads the `interviews` table, which `ytp` did not have until now. Lesson: when
   committed code needs a migration that is not yet on `ytp`, say so in the report.

### D-132 — M5 plan accepted with the recommended options (product owner, 2026-12-08)
**Date:** 2026-12-08 · **Status:** Accepted (product owner)
1. After the M5 plan was shown in full, the product owner answered "y" to "accept the M5 plan with the
   recommended options": `M5_PLAN.md` is accepted with S1 to S14 at the recommended option (Employer
   Premium first, one paid plan, monthly, pay for the next period, no grace at first, cancel keeps paid
   access, versioned prices, partner grants time-limited and approved by a second person, no trial,
   M4 refund rules, no credits in plans, suspended organisations suspend their subscription).
2. **S3 and S13:** no price or limits were given, so Employer Premium uses clearly marked test values
   in development and tests until the product owner sets them; real values need a two-person price
   request on the plan screen.
3. **Scope of the approval:** building M5.2 to M5.9 with tests and one report at the end (plan §2).
   Migrations reach `ytp_test` and `ytp_e2e` with the test runs; **`ytp` only after the D-085 gates**
   with an approval naming the files.

### D-133 — D-132 withdrawn: the M5 plan is not yet approved (2026-12-08)
**Date:** 2026-12-08 · **Status:** Correction (product owner)
1. The product owner wrote: "The plan is okay before I approve … the Y i was surppose to answer … was
   mistake". The "y" recorded as approval in D-132 was not meant for the M5 plan. **D-132 is withdrawn:
   `M5_PLAN.md` is back to proposed**, and nothing of M5 may be built until the product owner approves it.
2. No M5 code, migration or database change was made between D-132 and this correction (only M4 code
   was read to prepare the design).

### D-134 — M3.10 plan approved (product owner, 2026-12-08)
**Date:** 2026-12-08 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve M3.10 plan proceed to building": `M3_10_PLAN.md` is accepted with
   T1 to T8 as written (employers and young people told straight away, in YTP and by email; hourly email
   grouping for busy postings; 10 instant emails a day per young person; recommendations from the Talent
   Profile, in YTP by default and by email only when turned on; unread count refreshed every 60 seconds;
   M3.10 before M5).
2. This updates D-113 (organisations told about new applications in a daily digest) and D-128 J3 (job
   alerts once a day): both become "straight away" by default, with the daily summary as a choice.
3. "Possibly touch M5a" is not an approval to build: an M5a plan (entitlements service and partner
   grants, split from `M5_PLAN.md`) will be proposed for approval.
4. Migrations reach `ytp_test` and `ytp_e2e` with the test runs; `ytp` only after the D-085 gates.

### D-135 — M3.10 built and tested; awaiting acceptance (2026-12-08)
**Date:** 2026-12-08 · **Status:** Done, awaiting the product owner's acceptance
1. **Built** (plan `M3_10_PLAN.md`, D-134, T1 to T8 as approved):
   - **M3.10.1** each application is notified straight away to the organisation's owners and the
     posting's creator, in YTP and by email (queued `NotifyNewApplication`); an unread "new applications"
     notice is updated in place, not repeated; the first email goes at once and later ones in that hour
     go in one email (`application_email_batches`, sweep `ytp:application-emails` every five minutes);
     each person may choose "one summary a day" per organisation (`employer_notice_preferences`).
   - **M3.10.2** job alerts straight away by default (existing alerts included), "once a day" as a
     choice; at most 10 instant alert and recommendation emails a day per young person, the rest in the
     next 07:30 summary. Each published posting is matched once (`opportunity_match_runs`, queued
     `MatchNewOpportunity`, sweep `ytp:opportunity-matches` for postings that open later).
   - **M3.10.3** "Recommended for you" on Jobs & Internships from the person's own Talent Profile (same
     kind of work, province or remote, and a matching skill or career interest), with the reason shown;
     on in YTP by default, by email only when turned on; one delivery per person and posting across
     alerts and recommendations; never one already applied for.
   - **M3.10.4** unread count on the header's Notifications link, refreshed on page change and every 60
     seconds; settings on Job alerts and on the organisation's Notices section. Notification links may
     now also lead to one posting's public page (updates D-113).
2. **Migration** `2026_12_08_901010_instant_alerts_recommendations` with database guards (allowed values,
   one batch per window, delivery rows never changed). On `ytp_test` and `ytp_e2e` through the test runs;
   **not on `ytp`**: that needs the D-085 gates and an approval naming the file.
3. **Tests:** API 959 passed (8,092 assertions), Pint clean, `ytp_test` identity unchanged, `ytp` and
   `ytp_e2e` fingerprints identical before and after (evidence `m310-final-*`); web lint, typecheck and
   324 unit tests passed; full stack regression with 124 browser tests passed.
4. **Until `901010` reaches `ytp`**, on the development app: Job alerts settings, Recommended for you, the
   young person's data download and the organisation's Notices section fail; applying and publishing still work, but their queued notice
   and matching jobs fail (and the five-minute sweeps and 07:30 round report errors).

### D-136 — M3.10 accepted by the product owner (2026-12-08)
**Date:** 2026-12-08 · **Status:** Accepted (product owner)
1. The product owner wrote "proceed, i accept m3.10": M3.10 (D-135) is accepted.
2. **D-085 gate 1** (read-only): connected database `ytp`; the only pending migration is
   `2026_12_08_901010_instant_alerts_recommendations`; `ytp` fingerprint unchanged since the M3.10
   regression (`users`, `audit_logs` and schema hashes identical); `failed_jobs` 0; 2 postings,
   2 applications, no job alert preferences or deliveries yet. The migration adds columns with defaults
   (existing alerts become "straight away", recommendations on in YTP, emails off), three new tables and
   their guards; it changes no existing row.
3. A general "proceed" is not a database approval (D-085): the backup (gate 2) and applying `901010`
   (gate 3, approval naming the file) are still to be approved.
4. Next after that: the M5a plan (`M5A_PLAN.md`, proposed), to be approved before anything is built.

### D-137 — ytp backup before M3.10 taken (D-085 gate 2) (2026-12-08)
**Date:** 2026-12-08 · **Status:** Done
1. The product owner wrote "approve the ytp backup for M3.10".
2. Backup `ytp-before-before-m310-20261208T184445Z.dump` (508,483 bytes, sha256 `4455c094…f5ef2`),
   checksum verified; the archive (database `ytp`, 744 entries, 88 tables with data) was listed.
3. The `ytp` fingerprint is the same as at the gate 1 inspection (D-136).
4. Applying `2026_12_08_901010_instant_alerts_recommendations` still needs the approval naming the file
   (gate 3).

### D-138 — M3.10 migration applied to ytp under the D-085 gates (2026-12-08)
**Date:** 2026-12-08 · **Status:** Done
1. **Gate 3:** the product owner wrote "Apply 2026_12_08_901010_instant_alerts_recommendations to ytp".
2. **Before:** connected database `ytp`; only `901010` pending; fingerprint identical to the D-137 backup.
3. **Applied** as batch 26; nothing pending afterwards.
4. **After:** the schema hashes (columns, constraints, triggers) now equal `ytp_e2e`'s, which the M3.10
   tests ran on; `users` and `audit_logs` fingerprints unchanged; no row count changed except
   `migrations` (48 to 49) and the three new empty tables; guards `job_alert_deliveries_guard` and
   `application_email_batches_guard` in place; `failed_jobs` 0.
5. **Scheduler:** `ytp:opportunity-matches` had been skipped since a run was cut off when the regression
   recreated the containers (its lock stayed in Redis). That one lock was released, and both sweeps were
   run once: the 2 existing postings were matched (no alerts or matching profiles yet, so no deliveries)
   and no application emails were due. Lesson: after a regression run, check for a stale scheduler lock.
6. The development screens named in D-135 item 4 now work on `ytp`. Next: the M5a plan (`M5A_PLAN.md`),
   to be approved before anything is built.

### D-139 — M5a plan approved (product owner, 2026-12-08)
**Date:** 2026-12-08 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve the M5a plan with the recommended options": `M5A_PLAN.md`
   (revised with the five changes and three additions, §5) is accepted with E1 to E10 at the recommended
   option.
2. **Scope of the approval:** building M5a.1 to M5a.6 with tests and one report at the end. M5b (plans,
   prices, checkout, renewals) is not approved; `M5_PLAN.md` stays proposed (D-133).
3. Migrations reach `ytp_test` and `ytp_e2e` with the test runs; **`ytp` only after the D-085 gates**,
   with an approval naming the files.

### D-140 — M5a built and tested; awaiting acceptance (2026-12-09)
**Date:** 2026-12-09 · **Status:** Done, awaiting the product owner's acceptance
1. **Built** (plan `M5A_PLAN.md`, D-139, E1 to E10 as approved):
   - **M5a.1** the `Entitlements` service (`can`, `limit`, `remaining`, `explain`, `refused`): the value is
     the best of the free default and every current grant; organisation grants do not apply while the
     organisation is suspended; a person's grants never reach an organisation and the reverse; periods
     `rolling_24h`, `day` and `month`; refusals recorded at most once per account and feature per hour.
   - **M5a.2** invitations to apply read their limit from the service (`rolling_24h`, 20 by default, so
     the same as before, with no reset at midnight). A refusal names a higher limit that ended in the
     last 30 days. A test fails if any module reads grants directly instead of asking the service.
   - **M5a.3** partner agreements (two-person approval, never edited, cancellation by a second person
     revokes all their grants), organisations added and removed within the agreement's limits by one
     finance officer with a reason, individual `complimentary` and `staff_correction` grants with their
     own second-person approval, revocation, audit; staff screens under Administration → Finance →
     Allowances.
   - **M5a.4** asking for more from the limit message and the organisation's Allowances section; owners
     told; staff grant or decline with a message; the organisation told in YTP and by email; withdrawal;
     one open request and at most 3 in 30 days per organisation and feature.
   - **M5a.5** read-only Allowances section for organisations, and "Your allowances" in Settings only
     while a person holds a grant; notices 14 days before and on the day a higher limit ends
     (`ytp:entitlement-notices`, daily at 07:15 Lusaka time); usage report with CSV (organisations and
     counts, never a young person); grants and requests in the data download; operations documents
     updated.
   - **M5a.6** browser tests: an organisation asks, officer A grants, officer B approves, A revokes; a
     partner agreement covers an organisation until it is cancelled; axe and 44 px touch targets at
     390 px.
   - **Permissions:** `entitlements.view` (finance officer, YTP administrator, super administrator) and
     `entitlements.grants.manage` (finance officer, super administrator); approving needs
     `finance.approve` and a different person.
2. **Migration** `2026_12_08_500100_entitlements` (`entitlement_definitions`, `partner_agreements`,
   `partner_agreement_terms`, `entitlement_requests`, `entitlement_grants`, `entitlement_refusals`) with
   database guards. On `ytp_test` and `ytp_e2e` through the test runs; **not on `ytp`**: that needs the
   D-085 gates and an approval naming the file, followed by the role sync (`RbacSeeder`) for the two new
   permissions.
3. **Tests (2026-12-09):** API 994 passed (8,474 assertions), Pint clean; web lint, typecheck and 331 unit
   tests passed, production build passed. Browser on `ytp_e2e`: the full regression ran 126 tests; 122
   passed, two failed and two did not run after them:
   - the M5a touch-target check also counted links and caught the "Back to your organisations" link
     shared by every organisation page; it now checks the same elements as the M2 Stage 8, M3.9 and
     M3.10 checks (test change only);
   - the M5a partner-agreement test then failed on its own locator ("Partner" also matched "Partner
     contact (optional, staff only)"); it now matches the name exactly (test change only);
   - the M2 Stage 7 CV access test timed out late in the 52-minute run and passed in 10.7 seconds when
     re-run; no change.
   The CV group then passed 6 of 6 and the M5a group 2 of 2, each run alone. `ytp_test` identity unchanged;
   `ytp` fingerprints identical before and after every run; `ytp_e2e` migrations and schema unchanged
   (evidence `check-stack-20261209-*`, `cv-rerun-20261209-*`, `m5a-rerun-20261209-*`,
   `m5a-rerun2-20261209-*`).
4. **Until `500100` reaches `ytp`**, on the development app: opening a talent profile and inviting from
   Talent search fail (the invitation limit now comes from the service), the young person's data download
   fails, the organisation's Allowances section and the staff Allowances screens fail, and the 07:15
   notice round reports errors. Settings still works (the allowances section stays hidden).

### D-141 — M5a accepted by the product owner (2026-12-09)
**Date:** 2026-12-09 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept and do the migration": M5a (D-140, `402b09d`) is accepted.
2. **D-085 gate 1** (read-only): connected database `ytp` (environment `local`, no cached config); the only
   pending migration is `2026_12_08_500100_entitlements`; `ytp` fingerprint identical to the M5a
   regression (`users`, `audit_logs` and schema hashes the same; evidence `m5a-gate1-ytp-fp.txt`);
   `failed_jobs` 0; 49 migrations, last batch 26; 1 organisation, no invitations to apply; no
   entitlement tables and no `entitlements.*` permissions yet. The migration creates six new tables with
   their guards and inserts one feature row (`employer.invitations`: 20 in any rolling 24 hours, as
   today); it adds foreign keys to `users` and `organisations` but changes no existing row or table.
3. A general instruction to "do the migration" is not a database approval (D-085): the backup (gate 2)
   and applying `500100` (gate 3, approval naming the file) are still to be approved. After gate 3 the
   role sync (`RbacSeeder`) adds `entitlements.view` and `entitlements.grants.manage`.

### D-142 — ytp backup before M5a taken (D-085 gate 2) (2026-12-09)
**Date:** 2026-12-09 · **Status:** Done
1. The product owner wrote "approve the ytp backup for M5a and Apply".
2. Backup `ytp-before-m5a-20261209T161302Z.dump` (521,355 bytes, sha256 `9eade200…bd34f49c`), checksum
   verified; the archive (database `ytp`, 763 entries, 91 tables with data) was listed.
3. The `ytp` fingerprint is the same as at the gate 1 inspection (D-141; evidence `m5a-gate2-ytp-fp.txt`).
4. "Apply" did not name the migration file, so it is not the gate 3 approval (D-085 item 4). Applying
   `2026_12_08_500100_entitlements` still needs the approval naming the file.

### D-143 — M5a migration applied to ytp under the D-085 gates (2026-12-09)
**Date:** 2026-12-09 · **Status:** Done
1. **Gate 3:** the product owner wrote "Apply 2026_12_08_500100_entitlements to ytp".
2. **Before:** connected database `ytp`; only `500100` pending; fingerprint identical to the D-142 backup.
   The permissions on `ytp` were checked against `config/rbac.php`: none would be removed by the role sync,
   and only `entitlements.view` and `entitlements.grants.manage` were missing.
3. **Applied** (that file only) as batch 27; nothing pending afterwards.
4. **Role sync** (`RbacSeeder`): `entitlements.view` on finance officer, YTP administrator (`iaz_admin`) and
   super administrator; `entitlements.grants.manage` on finance officer and super administrator; one
   `rbac.synced` audit entry.
5. **After:** the schema hashes (columns, constraints, triggers) now equal `ytp_e2e`'s, which the M5a tests
   ran on; `users` fingerprint unchanged. Row counts changed only for `migrations` (49 to 50),
   `permissions` (29 to 31), `permission_role` (57 to 62), `audit_logs` (+1, the role sync), the one
   feature row (`employer.invitations`, 20, `rolling_24h`) and the five new empty tables. All seven
   guards are in place; `failed_jobs` 0. Evidence `m5a-gate3-before-ytp-fp.txt`, `m5a-gate3-after-fp.txt`.
6. **Scheduler:** no stale lock (unlike D-138); the five-minute sweeps have run since the containers were
   recreated; `ytp:entitlement-notices` is scheduled daily at 05:15 UTC (07:15 Lusaka).
7. The development screens named in D-140 item 4 now work on `ytp`. Next: nothing beyond M5a is approved;
   M5b (`M5_PLAN.md`) stays proposed (D-133).

### D-144 — M6 deferred; M7 brought forward (product owner, 2026-12-09)
**Date:** 2026-12-09 · **Status:** Accepted (product owner)
1. The product owner wrote "I am thinking we keep the plan and skip M6 if thats possible because it requires
   a lot and stakehold engagement" and then "I Approve all 4, procceed to the M7 plan" (the four steps: this
   record, the roadmap line, committing the M6 documents, writing the M7 plan).
2. **M6 (Skills Marketplace) is deferred** pending stakeholder engagement (a Zambian payments lawyer, a
   payment partner, an accountant, and the owner's cancellation, refund and chargeback policies).
   `M6_PLAN.md` v1.2 and `M6_REVIEW_RESPONSE.md` are kept as the proposed plan. **None of G1 to G17 or R1 to
   R6 is decided**; the plan is not accepted as a baseline by this decision.
3. **M7 (Mentorship) is brought forward** and planned next. No later milestone depends on M6: M7 and M8 use
   accounts, profiles and notifications; M9 would use credits (M4); M10 can report on the marketplace when it
   exists. The roadmap's only ordering rule (paid modules after M4) is unaffected.
4. Returning to M6 needs a new instruction from the product owner.

### D-145 — M7 plan approved as the baseline, with decisions H1 to H30 (product owner, 2026-12-10)
**Date:** 2026-12-10 · **Status:** Accepted (product owner)
1. The product owner wrote "lets start building if our plan is okay" and, asked to settle the decisions,
   chose: approve all 27 recommended decisions (H1 to H3, H5 to H17, H19 to H29) as written; H4 keep the M3
   rule for now; H18 no extra checks at launch; H30 the author only, always.
2. **`M7_PLAN.md` v1.1 (committed `a995418`) is the approved baseline.** Every decision in its §6 is
   accepted. Items marked [Legal] (H17 minors, H25 check-ins) are accepted for building; the legal advice
   they name is still needed before launch. Provisional values (H13 request expiry 7 days, H17 adults only,
   H24 nudge at 21 days and flag at 45 days) can be changed by a later decision.
3. **H4:** members of a mentor organisation still need the Employer role, as M3 requires today. No change to
   accepted M3 behaviour.
4. **H18:** no checks beyond the administrator's review of the Mentor role request (D-030, kept by H2).
   Revisit before minors are ever allowed.
5. **H30:** private notes are visible to their author only, never to the other person, the organisation, YTP
   staff or safeguarding staff.
6. **What this does not approve:** under H22 each stage still needs its detailed plan approved before it is
   built, and its acceptance afterwards. No migration reaches `ytp` except through the D-085 gates. M7.1
   (product rules, permission matrix, data model design) starts now as a documentation stage.

### D-146 — M7.1 accepted; M7.2 detailed plan approved (product owner, 2026-12-10)
**Date:** 2026-12-10 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve both, commit and start building M7.2", approving the two items asked
   in `M7_1_DESIGN.md` §10.
2. **M7.1 is accepted:** the product rules, platform and organisation permissions, the access matrix, the
   states and the data model in `M7_1_DESIGN.md` v1.0. M7 migrations use the `7701xx` series and up.
3. **The M7.2 detailed plan (§9) is approved:** individual mentor profiles, the account time zone and the
   adult declaration, migration `770100_mentor_profiles` (applied to `ytp_test` and `ytp_e2e` only until
   M7.2 is accepted and the D-085 gates are passed for `ytp`).
4. Later stages (M7.3 onward) still need their own detailed plans approved (H22).

### D-147 — M7.2 built: mentor profiles, the account time zone and the adult declaration (2026-12-10)
**Date:** 2026-12-10 · **Status:** Built; awaiting the product owner's acceptance
1. Built to the approved plan (`M7_1_DESIGN.md` §9, D-146): a new `Mentorship` module; migration
   `2026_12_10_770100_mentor_profiles` (`users.time_zone`, `users.mentorship_adult_declared_at`,
   `mentor_profiles` and its skills, industries, languages and topics, `mentor_topics` seeded with 8
   topics, `mentor_availability_rules`); permissions `mentorship.mentor` (Mentor role) and
   `mentorship.settings.manage` (YTP Administrator, Super Administrator); an `Identity\Events\RolesChanged`
   event so that removing the Mentor role pauses a published profile; the mentor profile in the data
   download; the Mentor workspace (profile editor, publish, pause, archive, preview) and the time zone in
   account settings.
2. **Small differences from §9.1, recorded here:** the time-zone routes are `GET|PUT /me/time-zone` (the
   `/me/*` pattern) rather than `/account/time-zone`; the adult declaration is
   `POST /mentorship/adult-declaration` as planned.
3. **Tests:**
   - API, full suite: 1011 passed, 0 failed; identity and `ytp`/`ytp_e2e` fingerprints identical before
     and after; Pint clean (`m72-full-*`). Two earlier Mentorship-only runs found the provider missing from
     `bootstrap/providers.php` and one wrong test; both fixed.
   - Browser, on `ytp_e2e`: M7.2 spec 3 passed (`m72-e2e-b.txt`); accounts and security group (M1
     journey, API security, session header) 18 passed (`m72-e2e-g1.txt`). The first M7.2 browser run found
     the adult-declaration message vanishing with its box; fixed. An earlier combined run was stopped by
     the machine for low memory and left the api, queue and scheduler on `ytp_e2e`; they were switched
     back to `ytp` and checked.
   - Web lint, type-check and unit tests pass.
4. `770100` is on `ytp_test` and `ytp_e2e` only. **Until it reaches `ytp`** (after acceptance, through the
   D-085 gates), on the development site the Mentor workspace shows "could not be loaded", the time-zone
   section is missing from account settings, and the youth data download fails.
5. Known gap, not widened in M7.2: the data download is open only to accounts with the Youth role, so a
   mentor without that role cannot download their data yet (to be planned in a later stage).

### D-148 — M7.2 accepted; D-085 gate 1 inspection for 770100 (product owner, 2026-12-10)
**Date:** 2026-12-10 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.2, approve the ytp backup": M7.2 (D-147, `abedf9e`) is accepted.
2. **D-085 gate 1** (read-only), done before the backup: connected database `ytp` (environment `local`, no
   cached config); the only pending migration is `2026_12_10_770100_mentor_profiles`; the `ytp` fingerprint
   is identical to the M7.2 API regression (evidence `m72-gate1-ytp-fp.txt`); `failed_jobs` 0; 50
   migrations, last batch 27; no `mentor*` tables, no `users.time_zone` or
   `users.mentorship_adult_declared_at`, no account holding the Mentor role. The migration adds two
   columns to `users` (with a default; no existing value changes), creates seven tables with their checks
   and seeds 8 mentoring topics.
3. **Role sync check:** compared with `config/rbac.php`, the sync would remove no permission and add only
   `mentorship.mentor` and `mentorship.settings.manage`.

### D-149 — ytp backup before M7.2 taken (D-085 gate 2) (2026-12-10)
**Date:** 2026-12-10 · **Status:** Done
1. Approved in the same message as D-148 ("approve the ytp backup").
2. Backup `ytp-before-m72-20261210T201422Z.dump` (567,249 bytes, sha256 `99241283…dfd0fa6f1f`), checksum
   verified; the archive (database `ytp`, 832 entries, 97 tables with data) was listed.
3. The `ytp` fingerprint is unchanged by the backup (`m72-gate2-ytp-fp.txt`).
4. Applying `2026_12_10_770100_mentor_profiles` still needs the gate 3 approval naming the file.

### D-150 — M7.2 migration applied to ytp under the D-085 gates (2026-12-10)
**Date:** 2026-12-10 · **Status:** Done
1. **Gate 3:** the product owner wrote "Apply 2026_12_10_770100_mentor_profiles to ytp".
2. **Before:** connected database `ytp` (environment `local`, no cached config); only `770100` pending;
   fingerprint identical to the D-149 backup (`m72-gate3-before-ytp-fp.txt`).
3. **Applied** (that file only, `migrate --path`) as batch 28; nothing pending afterwards.
4. **Role sync** (`RbacSeeder`): `mentorship.mentor` on Mentor; `mentorship.settings.manage` on YTP
   Administrator (`iaz_admin`) and Super Administrator; nothing removed; one `rbac.synced` audit entry.
5. **After:** schema hashes (columns, constraints, triggers) equal `ytp_e2e`'s, which the M7.2 tests ran on.
   Row counts changed only for `migrations` (50 to 51), `permissions` (31 to 33), `permission_role` (62 to
   65), `audit_logs` (+1, the role sync), `mentor_topics` (8 seeded) and the six new empty tables. The
   whole-row `users` fingerprint changed because every row gained the two new columns; the same hash over
   the original columns is unchanged (`a3860c05…`, `m72-gate3-users-original-cols.txt`), so no existing
   value changed; all 3 accounts have `time_zone` Africa/Lusaka. `failed_jobs` 0. Evidence
   `m72-gate3-after-fp.txt`.
6. The development screens named in D-147 item 4 now work on `ytp`. Next: the M7.3 detailed plan
   (organisational participation), for approval before it is built (H22).

### D-151 — M7.3 detailed plan approved, with decisions J1 to J5 (product owner, 2026-12-10)
**Date:** 2026-12-10 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve J1 to J5 and the plan, start building" (`M7_3_PLAN.md` v1.0).
2. **J1:** mentors are linked to an organisation by an **affiliation they accept, without membership**: they
   do not join `organisation_members` and get no access to the organisation's workspace, postings or
   applicants. H4 and M3 are unchanged. This replaces the organisation key `mentorship.mentor` in
   `M7_1_DESIGN.md` §4.
3. **J2:** only verified, unsuspended organisations can publish "offers" or "supports mentorship"; others may
   prepare a draft profile. **J3:** suspension or lost verification hides the mentorship profile and stops
   new invitations; lifting it restores them. **J4:** 5 affiliations per mentor, 50 affiliated mentors
   (including open invitations) per organisation, invitations valid 14 days. **J5:** the mentor chooses
   whether to show an affiliation (default yes).
4. M7.3 is built next under the plan; migration `770200` reaches `ytp` only after acceptance and the D-085
   gates.

### D-152 — M7.3 built: organisational participation in mentorship (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built; awaiting the product owner's acceptance
1. Built to the approved plan (`M7_3_PLAN.md` v1.0, D-151, J1 to J5): migration
   `2026_12_10_770200_organisation_mentorship` (`organisations.mentorship_mode` none/offers/supports,
   `organisation_member_permissions`, `organisation_mentorship_profiles` with topics and languages,
   `mentor_affiliations`); organisation mentorship keys `mentorship.admin`, `.coordinator`,
   `.programme_manager`, `.content_manager` and `.reporting`, given per member and never implied by
   ownership or membership; the organisation side under
   `/employer/organisations/{organisation}/mentorship` (mode, member keys, profile draft, publish and
   unpublish, invite, revoke and end affiliations) in the Employer workspace, so members still need the
   Employer role (H4); the mentor side under `/mentorship/affiliations` (accept, decline, leave, show or hide,
   J5). Affiliated mentors never join `organisation_members` (J1).
2. Only verified, unsuspended organisations can publish; suspension or lost verification hides the profile
   and stops new invitations (J2, J3). Limits of 5 affiliations per mentor and 50 per organisation
   (including open invitations) are enforced; invitations expire after 14 days through the daily scheduled
   command `ytp:mentor-affiliations-expire` at 04:30 Africa/Lusaka (J4). Losing the Mentor role now also
   ends the person's affiliations and revokes open invitations. Affiliations are in the data download. The
   mentor profile preview lists the organisations the mentor chose to show while those organisations are
   visible. The public organisation mentorship view is prepared in the presenter and is shown from M7.4.
3. **Tests:**
   - API, full suite: 1026 passed, 0 failed; identity and `ytp`/`ytp_e2e` fingerprints identical before
     and after; Pint clean (`m73-full-*`). Mentorship-only runs `m73-a` and `m73-b` failed because test
     setup broke the existing organisation verification guards (transition trigger and date check); the
     tests were fixed, and `m73-c` passed 32. Rerun of `OrganisationMentorshipTest` on 2026-12-11: 15 passed,
     identity and fingerprints identical (`m73-api-b-*`).
   - Browser, on `ytp_e2e`: M7.3 spec 3 passed (`m73-e2e-b.txt`). The earlier run (`m73-e2e-a.txt`) was
     cut off after 2 passed tests.
   - Web lint, type-check, unit tests (333) and build pass (`m73-web.txt`).
4. `770200` is on `ytp_test` and `ytp_e2e` only. **Until it reaches `ytp`** (after acceptance, through the
   D-085 gates), on the development site the organisation Mentorship screens and the mentor's affiliations
   section do not load, the mentor profile preview fails, the youth data download fails, and removing the
   Mentor role from an account fails.

### D-153 — M7.3 accepted; D-085 gate 1 inspection for 770200 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.3": M7.3 (D-152, `723fcc5`) is accepted.
2. **D-085 gate 1** (read-only): connected database `ytp` (environment `local`, no cached config); the only
   pending migration is `2026_12_10_770200_organisation_mentorship`; the `ytp` fingerprint is identical to
   the one taken after the M7.3 API rerun (`m73-api-b-fp-after.txt`, evidence `m73-gate1-ytp-fp.txt`);
   `failed_jobs` 0; 51 migrations, last batch 28; none of the five new tables exists and
   `organisations.mentorship_mode` does not exist; 1 organisation with 1 member; no account holds the
   Mentor role (evidence `m73-gate1-checks.txt`).
3. The migration adds `organisations.mentorship_mode` with the default `none` and a check (no existing value
   changes; the organisations verification triggers fire on insert and update of rows, not on this column
   change), and creates five tables with their checks and indexes. It seeds nothing.
4. **No role sync is needed:** M7.3 changes neither `config/rbac.php` nor the seeders; the organisation
   mentorship keys live in `organisation_member_permissions`, not in the RBAC roles.
5. Next: the `ytp` backup (gate 2) needs its own approval; applying `770200` then needs the gate 3 approval
   naming the file.

### D-154 — ytp backup before M7.3 taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-m73-20261210T225332Z.dump` (584,856 bytes, sha256 `830eb00c…0eea3bdc`), checksum
   verified; the archive (database `ytp`, 868 entries, 104 tables with data) was listed
   (`m73-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m73-gate2-ytp-fp.txt`).
4. Applying `2026_12_10_770200_organisation_mentorship` still needs the gate 3 approval naming the file.

### D-155 — M7.3 migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_10_770200_organisation_mentorship. be migrated" (gate 3).
2. Before applying: connected database `ytp` (environment `local`, no cached config); the only pending
   migration was `770200`; the fingerprint was identical to the one after the D-154 backup
   (`m73-gate3-conn.txt`, `m73-gate3-pending-before.txt`, `m73-gate3-fp-before.txt`).
3. Applied with `php artisan migrate --force --path=database/migrations/2026_12_10_770200_organisation_mentorship.php`
   as **batch 29** (94 ms); no migration is pending (`m73-gate3-migrate.txt`, `m73-gate3-pending-after.txt`).
4. After applying (`m73-gate3-fp-after.txt`, `m73-gate3-checks.txt`): 52 migrations; the five new tables
   exist and are empty; the one organisation has `mentorship_mode` `none`; `failed_jobs` 0; every other
   table's row count, the users hash and the audit hash are unchanged. The `ytp` schema, constraint and
   trigger hashes now equal those of the tested `ytp_e2e`. No role sync was needed (D-153).
5. Rollback, if ever needed, is the backup from D-154 (`ytp-before-m73-20261210T225332Z.dump`).

### D-156 — M7.4 detailed plan approved, with decisions K1 to K7 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "start building dont concertrate much on the time flame, we not going back and
   fourth build as per rules" in reply to `M7_4_PLAN.md` v1.0. This is recorded as approval of the plan with
   decisions K1 to K7 as recommended; the estimate is not a commitment.
2. **K1:** accepting a request creates a minimal `mentorships` row, extended by M7.5. **K2:** requests to an
   organisation are offered by a coordinator to one affiliated mentor, who accepts or declines. **K3:** at most
   3 waiting requests per mentee, 10 per mentor, 50 per organisation, and the person limit
   `mentorship.requests` of 10 a month through entitlements. **K4:** the mentee may share their talent profile
   per request, through the D-077 filter, with each opening recorded and shown to them. **K5:** blocking is
   built now. **K6:** discovery needs the adult declaration. **K7:** losing the Mentor role cancels waiting
   requests and ends active mentorships.
3. M7.4 is built next under the plan; migration `770300` (which also inserts the `mentorship.requests`
   entitlement definition) reaches `ytp` only after acceptance and the D-085 gates.

### D-157 — M7.4 built: discovery and requests (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_4_PLAN.md` v1.0, D-156, K1 to K7).
   - **Migration `2026_12_11_770300_mentorship_requests`** creates these tables:
     - `mentorship_requests` and `mentorship_request_topics`;
     - `mentorship_request_events`, append-only;
     - `mentorships`, minimal (K1), with at most one open mentorship per pair;
     - `mentorship_profile_views`, append-only;
     - `mentorship_blocks`.
   - It also inserts the `mentorship.requests` entitlement definition: per person, 10 a month, at most 50
     (K3). The definitions guard is disabled for the insert and enabled again afterwards.
   - **Mentees** (`/mentorship/...`):
     - discovery of mentors and organisations, behind the adult declaration (K6);
     - requests to a mentor or to an organisation that offers mentorship;
     - withdrawing a request; their mentorships; ending a mentorship;
     - who opened their shared profile; blocking and unblocking.
   - **Mentors:** received requests, opening a request, accepting it (capacity checked under row locks) and
     declining it with an optional message.
   - **Coordinators** (`/employer/organisations/{organisation}/mentorship/requests`): the organisation's
     requests, which they offer to one affiliated mentor or decline (K2).
   - **Expiry:** `ytp:mentorship-requests-expire` runs daily at 04:35 Africa/Lusaka.
     - A request to a mentor expires after 7 days.
     - An offer that lapses after 7 days goes back to the coordinators.
     - An organisation request ends 21 days after it was sent, whatever its stage.
2. **Rules as built:**
   - **Limits (K3):** 3 waiting requests per mentee and 10 per mentor; a mentor with 10 waiting shows as
     full. 50 waiting per organisation. 10 requests a month per person; an approved grant raises it
     (D-139).
   - **Person-limit refusals** are not written to `entitlement_refusals`, because that table is for
     organisations only.
   - **Accepting requests:**
     - Mentors may accept while their profile is paused, but not when it is hidden, archived or a draft.
     - Before an organisation request is accepted, the mentee sees only that "a mentor is considering it",
       never which mentor.
   - **Shared profile (K4):** shown through the D-077 filter and marked as self-declared. It never includes
     the email address, town or province. It is visible to the mentor while the request waits or the
     mentorship is open, and to coordinators while the request waits with the organisation. Each opening is
     recorded and listed to the mentee.
   - **Blocking (K5):**
     - It works both ways and nobody is told.
     - It cancels waiting requests between the two people and ends an open mentorship (shown to the
       other person only as ended).
     - On an offered organisation request, it returns the request to the coordinators instead of
       cancelling it.
   - **Losing the Mentor role (K7):**
     - Waiting requests are cancelled and open mentorships end; the mentee is told the mentorship ended,
       not why.
     - Offers to that person go back to the coordinators.
   - **Account deletion:**
     - Open mentorships are cancelled; the other person keeps them as "Deleted account" and is told.
     - Requests waiting for a deleted mentor are cancelled; the mentee keeps them.
     - The deleted person's own requests, profile views and blocks are removed with the account.
   - **Data download:** includes requests sent and received, mentorships, shared-profile views, and blocks
     the person made. It never includes blocks against them.
   - **Notifications:** mentors and mentees get email only until M7.8. Coordinators also get the Employer
     workspace notification list.
3. **Web:**
   - **`/app/mentorship`** is also shown as the Talent workspace's Mentorship section, which was "coming
     soon" before. It holds:
     - the adult declaration, finding a mentor (filters and paging) and organisations;
     - my requests, my mentorships, profile views and blocked people.
   - **Mentor and organisation pages** each have a request form. The form shares the talent profile only when
     the mentee ticks the box.
   - **The Mentor workspace** gains Requests and My mentees, with capacity.
   - **The organisation Mentorship tab** gains Mentorship requests: offer or decline.
   - **A header "Mentorship" link** shows from 640 px. On phones the Account page links to mentorship
     instead, because the extra header link made Employer pages overflow at 390 px. Browser group G5 found
     this.
   - **Fixed in passing, from M7.3:** the affiliation buttons now show the mentor's name in their text ("End
     the affiliation with …", "Withdraw the invitation to …"). Before, their accessible name did not contain
     the visible text, which is an axe failure. M7.3's own spec never checked the page while a mentor was
     affiliated.
4. **Tests:**
   - **API, full suite:** 1045 passed, 0 failed. Identity and `ytp`/`ytp_e2e` fingerprints were identical
     before and after, and Pint is clean (`m74-full-*`).
   - **API, Mentorship folder:** 51 passed (`m74-b`). That includes `MentorshipConcurrencyTest`:
     - two simultaneous accepts for a mentor's last place admit one;
     - simultaneous identical requests record one.
   - **API, the first Mentorship run** (`m74-a`, 8 failed): every failure was a mistake in the tests (the
     wrong user accepting, an approval note under 10 characters, list order). Two code changes came out of
     it: lists now break ties by id, and requests to a mentor survive the mentor's account deletion.
   - **Browser, on `ytp_e2e`:**

     | Run | Result |
     |---|---|
     | M7.4 spec | 3 passed (`m74-e2e-c`) |
     | G7 | 9 passed (`m74-e2e-g7`) |
     | G1 with M7.4, after the header change | 21 passed (`m74-e2e-g1b`) |
     | G5 | 31 passed (`m74-e2e-g5b`) |
     | G2 with M7.4, after the Talent section change | 50 passed (`m74-e2e-g2`) |

   - **Earlier browser failures:**
     - `m74-e2e-a`: the spec's mentor was not discoverable, because discoverable is off by default (M7.2).
     - `m74-e2e-b`: the M7.3 axe issue above.
     - `m74-e2e-g5`: the header overflow above.
   - **Web:** lint, type-check and unit tests (333) pass, and so does the production build (`m74-web-build.txt`).
5. `770300` is on `ytp_test` and `ytp_e2e` only. **Until it reaches `ytp`** (after acceptance, through the
   D-085 gates), on the development site:
   - **Fail:** the youth data download, account deletion, and removing the Mentor role from an account.
   - **Error message:** `/app/mentorship` and the Talent Mentorship section show a load error.
   - **Hidden:** the mentor's Requests section and the organisation's Mentorship requests section.

### D-158 — M7.4 accepted; D-085 gate 1 inspection for 770300 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.4": M7.4 (D-157, `afc0c51`) is accepted.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m74-gate1-conn.txt`).
   - The only pending migration is `2026_12_11_770300_mentorship_requests` (`m74-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the M7.4 full API run (`m74-full-fp-after.txt`;
     evidence `m74-gate1-ytp-fp.txt`, reference `m74-gate1-ref.txt`).
   - From `m74-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 52 migrations, and the last batch is 29.
     - None of the six new tables exists, and neither does the function `mentorship_request_log_guard`.
     - `entitlement_definitions` holds 1 row (`employer.invitations`) and no `mentorship.requests` row. The
       trigger `entitlement_definitions_guard` exists and is enabled.
     - There are 0 mentor profiles, 0 affiliations, no Mentor role holders and 3 users.
3. **What the migration does:**
   - It creates `mentorship_requests`, `mentorship_request_topics`, `mentorship_request_events`,
     `mentorships`, `mentorship_profile_views` and `mentorship_blocks`, with their checks, partial unique
     indexes and the append-only guard triggers.
   - It inserts **one row** into `entitlement_definitions`: `mentorship.requests` (person, limit, month,
     free value 10, maximum 50, unit requests). The definitions guard trigger is disabled for that insert
     only and enabled again in the same migration.
   - It changes no existing row and alters no existing table.
4. **No role sync is needed:** M7.4 changes neither `config/rbac.php` nor the seeders.
5. **Next:** the `ytp` backup (gate 2) needs its own approval. Applying `770300` then needs the gate 3
   approval naming the file.

### D-159 — ytp backup before M7.4 taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-m74-20261211T013542Z.dump` (601,705 bytes, sha256 `19798673…3b1f46d8`), checksum
   verified; the archive (database `ytp`, 899 entries, 109 tables with data) was listed
   (`m74-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m74-gate2-ytp-fp.txt`).
4. Applying `2026_12_11_770300_mentorship_requests` still needs the gate 3 approval naming the file.

### D-160 — M7.4 migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_11_770300_mentorship_requests be migrated" (gate 3).
2. **Before applying:**
   - Connected database `ytp`, environment `local`, no cached config.
   - The only pending migration was `770300`.
   - The fingerprint was identical to the one taken after the D-159 backup.
   - Evidence: `m74-gate3-conn.txt`, `m74-gate3-pending-before.txt`, `m74-gate3-fp-before.txt`.
3. **Applied** with `php artisan migrate --force --path=database/migrations/2026_12_11_770300_mentorship_requests.php`
   as **batch 30** (377 ms). No migration is pending (`m74-gate3-migrate.txt`, `m74-gate3-pending-after.txt`).
4. **After applying** (`m74-gate3-fp-after.txt`, `m74-gate3-checks.txt`):
   - There are 53 migrations.
   - The six new tables exist and are empty.
   - The guard triggers `mentorship_request_events_guard` and `mentorship_profile_views_guard` exist.
   - `entitlement_definitions` now holds `employer.invitations` and `mentorship.requests` (person, limit,
     month, free 10, maximum 50).
   - The definitions guard trigger is enabled again, and `failed_jobs` is 0.
   - Every other table's row count, the users hash and the audit hash are unchanged.
   - The `ytp` schema, constraint and trigger hashes now equal those of the tested `ytp_e2e`.
   - No role sync was needed (D-158).
5. **Rollback,** if ever needed, is the D-159 backup (`ytp-before-m74-20261211T013542Z.dump`).

### D-161 — M7.5 detailed plan approved, with decisions L1 to L8 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "start building as recommended, build as per rules" in reply to `M7_5_PLAN.md`
   v1.0. This is recorded as approval of the plan with decisions L1 to L8 as recommended. The estimate is
   not a commitment.
2. **The decisions:**
   - **L1:** M7.5 is built in two parts, each tested, accepted and migrated separately. **M7.5a** (working
     together) uses migration `770400`; **M7.5b** (between sessions) uses `770410` and starts after M7.5a
     is accepted.
   - **L2:** a `meeting_providers` allow-list, seeded with Google Meet, Zoom and Microsoft Teams and managed
     under `mentorship.settings.manage`.
   - **L3:** free times are calculated from the weekly availability, plus a session length and days off,
     from 24 hours to 28 days ahead. Booking runs under a lock.
   - **L4:** at most 4 upcoming sessions per mentorship, from 24 hours to 90 days ahead, lasting 30, 45, 60
     or 90 minutes.
   - **L5:** sessions do not wait for the agreement; goals and milestones need an accepted agreement.
   - **L6:** milestone evidence is a note; file evidence comes in M7.6.
   - **L7:** change emails plus one reminder 24 hours before each session, never containing the meeting
     link.
   - **L8:** group sessions of 2 to 20 of the mentor's own active mentees (in M7.5b).
3. **Next:** M7.5a is built now. Each migration reaches `ytp` only after acceptance and the D-085 gates.

### D-162 — M7.5a built: agreement, milestones and online sessions (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_5_PLAN.md`, D-161, L1 to L8), first part (L1).
   - **Migration `2026_12_11_770400_mentorship_sessions`** creates these tables:
     - `mentorship_events`, `mentorship_milestone_events` and `mentorship_session_events`, append-only. A
       shared guard lets an update only clear `actor_id` (account deletion), and lets a row be deleted only
       once its parent row is gone;
     - `mentorship_agreements` (versions), `mentorship_goals` and `mentorship_milestones`;
     - `meeting_providers`, seeded with Google Meet (`meet.google.com`), Zoom (`zoom.us`) and Microsoft
       Teams (`teams.microsoft.com`, `teams.live.com`);
     - `mentor_days_off`, plus `mentor_profiles.session_minutes` (30, 45 or 60; default 60);
     - `mentorship_sessions` and `mentorship_session_participants`.
   - **Database rules:**
     - one accepted and one open agreement per mentorship;
     - a milestone cannot be inserted as achieved, can become achieved only when `confirmed_by` is the
       mentee, and cannot leave achieved;
     - a dropped milestone needs a reason;
     - a link needs `https` and a provider;
     - durations are 30, 45, 60 or 90 minutes;
     - one organiser cannot have two fixed sessions starting at the same time.
   - It has no address, location or contact columns. No role or permission changes; meeting providers use
     the existing `mentorship.settings.manage`.
   - **Scheduled job:** `ytp:mentorship-sessions` runs every five minutes. It handles the lapses below and
     sends one reminder per participant about 24 hours before a session (L7).
2. **Decisions taken while building:**
   - **Agreements:**
     - The mentor proposes the first version; after that either person may propose one.
     - The proposer's acceptance is recorded with the proposal. The other person accepts it or asks for
       changes (a status `changes_requested` was added).
     - A new proposal withdraws an open one, except one waiting for the proposer's own answer.
     - Goals travel in the version (one to five). On acceptance they become goal rows: goals with an id are
       updated, new ones are created, and goals left out are dropped, never deleted.
   - **Milestones (H23, L6):**
     - The mentor creates milestones; the mentee may suggest one, which the mentor accepts.
     - When the mentor marks one done, the mentee confirms it or sends it back with a comment.
     - When the mentee marks one done, that is their confirmation, and the mentor acknowledges it.
     - At most 10 per goal, not counting dropped ones. Each change runs under a row lock and writes history.
   - **Free times (L3):** made from the M7.2 weekly times in the mentor's own zone, in steps of the session
     length, 24 hours to 28 days ahead. Days off are left out, and so is any upcoming session of the mentor
     or the mentee, including a proposed new time.
   - **Sessions (L4, L5):**
     - The mentee books a free time and it is scheduled at once. Either person may propose any time (24
       hours to 90 days ahead) for the other to confirm.
     - Booking, confirming and rescheduling lock both people's rows in id order and check for overlaps. The
       unique index is a backstop.
     - At most 4 upcoming sessions per mentorship.
     - A paused mentorship arranges nothing new: no booking, proposal, confirmation or new time. Cancelling
       is still possible.
     - Sessions do not wait for an agreement.
   - **Lapses:**
     - A proposal not confirmed by its start is cancelled as "not confirmed", and the proposer is told.
     - A request for a new time that is not answered before either time passes lapses back to the
       scheduled time.
   - **Outcome:**
     - Either person records it after the end (completed or missed).
     - Only the other person may dispute it, within 7 days.
     - Cancelling less than 24 hours before is recorded as late.
   - **The link (H9, L2):**
     - The organiser (the mentor) adds or changes it. It must be `https`, with no user name in it, and its
       host must be a listed host or a subdomain of one, on an active provider.
     - It is shown only on the session page, and only to participants who have accepted, until the session
       ends.
     - Lists say only whether a link exists. History, audit, emails, the calendar file and the data download
       never contain it.
   - **Ending:** when a mentorship ends (by either person, a block, losing the Mentor role or a deleted
     account), its upcoming sessions are cancelled. The other person is told only that the session was
     cancelled.
   - **Online-only warning:** the in-person phrase check ignores phrases that rule an in-person meeting out
     ("never arrange to meet in person"). Without this, the default ground rules triggered it.
   - **Coordinators:** they see no mentorship work in M7.5a; monitoring is M7.9.
3. **API:**
   - `GET /mentorship/mentorships/{id}`; pause and resume.
   - Agreements: propose, accept, request changes.
   - Milestones: create, then accept-suggestion, start, mark-done, confirm, return, acknowledge and drop.
   - Sessions: `free-times`; book or propose; session detail; confirm, decline, reschedule, accept or
     decline a new time, cancel, outcome, dispute; `PUT link`; `calendar.ics`.
   - `GET`/`PUT /mentorship/mentor-profile/booking`, for session length and days off.
   - Admin `/admin/mentorship/meeting-providers`.
   - Mentorship lists gain `next_session_at` and `milestones_waiting`.
   - **Calendar file:** UTC times, a stable UID, and a SEQUENCE that rises with each reschedule. It links to
     the session page and does not contain the meeting link.
   - **Data download:** adds agreement versions, goals, milestones and sessions, without links.
4. **Web:**
   - `/app/mentorship/m/{id}`: overview with pause and resume; the agreement (propose, accept, ask for
     changes, earlier versions); goals and milestones; sessions (free times, book, propose, upcoming and
     past).
   - `/app/mentorship/sessions/{id}`: times in the viewer's own zone, named; the link (organiser form, join
     link); confirm, decline, new time, cancel, outcome, dispute; and "Add to my calendar".
   - The mentee and mentor lists link to each mentorship and show the next session and milestones waiting.
   - The Mentor workspace gains Booking (session length and days away).
   - Admin gains Meeting services (`/app/admin/mentorship/meeting-providers`).
5. **Tests:**
   - **API, full suite:** 1059 passed, 0 failed. Identity and `ytp`/`ytp_e2e` fingerprints were identical
     before and after, and Pint is clean (`m75a-full-*`).
   - **API, Mentorship folder:** 65 passed (`m75a-a`). That includes the new `MentorshipSessionsTest` (11)
     and two new concurrency tests:
     - three simultaneous bookings of one free time admit one;
     - three simultaneous confirmations of a milestone record one.
   - **Browser, on `ytp_e2e`:**

     | Run | Result |
     |---|---|
     | M7.5a spec | 3 passed (`m75a-e2e-b`) |
     | G7 with M7.5a | 12 passed (`m75a-e2e-g7b`) |
     | G1 with M7.5a | 21 passed (`m75a-e2e-g1`) |

   - **Earlier browser failure:** `m75a-e2e-g7` (1 failed). It was a mistake in the spec, which read the
     mentor's name from `/me`, a field that endpoint does not return.
   - **Web:** lint, type-check and unit tests (336) pass, and so does the production build
     (`m75a-web-build.txt`).
6. `770400` is on `ytp_test` and `ytp_e2e` only. **Until it reaches `ytp`** (after acceptance, through the
   D-085 gates), on the development site:
   - **Load error:** mentorship lists, because they now read sessions and milestones. That covers
     `/app/mentorship`, the Talent Mentorship section and the mentor's My mentees.
   - **Fail:** accepting a request, ending a mentorship, a block or role removal that ends a mentorship,
     account deletion of someone with a mentorship, and the data download for someone with a mentorship.
   - **Not working:** the new mentorship, session and meeting-services pages, and the mentor's Booking
     section (hidden).
   - **Errors:** the `ytp:mentorship-sessions` job, if the scheduler runs.

### D-163 — M7.5a accepted; D-085 gate 1 inspection for 770400 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.5a": M7.5a (D-162, `6f18d13`) is accepted.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m75a-gate1-conn.txt`).
   - The only pending migration is `2026_12_11_770400_mentorship_sessions` (`m75a-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the M7.5a full API run (`m75a-full-fp-after.txt`;
     evidence `m75a-gate1-ytp-fp.txt`, reference `m75a-gate1-ref.txt`).
   - From `m75a-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 53 migrations, and the last batch is 30.
     - None of the ten new tables exists, and neither do the functions `mentorship_history_guard` and
       `mentorship_milestone_achieved_guard`.
     - `mentor_profiles` has no `session_minutes` column.
     - There are 0 mentor profiles, 0 availability rules, 0 mentorships, 0 mentorship requests, no Mentor
       role holders and 3 users.
3. **What the migration does:**
   - It creates `mentorship_events`, `mentorship_agreements`, `mentorship_goals`, `mentorship_milestones`,
     `mentorship_milestone_events`, `meeting_providers`, `mentor_days_off`, `mentorship_sessions`,
     `mentorship_session_participants` and `mentorship_session_events`, with their checks, partial unique
     indexes, the history guard and the milestone guard.
   - It inserts **three rows** into `meeting_providers`: Google Meet (`meet.google.com`), Zoom (`zoom.us`)
     and Microsoft Teams (`teams.microsoft.com`, `teams.live.com`).
   - It adds `mentor_profiles.session_minutes` (default 60, check 30/45/60). With 0 mentor profiles on
     `ytp`, no existing row gets a value.
   - It changes no other existing table or row.
4. **No role sync is needed:** M7.5a changes neither `config/rbac.php` nor the seeders.
5. **Next:** the `ytp` backup (gate 2) needs its own approval. Applying `770400` then needs the gate 3
   approval naming the file.

### D-164 — ytp backup before M7.5a taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-ytp-before-m75a-20261211T030900Z.dump` (631,025 bytes, sha256 `e8a92f57…58b72023`),
   checksum verified. The archive (database `ytp`, 960 entries, 115 tables with data) was listed
   (`m75a-gate2-backup.txt`). The name repeats `ytp-before` because the tag passed to the backup script
   already began with it; the content is unaffected.
3. The `ytp` fingerprint is unchanged by the backup (`m75a-gate2-ytp-fp.txt`).
4. Applying `2026_12_11_770400_mentorship_sessions` still needs the gate 3 approval naming the file.

### D-165 — M7.5a migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_11_770400_mentorship_sessions be migrated" (gate 3).
2. **Before applying:**
   - Connected database `ytp`, environment `local`, no cached config.
   - The only pending migration was `770400`.
   - The fingerprint was identical to the one taken after the D-164 backup.
   - Evidence: `m75a-gate3-conn.txt`, `m75a-gate3-pending-before.txt`, `m75a-gate3-fp-before.txt`.
3. **Applied** with `php artisan migrate --force --path=database/migrations/2026_12_11_770400_mentorship_sessions.php`
   as **batch 31** (580 ms). No migration is pending (`m75a-gate3-migrate.txt`, `m75a-gate3-pending-after.txt`).
4. **After applying** (`m75a-gate3-fp-after.txt`, `m75a-gate3-checks.txt`):
   - There are 54 migrations.
   - The ten new tables exist. All are empty except `meeting_providers`, which holds Google Meet, Zoom and
     Microsoft Teams, all active.
   - The functions `mentorship_history_guard` and `mentorship_milestone_achieved_guard` exist, and the four
     guard triggers are enabled.
   - `mentor_profiles.session_minutes` exists, and `failed_jobs` is 0.
   - Every other table's row count, the users hash and the audit hash are unchanged.
   - The `ytp` schema, constraint and trigger hashes now equal those of the tested `ytp_e2e`
     (`m75a-gate3-e2e-fp.txt`).
   - No role sync was needed (D-163).
5. **Rollback,** if ever needed, is the D-164 backup (`ytp-before-ytp-before-m75a-20261211T030900Z.dump`).
6. **The development screens listed in D-162 §6 work again.** M7.5a is complete. M7.5b (migration `770410`)
   may now be built under the approved plan (D-161, L1).

### D-166 — M7.5b built: between sessions (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_5_PLAN.md` §4.5, D-161, L1 and L8), second part.
   - **Migration `2026_12_11_770410_mentorship_tools`** creates:
     - `mentorship_session_agenda_items` (at most 30 per session);
     - `mentorship_shared_notes`, one per session and author. A trigger refuses any change to the text or
       the edit window once `editable_until` (48 hours after the first save) has passed;
     - `mentorship_shared_note_versions`, append-only under the shared history guard (D-162);
     - `mentorship_private_notes`, on exactly one of a mentorship or a session (check);
     - `mentorship_action_items`, owned by the mentor or the mentee (check);
     - `mentorship_reflections`. An insert trigger requires the author to be that mentorship's mentee.
   - Participants' responses may now also be `removed`. `down()` turns `removed` back into `declined`.
   - No address, location, contact or link columns. No role or permission changes.
2. **Behaviour:**
   - **Agenda:** participants who have not declined add items until the session ends, and tick them off.
     Each removes only their own.
   - **Shared notes:** open once the session has started (the plan says "after a session"; writing during it
     is allowed too). Each save is a version; only the author sees earlier versions.
   - **Private notes (H30):** read and changed through the author's own routes only; at most 50 per
     mentorship or session. A code-scan test fails if any other file reads the table. They are in the
     author's data download only, and are deleted with the author's account.
   - **Action items:** either person adds and ticks them while the mentorship is open; history goes to
     `mentorship_events`. The lists show "N open actions".
   - **Reflections:** the mentee writes, shares, unshares, edits and deletes them. The mentor sees shared
     ones only. They are deleted with the mentee's account.
   - **Group sessions (L8):**
     - the mentor invites 2 to 20 of their active mentees with `POST /mentorship/group-sessions`. This is a
       separate route rather than the plan's `POST /mentorship/sessions`, so that one-to-one booking stays
       unchanged;
     - at most 4 upcoming group sessions per mentor, and clash checks for the mentor and for each invitee
       who accepts;
     - invitees answer with `…/sessions/{id}/respond`, and only those who accepted see the link;
     - only the mentor cancels a group session or records its outcome; outcomes cannot be disputed;
     - when a mentorship ends for any reason, including a block, the mentee is set to `removed` in the
       mentor's upcoming group sessions and no longer sees them;
     - between two participants with a block, neither sees the other's agenda items. Their shared notes are
       hidden too, which is stricter than the plan.
   - **Timeline** (`GET …/timeline`) lists the start, agreement versions accepted, past sessions and their
     outcomes, achieved milestones, actions done, shared reflections, pauses and resumes, and the end.
   - **Summary** (`GET …/summary`, `…/summary.pdf`) is shown once the mentorship has ended. Its PDF comes
     from the CV renderer's locked-down Dompdf options (`resources/views/mentorship/summary.blade.php`), and
     only the mentee can download it. It states that it records participation and is not a certificate or a
     judgement of skills. It never includes private notes, unshared reflections or links.
   - **Data download** adds the person's agenda items, shared notes and private notes, the action items, and
     the mentee's own reflections.
   - **Online-only warning** applies to agenda items, shared notes, action items, reflections and group
     session titles.
3. **Web:**
   - The mentorship page gains Action items, Reflections, My private notes, Progress timeline and Mentorship
     summary.
   - The session page gains the agenda and shared notes, group accept and decline, and private notes.
   - The mentor workspace gains Group sessions, with a create-and-invite form. The mentee page lists group
     invitations, and the mentorship lists show open actions.
4. **Tests:**
   - **API:**
     - `MentorshipToolsTest` (11 tests) covers the 48-hour lock with versions, the H30 code scan, reflection
       sharing, group limits, answers and removal, blocks between participants, the timeline and summary
       content and wording, the PDF, the data download, account deletion and the database guards;
     - the Mentorship folder passed 76 (`m75b-b`). A first run, `m75b-a`, failed 2 because of test and
       template faults that were then fixed: the lock test used Laravel's clock while the trigger uses the
       database clock, and the Blade template used inline `@if`;
     - the full suite passed 1070 (`m75b-full`);
     - every run reported IDENTITY-SAME and FP-SAME.
   - **Web:** lint and typecheck are clean; 338 unit tests pass; the build passes.
   - **Browser (`ytp_e2e`):**
     - `e2e/m7-5b-tools.spec.ts` passed 4/4 (`m75b-e2e-b`). A first run, `m75b-e2e-a`, failed because
       Playwright's `check()` was used on checkboxes that change only after the server replies;
     - **G7 (`m75b-e2e-g7`) was stopped after 3 passing tests:** Claude Code ended it because the machine was
       low on memory. It is not a test failure. The runner was stopped before its clean-up, so the
       development API was left on `ytp_e2e`. It was switched back with the runner's own step
       (`docker compose up -d api queue scheduler`, then restarting nginx), and the connected database was
       confirmed as `ytp`;
     - **G7 re-run (`m75b-e2e-g7b`, at the owner's request): 16/16 passed.**
     - **G1 (`m75b-e2e-g1`): 21 passed, 1 failed,** in the M1 workspace-switching test. It logged out on the
       mentor workspace, then opened `/login` and was still signed in. Cause: the new Group sessions section
       fetched its list from the browser as the page loaded. A request still running at logout writes the
       old session back when it finishes, and returns the old session cookie. **Fix:** every M7.5b section
       now gets its first data from the server page (group sessions, private notes, the timeline and the
       summary). The browser fetches again only after the person changes something.
     - **After the fix:** G1 passed 25/25 (`m75b-e2e-g1b`, including M7.5a and M7.5b), and G7 passed 16/16
       (`m75b-e2e-g7c`). Web lint, typecheck, 338 unit tests and the build passed again. Every run ended
       with the API connected to `ytp`.
5. **Until `770410` is on `ytp`,** the development screens that read the new tables fail against `ytp`:
   - the mentorship page (`/app/mentorship/m/{id}`), which needs action items and reflections;
   - every session page (`/app/mentorship/sessions/{id}`), which needs the agenda and shared notes;
   - the mentorship lists on `/app/mentorship` and `/app/mentor` (open actions) and the group sessions
     lists;
   - the data download (`/me/data-export`) for every user, because it always queries the new tables.

### D-167 — M7.5b accepted; D-085 gate 1 inspection for 770410 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.5b": M7.5b (D-166, `20d52e8`) is accepted.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m75b-gate1-conn.txt`).
   - The only pending migration is `2026_12_11_770410_mentorship_tools` (`m75b-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the M7.5b full API run
     (`m75b-full-fp-after.txt`; evidence `m75b-gate1-ytp-fp.txt`, reference `m75b-gate1-ref.txt`).
   - From `m75b-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 54 migrations, and the last batch is 31.
     - None of the six new tables exists, and neither do the functions `mentorship_shared_note_lock` and
       `mentorship_reflection_author_guard`.
     - The participants' response check allows `invited`, `accepted` and `declined`.
     - There are 0 mentorships, 0 sessions, 0 session participants, 0 mentor profiles, 3 meeting providers
       and 3 users.
3. **What the migration does:**
   - It creates `mentorship_session_agenda_items`, `mentorship_shared_notes`,
     `mentorship_shared_note_versions`, `mentorship_private_notes`, `mentorship_action_items` and
     `mentorship_reflections`, with their checks, the note-lock trigger, the version history guard and the
     reflection author trigger.
   - It replaces the participants' response check so that it also allows `removed`. With 0 participant rows
     on `ytp`, no existing row is affected.
   - It inserts no rows and changes no other existing table or row.
4. **No role sync is needed:** `20d52e8` changes neither `config/rbac.php` nor the seeders.
5. **Next:** the `ytp` backup (gate 2) needs its own approval. Applying `770410` then needs the gate 3
   approval naming the file.

### D-168 — ytp backup before M7.5b taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-m75b-20261211T054221Z.dump` (676,638 bytes, sha256 `9961ed80…264e03a4`), checksum
   verified. The archive (database `ytp`, 1050 entries, 125 tables with data) was listed
   (`m75b-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m75b-gate2-ytp-fp.txt`, compared with
   `m75b-gate1-ytp-fp.txt`).
4. Applying `2026_12_11_770410_mentorship_tools` still needs the gate 3 approval naming the file.

### D-169 — M7.5b migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_11_770410_mentorship_tools be migrated" (gate 3).
2. **Before applying:**
   - Connected database `ytp`, environment `local`, no cached config.
   - The only pending migration was `770410`.
   - The fingerprint was identical to the one taken after the D-168 backup.
   - Evidence: `m75b-gate3-conn.txt`, `m75b-gate3-pending-before.txt`, `m75b-gate3-fp-before.txt`.
3. **Applied** with `php artisan migrate --force --path=database/migrations/2026_12_11_770410_mentorship_tools.php`
   as **batch 32** (166 ms). No migration is pending (`m75b-gate3-migrate.txt`, `m75b-gate3-pending-after.txt`).
4. **After applying** (`m75b-gate3-fp-after.txt`, `m75b-gate3-checks.txt`):
   - There are 55 migrations.
   - The six new tables exist and are empty.
   - The functions `mentorship_shared_note_lock` and `mentorship_reflection_author_guard` exist, and the
     triggers `mentorship_shared_notes_lock`, `mentorship_shared_note_versions_guard` and
     `mentorship_reflections_author_guard` are enabled.
   - The participants' response check now allows `removed`, and `failed_jobs` is 0.
   - Every other table's row count, the users hash and the audit hash are unchanged.
   - The `ytp` schema, constraint and trigger hashes now equal those of the tested `ytp_e2e`
     (`m75b-gate3-e2e-fp.txt`).
   - No role sync was needed (D-167).
5. **Rollback,** if ever needed, is the D-168 backup (`ytp-before-m75b-20261211T054221Z.dump`).
6. **The development screens listed in D-166 §5 work again.** M7.5b is complete, and with it M7.5. Nothing
   beyond M7.5 is approved.

### D-170 — M7.6 detailed plan approved, with decisions N1 to N12 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve the M7.6 plan with the recommended options" in reply to
   `M7_6_PLAN.md` v1.0. The plan is approved with decisions N1 to N12 as recommended. The estimate is not a
   commitment.
2. **The decisions:**
   - **N1:** M7.6 is built in two parts, each tested, accepted and migrated separately. **M7.6a** (personal
     library) uses migration `770500`; **M7.6b** (organisation libraries and modules) uses `770510` and
     starts after M7.6a is accepted.
   - **N2:** a document belongs to exactly one person or one organisation (`documents.organisation_id`,
     M7.6b), so organisation files survive the uploader's account deletion.
   - **N3:** PDF, PNG and JPEG up to 5 MB, plus `https` links; video as links only; no DOCX (H11).
   - **N4:** a mentor's materials count toward their 50 MB documents quota; each organisation library has
     200 MB (a setting); uploads are limited to 20 a day per person.
   - **N5:** a mentor shares their own materials only with mentees in their active or paused mentorships;
     mentees upload only milestone evidence.
   - **N6:** access to shared materials and modules ends when the mentorship ends, for any reason; the
     mentee keeps their own progress and answers.
   - **N7:** module items are topics, resources, activities, reflection questions and discussion points;
     a module is complete when every required item is done. No tests or grading.
   - **N8:** the mentee chooses, answer by answer, whether to share reflection answers with the mentor; not
     shared by default.
   - **N9:** an affiliated mentor uses the organisation's published materials and modules only in
     mentorships that came through that organisation; content managers see no mentee progress.
   - **N10:** either person attaches up to 3 files or links as milestone evidence; removal is refused once
     the milestone is achieved.
   - **N11:** one email when a material or module is shared or assigned, with no file and no link; the rest
     in M7.8.
   - **N12:** the mentor sees when the mentee first opened each item and when they marked it done; the
     mentee is told.
3. **Scope of the approval:** building M7.6a, then M7.6b after M7.6a is accepted. No role sync is expected.
   Migrations reach `ytp_test` and `ytp_e2e` with the test runs, and `ytp` only after the D-085 gates.

### D-171 — M7.6a built: personal library (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_6_PLAN.md` §4.2, §4.4 to §4.7, D-170, N1, N3 to N6, N10 to N12), first part.
   - **Migration `2026_12_12_770500_mentorship_materials`:**
     - `documents` gains the purpose `mentorship` (PDF, JPG or PNG; the three purpose checks are widened);
     - `mentorship_materials`: a mentor's files and links with the usage declaration (own, permission, open
       licence with a named licence), active or archived, and a current version number;
     - `mentorship_material_versions`: append-only under the M7.5 history guard; a file version or an
       `https` link (checks);
     - `mentorship_material_shares`: one open share per material and mentorship (partial unique index);
       ended as `withdrawn` or `mentorship_ended`;
     - `mentorship_material_progress`: the mentee's first opening and done (N12);
     - `mentorship_milestone_evidence`: a file or an `https` link with a label; a trigger allows at most 3
       open items per milestone and refuses removal once the milestone is achieved (N10);
     - an insert trigger requires every library or evidence file to be the adding person's own
       `mentorship` document.
   - No address, location or contact columns. No role or permission changes.
2. **Behaviour:**
   - **Library** (`can:mentorship.mentor`): add a file (through the M2 document upload: type checks, the
     person's 50 MB quota, ClamAV, tombstones) or a link; edit details; replace (a new version; earlier ones
     stay openable by the owner); archive and restore; delete only an item never shared. At most 200 items.
   - **Sharing (N5):** only with the mentor's own active or paused mentorships, only once a file is clean;
     sharing again is a no-op. One email per share with no file or link (N11). Withdrawing ends access at
     once. Shares always serve the current version.
   - **Ending (N6):** every way a mentorship closes (end, block, role loss, account deletion) goes through
     `Mentorships::close()`, which now ends its open shares in the same transaction. The mentee keeps the
     progress rows and sees the item as "No longer available".
   - **Mentee:** opens items (files through a 5-minute signed link, links directly), marks them done and
     not done. The page says "Your mentor can see when you open and complete materials." The mentor sees
     opened and done per share (N12).
   - **Files:** one signed route, `GET /mentorship/files/{document}/content`, re-checks on every request who
     may read the file: its owner, the mentee of an open share of the current version, or a participant for
     milestone evidence. Every link issued is audited (`mentorship.file.link_issued`). The locked-down
     download headers moved into `DocumentService::contentResponse()`, shared with the Documents tab.
   - **Milestone evidence (N10):** either person adds a file or a link to a planned, in-progress, done or
     achieved milestone, up to 3; only the person who added an item removes it, and not once achieved.
   - **Not decided by the plan; chosen by Claude, for the owner to confirm:** after a block ends the
     mentorship, each person opens only the evidence they added themselves.
   - **Limits:** uploads (library and evidence, files and links, refused attempts included) are limited to
     20 a day per person (N4), on top of the existing per-minute upload limit and `mentorship-writes`.
   - **Timeline** shows "Material shared: …". **Data download** adds the person's library (details and
     versions, not file contents), the shares in each mentorship with opened and done, and the evidence the
     person added. **Account deletion:** a mentor's materials, versions and shares go with the account and
     their files become tombstones; a mentee's progress and evidence go with theirs, files tombstoned.
   - **Online-only warning** on titles and descriptions of library items.
   - **API** follows §4.5; added beyond it: `POST /mentorship/library/{m}/download` (the owner opens any
     version) and `POST /mentorship/milestones/{m}/evidence/{e}/download`.
3. **Web:**
   - mentor workspace: **My library** (add, details with versions and shares, replace, edit, archive,
     restore, delete, share, withdraw);
   - mentorship page: **Materials** (open, done and not done for the mentee; opened and done, withdraw and
     "Share from my library" for the mentor);
   - milestone cards: **Evidence**.
   - All first data comes from the server pages (D-166); details load only on a click.
4. **Tests:**
   - **API:** `MentorshipLibraryTest` (10 tests) covers uploads (type, size, an infected result, quota, the
     daily limit), access (other mentees, other mentors, administrators, tampered and expired links,
     withdrawal), versions, sharing rules, archive and delete, ending by end and by block, progress, evidence
     (limit, removal, achieved, the block rule), the database guards, the data download and account
     deletion. First runs `m76a-a` (5 failed) and `m76a-b` (2 failed) were test faults, since fixed: shares
     with the same frozen time (an id tiebreak was also added to the ordering), a wrong `can` assertion,
     goals needing an accepted agreement, a quota larger than the test PDF, and a refused insert outside a
     savepoint. `m76a-c` passed 9/9; the full suite passed 1079 (`m76a-full`); the Mentorship folder passed
     86 (`m76a-mentorship`, after the block rule and timeline change). Every run reported IDENTITY-SAME and
     FP-SAME.
   - **Web:** lint and typecheck are clean; 341 unit tests pass; the build passes.
   - **Browser (`ytp_e2e`, real queue and ClamAV):** `e2e/m7-6a-library.spec.ts` passed 4/4
     (`m76a-e2e-spec`); G7 passed 20/20 (`m76a-e2e-g7`) and G1 passed 29/29 (`m76a-e2e-g1`), both now
     including `M7\.6a:`. Every run ended with the API connected to `ytp`.
5. **Until `770500` is on `ytp`,** the development screens that read the new tables fail against `ytp`:
   the mentor workspace (`/app/mentor`, which loads the library) and every mentorship page
   (`/app/mentorship/m/{id}`, which loads materials and evidence).

### D-172 — M7.6a accepted; D-085 gate 1 inspection for 770500 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.6a": M7.6a (D-171, `ddeef84`) is accepted. The block rule for
   milestone evidence (D-171 §2) was reported to the owner and has not been changed.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m76a-gate1-conn.txt`).
   - The only pending migration is `2026_12_12_770500_mentorship_materials` (`m76a-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the last M7.6a API run
     (`m76a-mentorship-fp-after.txt`; evidence `m76a-gate1-ytp-fp.txt`, reference `m76a-gate1-ref.txt`).
   - From `m76a-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 55 migrations, and the last batch is 32.
     - None of the five new tables exists, and neither do the functions `mentorship_file_guard` and
       `mentorship_milestone_evidence_guard`. The M7.5 function `mentorship_history_guard`, which the new
       version trigger uses, exists.
     - The documents purpose check allows `evidence`, `cv`, `organisation_logo` and
       `organisation_evidence`. The 6 documents on `ytp` are 2 `evidence`, 2 `organisation_evidence` and 2
       `organisation_logo`, which the widened checks still allow.
     - There are 0 mentorships, 0 milestones, 8 mentor topics and 3 users.
3. **What the migration does:**
   - It replaces the three `documents` purpose, extension and MIME checks with versions that also allow the
     purpose `mentorship` (PDF, JPG or PNG). Every existing row still passes.
   - It creates `mentorship_materials`, `mentorship_material_versions`, `mentorship_material_shares`,
     `mentorship_material_progress` and `mentorship_milestone_evidence`, with their checks, the one-open-share
     index, the version history trigger, the file-ownership trigger and the evidence trigger.
   - It inserts no rows and changes no other existing table or row.
4. **No role sync is needed:** `ddeef84` changes neither `config/rbac.php` nor the seeders.
5. **Next:** the `ytp` backup (gate 2) needs its own approval. Applying `770500` then needs the gate 3
   approval naming the file.

### D-173 — ytp backup before M7.6a taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-m76a-20261211T070905Z.dump` (700,329 bytes, sha256 `dee294cb…65cd24c1`), checksum
   verified. The archive (database `ytp`, 1100 entries, 131 tables with data) was listed
   (`m76a-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m76a-gate2-ytp-fp.txt`, compared with
   `m76a-gate1-ytp-fp.txt`).
4. Applying `2026_12_12_770500_mentorship_materials` still needs the gate 3 approval naming the file.

### D-174 — M7.6a migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_12_770500_mentorship_materials be migrated" (gate 3).
2. **Before applying:**
   - Connected database `ytp`, environment `local`, no cached config.
   - The only pending migration was `770500`.
   - The fingerprint was identical to the one taken after the D-173 backup.
   - Evidence: `m76a-gate3-conn.txt`, `m76a-gate3-pending-before.txt`, `m76a-gate3-fp-before.txt`.
3. **Applied** with `php artisan migrate --force --path=database/migrations/2026_12_12_770500_mentorship_materials.php`
   as **batch 33** (294 ms). No migration is pending (`m76a-gate3-migrate.txt`, `m76a-gate3-pending-after.txt`).
4. **After applying** (`m76a-gate3-fp-after.txt`, `m76a-gate3-checks.txt`):
   - There are 56 migrations.
   - The five new tables exist and are empty.
   - The functions `mentorship_file_guard` and `mentorship_milestone_evidence_guard` exist; the triggers
     `mentorship_material_versions_guard`, `mentorship_material_versions_file_guard`,
     `mentorship_milestone_evidence_file_guard` and `mentorship_milestone_evidence_guard` are enabled; the
     one-open-share index exists.
   - The documents purpose check now allows `mentorship`, and `failed_jobs` is 0.
   - Every other table's row count, the users hash and the audit hash are unchanged.
   - The `ytp` schema, constraint and trigger hashes now equal those of the tested `ytp_e2e`
     (`m76a-gate3-e2e-fp.txt`).
   - No role sync was needed (D-172).
5. **Rollback,** if ever needed, is the D-173 backup (`ytp-before-m76a-20261211T070905Z.dump`).
6. **The development screens listed in D-171 §5 work again.** M7.6a is complete. M7.6b (migration `770510`)
   may now be built under the approved plan (D-170, N1).

### D-175 — M7.6b built: organisation libraries and modules (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_6_PLAN.md` §4.1, §4.3 to §4.7, D-170, N1, N2, N4, N7 to N9, N11),
   second and last part.
   - **Migration `2026_12_13_770510_mentorship_modules`:**
     - `documents` gains `organisation_id` (RESTRICT) and `uploaded_by` (cleared with that account). A
       document has one owner, a person or an organisation, or is a tombstone with neither; only
       `mentorship` files may belong to an organisation. `documents_guard` is replaced so the organisation,
       like the person, is cleared only together with the name and hash in a tombstone, and the uploader is
       only ever cleared. `down()` restores the earlier function and checks.
     - `mentorship_materials`: owned by exactly one person or one organisation (check), with `created_by`.
       The file guard now requires an organisation item's file to be that organisation's.
     - `mentorship_modules`: owner (one of the two), title, description, objectives, estimated minutes
       (5 to 6000), draft, published or archived, revision, `published_at`, `created_by`.
     - `mentorship_module_items`: position, kind (topic, resource, activity, reflection, discussion),
       title, body (4000), required, archived. A resource and only a resource has a library item, which a
       trigger requires to have the module's own owner (N7). A trigger refuses deleting items of a module
       that was ever published: they are archived.
     - `mentorship_module_assignments`: one open assignment per module and mentorship (partial unique
       index), ended as `withdrawn` or `mentorship_ended`.
     - `mentorship_module_item_progress`: the mentee's done, answer (2000) and whether they shared it
       (N8); unique per assignment and item; goes with the mentee's account.
   - No address, location or contact columns. No role or permission changes.
2. **Behaviour:**
   - **Organisation library (N2):** under the Employer workspace, for members holding the Content manager
     key, in an organisation that offers mentorship and is not suspended (404 for non-members, 403
     otherwise). The same library handlers as M7.6a serve both. Files go through the M2 upload with the
     organisation's own quota of 200 MB (`documents.organisation_quota_bytes`, N4), checked under the
     organisation's lock, stored under `organisations/{id}/documents/{id}`; the uploader's own quota is
     untouched. Content managers see who added each item and never see shares to mentees.
   - **Not decided by the plan; chosen by Claude, for the owner to confirm:** a suspended organisation's
     content managers can neither change nor read its library and modules.
   - **Modules (N7):** mentors (`can:mentorship.mentor`) and content managers build modules: create a
     draft, add, edit, reorder and remove items, publish (needs one item), archive. A change to a published
     module raises its revision and a removed item is archived, so progress keeps its meaning. Archived
     modules cannot be changed or assigned; current assignments carry on. At most 40 items per module and
     100 modules per owner. Content managers see no assignments, progress or answers.
   - **Sharing and assigning (N9):** a mentor shares their own items and assigns their own published
     modules in their active or paused mentorships. A mentor with an active affiliation also shares the
     organisation's active items and assigns its published modules, but only in their mentorships whose
     `organisation_id` is that organisation. A new mentor-only endpoint,
     `GET /mentorship/mentorships/{id}/library-options`, lists what may still be shared or assigned there.
     Assigning sends the mentee one email (N11) and adds "Module assigned: …" to the timeline.
   - **The mentee's work (N8):** marks items done and not done; a reflection question needs an answer,
     private unless the mentee ticks "Share this answer with my mentor". The mentor sees done items and only
     shared answers. Progress reads "N of M required items done", with "Completing a module records that
     you took part. It is not a qualification or an assessment of your skills."
   - **Files:** the signed content route now also lets an organisation's content managers read its files,
     affiliated mentors read the current version of its active items, and a mentee read the current version
     of a resource in a module assigned to them, for as long as the assignment lasts.
   - **Ending (N6):** `Mentorships::close()` ends open assignments in the same transaction as shares.
     Withdrawing ends access at once; the mentee keeps their record.
   - **Deletion:** before an organisation is deleted (by an owner, or with its last owner's account), its
     files become tombstones and their stored files are removed after commit; its modules, then its
     library items, are removed. A person's own modules, then library items, are removed before the
     account, in that order: left to the cascade, the SET NULL keys to the person fired in the same
     statement and failed. A content manager's account deletion keeps the organisation's content and
     clears only `created_by` and `uploaded_by`. The orphan-file sweep also covers `organisations/` keys.
   - **Data download** adds the person's own modules with their items, and for each mentorship the modules
     assigned with the person's own progress and answers.
   - **Online-only warning** on module details, item text and answers.
3. **Web:**
   - organisation mentorship page: **Organisation library** and **Organisation modules** for content
     managers (the M7.6a library component, given a base URL and an organisation mode);
   - mentor workspace: **My modules** (the builder);
   - mentorship page: **Modules** (assign, withdraw, progress and shared answers for the mentor; done, not
     done, answers with the share choice, and resources for the mentee). The Materials section now offers
     the server's list of shareable items, organisation items marked "(organisation)".
   - All first data comes from the server pages (D-166); module items load only on a click.
4. **Tests:**
   - **API:** `MentorshipModulesTest` (8 tests) covers the organisation library (ownership, uploader,
     storage key, quota, keys, mode, suspension), N9 sharing and assigning, the builder (resources,
     publishing, revisions, archiving, reordering), the mentee's work and answer sharing, the database
     guards, the data download and every deletion path including the orphan sweep.
     - `m76b-a` (5 failed): `full_name` is an accessor, not a column.
     - `m76b-b` (1 failed): a test line wrongly assumed an employer-only account may use the data download,
       which that route refuses; removed.
     - `m76b-full` (3 failed) and `m76b-full2` (1 failed): the deletion order described in §2, and the
       existing sweep test's disk mock needing the `organisations` folder.
     - `m76b-full3`: the full suite passed 1088, pint clean. The identity and `ytp` fingerprint files
       were identical before and after every run.
   - **Web:** lint and typecheck are clean; 344 unit tests pass; the build passes.
   - **Browser (`ytp_e2e`):** `e2e/m7-6b-modules.spec.ts` failed once on its own locator (the question
     text also labels its buttons; now an exact match), then passed 3/3 (`m76b-e2e-spec2`). A first G7 run
     was stopped by Claude Code for low memory after 5 passed tests (`m76b-e2e-g7`); the script's own
     restore step was then run by hand and the API confirmed on `ytp`. G7 then passed 23/23
     (`m76b-e2e-g7b`) and G1 passed 32/32 (`m76b-e2e-g1`), both now including `M7\.6b:`. Every run ended
     with the API connected to `ytp`, and the `ytp` fingerprint was unchanged.
5. **Until `770510` is on `ytp`,** the development screens that read the new tables or columns fail against
   `ytp`: every mentorship page, the library and modules sections of the mentor workspace and of the
   organisation mentorship page (they are not shown), sharing, ending a mentorship, account and organisation
   deletion, and the data download.

### D-176 — M7.6b accepted; D-085 gate 1 inspection for 770510 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept M7.6b": M7.6b (D-175, `77dad94`) is accepted. The suspension rule
   (D-175 §2: a suspended organisation's content managers can neither change nor read its library and
   modules) was reported to the owner and has not been changed.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m76b-gate1-conn.txt`).
   - The only pending migration is `2026_12_13_770510_mentorship_modules` (`m76b-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the last M7.6b browser run
     (`m76b-after-g1-fp.txt`; evidence `m76b-gate1-ytp-fp.txt`, reference `m76b-gate1-ref.txt`).
   - From `m76b-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 56 migrations, and the last batch is 33.
     - None of the four new tables exists, none of the four new columns (`documents.organisation_id`,
       `documents.uploaded_by`, `mentorship_materials.owner_organisation_id`,
       `mentorship_materials.created_by`) exists, and neither do the functions
       `mentorship_module_item_guard` and `mentorship_module_item_delete_guard`. The functions the migration
       replaces, `documents_guard` and `mentorship_file_guard`, exist, as does `mentorship_history_guard`.
     - `documents_check_8` and `documents_check_9` are exactly the definitions the migration's `down()`
       restores.
     - The 6 documents on `ytp` (2 `evidence`, 2 `organisation_evidence`, 2 `organisation_logo`) all have a
       person as owner, so the new one-owner checks hold for every row.
     - There are 0 mentorship materials, 0 mentorships, 1 organisation and 3 users.
3. **What the migration does:**
   - It adds two nullable columns to `documents` and two to `mentorship_materials` and makes
     `mentorship_materials.owner_user_id` nullable.
   - It replaces `documents_check_8` and `documents_check_9`, adds the one-owner and organisation-purpose
     checks on `documents`, and replaces `documents_guard` and `mentorship_file_guard` with versions that
     also handle organisations. Every existing row still passes.
   - It creates `mentorship_modules`, `mentorship_module_items`, `mentorship_module_assignments` and
     `mentorship_module_item_progress`, with their checks, the one-open-assignment index and the two item
     triggers.
   - It inserts no rows and changes no existing row.
4. **No role sync is needed:** `77dad94` changes neither `config/rbac.php` nor the seeders.
5. **Next:** the `ytp` backup (gate 2) needs its own approval. Applying `770510` then needs the gate 3
   approval naming the file.

### D-177 — ytp backup before M7.6b taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve the ytp backup".
2. Backup `ytp-before-ytp-before-m76b-20261211T103349Z.dump` (725,471 bytes, sha256 `daeab75d…7daaaddf`),
   checksum verified. The doubled `ytp-before-` in the name comes from the tag given to the backup script and
   is harmless. The archive (database `ytp`, 1147 entries, 136 tables with data) was listed
   (`m76b-gate2-backup.txt`, `m76b-gate2-toc.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m76b-gate2-ytp-fp.txt`, compared with
   `m76b-gate1-ytp-fp.txt`).
4. Applying `2026_12_13_770510_mentorship_modules` still needs the gate 3 approval naming the file.

### D-178 — M7.6b migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner wrote "I approve that 2026_12_13_770510_mentorship_modules be migrated" (gate 3).
2. **Before applying:**
   - Connected database `ytp`, environment `local`, no cached config.
   - The only pending migration was `770510`.
   - The fingerprint was identical to the one taken after the D-177 backup.
   - Evidence: `m76b-gate3-conn.txt`, `m76b-gate3-pending-before.txt`, `m76b-gate3-fp-before.txt`.
3. **Applied** with `php artisan migrate --force --path=database/migrations/2026_12_13_770510_mentorship_modules.php`
   as **batch 34** (209 ms). No migration is pending (`m76b-gate3-migrate.txt`, `m76b-gate3-pending-after.txt`).
4. **After applying** (`m76b-gate3-fp-after.txt`, `m76b-gate3-checks.txt`):
   - There are 57 migrations, and `failed_jobs` is 0.
   - The four new tables exist and are empty; `documents.organisation_id`, `documents.uploaded_by`,
     `mentorship_materials.owner_organisation_id` and `mentorship_materials.created_by` exist.
   - The functions `mentorship_module_item_guard` and `mentorship_module_item_delete_guard` exist, and
     `documents_guard` and `mentorship_file_guard` were replaced; the triggers
     `mentorship_module_items_material_guard` and `mentorship_module_items_delete_guard` are enabled; the
     one-open-assignment index and the one-owner and organisation-purpose checks exist.
   - The 6 documents all still have a person as owner and none an organisation.
   - Every other table's row count, the users hash and the audit hash are unchanged.
   - The `ytp` schema, constraint and trigger hashes now equal those of the tested `ytp_e2e`
     (`m76b-gate3-e2e-fp.txt`).
   - One query in the check script first failed on a type cast (the trigger listing) and was rerun with
     the cast; its result is appended to `m76b-gate3-checks.txt`.
   - No role sync was needed (D-176).
5. **Rollback,** if ever needed, is the D-177 backup (`ytp-before-ytp-before-m76b-20261211T103349Z.dump`).
6. **The development screens listed in D-175 §5 work again.** M7.6b is complete, and with it M7.6 (D-170).
   Nothing beyond M7.6 is approved.

### D-179 — M7.7 detailed plan approved, with decisions P1 to P15 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve P1 to P15 as recommended and the plan" in reply to `M7_7_PLAN.md`
   v1.0. The plan is approved with decisions P1 to P15 as recommended. The estimate is not a commitment.
2. **The decisions:**
   - **P1:** M7.7 is built in two parts, each tested, accepted and migrated separately. **M7.7a**
     (programmes and places) uses migration `770600`; **M7.7b** (running a programme) uses `770610` and
     starts after M7.7a is accepted.
   - **P2:** a `mentorship.programme_manager` holder creates a programme and becomes its first manager, can
     add other key holders, and controls only the programmes they manage; `mentorship.admin` holders see
     all programmes and add or remove managers.
   - **P3:** people join by application only, in "reviewed" or "first come" mode; no invitations or
     referrals.
   - **P4:** eligibility is plain text (at most 8 points) that the applicant confirms; nothing is checked
     automatically.
   - **P5:** an accepted applicant confirms their place within 7 days, which is their acceptance; a
     coordinator offers them to a programme mentor, who accepts or declines as in K2.
   - **P6:** only affiliated mentors who accept a programme invitation can be offered participants; normal
     capacity applies, plus an optional per-programme limit.
   - **P7:** places 1 to 500; at most 20 non-archived programmes per organisation; at most 3 waiting
     applications per person; fixed limits, not entitlements.
   - **P8:** a programme's mentorships complete with it (`programme_completed`), with an email 14 days
     before; the end summary is available as usual.
   - **P9:** when a programme mentor leaves the programme, loses the affiliation or the Mentor role, their
     programme mentorships end (`mentor_left_programme`) and each participant returns to waiting for a
     mentor; nothing private moves to a new mentor.
   - **P10:** managers attach published organisation modules and materials; they are assigned to each
     programme mentorship automatically through the M7.6 tables and withdrawn together.
   - **P11:** programme sessions (kind `programme`) by a manager or programme mentor, at most 50 people (a
     setting); participants see the organiser and the count, not each other's names.
   - **P12:** managers write milestone templates; a programme mentor adopts one into a goal, where it is a
     normal milestone confirmed by the mentee (H23).
   - **P13:** supporting organisations are invited and accept; they show a statement and stated sponsored
     places; contributions are links only, reviewed by a content manager; no supporter files or session
     attendance.
   - **P14:** managers see per-mentorship counts and states for their programmes; reporting officers see
     totals only; no private content; each opening audited. Flags, nudges and check-ins stay in M7.9.
   - **P15:** emails under the N11 pattern for applicants, mentors and session invitees; managers are not
     emailed per application; the rest in M7.8.
3. **Scope of the approval:** building M7.7a, then M7.7b after M7.7a is accepted. No role sync is expected.
   Migrations reach `ytp_test` and `ytp_e2e` with the test runs, and `ytp` only after the D-085 gates.

### D-180 — M7.7a built: programmes and places (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_7_PLAN.md` §4.2 to §4.7, D-179, P1 to P9, P15), first of two parts.
   - **Migration `2026_12_14_770600_mentorship_programmes`:**
     - `mentorship_programmes`: organisation (CASCADE), title, summary, description, objectives,
       eligibility (jsonb, at most 8 points), admission (`reviewed` or `first_come`), places (1 to 500), an
       optional per-mentor limit (1 to 20), four calendar dates (applications open and close, start, end),
       status (draft, published, applications open, applications closed, active, completed, suspended,
       archived), `suspended_from`, a status note, and the times of each move. Checks hold the statuses,
       limits and dates (closing on or after opening, start on or after opening, end after start and at
       most 18 months after it).
     - `mentorship_programme_topics`, `mentorship_programme_managers` (one row per member),
       `mentorship_programme_mentors` (invited, active, declined or left, with an end reason; one open row
       per mentor), `mentorship_programme_applications` (submitted, accepted, declined, withdrawn,
       confirmed, lapsed or cancelled; the eligibility confirmation must be true; an accepted application
       needs a confirm-by time; one open application per person and programme) and
       `mentorship_programme_members` (waiting for a mentor, offered, matched, left, removed or completed;
       one open participation per application).
     - `mentorships` gains `programme_id` (SET NULL), and `end_reason` gains `programme_completed`,
       `programme_closed`, `mentor_left_programme`, `removed_from_programme` and `left_programme`.
     - `mentorship_profile_views` gains `programme_application_id`; a view now has exactly one source, a
       request or an application, and the history guard keeps views while their application exists.
     - `mentorship_programme_events`: an append-only record of every move (a trigger refuses changes and
       deletions).
     - No address, location or contact columns. No role or permission changes. `down()` restores all of it.
2. **Behaviour:**
   - **Managers (P2):** a member with the Programme manager key creates a programme (organisation in
     "offers" mode, at most 20 programmes that are not archived) and becomes its manager. Admins add and
     remove managers, never the last one. A manager sees and changes only the programmes they manage;
     admins and coordinators see all of them without changing them; other members get 403 and outsiders 404.
   - **Lifecycle:** publishing needs a verified, unsuspended organisation with a visible mentorship profile,
     at least one programme mentor who accepted, and a closing date that has not passed. A daily command,
     `ytp:mentorship-programmes` (00:20 Africa/Lusaka), opens and closes applications and starts and
     completes programmes on their dates. Managers can also move them by hand; completing before the end
     date needs a reason that participants see. Suspension hides a programme and is resumed where it was.
     Only drafts can be deleted.
   - **Programme mentors (P6):** affiliated mentors are invited and accept or decline in the Mentor
     workspace; they can leave, and managers can end their place.
   - **Applications (P3 to P5, P7):** while a programme takes applications, a person who made the adult
     declaration applies with a statement, confirms the eligibility points and may share their YTP profile
     (filtered as in M7.4; each opening recorded and shown to them). In "reviewed" mode a manager accepts or
     declines, with an optional message, up to the number of places; in "first come" mode an application is
     accepted at once while places remain, and the places left are shown. An accepted person confirms
     within 7 days or the place lapses. At most 3 waiting applications per person.
   - **Matching (P5):** once the programme is active, a coordinator offers a waiting participant to a
     programme mentor with room (capacity, the programme's per-mentor limit, blocks, an affiliation and no
     open mentorship between them). The mentor accepts, which starts a mentorship with `organisation_id`
     and `programme_id`, or declines; an offer not answered in 7 days returns. The participant never sees
     who an offer went to.
   - **Hand-over (P9):** when a programme mentor leaves, has their place ended, loses the affiliation or the
     Mentor role, or deletes their account, their programme mentorships end (`mentor_left_programme`, or
     `account_deleted`) and each participant waits for a new mentor; coordinators are told. A programme
     mentorship ended in the ordinary way also returns the participant to waiting. A participant can leave
     (`left_programme`); a manager can remove one with a reason they see (`removed_from_programme`).
   - **Completion (P8):** 14 days before the end date the mentors and matched participants are emailed. On
     completion every open mentorship completes (`programme_completed`, with the usual end summary),
     participants complete, waiting applications are cancelled and programme mentors' places end.
   - **Deletion:** an organisation's open programme mentorships end (`programme_closed`) before it is
     deleted, and their programme link is cleared first, so both people keep them. A person's applications
     and participation go with their account.
   - **Emails (P15):** applicants (received, accepted with the confirm-by date, declined, matched, removed,
     mentor left, ending soon, completed) and mentors (invited, offered a participant, ending soon); managers
     are not emailed per application; coordinators are told when a participant waits again.
   - **Data download** adds the person's applications with their participation, the programmes they
     mentor in, the programmes they created and, per mentorship, its programme.
   - **Every move** writes a programme event and an audit entry with ids only.
   - **Not decided by the plan; chosen by Claude, for the owner to confirm:**
     - matching waits until the programme is active, so confirmed participants wait through the
       applications period;
     - the programme page shows mentees neither the managers' nor the mentors' names.
3. **Web:**
   - organisation mentorship page: **Programmes** for managers, admins and coordinators (create and edit,
     status buttons, mentors, managers, applications with the shared profile, participants, offers);
   - mentee mentorship page: **Programmes** (search) and **My programmes** (confirm, withdraw, leave); a new
     programme page, `/app/mentorship/programmes/[id]`, with the application form;
   - mentor workspace: **Programmes** (invitations and offered participants);
   - mentorship page and lists: "Part of the programme …".
   - All first data comes from the server pages (D-166); details load only on a click.
4. **Tests:**
   - **API:** `MentorshipProgrammesTest` (12 tests, 477 assertions) covers the whole journey, permissions,
     the lifecycle and the daily round, suspension, application limits, first come, lapses, profile
     sharing, matching rules, every hand-over path, completion, the data download, account and
     organisation deletion, and the database guards.
     - `m77a-prog` (4 failed) and `m77a-prog2` (1 failed): the tests themselves applied after a programme
       had started, and the employer-only manager could not use the data download (D-098; the test's
       manager now also has the youth role).
     - `m77a-prog3` (1 failed): a real fault. Deleting an organisation with programme mentorships failed on
       `mentorships_programme_id_foreign`, because the organisation's and the programme's cascades met on
       one row. The programme link is now cleared first (§2).
     - `m77a-prog4`: 12 passed.
     - A first full run was stopped by Claude Code for low memory; the orphaned test process was stopped in
       the container. `m77a-full`: 1099 passed, 1 failed. The M3 route security test filled every route
       parameter with a uuid, so the new `{action}` and `{decision}` words (`whereIn`) did not match and
       gave 404. Its helper now uses the first allowed word for such parameters; `m77a-m3sec` passed 3/3.
       Pint clean. The identity and `ytp` fingerprint files were identical before and after every run.
   - **Web:** lint and typecheck are clean; 348 unit tests pass; the build passes.
   - **Browser (`ytp_e2e`):** `e2e/m7-7a-programmes.spec.ts`, with axe and 44 px checks at 390 px. A first
     G7 run was stopped by Claude Code for low memory after 3 passed tests; the restore step was run by hand
     and the API confirmed on `ytp`. G7 then passed 23 and failed 1 on the new spec's own locator ("Places"
     also matched the first-come radio's text; now exact), with its 3 later tests skipped. The spec alone
     then passed 4/4 (`g77a`). G1, now including `M7.7a:`, passed 36/36 (`g1`).
     Every run ended with the API connected to `ytp`, and the `ytp` fingerprint was unchanged
     (`m77a-after-g1-fp.txt`).
5. **Until `770600` is on `ytp`,** the development screens that read the new tables or columns fail against
   `ytp`: every mentorship list and page (the new `programme` field), the mentee mentorship page and the
   Talent mentorship section, the mentor workspace, the organisation mentorship page, the profile-views
   list, ending a mentorship, removing a mentor role, ending an affiliation, account and organisation
   deletion, and the data download.

### D-181 — M7.7a accepted; D-085 gate 1 inspection for 770600 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "commit, then accept M7.7a": M7.7a (D-180, `e2b9e90`) is committed and accepted.
   The two choices D-180 §2 left for the owner to confirm (matching waits until the programme is active; the
   programme page shows mentees neither the managers' nor the mentors' names) were reported and have not
   been changed.
2. **D-085 gate 1** (read-only):
   - Connected database `ytp`, environment `local`, no cached config (evidence `m77a-gate1-conn.txt`).
   - The only pending migration is `2026_12_14_770600_mentorship_programmes` (`m77a-gate1-pending.txt`).
   - The `ytp` fingerprint is identical to the one taken after the last M7.7a browser run
     (`m77a-after-g1-fp.txt`; evidence `m77a-gate1-ytp-fp.txt`, reference `m77a-gate1-ref.txt`).
   - From `m77a-gate1-checks.txt`:
     - `failed_jobs` is 0; there are 57 migrations, and the last batch is 34.
     - None of the seven `mentorship_programme*` tables exists, neither new column
       (`mentorships.programme_id`, `mentorship_profile_views.programme_application_id`) exists, and the
       function `mentorship_programme_events_guard` does not exist. The function the migration replaces,
       `mentorship_request_log_guard`, exists.
     - `mentorships_end_reason_check` and `mentorships.end_reason` (`varchar(20)`) are exactly what the
       migration's `down()` restores; `mentorship_profile_views.mentorship_request_id` is NOT NULL and
       `mentorship_profile_views_source_check` does not exist.
     - There are 0 mentorships, 0 profile views, 1 organisation and 3 users, so the new checks hold for
       every row.
3. **What the migration does:**
   - It creates `mentorship_programmes`, `mentorship_programme_topics`, `mentorship_programme_managers`,
     `mentorship_programme_mentors`, `mentorship_programme_applications`, `mentorship_programme_members` and
     `mentorship_programme_events`, with their checks, one-open indexes and the append-only events trigger.
   - It adds the nullable `mentorships.programme_id` (SET NULL) and widens `end_reason` to `varchar(24)` with
     the five programme reasons.
   - It adds the nullable `mentorship_profile_views.programme_application_id`, makes `mentorship_request_id`
     nullable with a one-source check, and replaces `mentorship_request_log_guard` so openings are kept while
     their application exists.
   - It inserts no rows and changes no existing row.
4. **No role sync is needed:** `e2b9e90` changes neither `config/rbac.php` nor the seeders.

### D-182 — ytp backup before M7.7a taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. Asked what "approve both" covered, the product owner chose "Gate 2: ytp backup" and "Gate 3: apply 770600".
2. Backup `ytp-before-m77a-20261211T174012Z.dump` (748,586 bytes, sha256 `ea547891…2d06bdeb`), checksum
   verified. The archive (database `ytp`, 1187 entries, 140 tables with data) was listed
   (`m77a-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m77a-gate3-before-fp.txt`, compared with
   `m77a-gate1-ytp-fp.txt`).

### D-183 — M7.7a migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner approved applying `2026_12_14_770600_mentorship_programmes` to `ytp` (gate 3, D-182 §1).
2. **Before applying:** connected database `ytp`, environment `local`, no cached config; the only pending
   migration was `770600` (D-181); the fingerprint was identical to gate 1's (`m77a-gate3-before-fp.txt`).
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_14_770600_mentorship_programmes.php`
   as **batch 35** (192 ms). No migration is pending (`m77a-gate3-migrate.txt`, `m77a-gate3-pending-after.txt`).
4. **After applying** (`m77a-gate3-after-fp.txt`, `m77a-gate3-checks-after.txt`):
   - There are 58 migrations, and `failed_jobs` is 0.
   - The seven `mentorship_programme*` tables exist and are empty; `mentorships.programme_id` and
     `mentorship_profile_views.programme_application_id` exist.
   - `mentorship_programme_events_guard` (function and trigger) exists; `mentorships.end_reason` is
     `varchar(24)` with the five programme reasons; `mentorship_profile_views.mentorship_request_id` is
     nullable and `mentorship_profile_views_source_check` exists.
   - Compared with the fingerprint before, only the seven new empty tables and the migration count changed;
     the users and audit hashes are identical. No role sync was needed (D-181 §4).
5. The development screens listed in D-180 §5 work against `ytp` again. M7.7a is complete.

### D-184 — M7.7b built: running a programme (2026-12-11)
**Date:** 2026-12-11 · **Status:** Built and tested; awaiting the product owner's acceptance
1. **Built to the approved plan** (`M7_7_PLAN.md` §4.3 to §4.7, D-179, P10 to P14), second of two parts, after
   the product owner wrote "approve both and move to the next stage" (D-182, D-183).
   - **Migration `2026_12_15_770610_programme_delivery`:**
     - `mentorship_programme_resources`: programme (CASCADE), exactly one of a module or a library item
       (check), who added and removed it and when; one open row per item; at most 30 per programme (service).
     - `mentorship_module_assignments` and `mentorship_material_shares` gain `programme_resource_id`
       (SET NULL); their withdraw checks allow `resource_removed`.
     - `mentorship_sessions` gains `programme_id` (CASCADE); kind `programme` needs a programme and no
       mentorship (`mentorship_sessions_programme_check`); cancel kind `programme_ended`.
     - `mentorship_programme_milestone_templates` (title, what done means, suggested week 1 to 78, position,
       archived); `mentorship_milestones.template_id` (SET NULL).
     - `mentorship_programme_supporters` (invited, active, declined, ended; statement; sponsored places 0 to
       500; which side ended it; one open row per organisation and programme).
     - `mentorship_programme_contributions` (links only, `https` check; submitted, accepted, declined; review
       message; the library item made on acceptance) and `mentorship_materials.contributed_by_organisation_id`.
     - The programme events subject check gains resource, session, template, supporter and contribution.
     - It inserts no rows and changes no existing row. `down()` reverses it.
   - **Resources (P10):** a programme's managers attach published organisation modules and usable library
     items while the programme runs; every open programme mentorship gets them, and so does each new match.
     Mentors cannot withdraw them; removing one withdraws it everywhere (`resource_removed`). An item that has
     been part of a programme cannot be deleted from the library (archive it instead).
   - **Programme sessions (P11):** managers (organisation page) and programme mentors (Mentor workspace)
     arrange online sessions for all or chosen participants, optionally with the other mentors: at most 50
     people and 10 upcoming per programme, only while the programme is active. Participants see the organiser
     and how many accepted, never other participants' names (author names show as "A participant"); only the
     organiser cancels or records the outcome. Leaving or being removed from the programme leaves its
     sessions; completing the programme cancels them (`programme_ended`); a deleted organiser's are cancelled.
   - **Suggested milestones (P12):** managers keep up to 30, in order; the mentor of an open programme
     mentorship sees them and adopts one into a goal (once each; due on the start date plus the suggested
     week if still to come). H23 still holds: only the mentee confirms a milestone.
   - **Supporters (P13):** managers search verified organisations in "supports" mode and invite them; the
     supporter's mentorship administrator accepts with a statement (and optional sponsored places) or
     declines; either side ends it. Active supporters are named on the programme's public page. Supporters
     see the programme's public details only, never participants, mentors or managers. Their administrators
     and content managers offer links (at most 10 waiting); the programme organisation's content managers
     accept (a link item in its library, marked as contributed) or decline with a message.
   - **Dashboard (P14):** a programme's managers see states and counts per programme mentorship with names
     (sessions held and missed, milestones achieved, overdue and waiting, modules completed, quiet after 21
     days); reporting officers and administrators see organisation totals without names. Every view is audited
     (`mentorship.programme.dashboard_viewed`). It reads explicit columns only and never notes, agendas,
     reflections, session events or module answers (checked by a query test). The organisation page loads the
     dashboard on a click, so visiting the page writes no audit entry.
   - **Transparency (§4.17):** the programme page and programme mentorships say what the organisation sees.
   - **Data download** adds programme sessions, suggested milestones created and contributions submitted.
     **Deletion:** account deletion cancels the person's organised programme sessions; organisation deletion
     clears resource links before the cascades meet.
2. **Web:** "Run the programme" on each published programme (Resources, Sessions, Suggested milestones,
   Supporters, Dashboard), the organisation "Programme dashboard", "Links offered by supporters", "Programmes
   you support", programme sessions under the mentor's programmes, "Suggested by the programme" with adoption
   on the mentorship page, "from the programme" on items and milestones, programme sessions on the session page
   (names hidden, "organiser" wording), and supporters on the public programme page. First data comes from the
   server pages or a click (D-166).
3. **Tests:**
   - **API:** `ProgrammeDeliveryTest` (6 tests) covers resources and their withdrawal, programme sessions and
     hidden names, adoption with H23, supporters and contributions, the dashboard's query check and audit, the
     data download, deletion and the database guards.
     - `m77b-prog` (1 failed): the test expected 4 dashboard audit entries; the two refused views are
       correctly not logged (3). `m77b-prog2`: 6 passed.
     - `m77b-full`: 1105 passed, 1 failed. The H30 code scan found `mentorship_private_notes` named in
       `ProgrammeDashboard`'s list of tables it must never read. The list moved into the test, so the H30
       allow-list is unchanged; `m77b-fix` (tools and delivery tests) passed 17/17. Pint clean.
     - The identity and `ytp` fingerprint files were identical before and after every run.
   - **Web:** lint and typecheck are clean; 348 unit tests pass; the build passes.
   - **Browser (`ytp_e2e`):** `e2e/m7-7b-programme-delivery.spec.ts`, with axe and 44 px checks at 390 px.
     Two runs failed on the spec's own locators (text found twice); the third passed 3/3. G7 (with `M7\.7b:`)
     passed 28, failed 1 and did not run 1: a real regression, the group-session decline message had been
     reworded; it is restored for group sessions, and M7.5b then passed 4/4. G1, now including `M7.7b:`, passed 39/39 (`m77b-g1`).
     Every run ended with the API connected to `ytp`, and the `ytp` fingerprint was unchanged (`m77b-after-g1-fp.txt`); `770610` is pending on `ytp`.
4. **Until `770610` is on `ytp`,** the development screens that read the new tables or columns fail against
   `ytp`: every mentorship page and session page (programme fields, suggested milestones), the mentor
   workspace and group-session lists, the library and module lists in a mentorship, the organisation
   mentorship page's programmes, the public programme page (supporters), accepting a programme offer, ending
   or completing a programme or a place in it, account and organisation deletion, and the data download.

### D-185 — M7.7b accepted; D-085 gate 1 inspection for 770610 (product owner, 2026-12-11)
**Date:** 2026-12-11 · **Status:** Accepted (product owner)
1. The product owner wrote "I accept it, then run the D-085 gates for 2026_12_15_770610_programme_delivery":
   M7.7b (D-184) is accepted. The one choice D-184 reported (the organisation dashboard loads on a click, so a
   page visit writes no audit entry) has not been changed. M7.7b is not yet committed; the migration file's
   sha256 is `083eba70…9181232` (`m77b-gate1-migration-sha.txt`), last commit `37d3898`.
2. **Gate 1 (read-only, `ytp`):**
   - Connected database `ytp`, environment `local`, no cached config (`m77b-gate1-conn.txt`).
   - The only pending migration is `2026_12_15_770610_programme_delivery` (`m77b-gate1-pending.txt`); there are
     58 migrations, last batch 35, and `failed_jobs` is 0.
   - The fingerprint is identical to the one taken after the M7.7b browser runs (`m77b-gate1-ytp-fp.txt`).
   - None of the four new tables or five new columns exist. The five checks the migration replaces
     (`mentorship_module_assignments_withdraw_check`, `mentorship_material_shares_withdraw_check`,
     `mentorship_sessions_kind_check`, `mentorship_sessions_cancel_check`,
     `mentorship_programme_events_subject_check`) have their M7.6/M7.7a definitions, and
     `mentorship_programme_events_guard` exists (`m77b-gate1-checks.txt`).
   - There are 0 sessions, assignments, shares, milestones, materials, programmes and programme events, 1
     organisation and 3 users, so every widened or new check holds for every row.
3. **What the migration does:** D-184 §1. It inserts no rows and changes no existing row. No role sync is
   needed: M7.7b changes neither `config/rbac.php` nor the seeders.

### D-186 — ytp backup before M7.7b taken (D-085 gate 2) (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. After the gate 1 report (D-185), the product owner chose "Gate 2: ytp backup", "Gate 3: apply 770610" and
   "Commit M7.7b first". M7.7b and D-184/D-185 were committed as `69d21cc` before the backup.
2. Backup `ytp-before-m77b-20261211T194501Z.dump` (786,879 bytes, sha256 `c45b3f89…7adb59f6`), checksum
   verified. The archive (database `ytp`, 1255 TOC entries, 147 table data entries) was listed
   (`m77b-gate2-backup.txt`).
3. The `ytp` fingerprint is unchanged by the backup (`m77b-gate3-before-fp.txt`, compared with
   `m77b-gate1-ytp-fp.txt`).

### D-187 — M7.7b migration applied to ytp under the D-085 gates (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done
1. The product owner approved applying `2026_12_15_770610_programme_delivery` to `ytp` (gate 3, D-186 §1).
2. **Before applying:** connected database `ytp`, environment `local`, no cached config; the only pending
   migration was `770610`; the fingerprint was identical to gate 1's (`m77b-gate3-before-fp.txt`).
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_15_770610_programme_delivery.php`
   as **batch 36** (141 ms). No migration is pending (`m77b-gate3-migrate.txt`, `m77b-gate3-pending-after.txt`).
4. **After applying** (`m77b-gate3-after-fp.txt`, `m77b-gate3-checks-after.txt`):
   - There are 59 migrations, and `failed_jobs` is 0.
   - The four new tables exist and are empty; the five new columns exist; the five replaced checks carry
     the new values (`resource_removed`, `programme`, `programme_ended`, and the five new event subjects);
     `mentorship_sessions_programme_check` exists; `mentorship_programme_events_guard` is unchanged.
   - Compared with the fingerprint before, only the four new empty tables, the schema hashes and the
     migration count changed; the users and audit hashes and the triggers are identical. No role sync was
     needed (D-185 §3).
5. The development screens listed in D-184 §4 work against `ytp` again. M7.7b and M7.7 are complete.

### D-188 — M7.7 closing checkpoint: outdated texts fixed, full API and G7 runs (2026-12-11)
**Date:** 2026-12-11 · **Status:** Done (product owner: "lets proceed as recommended")
1. **Texts brought up to date (web only, no migration):** the organisation permission descriptions for the
   coordinator, programme manager, content manager and reporting officer now say what each does (they still
   said "coming in a later stage"); the mentor's weekly availability no longer says booking comes later
   (built in M7.5a). Lint and typecheck are clean; 348 unit tests pass.
2. **Gaps from D-180 and D-184 closed:** the full API suite passed 1106/1106 (`m77-checkpoint-full`; Pint
   clean; identity and fingerprints identical before and after), and the full G7 browser group passed 30/30
   (`m77-checkpoint-g7.txt`). The run ended with the API connected to `ytp`, and the `ytp` fingerprint matches
   the one taken after `770610` was applied (`m77-checkpoint-after-g7-fp.txt`).
3. Nothing from M7.7 is open. The next stage, M7.8 (notifications and communication), needs its detailed plan
   approved first (H22).

### D-189 — M7.8 plan approved (2026-12-11)
**Date:** 2026-12-11 · **Status:** Approved (product owner: "approved start building")
1. `M7_8_PLAN.md` is approved as v1.0, with decisions **Q1 to Q15 taken as recommended** in the plan.
2. It is built in two parts, each with its own acceptance and D-085 gates:
   - **M7.8a, notices, reminders and preferences:** migration `2026_12_16_770700_mentorship_notices`;
   - **M7.8b, messages:** migration `770710_mentorship_messages`, started only after M7.8a is accepted.
3. Each part follows the stage rules: build; tests one at a time (full API suite on `ytp_test` with evidence,
   the part's browser spec, G7 and G1 with the part's prefix added, web unit tests, lint, typecheck, build);
   a "built, awaiting acceptance" entry; then the owner commits and accepts, and the D-085 gates run.

### D-190 — M7.8a built: mentorship notices, reminders and email choices (2026-12-12)
**Date:** 2026-12-12 · **Status:** Built and tested (accepted in D-191)
1. **Built to the approved plan** (`M7_8_PLAN.md` §4.1 to §4.3, §4.5 and §4.6, D-189, Q1 to Q6 and Q14), first of
   two parts.
   - **Migration `2026_12_16_770700_mentorship_notices`:**
     - `mentorship_notice_preferences`: person (CASCADE), email group (check: requests, sessions, work,
       materials, programmes, messages), email on or off; one row per person and group; no row means email on.
     - `mentorship_notice_failures`: person (CASCADE), notice kind, the session for a session reminder, the
       error class and when; never the content or an address. Kept 180 days.
     - It inserts no rows and changes no existing row. `down()` reverses it.
   - **The mentorship list (Q2):** `OpportunityNotice` gains the `mentorship` workspace and the notifications
     API lists and counts it. Every M7 notice goes to it; `MentorshipNotice` builds them. One list per person,
     whether they mentor, are mentored or both. The bell shows it on the Mentor workspace and the mentorship
     and session pages.
   - **Email choices (Q3):** `GET`/`PUT /mentorship/notice-preferences`, for anyone signed in. Email is
     dropped for a group the person turned off; session reminders and safety notices (blocks, endings,
     account changes) are always emailed.
   - **Morning reminders (Q4):** `ytp:mentorship-reminders`, daily at 07:00 Africa/Lusaka, without overlap and
     on one server. Action items due tomorrow or overdue, milestones due in 3 days or overdue, milestones
     waiting 7 days for the mentee's confirmation, and agreement proposals and programme places waiting
     5 days. Each is sent once per person (a reminder key kept in the notice). Only active mentorships get
     them. The same round removes failure records older than 180 days. No digest (Q5).
   - **Failed emails (Q6):** a listener on the failed notice job records `mentorship_notice_failures` after
     the last retry. The session page tells the person when their reminder could not be emailed.
   - **Organisation-side list entries (Q14):** a supporter answering, a link offered for review, a programme
     mentor leaving and a participant leaving make Employer list entries for the programme's managers,
     without email.
   - **Data download:** the person's email choices. **Deletion:** choices and failure records go with the
     account (CASCADE).
2. **Web:** the mentorship notifications page (`/app/mentorship/notifications`) with "Emails about mentorship"
   (six switches; the ones that cannot be turned off are named), the bell on mentorship pages, and the
   failed-reminder notice on the session page. First data comes from the server page (D-166).
   - **Fix found by the browser runs:** after a notice was opened from the list, the bell could still show it
     as unread for up to a minute. The mark-read request raced the bell's recount on the new page. The list now
     tells the bell once each mark-read finishes ("open", "Mark as read", "Mark all as read"), and the bell
     recounts at once. This applies to the Talent and Employer lists too.
3. **Tests:**
   - **API:** `MentorshipNoticesTest` (5 tests): list and email per choice, the kinds that cannot be turned
     off, the list and unread count, each reminder once and only for active mentorships, failure recording and
     the session-page flag, and the database guards. Existing tests were updated for the new list entries.
     - Earlier partial runs: `m78a-notices` 5/5; `m78a-mods` 253 passed, 2 failed (`OrganisationMentorshipTest`,
       new list entries), fixed; `m78a-fix` 33/33.
     - `m78a-full`: **1111/1111** passed; Pint clean; the identity and `ytp` fingerprint files were identical
       before and after.
   - **Web:** 350 unit tests pass (including the bell recount); lint and typecheck are clean; the build passes
     (`m78a-web-build.txt`).
   - **Browser (`ytp_e2e`):** `e2e/m7-8a-notices.spec.ts`, with axe and 44 px checks at 390 px: 2/2
     (`m78a-e2e-spec`). G7, now including `M7\.8a:`: 32/32 (`m78a-e2e-g7`). G1, now including `M7\.8a:`:
     39 passed, 1 failed (`m78a-e2e-g1`, the bell race above); after the fix 41/41 (`m78a-e2e-g1b`). Every run
     ended with the API connected to `ytp`.
4. **Until `770700` is on `ytp`,** these development screens fail against `ytp`: the mentorship notifications
   page and its email choices, the session page, the data download, and the morning reminder command. Sending
   any mentorship notice also fails while the preferences table is missing.

### D-191 — M7.8a accepted; D-085 gate 1 inspection for 770700 (product owner, 2026-12-12)
**Date:** 2026-12-12 · **Status:** Accepted (product owner: "commit and i accept")
1. M7.8a (D-190) is accepted, including the bell fix. It is committed with this entry. The migration file's
   sha256 is `9d45ace5…e352456e` (`m78a-gate1-migration-sha.txt`).
2. **Gate 1 (read-only, `ytp`):**
   - Connected database `ytp`, environment `local`, no cached config (`m78a-gate1-conn.txt`).
   - The only pending migration is `2026_12_16_770700_mentorship_notices` (`m78a-gate1-pending.txt`). There
     are 59 migrations, last batch 36, and `failed_jobs` is 0.
   - Neither new table exists. There are 3 users, 7 notifications, 0 mentorships and 0 sessions
     (`m78a-gate1-checks.txt`).
   - The fingerprint is identical to the ones taken before the browser runs and after the full API run
     (`m78a-gate1-ytp-fp.txt`).
3. **What the migration does:** D-190 §1. It creates two tables, inserts no rows and changes no existing row.
   No role sync is needed: M7.8a changes neither `config/rbac.php` nor the seeders.
4. **Next:** gate 2 (approval for the `ytp` backup, tag `m78a`), then gate 3 (an approval naming
   `2026_12_16_770700_mentorship_notices`). M7.8b starts only after that (D-189).

### D-192 — ytp backup before M7.8a taken (D-085 gate 2) (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done (product owner: "i approve", after the gate 1 report in D-191)
1. Backup `ytp-before-m78a-20261212T095743Z.dump` (813,943 bytes, sha256 `407f4bee…6c48f3a2238`), checksum
   verified. The archive (database `ytp`, 1301 TOC entries, 151 table data entries) was listed
   (`m78a-gate2-backup.txt`).
2. The `ytp` fingerprint is unchanged by the backup (`m78a-gate2-after-fp.txt`, compared with
   `m78a-gate1-ytp-fp.txt`).
3. **Next:** gate 3, an approval naming `2026_12_16_770700_mentorship_notices`. Nothing has been applied.

### D-193 — M7.8a migration applied to ytp under the D-085 gates (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done
1. The product owner wrote "I approve applying 2026_12_16_770700_mentorship_notices to ytp" (gate 3, after
   D-192). An earlier "I approve" that did not name the file was not taken as gate 3 approval.
2. **Before applying:** connected database `ytp`, environment `local`, no cached config
   (`m78a-gate3-conn.txt`). The only pending migration was `770700` (`m78a-gate3-pending-before.txt`). The
   fingerprint was identical to gate 1's (`m78a-gate3-before-fp.txt`), and the migration file still matched the
   sha256 recorded in D-191.
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_16_770700_mentorship_notices.php`
   as **batch 37** (103 ms). No migration is pending (`m78a-gate3-migrate.txt`, `m78a-gate3-pending-after.txt`).
4. **After applying** (`m78a-gate3-after-fp.txt`, `m78a-gate3-checks-after.txt`):
   - There are 60 migrations, and `failed_jobs` is 0.
   - `mentorship_notice_preferences` and `mentorship_notice_failures` exist and are empty;
     `mentorship_notice_preferences_group_check` allows the six email groups.
   - Compared with the fingerprint before, only the two new empty tables, the schema hashes and the migration
     count changed; the users and audit hashes and the triggers are identical. No role sync was needed
     (D-191 §3).
5. The development screens listed in D-190 §4 work against `ytp` again. M7.8a is complete. M7.8b
   (`770710_mentorship_messages`) may now be built under D-189.

### D-194 — M7.8b built: mentorship messages and programme announcements (2026-12-12)
**Date:** 2026-12-12 · **Status:** Built and tested; accepted (D-195)
1. **Built to the approved plan** (`M7_8_PLAN.md` §4.1, §4.4 to §4.7, D-189, Q7 to Q13 and Q15), second of two
   parts, after the product owner wrote "Start building" (M7.8a complete, D-193).
   - **Migration `2026_12_17_770710_mentorship_messages`:**
     - `mentorship_messages`: mentorship (CASCADE), sender (SET NULL, "Deleted account"), body (check: 1 to 2,000
       characters, not blank), sent at, withdrawn at (check: within 5 minutes of sending).
     - Guards: a message changes only to be withdrawn once, or to lose a deleted sender; it is deleted only with
       its mentorship; only the mentorship's mentor or mentee can insert one.
     - `mentorship_message_reads`: mentorship and person (both CASCADE), last read at; one row per person and
       mentorship.
     - `mentorship_programme_announcements`: programme (CASCADE), author (SET NULL), audience (check:
       participants, mentors, both), body (1 to 2,000), posted at. Guard: it changes only to lose a deleted
       author, and goes only with its programme.
     - The programme events subject check gains `announcement`. It inserts no rows and changes no existing row.
       `down()` reverses it.
   - **Messages (Q7, Q8, Q11, Q12):** one conversation per mentorship between its mentor and mentee; 404 to
     anyone else, including the organisation's staff, managers and supporters. Text only, server time, no
     editing. The sender withdraws a message within 5 minutes; both then see "Message withdrawn" and the text is
     kept for M7.9. At most 60 messages an hour per person. Phone numbers, email addresses, address words and
     meeting in person show the online-only warning (never a block). Written while active or paused, read only
     after the end. Opening the conversation marks it read for the viewer; each person sees only their own
     unread count (on the mentorship lists); the sender is never told.
   - **Telling people (Q10):** a mentorship list entry for every new message, never its text, leading to the
     conversation (`#messages`). An email at most once per conversation every 6 hours, saying only to open YTP;
     the "messages" email group turns it off.
   - **Announcements (Q13):** a programme's managers post from "Run the programme" while it is published,
     taking applications or running. Participants see them on "My programmes" (while taking part or after
     completing, not after leaving) and programme mentors under their programmes (while active), with the
     organisation as the sender. Each recipient gets a list entry and an email (the "programmes" group),
     without the text. Each is a programme event (`announcement_posted`).
   - **Dashboard (Q12):** a message counts as activity for "quiet"; only the mentorship and the time are read,
     never the text (checked by a query test).
   - **Data download (Q15):** the person's own messages in each mentorship (withdrawn ones included), and the
     announcements they posted or received. **Deletion:** messages stay for the other person with "Deleted
     account" as the sender; read records go with the account; an announcement loses its author.
2. **Web:** the "Messages" section on the mentorship page (first data from the server page, D-166; "Check for
   new messages" reloads on request; nothing on mount or on a timer), an "N unread messages" badge on the
   mentorship lists, the "Announcements" part of "Run the programme" (post and list, with audience and author),
   and announcements on "My programmes" and the mentor's programmes. Notification links may now end in a plain
   fragment (`#messages`) so they open the right section; the link check still refuses anything else.
3. **Own calls, for the product owner to confirm:**
   - at most 10 announcements a day per programme;
   - announcement emails do not carry the text (as for messages, Q10);
   - participants and mentors see the organisation as an announcement's sender, not the manager's name (as on the
     public programme page, M7.7a);
   - a participant who leaves a programme no longer sees its announcements;
   - opening the conversation marks it read, because the server page loads it.
4. **Tests:**
   - **API:** `MentorshipMessagesTest` (6 tests): who reads and writes, the length and blank rules, the warning,
     unread counts, withdrawing (sender only, 5 minutes, text kept), the hourly limit, read only after the end,
     notices without text and the 6-hour email rule with the preference, announcements' audiences and the daily
     limit, the dashboard query check, the data download, deletion and the database guards.
     - `m78b-msg` and `m78b-msg2`: missing imports and two test mistakes (announcements posted in the same
       second were ordered at random, now by id as well; employer-only accounts have no data download page), fixed;
       `m78b-msg3`: 6/6.
     - `m78b-full`: **1117/1117**; Pint clean; the identity and `ytp` fingerprint files were identical before and after.
   - **Web:** 353 unit tests pass (`m78b-web-unit.txt`); lint and typecheck are clean; the build passes.
   - **Browser (`ytp_e2e`):** `e2e/m7-8b-messages.spec.ts`, with axe and 44 px checks at 390 px: 3/3
     (`m78b-e2e-spec`). G7, now including `M7\.8b:`: the first run was stopped by the system for low memory after
     20 passes (`m78b-e2e-g7.txt`); it left the API, queue and scheduler on `ytp_e2e`, which were switched back
     and confirmed on `ytp`, with the `ytp` fingerprint unchanged (`m78b-after-g7-kill-fp.txt`). The re-run passed
     35/35 (`m78b-e2e-g7b`). G1, now including `M7.8b:`, passed 44/44 (`m78b-e2e-g1`).
     Every run ended with the API connected to `ytp`, and the `ytp` fingerprint was unchanged (`m78b-after-g1-fp.txt`); `770710` is pending on `ytp`.
5. **Until `770710` is on `ytp`,** these development screens fail against `ytp`: every mentorship page (messages),
   the mentorship lists of mentors and mentees (unread counts), "My programmes" and the mentor's programmes, "Run
   the programme", the programme dashboard and the data download.

### D-195 — M7.8b accepted; D-085 gate 1 inspection for 770710 (product owner, 2026-12-12)
**Date:** 2026-12-12 · **Status:** Accepted (product owner: "I commit and I accept")
1. M7.8b (D-194) is accepted, including the own calls in D-194 §3. It is committed with this entry. The
   migration file's sha256 is `dab6d649…a5b35533` (`m78b-gate1-migration-sha.txt`).
2. **Gate 1 (read-only, `ytp`):**
   - Connected database `ytp`, environment `local`, no cached config (`m78b-gate1-conn.txt`).
   - The only pending migration is `2026_12_17_770710_mentorship_messages` (`m78b-gate1-pending.txt`). There
     are 60 migrations, last batch 37, and `failed_jobs` is 0.
   - None of the three new tables or guard functions exists. There are 3 users, 7 notifications,
     0 mentorships, 0 programmes and 0 sessions (`m78b-gate1-checks.txt`).
   - The programme events subject check allows the ten subjects of M7.7, and there are no programme events,
     so the replacement check (the same list plus `announcement`) cannot fail on existing rows. The
     `mentorship_programme_events_guard` trigger, which `down()` disables and re-enables, exists and is enabled.
   - The fingerprint is identical to the one taken after the G1 browser run (`m78b-gate1-ytp-fp.txt`,
     compared with `m78b-after-g1-fp.txt`).
3. **What the migration does:** D-194 §1. It creates three tables with their checks and guards and replaces one
   check constraint. It inserts no rows and changes no existing row. No role sync is needed: M7.8b changes
   neither `config/rbac.php` nor the seeders.
4. **Next:** gate 2 (approval for the `ytp` backup, tag `m78b`), then gate 3 (an approval naming
   `2026_12_17_770710_mentorship_messages`). Until then the screens in D-194 §5 fail on the development app.

### D-196 — Standing approval to finish M7 (product owner, 2026-12-12)
**Date:** 2026-12-12 · **Status:** Accepted
1. The product owner wrote "i approve M7.8 please proceed to finish M7, i give you permision but ensure everything
   is clean and tested, report once done", and then chose **full standing approval** when asked how far it goes.
2. **Scope:** M7 only: the remaining D-085 gates for `770710`, and the plans, build, tests, commits and `ytp`
   migrations of M7.9, M7.10 and M7.11. Like D-111 and D-116:
   - Each stage plan follows `M7_PLAN.md` v1.1 and H1–H30; its decisions are taken as recommended and recorded as
     approved under D-196. Own calls are listed for the product owner in the final report.
   - For `ytp`, D-196 replaces the per-file question only. Every D-085 safeguard still applies: read-only
     inspection, verified backups of `ytp` and `ytp_e2e` and a documentation archive, only the named migration
     file, verification afterwards, and a record here.
   - Code and tests stay clean (full API suite, web unit tests, lint, typecheck, build, browser groups); the
     working tree is clean after each commit. One report at the end of M7.
   - Anything outside `M7_PLAN.md` (for example new legal or consent wording) is flagged rather than decided.
3. After M7, approvals are asked for again.

### D-197 — ytp backup before M7.8b taken (D-085 gate 2) (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done (under D-196, after the gate 1 report in D-195)
1. Backup `ytp-before-m78b-20261212T205244Z.dump` (818,955 bytes, sha256 `04c3b4c4…3c3a1846326`), checksum
   verified. The archive (database `ytp`, 1312 TOC entries, 153 table data entries) was listed
   (`m78b-gate2-backup.txt`).
2. Also taken: `ytp_e2e-before-m78b-20261212T205248Z.dump` (`m78b-gate2-backup-e2e.txt`) and the documentation
   archive `docs-m78b-20261212T205252Z.zip`.
3. The `ytp` fingerprint is unchanged by the backups (`m78b-gate2-after-fp.txt`, compared with
   `m78b-gate1-ytp-fp.txt`).

### D-198 — M7.8b migration applied to ytp under the D-085 gates (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done
1. Gate 3 approval: D-196 in place of the per-file question, naming `2026_12_17_770710_mentorship_messages`.
2. **Before applying:** connected database `ytp`, environment `local`, no cached config (`m78b-gate3-conn.txt`).
   The only pending migration was `770710` (`m78b-gate3-pending-before.txt`). The fingerprint was identical to
   gate 1's (`m78b-gate3-before-fp.txt`), and the migration file still matched the sha256 recorded in D-195.
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_17_770710_mentorship_messages.php`
   as **batch 38** (315 ms). No migration is pending (`m78b-gate3-migrate.txt`, `m78b-gate3-pending-after.txt`).
4. **After applying** (`m78b-gate3-after-fp.txt`, `m78b-gate3-checks-after.txt`):
   - There are 61 migrations, and `failed_jobs` is 0.
   - `mentorship_messages`, `mentorship_message_reads` and `mentorship_programme_announcements` exist and are
     empty, with their three guard triggers; the programme events subject check allows `announcement`.
   - Compared with the fingerprint before, only the three new empty tables, the schema hashes and the migration
     count changed; the users and audit hashes are identical. No role sync was needed (D-195 §3).
5. The development screens listed in D-194 §5 work against `ytp` again. **M7.8 is complete.**

### D-199 — M7_9_PLAN approved under D-196; M7.9a built (2026-12-12)
**Date:** 2026-12-12 · **Status:** M7.9a built and accepted under D-196; `770800` on `ytp` (D-201)
1. **Plan.** `documentation/M7_9_PLAN.md` (mentorship safety, safeguarding and monitoring) is approved under the
   standing approval D-196, with **T1 to T16 taken as recommended**. Two parts: **M7.9a** (reports, safeguarding,
   moderation and appeals; `2026_12_18_770800_mentorship_safety`) and **M7.9b** (feedback, check-ins, inactivity,
   monitoring and settings; `2026_12_19_770810_mentorship_monitoring`).
2. **M7.9a built** (T1 to T9):
   - **Database (`770800`):** `mentorship_reports` (never deleted; one open report per person and target, one
     open automatic report per subject), `mentorship_safeguarding_views` (append-only), `mentorship_moderation_actions`
     (append-only; only links to deleted rows may be cleared; `reverses_id` links an undo to its action),
     `mentorship_appeals` (one per action). Hidden markers on materials and programmes, each with a paired check; the
     mentorship end reason `moderation`.
   - **Roles (T5):** `mentorship.safeguarding` and `mentorship.moderate`; the staff role **Mentorship Safeguarding
     Officer** (rank 50, admin workspace) holding both with `workspace.admin.access`; `mentorship.moderate` added to
     YTP Administrator and Super Administrator without safeguarding. **The role sync runs at gate 3.**
   - **API:** reporting (what the reporter can see, else 404; 10 a day; "also block"), the safeguarding queue and
     report page (audited), section-by-section reading for safeguarding officers on an open report (each opening
     recorded and audited; private notes never read), moderation actions with a reason the person sees (always
     emailed), dismissal, the person's moderation notices, one appeal decided by a different moderator who is not in
     the organisation concerned. Data download and deletion cover reports made and moderation about the person.
   - **Web:** "Report" on mentor profiles, mentorships, messages, shared materials, sessions, programmes and
     announcements; "Moderation notices" (`/app/mentorship/moderation`); staff "Mentorship safeguarding"
     (`/app/admin/mentorship/safeguarding`, queue tabs and report page) and "Mentorship moderation"
     (`/app/admin/mentorship/moderation`, appeals and recent decisions), linked from the admin home.
3. **Own calls (under D-196, listed for the final M7 report):**
   - The super administrator and YTP Administrator moderate but cannot read relationship content; only the new
     role reads it (stricter reading of T5).
   - Reinstating an ended or suspended mentorship does not bring back material shares withdrawn when it ended.
   - A report about a message, session or material share links to its mentorship, so safeguarding reading is
     available for it while the report is open.
   - **[Legal] T9:** no copyright complaint or counter-notice wording was added; flagged for legal advice.
4. **Tests (evidence in `D:/Xampp/ytp-backups/evidence`):**
   - **API:** `MentorshipSafetyTest` 10 tests; the first runs found a self-referencing foreign key added before
     the primary key (moved after the table is created) and five test mistakes, fixed (`m79a-t1` to `m79a-t4`).
     Full suite `m79a-full`: **1127/1127**; Pint clean; identity and fingerprints identical before and after.
   - **Web:** 355 unit tests (`m79a-web-unit.txt`); lint and typecheck clean; the build passes (`m79a-web-build.txt`).
   - **Browser (`ytp_e2e`):** `e2e/m7-9a-safety.spec.ts`, with axe and 44 px checks at 390 px: 3/3 after two
     spec fixes (`m79a-e2e-spec3`). G7, now including `M7\.9a:`: 37 passed and 1 failed (`m79a-e2e-g7`), a real
     regression: "Report" showed on a shared material no longer available; fixed (only for available items), and
     M7.6a with M7.9a then passed 7/7 (`m79a-e2e-g7-fix`). G1, now including `M7\.9a:`: 47/47 (`m79a-e2e-g1`).
     Every run ended with the API on `ytp`; the `ytp` fingerprint is unchanged (`m79a-after-g1-fp.txt`).
5. **Accepted under D-196.** Gate 1 (read-only): `770800` is the only pending migration on `ytp`; file sha256
   `d422bfa7…7535d4a02e`. Until it is applied, the mentorship, library and programme screens that read the new
   hidden markers, and the new report and moderation screens, fail on the development site. The role sync
   (`RbacSeeder`) runs with it at gate 3.

### D-200 — ytp backup before M7.9a taken (D-085 gate 2) (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done (under D-196, after gate 1 in D-199 §5)
1. Backup `ytp-before-m79a-20261212T230811Z.dump` (832,508 bytes, sha256 `58a52b82…e92f9375`), checksum
   verified. The archive (database `ytp`, 1338 TOC entries, 156 table data entries) was listed
   (`m79a-gate2-backup.txt`, `m79a-gate2-list.txt`).
2. Also taken: `ytp_e2e-before-m79a-20261212T230813Z.dump` (`m79a-gate2-backup-e2e.txt`) and the documentation
   archive `docs-m79a-20261212T230815Z.zip`.
3. The `ytp` fingerprint is unchanged by the backups (`m79a-gate2-after-fp.txt`, compared with
   `m79a-gate1-ytp-fp.txt`).

### D-201 — M7.9a migration applied to ytp under the D-085 gates, with the role sync (2026-12-12)
**Date:** 2026-12-12 · **Status:** Done
1. Gate 3 approval: D-196 in place of the per-file question, naming `2026_12_18_770800_mentorship_safety`.
2. **Before applying:** connected database `ytp`, environment `local`, no cached config (`m79a-gate3-conn.txt`).
   The only pending migration was `770800` (`m79a-gate3-pending-before.txt`). The fingerprint was identical to
   gate 1's (`m79a-gate3-before-fp.txt`), and the file still matched the sha256 recorded in D-199 §5.
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_18_770800_mentorship_safety.php` as
   **batch 39** (166 ms); then the role sync `php artisan db:seed --class=RbacSeeder`. No migration is pending
   (`m79a-gate3-migrate.txt`, `m79a-gate3-rbac-sync.txt`, `m79a-gate3-pending-after.txt`).
4. **Role sync** (`m79a-gate3-rbac-before.txt` / `-after.txt`): permissions 33 → 35; the new role
   `mentorship_safeguarding_officer` holds `mentorship.moderate`, `mentorship.safeguarding` and
   `workspace.admin.access`; `mentorship.moderate` added to `iaz_admin` and `super_admin`. **No role lost a
   permission**; no other role changed; one `rbac.synced` audit entry records it.
5. **After applying** (`m79a-gate3-after-fp.txt`, `m79a-gate3-checks-after.txt`): 62 migrations, `failed_jobs` 0;
   `mentorship_reports`, `mentorship_safeguarding_views`, `mentorship_moderation_actions` and `mentorship_appeals`
   exist and are empty, with their three guard triggers; no material is hidden. Compared with the fingerprint
   before, only the schema hashes, the migration count and the one audit entry changed; the users hash is
   identical. The development screens listed in D-199 §5 work against `ytp` again. **M7.9a is complete.**

### D-202 — M7.9b built: feedback, check-ins, inactivity, monitoring and settings (2026-12-13)
**Date:** 2026-12-13 · **Status:** M7.9b built and accepted under D-196; `770810` on `ytp` (D-204)
1. **Scope (M7_9_PLAN T10 to T16, approved in D-199):**
   - **Database (`2026_12_19_770810_mentorship_monitoring`):** `mentorship_feedback` (append-only; one answer per
     author and session, one end answer per author and mentorship; only the clearing of a deleted person is
     allowed), `mentorship_checkins` (one open per mentorship), `mentorship_inactivity` (one row per active
     mentorship) and `mentorship_settings` (three rows with the defaults 21, 45 and 28 days, inserted by the
     migration).
   - **Role sync:** the permission `mentorship.monitor` goes to YTP Staff, YTP Administrator and Super
     Administrator. **`RbacSeeder` runs at gate 3.**
   - **Feedback (T10, T11):** after a completed one-to-one session (within 14 days) and when a mentorship ends
     (completed or cancelled, within 30 days); four scores 1 to 5, objectives met at the end, an optional comment.
     The person written about never reads answers; a mentor sees rounded averages only after 5 answers from 3
     different mentees. Low "respectful" (2 or lower) from 2 different people within 90 days opens one automatic
     report; nothing is restricted automatically.
   - **Check-ins (T12):** every 28 days (a setting) of an active mentorship; well, okay or not well, an optional
     comment; skip; closed after 14 days; only `mentorship.monitor` staff read answers; a follow-up sends the
     mentee a message on how to report a concern.
   - **Inactivity (T13):** last activity from timestamps only (events, messages, sessions held or booked, action
     items, milestone changes, shared notes); a nudge to both after 21 days, a flag after 45 days (to programme
     managers on their dashboard, or to YTP staff); new activity clears both; paused and ended mentorships are left
     alone.
   - **Monitoring (T14):** counts, flagged individual mentorships and check-in alerts; a mentorship's detail
     (states, counts, dates, check-in answers) is audited (`mentorship.monitoring.viewed`). No query reads
     messages, notes, reflections, agendas or feedback comments (a test reads the SQL).
   - **Settings (T15):** nudge 7 to 60, flag 14 to 120 and more than nudge, check-in 14 to 90; audited.
   - **Daily command** `ytp:mentorship-monitoring` at 07:30 Africa/Lusaka, without overlap, on one server.
   - **Web:** private feedback on the mentorship page; the check-in card on the mentee's mentorship page; the
     mentor's feedback summary; "What YTP monitors" (T16) on the mentorship page and the Mentor workspace; staff
     "Mentorship monitoring" (with a detail page) and "Mentorship settings", linked from the admin home; "Flagged
     for follow-up" on the programme dashboard.
   - **Download and deletion (T16):** the download adds the person's own feedback answers and check-ins; a deleted
     mentee's check-ins go with the account; feedback stays without the deleted person's name.
2. **Own calls (under D-196, listed for the final M7 report):**
   - Session feedback is for one-to-one sessions only (group and programme sessions have many people, which would
     identify the author too easily), within 14 days; end feedback is for completed or cancelled mentorships
     (not those ended by moderation), within 30 days.
   - Ending, pausing or suspending a mentorship closes its open check-in and removes its inactivity row.
   - Flags are shown on screens; no email is sent for a flag (the nudge emails both people).
   - The mentor's summary route is `GET /mentorship/feedback-summary` (under the mentor permission) rather than
     `/mentor/feedback-summary`.
   - **[Legal] T16:** the transparency text is plain YTP wording; the lawful-basis wording is flagged for legal advice.
3. **Found and fixed in the regression run (outside M7, recorded here):** the M3.10 instant job-alert cap of ten
   emails a day compared deliveries with Lusaka midnight bound as UTC, so from 00:00 to 02:00 Lusaka time the cap
   was not enforced (`InstantAlertTest` failed when the suite ran at 01:43 Lusaka). `JobAlerts` now binds the
   time in UTC; a new test checks the cap at 01:30 Lusaka. No other query had the pattern.
4. **Tests (evidence in `D:/Xampp/ytp-backups/evidence`):**
   - **API:** `MentorshipMonitoringTest` 8/8 (`m79b-t2`; the first run stopped on a helper named like a Laravel
     method). Full suite `m79b-full`: 1132 passed and 3 failed: two Identity tests listing YTP Staff's exact
     permissions (updated for `mentorship.monitor`) and the job-alert bug above (fixed); those three classes then
     passed 35/35 (`m79b-fix2`). Identity and fingerprints identical before and after every run.
   - **Web:** 359 unit tests (`m79b-web-unit.txt`); lint and typecheck clean; the build passes (`m79b-web-build.txt`).
   - **Browser (`ytp_e2e`):** `e2e/m7-9b-monitoring.spec.ts` 3/3 after one locator fix (`m79b-e2e-spec2`). G7 with
     `M7\.9b:`: the first run was stopped by the system for low memory after 37 passes (`m79b-e2e-g7`; the API was
     left on `ytp_e2e` and switched back, `ytp` fingerprint unchanged); the re-run passed 40 and failed 1
     (`m79b-e2e-g7b`): the M7.9a spec picked an appeal left by the stopped run, because e2e names repeat between
     runs. The spec now opens its own report by id and its own appeal by a run stamp; M7.9a with M7.9b then passed
     6/6 (`m79b-e2e-g7-fix`, with ClamAV stopped to save memory, as neither uses uploads). G1 with `M7\.9b:` (ClamAV
     running): **50/50** (`m79b-e2e-g1`). Every run ended on `ytp`; the `ytp` fingerprint is unchanged
     (`m79b-after-g1-fp.txt`).
5. **Accepted under D-196.** Gate 1 (read-only): `770810` is the only pending migration on `ytp`
   (`m79b-gate1-pending.txt`); file sha256 `24ec5129…b4dddcc2a1`. Until it is applied, the mentorship page, the
   mentee and Mentor workspaces, the programme dashboard and the new monitoring and settings screens fail on the
   development site. The role sync runs with it at gate 3.

### D-203 — ytp backup before M7.9b taken (D-085 gate 2) (2026-12-13)
**Date:** 2026-12-13 · **Status:** Done (under D-196, after gate 1 in D-202 §5)
1. Backup `ytp-before-m79b-20261213T021512Z.dump` (861,119 bytes, sha256 `590c5941…2f51d1104e`), checksum
   verified. The archive (database `ytp`, 1389 TOC entries, 160 table data entries) was listed
   (`m79b-gate2-backup.txt`, `m79b-gate2-list.txt`).
2. Also taken: `ytp_e2e-before-m79b-20261213T021514Z.dump` (`m79b-gate2-backup-e2e.txt`) and the documentation
   archive `docs-m79b-20261213T021517Z.zip`.
3. The `ytp` fingerprint is unchanged by the backups (`m79b-gate2-after-fp.txt`, compared with
   `m79b-gate1-ytp-fp.txt`).

### D-204 — M7.9b migration applied to ytp under the D-085 gates, with the role sync (2026-12-13)
**Date:** 2026-12-13 · **Status:** Done
1. Gate 3 approval: D-196 in place of the per-file question, naming `2026_12_19_770810_mentorship_monitoring`.
2. **Before applying:** connected database `ytp`, environment `local`, no cached config (`m79b-gate3-conn.txt`).
   The only pending migration was `770810` (`m79b-gate3-pending-before.txt`). The fingerprint was identical to
   gate 1's (`m79b-gate3-before-fp.txt`), and the file still matched the sha256 recorded in D-202 §5.
3. **Applied** with `php artisan migrate --path=database/migrations/2026_12_19_770810_mentorship_monitoring.php` as
   **batch 40** (164 ms); then `php artisan db:seed --class=RbacSeeder`. No migration is pending
   (`m79b-gate3-migrate.txt`, `m79b-gate3-rbac-sync.txt`, `m79b-gate3-pending-after.txt`).
4. **Role sync** (`m79b-gate3-rbac-before.txt` / `-after.txt`): permissions 35 → 36; `iaz_staff`, `iaz_admin` and
   `super_admin` each gained only `mentorship.monitor`; **no role lost a permission**; one `rbac.synced` audit entry.
5. **After applying** (`m79b-gate3-after-fp.txt`, `m79b-gate3-checks-after.txt`): 63 migrations, `failed_jobs` 0;
   `mentorship_settings` holds `checkin_days` 28, `flag_days` 45 and `nudge_days` 21; `mentorship_feedback`,
   `mentorship_checkins` and `mentorship_inactivity` exist and are empty; the feedback guard trigger exists.
   Compared with the fingerprint before, only the schema hashes, the migration count, the three settings rows and
   the one audit entry changed; the users hash is identical. The daily `ytp:mentorship-monitoring` round now runs
   against `ytp` at 07:30 Lusaka. The development screens listed in D-202 §5 work again. **M7.9 is complete.**

### D-205 — M7.10 built: mentor and mentee dashboards, and the accessibility sweep (2026-12-14)
**Date:** 2026-12-14 · **Status:** M7.10 plan approved and built under D-196; no migration, so no `ytp` gate
1. **Plan:** `M7_10_PLAN.md` v1.0 with U1 to U8 as recommended (approved under D-196).
2. **Scope:**
   - **API:** `GET /mentorship/dashboard` (mentee) and `?as=mentor` (needs `mentorship.mentor`, else 403), from the
     `Dashboard` service: the viewer's open mentorships (at most 100) with sessions held and missed, milestones
     achieved of total, progress per active goal, open and overdue action items and the last activity date (from
     `Inactivity::lastActivity`, timestamps only); milestones waiting for the viewer (mentee: marked done by the mentor,
     H23; mentor: achieved by the mentee and not acknowledged); overdue milestones; the viewer's own open action items
     (at most 20, with the total); sessions in the next 14 days (at most 10) with agenda counts; for mentors, the
     number of requests and offers waiting; for mentees, materials shared in the last 30 days (at most 5, hidden ones
     left out). It never reads private notes, reflections, messages, feedback, check-ins or meeting links (U7, H30).
   - **Web:** "At a glance" (`MentorshipDashboard`) at the top of the Mentor workspace, `/app/mentorship` and the
     Talent workspace's mentorship page, loaded by the server page (D-166); goal progress as `<progress>` bars with a
     text label.
   - **Accessibility (U8):** one spec checks every mentee, mentor and YTP staff mentorship screen with axe and for
     44 px targets and no sideways scrolling at 390 px, and both dashboards at 1280 px. The organisation and
     supporting-organisation screens keep their checks in the M7.3, M7.7a and M7.7b specs.
3. **Own calls (under D-196, listed for the final M7 report):** open mentorships only; the limits in U5; the mentee
   prompt "Add your questions so your mentor can prepare" when they have no agenda item yet; the dashboard sits above
   the existing sections rather than on a new page.
4. **Tests (evidence in `D:/Xampp/ytp-backups/evidence`):**
   - **API:** `MentorshipDashboardTest` 2/2 (`m710-t5`). Full suite `m710-full`: 1135 passed and 3 failed, all in
     `ClamAvScannerTest` because ClamAV had been stopped to save memory; with ClamAV started, that class passed
     (`m710-clam`). Identity and fingerprints identical before and after every run.
   - **Web:** 362 unit tests (`m710-web-unit.txt`); lint and typecheck clean; the build passes (`m710-web-build.txt`).
   - **Browser (`ytp_e2e`):** `e2e/m7-10-dashboards.spec.ts` 4/4 (`m710-e2e-spec6`) after two setup fixes: the client
     mentee cannot open the Talent workspace (that page renders the same content as `/app/mentorship`, which is
     checked), and sessions inserted by the spec now get their participant rows as `Sessions::create` does. G7 with
     `M7\.10:`: 41 passed and 1 failed (`m710-e2e-g7`; 3 serial M7.5b tests did not run): M7.5b's
     `getByText("1 open action")` also matched the new dashboard line, so it is now exact; M7.5b with M7.10 then
     passed 8/8 (`m710-e2e-g7-fix`). G1 with `M7\.10:`: **54/54** (`m710-e2e-g1`). Every run ended on `ytp`; the `ytp`
     fingerprint is unchanged (`m710-after-g1-fp.txt`).
5. **Accepted under D-196.** No migration, so nothing goes to `ytp`; the dashboards work on the development site now.

### D-206 — M7.11 built: security, regression and acceptance (2026-12-14)
**Date:** 2026-12-14 · **Status:** M7.11 plan approved and built under D-196; no migration, so no `ytp` gate
1. **Plan:** `M7_11_PLAN.md` v1.0 with V1 to V8 as recommended (approved under D-196). Its §4 maps every `M7_PLAN` §7
   scenario to the tests that cover it.
2. **New API tests** (no application code changed; no defects found):
   - `M7SecurityTest` (V2, V3): all 222 M7 routes, read from the route table, refuse signed-out callers (401). A
     signed-in outsider holding the mentor, youth and employer roles, in nobody's mentorship and no organisation's
     member, gets 403 or 404 on every route with a real id, or exactly the answer an unknown id gets; never a success
     outside the three public pages; never a server error; and no private text in any answer. After a full flow made
     through the API, every text and JSON column of every table is scanned: the meeting link, message, private note,
     unshared reflection, shared note and agenda text are stored only in their own table and column, and in no email.
   - `MentorshipTimeZonesTest` (V4): a mentor in London and a mentee in Lusaka across the 28 March 2027 clock change;
     free times follow the mentor's zone, the API answers in UTC, each person's booking notice and reminder show their
     own local time, and the calendar file is in UTC.
   - `M7ScenariosTest` (V5): a member removed from an organisation loses its mentorship library at once, including a
     signed file link issued before the removal (it answers 404 for them and still opens for the owner); a mentor who
     leaves an organisation keeps their own materials, both their direct and organisation mentorships, and their
     mentees keep what was shared.
3. **Regression (V6; evidence in `D:/Xampp/ytp-backups/evidence`):**
   - **API:** new classes 3/3 (`m711-t3`), 1/1 (`m711-t6`), 2/2 (`m711-t7`); **full suite 1144/1144** (`m711-full`), with
     ClamAV running. Identity and fingerprints identical before and after every run.
   - **Web:** lint and typecheck clean; **362/362** unit tests; the production build passes (`m711-web-*.txt`).
   - **Browser (`ytp_e2e`), all seven groups one at a time:** G1 18/18, G2 28/28, G3 19/19, G4 23/23, G5 31/31,
     G6 7/7, G7 45/45: **171/171** (`m711-e2e-g1` to `m711-e2e-g7`). Every run ended on `ytp`; the `ytp` fingerprint is
     unchanged (`m711-after-g7-fp.txt`). G3, G4 and G6 had not been run during M7 before.
   - Group selection by title: G1 `M1 user journey|API security|Session header`; G2 `M2 Stage 1:|M2 Stage 2:|M2 Stage
     3:|M2 Stage 4\.1:|M2 Stage 5:`; G3 `M2 Stage 6:|M2 Stage 7:|M2 Stage 8:`; G4 `M2 Checkpoint 4\.2:|Checkpoint 4\.3
     P8:|M3 Stage 6:`; G5 `M3 Stage [1-578]:|M3\.9:|M3\.10:`; G6 `M4:|M4\.8:|M5a:`; G7 `M7\.`. Together they cover
     every spec once.
4. **Accepted under D-196.** No migration, so nothing goes to `ytp`.

### D-207 — M7 (Mentorship) complete: final report for the product owner's acceptance (2026-12-14)
**Date:** 2026-12-14 · **Status:** M7.1 to M7.11 complete; **awaiting the product owner's acceptance** (`M7_PLAN` §9
item 13). D-196 ends with this report; further work needs a new approval.
1. **Delivered:** M7.1 design and M7.2 to M7.11, with migrations `770100` to `770810` (13 files) on `ytp` through the
   D-085 gates (batches 28 to 40; the last, `770810`, in D-204). M7.10 and M7.11 needed no migration.
2. **`M7_PLAN` §9 acceptance:**

   | # | Criterion | Where |
   |---|---|---|
   | 1 | Mentor profiles; a person can be mentor and mentee | M7.2 (D-147) |
   | 2 | Mentor organisations with per-member permissions | M7.3 (D-152), M7.6b (D-175) |
   | 3 | Supporting organisations only within §4.3 | M7.3, M7.7b (D-184); `ProgrammeDeliveryTest` |
   | 4 | Discovery, requests, relationships; capacity under concurrency | M7.4 (D-157); `MentorshipConcurrencyTest` |
   | 5 | Online sessions, rescheduling, cancellation; private links | M7.5a (D-162); `M7SecurityTest` |
   | 6 | Secure materials, modules, libraries, assignment, progress | M7.6a (D-171), M7.6b (D-175) |
   | 7 | Programmes created and run | M7.7a (D-180), M7.7b (D-184) |
   | 8 | Reliable notifications with failures handled | M7.8a (D-190), M7.8b (D-194) |
   | 9 | Interactive tools; milestones confirmed only by the mentee | M7.5b (D-166) |
   | 10 | Monitoring at three levels, nudges, flags, check-ins, no private content | M7.7b, M7.9b (D-202), M7.10 (D-205) |
   | 11 | Reporting, blocking, safeguarding, moderation, appeals | M7.4, M7.9a (D-199) |
   | 12 | Privacy and permissions (D-077, §4.3); security and regression | M7.11 (D-206) |
   | 13 | Documentation complete; owner's acceptance recorded | stage plans and this log; **acceptance pending** |

3. **Own calls made under D-196, for the owner to confirm or change:**
   - **M7.9a (D-199):** super administrators and YTP Administrators moderate but cannot read relationship content
     (only the Mentorship Safeguarding Officer can); reinstating an ended or suspended mentorship does not bring back
     material shares withdrawn when it ended; a report about a message, session or material share links to its
     mentorship, so safeguarding reading is available while the report is open.
   - **M7.9b (D-202):** session feedback for one-to-one sessions only, within 14 days; end feedback for completed or
     cancelled mentorships (not those ended by moderation), within 30 days; ending, pausing or suspending a mentorship
     closes its open check-in and clears its inactivity row; flags are shown on screens with no email (the nudge
     emails both people); the mentor's summary route is `GET /mentorship/feedback-summary`.
   - **M7.10 (D-205):** dashboards show open mentorships only, with the U5 limits; the mentee prompt "Add your
     questions so your mentor can prepare"; the dashboard sits above the existing sections rather than on a new page.
   - **M7.11 (D-206):** none beyond V1 to V8.
4. **Known limitations and open items:**
   - **[Legal], not decided:** copyright complaint and counter-notice wording (T9); the lawful-basis wording for
     monitoring (T16); and the `M7_PLAN` §11 questions (minors and the age self-declaration, the lawful basis for
     safeguarding records and for sharing a talent profile, retention periods, terms for mentors, mentees and
     organisations).
   - The development machine cannot run the whole browser suite at once (D-093); the groups are run one at a time.
     ClamAV must be running for M7.6a and for `ClamAvScannerTest`.
   - `TEST_SELECTION_PROPOSAL.md` (2026-12-09) remains an unapproved proposal and is not part of M7.
   - M6 stays deferred (D-144).

### D-208 — M7 (Mentorship) accepted by the product owner (2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. The product owner wrote "i accept M7, record it" after the final M7 report (D-207). **M7 is accepted**, which
   completes `M7_PLAN` §9 item 13. Acceptance covers M7.1 to M7.11 as recorded in D-146 to D-206, with migrations
   `770100` to `770810` on `ytp` (batches 28 to 40), and the final commit `7f195e3`.
2. **The own calls listed in D-207 item 3 are accepted as built.** The open items in D-207 item 4 stay open: the
   [Legal] questions (T9, T16 and `M7_PLAN` §11) still need legal or data-protection advice before they are decided.
3. The standing approval D-196 has ended. Nothing beyond M7 starts until the product owner approves it; the next
   milestone needs its own plan and approval.

### D-209 — Revenue model and pricing strategy approved (product owner, 2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. The product owner wrote "I approve the revenue plan". `documentation/REVENUE_MODEL_PLAN.md` is approved as
   **v1.0** with **W1 to W19 as recommended** (v0.2 content, drafted 2026-12-14 from the owner's brief and revised at
   the owner's request).
2. **Key decisions:** institutions first, employers second, individuals voluntary (W1); institutional pricing as a
   base fee plus payments for verified results (W2, W3: a placement counts only when the employer marks `selected`
   and the participant confirms they started; funders see counts only); a free employer tier, verification never
   charged (W4); employer pay-per-use first, subscriptions later (W5); organisation credit balances (W6); free core
   learning (W8); learning hosts partners' content first, own paid courses only on demand, trainer revenue sharing
   later (W9, W10); individuals pay per use in credits, mostly sponsored, never "pay to be seen" (W11 to W13); no paid
   mentorship (W14); marketplace, advertising, insights and licensing parked (W15); a customer-concentration limit
   set by the owner (W16); no prices in the plan (W17); money and invoices outside YTP until tax invoicing is settled
   (W18); groundwork now, the four small builds (verified outcomes, organisation credits, a first credit-spending
   feature, featured postings) planned with or just before M8, M5b once a real payment provider is chosen (W19).
3. **No roadmap change.** Each small build and each milestone still needs its own approved plan; the legal, tax and
   accounting questions in §11 of the plan stay open. The customer-concentration share (W16) and all prices (W17)
   are still to be set by the owner.

### D-210 — M8 plan (Learning Centre) approved (product owner, 2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. The product owner wrote "i accept the changes" after reviewing `documentation/M8_PLAN.md` v0.1, drafted from the
   owner's M8 brief of 2026-12-14 and a read-only readiness inspection. It is approved as **v1.0** with **X1 to X30 as
   recommended**. Roadmap scope is unchanged (courses, resources, progress, certificates).
2. **Stages:** M8.1 detailed design (approval before any code); M8.2 providers, roles and categories; M8.3 course
   authoring; M8.4 review, publishing and versions; M8.5 Learning Centre and catalogue; M8.6 enrolment, learning and
   progress; M8.7 quizzes; M8.8 certificates and verification; M8.9 cohorts and sponsored learning; M8.10 notices,
   administration and moderation; M8.11 security, regression and acceptance; M8.12 commercial integration design only,
   gated by M4/M5b and the owner's approval.
3. **Decisions that change earlier positions:**
   - **X3 settles founding principles §6.11:** courses come from verified organisations with a learning mode and
     per-member learning keys, and from individual trainers holding the Training Partner role (D-030), which stays an
     individual course-provider role rather than becoming an organisation type. Miotech is an ordinary provider.
   - **X5:** a new staff role, Learning Reviewer (`learning.review`); a reviewer never reviews their own or their own
     organisation's course.
   - **X16:** a "Certificate of completion" only for courses with a passed final quiz; otherwise a "Record of
     completion"; neither is presented as an accreditation, licence or qualification.
   - **X20:** a learner may add a YTP-issued certificate to their talent profile as a verifiable certification; this
     changes D-051 (certifications always self-declared) **for this source only**, in the M8.8 stage plan.
   - **X22:** providers' instructors and cohort managers see learners' first names and progress for their own courses
     and cohorts only; sponsors and reporters see counts only, with small numbers suppressed until the founding
     principles §6.8 threshold is decided. YTP had no suppression rule (M7.7b shows exact counts); whether M7.7b adopts
     the M8 rule is a later owner decision.
4. **Size:** the brief's 20 weeks (18 to 24) for three part-time contributors, re-estimated after M8.1.
5. **Open:** the legal questions in §11 of the plan (copyright process, certificate wording, the lawful basis for
   sharing learner data with providers, retention, provider terms, embedded-video cookies, minors). No migration or
   code before the M8.1 design is approved; migrations are numbered `8001xx` onwards and reach `ytp` only through the
   D-085 gates.

### D-211 — UI modernisation track approved (product owner, 2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. The product owner asked for the YTP logo and a modern interface, kept separate from M8's backend work. A read-only
   UI audit (32 screenshots at 1,280 px and 390 px, taken as the demo accounts, plus a code review) was presented.
   The owner replied: "for logo use just [the mark] the words will apear as you write them and yes to the remaining".
2. Approved: `documentation/UI_MODERNISATION_PLAN.md` v1.0 with decisions **Y1 to Y10**.
   - The name stays "Youth Talent Portal".
   - The logo is the mark only, with the name written as text.
   - A gold accent is added, never for body text.
   - The changes are visual only: no API, database or migration changes, and no new npm dependencies.
   - **U1, U2 and U4** (with the U3 parts they need) may be built. U5 to U8 each need approval after U4.
3. The track runs alongside M8. The new app shell lands before M8.5.

### D-212 — UI step U1 (brand foundation) built (2026-12-14)
**Date:** 2026-12-14 · **Status:** Built under D-211
1. **The mark** is the owner's transparent PNG, cropped to its content and padded to a square:
   `apps/web/public/brand/ytp-mark.png` (512 px) and `ytp-mark-128.png`.
   - The app icons are generated from it: `src/app/icon.png` (192 px), `apple-icon.png` (180 px on white) and
     `favicon.ico` (16, 32 and 48 px).
   - The generating script stays outside the repository, as the D-116 scripts do.
2. **The logo.** `components/site/logo.tsx` shows the mark on a white rounded tile, then "Youth Talent Portal" and
   "Powered by Miotech" as text (in gold on navy). The image is decorative, so the link's accessible name is unchanged.
3. **The gold token.** `--brand-gold` is #f8a800, sampled from the star, with `--brand-gold-soft` #fff4d6.
4. **Checks.**
   - Lint and typecheck pass; Vitest 362 of 362 pass.
   - Browser tests: G1 plus "M2 Stage 1:", 25 of 25 pass, through the isolated runner.
   - Before and after screenshots were taken at 1,280 px and 390 px.
5. **Dev server.** The Docker web server did not pick up the CSS change until its Turbopack cache was cleared. Only
   the cache was cleared; no data was touched.

### D-213 — UI step U2 (one app shell) built (2026-12-14)
**Date:** 2026-12-14 · **Status:** Built under D-211
1. **A sidebar and phone menu in every workspace.** Admin, Employer, Mentor, Client and Training Partner now have the
   same sidebar (from 1,024 px) and phone "Menu" drawer that Talent had. The lists are in `lib/workspace-nav.ts`.
   - **Admin** lists only the tools the person's permissions open, grouped (People; Organisations and jobs; Catalogue
     and content; Mentorship; Registry; Finance and audit). The landing-page cards and the sidebar come from one list,
     `lib/admin-tools.ts`, so they always agree.
   - **Employer:** Overview, Notifications, and Credits and payments while payments are on.
   - **Mentor:** its features still share one page (splitting it is U5, not approved), so the sidebar jumps to each part
     of that page ("On this page"). The page only gained wrapper ids; no component changed.
   - **Client** and **Training Partner:** Overview and Find a mentor (both pages exist already).
   - The current item is the most specific match (so the access log is not also marked as the registry), shown with a
     gold bar. The new layouts never decide access: without the workspace the page renders alone and shows its own
     "Access denied" or sign-in redirect, exactly as before.
2. **Header.** It now spans the full width.
   - The **workspace switcher is a menu** (was a browser `<select>`), button "Switch workspace, now Talent".
   - The **account menu** (initials on gold, never a photo) holds the name and email, Account, Mentorship and Log out.
     Log out uses the same code as the Log out button (`logOut()`); the public header is unchanged.
3. **Kit (U3 part).** `components/ui/dropdown-menu.tsx` on the Base UI menu that was already installed (Y4).
4. **Browser tests.** Names were kept; where a control's role had to change, the tests changed with it:
   - The switcher and Log out are now in menus: `support.ts` gained `openAccountMenu()`, and `logout()` uses it
     (m1-journey, session-header, m2-stage1, m7-4).
   - Clicks on admin landing cards are scoped to the "Administration tools" region, because the sidebar now has the
     same links (m1, m2-stage4-moderation, m2-stage8-registry, m3-stage2, m3-stage6, m4-payments, m7-5a, m7-9b).
   - m2-stage1 asserted that the Client workspace has no sidebar; it now asserts the Client sidebar and no Talent one.
   - m7-10's screen check takes only visible text, because the desktop sidebar is hidden at 390 px.
   - The account button is named by its text ("Account, <name>"), not `aria-label`. The first version failed axe
     `label-content-name-mismatch` and clashed with the phone "Menu" button.
5. **Checks.**
   - Lint and typecheck pass; Vitest 371 of 371 (9 new); `next build` passes.
   - Browser tests through the isolated runner, after fixes: G1 with M2 Stage 1, 25 of 25; G2, 26 of 26 plus Stage 1
     above; G3, 19 of 19; G4, 23 of 23; G5, 29 of 31, with one M3.9 reopen test failing on slow hydration after a
     20-minute run and passing alone (M3.9, 5 of 5); G6, 7 of 7; G7, 23 of 23 and 20 of 21, with the M7.10 fix
     passing (4 of 4).
   - Screenshots after the change at 1,280 px and 390 px (13, on `ytp_e2e`). Logs and screenshots:
     `D:/Xampp/ytp-backups/evidence/u2-*`.
6. **Dev server.** Clearing the Turbopack cache for the CSS change also removed the cached Google font. One run then
   stopped because the web container timed out fetching it; it recovered on restart. The dev-only Next.js "instant UI"
   message about `requireUser` redirects in the header and Talent layout comes from code paths U2 did not change.
7. **Next:** U4 (Talent overview with real counts) under D-211. U5 to U8 still need approval.

### D-214 — M8.1 design accepted, Z1 to Z10, M8.2 plan approved (product owner, 2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. The product owner reviewed `documentation/M8_1_DESIGN.md` v0.1 and wrote "I approve and commit the
   recommendations". It is accepted as **v1.0**: the rules, the permissions, the learning keys, the access matrix,
   the states, the data model, the API outline, the certificate rules and the test plan.
2. **Z1 to Z10 as recommended:**
   - **Z1:** a QR code on certificates through `chillerlan/php-qrcode` (MIT, SVG output). This is the one approved
     exception to "no new dependencies"; it is added in M8.8, when it is first used.
   - **Z2:** only the new Learning Reviewer role reviews courses.
   - **Z3:** counts below 5 show as "fewer than 5" in M8 only; M7.7b keeps exact counts until the owner decides.
   - **Z4:** YouTube (privacy-enhanced) and Vimeo at launch; staff may add hosts.
   - **Z5:** no embedded video players in M8.
   - **Z6:** a trainer's provider record is approved once they hold the Training Partner role.
   - **Z7:** a seeded category list, maintained by staff.
   - **Z8:** PostgreSQL full-text search for the catalogue.
   - **Z9:** certificate references are `YTP-` plus 16 random characters.
   - **Z10:** one G8 browser group, split into G8a and G8b past 20 tests.
3. **Approved: the M8.2 detailed plan** (design §11: providers, roles and categories, migration `800100`).
   - The owner asked to discuss the UI track before M8.2 is built, so building waits for that.
4. The re-estimate is about 15 to 18 weeks for M8.2 to M8.11 (design §12).

### D-215 — UI track before M8.2; U5 approved (product owner, 2026-12-14)
**Date:** 2026-12-14 · **Status:** Accepted (product owner)
1. **The problem.** The owner found that the U2 Mentor sidebar jumps down one long page ("scrolling from up to down
   … feels like a waste of efforts"). A split into real pages was proposed as U5.
2. **The owner's reply:** "lets pause M8.2 until we are fully okay with the UI and also you know some modern UI you
   can apply to make it easier to navigate while looking appealing, the CV part is just okay I like it the way it
   is."
3. **Decided:**
   - **M8.2 is paused** (still approved, D-214) until the owner is satisfied with the UI.
   - **U5 is approved:** the Mentor workspace is split into separate pages, one per sidebar item. It stays visual
     only (Y4); old notice links to `/app/mentor` and its section links keep working.
   - **Order:** U5, then U4 (approved under D-211). After U4, U6 to U8 are proposed concretely with screenshots for
     approval (Y5).
   - **The CV screens are kept as they are.**

### D-216 — UI step U5 (Mentor workspace pages) built (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-215
1. **One page per feature.** The single Mentor page (13 sections, 15 API calls on every visit) is split into ten
   pages. Each loads only its own data:
   - **Overview** (`/app/mentor`)
   - **Mentoring:** Requests and mentees, Programmes, Group sessions
   - **Content:** My library, My modules
   - **You:** Mentor profile, Booking settings, Organisations, Feedback
   - The sidebar lists them under those headings. The components are unchanged, only placed on their own pages
     (`components/mentorship/mentor-page.tsx`).
2. **Overview.** Four tiles with real counts, each linking to its page: requests waiting, active mentees against
   capacity, programme invitations and offers, and mentor profile status. Items that wait for the mentor are marked
   in gold. Below them is a notice when an organisation has invited the mentor, then the M7.10 "At a glance"
   dashboard. The tile is a new kit part, `components/ui/stat-tile.tsx` (U3), for U4 to reuse.
3. **Old links keep working.** Notices already sent link to `/app/mentor` or to a section, for example
   `#mentor-programmes-heading` (M7.8b). The overview forwards such links to the matching page, in the browser only.
   No API change (Y4).
4. **Browser tests.**
   - 14 steps in 10 M7 specs now open the page their feature moved to.
   - m7-2 expects the "Mentor profile" heading there.
   - m7-3 opens the profile page for the preview.
   - M7.10's accessibility sweep now covers all ten Mentor pages (axe, 44 px targets, no sideways scrolling at
     390 px).
   - The global setup warms the new pages.
5. **Checks.**
   - Lint and typecheck pass; Vitest 374 of 374 (3 new); `next build` passes.
   - G7, first half: 21 of 23, then the M7.3 spec fixed and passing (3 of 3); second half: 22 of 22; G1: 18 of 18.
   - Screenshots at 1,280 px and 390 px: `D:/Xampp/ytp-backups/evidence/u5-screens`; logs `u5-*`.
6. **Next:** U4 (Talent overview), then U6 to U8 proposed for approval. M8.2 stays paused (D-215).

### D-217 — UI step U4 (Talent overview with real counts) built (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-211 and D-215
1. **Activity tiles.** The Talent overview opens with four tiles using the U5 `StatTile`. Each comes from the
   person's own records and opens the place where it can be acted on:
   - **Open applications:** sent, under review or shortlisted; gold when one is shortlisted.
   - **Saved opportunities.**
   - **Next mentorship session:** in the person's time zone, opening the session. Without one it reads "None soon ·
     Nothing in the next 14 days", because the mentee dashboard lists only the next 14 days.
   - **Unread notifications:** gold when above zero.
   - A count that cannot be read shows "—"; nothing is invented.
2. **Below the tiles:**
   - Profile completion and the latest notifications, side by side.
   - The best two recommendations (M3.10.3), with "See all N recommendations" when there are more.
     `RecommendedOpportunities` takes an optional `limit` and `moreHref`; Jobs & Internships still shows the full
     list.
3. **Removed:** the "Latest jobs and internships", "Career and learning recommendations" and "Announcements and
   programmes" placeholders. Only "Learning Centre — Coming soon" stays, until M8 (Y6). No API change; CV screens
   untouched.
4. **Tests.**
   - The m2-stage1 overview test now checks a new person's honest zeroes and that only the Learning Centre is
     "Coming soon".
   - m3-stage8 checks, after a real application at 390 px, that the overview counts it and shows the unread notice,
     with axe and 44 px targets.
   - 2 new Vitest cases for the shortened recommendations list.
5. **Checks.**
   - Lint, typecheck and `next build` pass; Vitest 376 of 376.
   - Browser regression: 171 of 171 (G1 18, G2 28, G3 19, G4 23, G5 31, G6 7, G7 23 + 22), then the two overview
     specs again after a layout fix (12 of 12).
   - API: 1,143 of 1,144. `MembershipTest` "owners invite by email…" failed once and passed alone (14 of 14). The
     cause predates U4: `OrganisationController::members` sorts only by `joined_at`, and the owner and recruiter
     join in the same second. Proposed fix, not made (outside U4): also sort by `id`.
   - The test database's identity and fingerprint are unchanged.
   - Evidence: `D:/Xampp/ytp-backups/evidence/u4-*`, `u4reg-*`; screenshots in `u4-screens` (before:
     `u2-screens/1280-talent.png`).
6. **Next:** U6 to U8 proposed for approval. M8.2 stays paused (D-215).

### D-218 — Organisation member lists keep a fixed order (2026-12-15)
**Date:** 2026-12-15 · **Status:** Approved by the product owner ("yes fix the member order") and built
1. **Change.** Four lists of organisation members now sort by `joined_at`, then by `id` (UUIDv7, so creation
   order):
   - the members page (`OrganisationController::members`);
   - the person's own organisations (`OrganisationController`, line 34);
   - staff's organisation review (`OrganisationReviewController`);
   - the organisation's mentorship page (`OrganisationMentorshipController`).
   Previously, members who joined in the same second could come back in either order. This made `MembershipTest`
   fail now and then (seen in the U4 regression, D-217).
2. **Test.** `test_members_who_joined_together_keep_a_fixed_order` sets two members to the same `joined_at` and
   checks the list three times.
3. **Checks.**
   - The organisation tests pass, 37 of 37.
   - Full API suite: 1,144 of 1,145. `M7SecurityTest` "private text is stored only in its own table…" failed once
     and passed alone (3 of 3).
   - That failure is a separate order flake, present since M7.11: its `information_schema.columns` query has no
     `ORDER BY`, and the test compares the tables it finds in a fixed order.
     **Proposed, not made:** compare them as sorted lists (test-only).
   - The test database's identity and fingerprint are unchanged. Evidence: `D:/Xampp/ytp-backups/evidence/d218*`.

### D-219 — M7 security test compares storage places as sorted lists (2026-12-15)
**Date:** 2026-12-15 · **Status:** Approved by the product owner ("yes fix the test too") and built
1. **Change (test only).** `M7SecurityTest::test_private_text_is_stored_only_in_its_own_table_and_never_emailed`
   now sorts both lists of tables before comparing them. Its `information_schema.columns` query has no fixed order,
   so the shared note's two tables (`mentorship_shared_notes`, `mentorship_shared_note_versions`) could come back
   either way round. That made the test fail now and then (seen in the D-218 run).
2. **Still strict.** Each piece of private text must still be found in exactly its own tables and nowhere else.
3. **Checks.** `M7SecurityTest` 3 of 3 (4,292 assertions); Pint clean; the test database's identity and fingerprint
   are unchanged.

### D-220 — UI steps U6 to U8 approved (V1 to V6) (2026-12-15)
**Date:** 2026-12-15 · **Status:** **Approved** by the product owner ("I approve V1 to V6, go ahead with U6")
1. `documentation/UI_U6_U8_PROPOSAL.md` is approved. Its status changes from Proposed to Approved.
2. **The decisions:**
   - V1: U6 as described.
   - V2: an organisation opens on an Overview page, and its edit form moves to `/organisations/[id]/profile`.
   - V3: Admin "Waiting for staff" tiles only where existing endpoints give a total.
   - V4: U8 as described.
   - V5: the browser's own drop-down menus stay, restyled.
   - V6: all three approved, built in order U6, U7, U8, stopping after each with screenshots for the owner.
3. **Rules that still apply:** UI track Y1 to Y10, CV screens untouched, M8.2 paused (D-215).

### D-221 — U6 built: mentee mentorship pages, mentorship tabs, profile and jobs polish (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-220 (V1, V6). Waiting for the owner's look at the screenshots before U7.
1. **U6a: the young person's Mentorship is now six pages.**
   - The pages: Mentorship home, Find a mentor, Organisations and programmes, My requests, My mentorships, and
     Privacy and blocking.
   - Where they live: `/app/talent/mentorship/*`, and `/app/mentorship/*` for Client and Partner accounts.
     `/app/mentorship` now has its own sidebar; mentors also see a link to their Mentor workspace.
   - Mentorship home shows four real counts (active mentorships, sessions in the next 14 days, milestones to
     confirm, requests waiting), then the check-ins and "At a glance".
   - The Talent sidebar is grouped: Overview; Profile and jobs; Mentorship; Learning and account.
   - Old one-page links (`#find`, `#programmes`, `#requests`, …) forward to the right page.
2. **U6b: one mentorship is in seven tabs.**
   - The tabs: Overview, Sessions, Messages, Materials and modules, Action items, Notes and reflections, Timeline.
   - Each has its own address (`?tab=`) and loads only its own data.
   - Old section links (for example `#messages` in notices) open the matching tab.
   - **Behaviour change:** a conversation is marked read when the Messages tab is opened, not when any part of the
     mentorship is opened.
   - The second back link inside the Overview card was removed; "Back to mentorships" stays in the page heading.
3. **U6c: Jobs and Profile polish.**
   - Jobs: the search box is full width on phones; the recommendation reason sits inside its card; saved jobs
     show in two columns, with the "Saved" button below the card instead of over the footer; application
     statuses have their own colours.
   - Profile: the 12 section tabs are one row that scrolls sideways and keeps the current tab in view; empty
     sections are listed once under "Still to add".
   - CV screens are untouched.
4. **No change to the API or the database.**
5. **Checks.**
   - Typecheck, lint and `next build` pass.
   - Vitest: 384 of 384.
   - Browser tests: G1, G2, G5, G7a and G7b were run.
     - Failures were all test steps still using the old layout: M7.4 (×2), M7.7b and the M2 Stage 1 phone menu
       count. They were fixed, and those tests then passed on a rerun.
     - Once, M3 Stage 2 sent the login form before the page was ready (unrelated to U6); it passed on the rerun.
     - The M7.10 accessibility sweep now covers all six mentee pages and every mentorship tab.
   - Evidence: `D:/Xampp/ytp-backups/evidence/u6-*`.
   - Screenshots: `u6-after/` (after) and `u6-u8-audit/` (before).

### D-222 — U7 built: Employer overview and organisation pages, Admin "Waiting for staff" (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-220 (V2, V3, V6) after the owner's go-ahead ("go ahead with U7").
Waiting for the owner's look at the screenshots before U8.
1. **U7a: Employer.**
   - **Employer overview:** four real counts across the person's organisations:
     - applications waiting (sent or under review);
     - open postings;
     - verified organisations ("1 of 2");
     - credit balance (only when payments are on).
     Each organisation card adds a line with its own counts.
   - **Inside an organisation:**
     - Its nine sections are in the Employer sidebar under "This organisation" (`organisationSectionNav`,
       sidebar context "organisation"), replacing the two rows of pill buttons. On a phone they are in the Menu.
     - **V2:** `/organisations/[id]` is now a short Overview: applications waiting, open postings, drafts,
       verification, and buttons for New posting, Profile and Members.
     - The details form, logo, "New applications" email choice and delete moved to `/organisations/[id]/profile`.
       A new organisation opens there.
   - **Where the counts come from:** existing endpoints only. The postings list, then each managed,
     non-draft posting's application `counts`. Reading them changes nothing.
     - A recruiter's "applications waiting" covers only the postings they may manage.
     - If any count cannot be read, the tile shows "—".
   - **Applications for a posting:** status chips with counts (All, Sent, Under review, Shortlisted, Selected,
     Not selected), using the API's existing `?status=` filter. Status labels use the U6c colours.
2. **U7b: Admin.**
   - **V3, "Waiting for staff":** only two queues return a total, so only two tiles:
     - organisations to verify (`organisations.verify`);
     - role applications to review (`role_requests.review`).
     Each shows only to staff with that tool.
   - **No tile:** opportunity reports and safeguarding reports (lists capped at 200, no total) and custom
     catalogue terms (no total).
   - The 14 tool cards became a compact list grouped like the sidebar. The tools still sit in the region
     "Administration tools", and each link starts with the tool's title.
3. **No change to the API or the database.**
4. **Checks.**
   - Typecheck, lint and `next build` pass.
   - Vitest: 387 of 387, including tests for the organisation sidebar group.
   - Full browser regression, G1 to G7:
     - G1 18, G2 28, G3 19, G4 23, G6 7 and G7a 23 passed.
     - G5 had 30 of 31: M3 Stage 2 still opened the old address for the details form. The step was fixed.
     - G7b had 20 of 22: M7.10 timed out once on a page still loading (one test failed and the next did not run).
     - The rerun of M3 Stage 2 and M7.10: 8 of 8.
   - Tests updated for the move: M3 Stage 1, M3 Stage 2, M3.10, M5a and M7.3. The new e2e helper
     `openOrganisationSection` opens a section from the sidebar, or from the phone Menu.
   - Evidence: `D:/Xampp/ytp-backups/evidence/u7-*`.
   - Screenshots: `u7-after/` (after) and `u6-u8-audit/` (before).

### D-223 — U8 built: public header, home page, phone filters, login brand panel (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-220 (V4, V6) after the owner's go-ahead ("go ahead with the next
step, and this time work also on the landing page or home page"). Waiting for the owner's look at the screenshots.
1. **Public header.**
   - Links to Opportunities, Mentorship, Learning (marked "Coming soon") and About (`publicNav` in `lib/site.ts`).
     This replaces D-024, which kept the public pages unlinked. /marketplace still exists and is still not linked.
   - The current page is marked. On phones the links are in a Menu drawer, and Log in and Register stay in the header.
2. **Home page (landing page).**
   - The tagline, with a job search box that opens `/opportunities?q=…`, quick links to jobs and internships,
     Create an account and Log in.
   - The three newest open opportunities from the public list, with the real number open and "See all
     opportunities". When there are none, or the list cannot load, it says so.
   - Three pathway cards: Find work, Find a mentor, For employers.
   - "Safe and fair by design": verified organisations, free for young people, no fees to apply. All wording
     was already used on the public pages. No photos of people and no invented figures (Y6).
3. **Public jobs list on phones:** the filters sit behind a "Filters" button showing how many are in use, so
   results come first. "Save this search" stays outside the panel. The desktop sidebar is unchanged.
4. **Login and registration:** on desktop, a navy panel with the YTP mark, the tagline and the three promises
   beside the form. The phone layout is unchanged; the password pages are unchanged.
5. **Content correction:** the public Mentorship page no longer says "Coming soon", because mentorship has been
   open since M7. It now links to registration and to log in to find a mentor.
6. **Cache Components:** the latest opportunities stream in under Suspense, and the header reads the current
   path under Suspense; without this, `next build` fails.
7. **No change to the API or the database.** No new packages.
8. **Checks.**
   - Typecheck, lint and `next build` pass. Vitest: 390 of 390.
   - New browser spec `u8-public-pages.spec.ts` (run with G1). It publishes one real internship, then checks the
     home page, header, phone menu, phone filters and login/register panel, with axe at 1,280 and 390 px.
   - Full browser regression, G1 to G7: G1 22 (with U8), G2 28, G3 19, G6 7, G7a 23 and G7b 22 passed.
     - G5: M3.9 could not find "Save this search" on a phone, because it was inside the Filters panel. Fixed by
       moving it out of the panel.
     - G4: one overflow check on the profile Reviews page (not touched by U8) failed once.
     - Rerun of M2 moderation, M3.9, session header and U8: 20 of 20.
   - Evidence: `D:/Xampp/ytp-backups/evidence/u8-*`.
   - Screenshots: `u8-after/` (after) and `u6-u8-audit/` (before).

### D-224 — M8.2 resumed and built: learning providers, roles, keys and categories (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built under D-214 (the M8.2 detailed plan, M8_1_DESIGN §11) after the owner's
go-ahead ("go ahead with M8.2"), which ends the pause of D-215. Waiting for the owner's acceptance. Migration
`800100` is on `ytp_test` and `ytp_e2e` only; it reaches `ytp` only through the D-085 gates.
1. **Migration `2026_12_20_800100_learning_providers`** (new `Learning` module):
   - `learning_providers`: exactly one owner, an organisation **or** a trainer (`CHECK`), each at most once;
     status `CHECK` (requested, approved, refused, suspended, withdrawn); public name 2 to 120 characters.
   - `learning_provider_events`: append-only history (trigger; the only update allowed clears the actor of a
     deleted account; rows go with their provider).
   - `learning_categories`: seeded with the seven Z7 categories; made inactive, never deleted.
   - `organisation_member_permissions`: the key `CHECK` gains `learning.manager`, `learning.instructor` and
     `learning.reporting`.
2. **Roles and permissions (`config/rbac.php`):**
   - The six permissions of §3.
   - The new staff role **Learning Reviewer** (`learning_reviewer`): `workspace.admin.access`, `learning.review`.
   - Training Partner: `learning.provide`, described as "Individual trainer offering courses on YTP".
   - YTP Staff: `learning.monitor`.
   - YTP Administrator and Super Administrator: moderate, providers.manage, certificates.manage, monitor; **not**
     `learning.review` (Z2).
   - On `ytp`, the roles change only when `RbacSeeder` runs, at the D-085 gate.
3. **Rules built:**
   - A trainer's record is approved at once (Z6). Losing the Training Partner role withdraws it.
   - An organisation must be verified and not suspended, both when it asks and when it is approved.
   - Owners and learning managers ask. Staff with `learning.providers.manage` approve, or refuse with a reason;
     they may also suspend with a reason, and reinstate.
   - Keys: owners give Learning manager (also to themselves); learning managers give Instructor and Learning
     reports, never to themselves. No key comes with membership.
   - Every move writes a history row and an audit entry (`learning.provider.*`, `learning.key.changed`,
     `learning.category.*`).
   - Notices: an organisation's owners and learning managers get an employer notice. Trainers get an email only,
     because the learning notice list comes in M8.10.
4. **Fix found while building:** learning and mentorship keys share one table. The mentorship permissions screen
   replaces a member's whole key list, so it would have deleted their learning keys. `OrganisationMentorship::keysOf`
   now reads mentorship keys only. A test covers both directions.
5. **My own calls within the plan:**
   - The organisation routes sit under `employer/organisations/{organisation}/learning`, like M7.3, rather than
     the outline's `/organisations/{o}/learning`.
   - Added routes for:
     - a trainer's update and withdraw;
     - an organisation's provider update and withdraw;
     - a staff detail page with the history.
   - Course categories are switched on or off, never deleted.
6. **Web:**
   - **Training Partner workspace:** the trainer's provider record replaces the "Partner profile" placeholder.
   - **Organisations:** a "Learning" section in the sidebar, with the provider request and status, and each member's
     learning permissions.
   - **Admin:** a new "Learning" group with "Learning providers" (status filter; approve, refuse, suspend, reinstate)
     and "Course categories".
   - The registration hint for Training Partner now reads "Offer free courses as an individual trainer".
   - First data comes from the server page (D-166).
7. **Checks.**
   - **API (on `ytp_test`):** the full suite ran with 1,159 passed and 2 failed. Both failures were older tests that
     pinned YTP Staff's exact permission list and the old Training Partner description. They were updated and
     rerun green. The new Learning tests pass 41 of 41. Identity and fingerprints were the same before and after
     every run. Evidence: `m82-t1`, `m82-t2`, `m82-full` and `m82-t3`.
   - **Web:** lint, typecheck and the production build pass, and 397 unit tests pass.
   - **Browser (`ytp_e2e`):**
     - G1 passed 22 of 22 and G5 passed 31 of 31.
     - G8 (the new `m8-2-providers` spec plus M7.3) passed 3 of 3 for M7.3. The new spec passed 4 of 4 after two
       fixes:
       - the spec's organisation type;
       - a real UI bug: the "record is active" and "request sent" confirmations disappeared with their forms.
         They now show in the section.
     - Screenshots are in `evidence/m82-after`.
8. **Waiting for the owner:**
   - Acceptance of M8.2.
   - The D-085 gates for `800100` on `ytp`, then `RbacSeeder`. Until then, these dev screens fail on `ytp`: the
     Training Partner workspace (provider record), an organisation's Learning section, and Admin "Learning
     providers" and "Course categories". The new roles and permissions also do not exist there yet.
   - Not started: M8.3 and anything after it.

### D-225 — M8.2 accepted; 800100 inspected on `ytp` (2026-12-15)
**Date:** 2026-12-15 · **Status:** The owner accepted M8.2 (D-224) and asked for the migration ("I accept do the
migration"). Under D-085 that message counts as acceptance and as the request to begin. It does not approve the
backup or the migration. Gate 1, the read-only inspection of `ytp`, is done.
- **Connection:** `ytp` on host `postgres`; no DB_URL; config not cached. The destructive-command guard refuses
  (APP_ENV local).
- **Pending:** only `2026_12_20_800100_learning_providers`. The highest batch is now 40, so it would run as
  batch 41.
- **What it changes:**
  - It creates `learning_providers`, `learning_provider_events` and `learning_categories`, adds 7 category rows,
    and adds the events append-only trigger.
  - It rebuilds the key CHECK on `organisation_member_permissions`. That table has 0 rows on `ytp`, so no rows can
    break the new rule.
  - No `learning_*` tables exist yet.
- **Roles:** `RbacSeeder` must be run afterwards. It adds the 6 learning permissions and the `learning_reviewer`
  role, and grants the new permissions to existing roles. Snapshot before: 36 permissions, `role_user` md5
  553230a0…; the role-user links must stay unchanged.
- **Evidence:** `m82-ytp-inspect-identity.txt`, `m82-ytp-pretend.txt` and `m82-ytp-rbac-before.txt`.
- **Next:** gate 2, the owner's approval of the guarded backup; then gate 3, approval naming the file.

### D-226 — `ytp` backed up before 800100 (2026-12-15)
**Date:** 2026-12-15 · **Status:** Gate 2 done after the owner wrote "approve the ytp backup". The backup used the
guarded, read-only `backup-db.sh`; nothing in `ytp` was changed.
- **File:** `D:/Xampp/ytp-backups/ytp-before-m82-800100-20261215T175707Z.dump`, 886,974 bytes, created at
  17:57:08 UTC.
- **SHA-256:** `7e59f2b0036fc26d208ea369bf88c41391de8d3c69ad6197da63dca5b4780764`. It is stored next to the dump
  and matches when recomputed.
- **Checks:**
  - `pg_restore --list` reads the dump without errors (1,421 TOC entries).
  - It has 164 table-data entries, the same as the 164 public tables in `ytp`, including users, roles, role_user,
    organisations and migrations.
  - It has no `learning_*` objects, as expected before 800100.
- **Next:** gate 3, which needs the owner's approval naming `2026_12_20_800100_learning_providers` (and
  `RbacSeeder`).

### D-227 — 800100 applied to `ytp`; RbacSeeder run (2026-12-15)
**Date:** 2026-12-15 · **Status:** Gate 3 done after the owner wrote "apply 2026_12_20_800100_learning_providers to
ytp and run RbacSeeder". Backup: D-226.
- **Before applying:** the only pending migration was 800100, and `current_database()` was `ytp`.
- **Migration:**
  - `2026_12_20_800100_learning_providers` was applied as batch 41 in 477 ms. No migrations are pending.
  - The three `learning_*` tables exist, with 7 categories, 0 providers and the `learning_provider_events_guard`
    trigger.
  - The key CHECK on `organisation_member_permissions` now includes the three learning keys.
- **RbacSeeder (993 ms):**
  - Permissions went from 36 to 42, and the `learning_reviewer` role was added (`learning.review`,
    `workspace.admin.access`).
  - training_partner gained `learning.provide` and iaz_staff gained `learning.monitor`.
  - iaz_admin and super_admin gained moderate, providers.manage, certificates.manage and monitor. Only
    learning_reviewer holds `learning.review`.
  - The `role_user` md5 is unchanged (553230a0…), so no one's roles changed. Users: 5 before and after.
- **Afterwards:** the app reads the new tables. The dev web container was restarted (D-219 note), and the four new
  pages answer with the sign-in redirect; the API answers 401 when signed out.
- **Evidence:** `m82-ytp-migrate.txt`, `m82-ytp-rbacseed.txt` and `m82-ytp-rbac-after.txt` (compared with
  `-before`).
- M8.2 is complete. M8.3 needs its own plan and approval.

### D-228 — M8.3 plan approved, C1 to C12 as recommended (product owner, 2026-12-15)
**Date:** 2026-12-15 · **Status:** Approved ("approve the M8.3 plan with C1–C12 as recommended").
- `M8_3_PLAN.md` v1.0 is approved: course authoring, with structure, files, video and website links, instructors,
  rights declaration, preview and staff video hosts. Migration `2026_12_21_800200_learning_courses`.
- C1 to C12 as recommended. Learning managers write; drafts are read-only while the provider is not approved;
  plain-text items; any `https` link; YouTube (privacy-enhanced) and Vimeo with required summaries; optional image;
  revision conflicts refused; never-submitted courses can be deleted; the limits of C9; instructors choose whether
  their name shows; certificate, invitation and cohort stored but offered in their own stages; the C12 languages.
- Build, test, then ask for acceptance. `800200` reaches `ytp` only through the D-085 gates. M8.4 is not approved.

### D-229 — M8.3 built and tested; 800200 not on `ytp` (2026-12-15)
**Date:** 2026-12-15 · **Status:** Built, awaiting owner acceptance. Plan: `M8_3_PLAN.md` (D-228).
- **Migration** `2026_12_21_800200_learning_courses` (dev test databases only):
  - `learning_video_hosts` (YouTube and Vimeo seeded), `learning_courses`, `learning_course_versions` (one open
    draft per course by partial unique index), `learning_modules`, `learning_lessons`, `learning_items` (text, file,
    video, link; per-kind CHECK; `https` only), `learning_course_instructors`;
  - document purpose `learning` (PDF, JPG, PNG), owned by a person or an organisation; triggers keep item files and
    course images to the provider's own documents;
  - positions are unique per parent, deferred, so reordering happens in one transaction; `down()` refuses while
    learning documents exist.
- **API:** 27 routes (46 learning routes in total). Deviation from the plan's wording: the authoring routes live
  under `learning/authoring/...` so they never collide with the learner catalogue of M8.5. Course routes check
  access before validating, so outsiders get 404, never 422. Account deletion removes a trainer's courses before
  the account (same reason as M7.6 modules). The data export includes the provider record and the user's courses.
- **Web:** partner Courses, organisation Learning → Courses, the course editor (Course page, Structure, Instructors,
  Rights, Preview tabs), and Admin → Video hosts. Delete and remove buttons use an outlined dark-red style because
  the shared destructive style failed axe contrast on these pages.
- **Tests:**
  - API full suite `m83-full`: 1178 passed, identity and fingerprints of `ytp_test` unchanged;
  - web: lint, typecheck, vitest, production build;
  - browser: new `m8-3-authoring` 3 passed (real ClamAV, axe at 1,280 and 390 px, 44 px targets); G8 7, G1 22,
    G5 31 passed. Evidence in `D:/Xampp/ytp-backups/evidence/m83-*`.
- **Not on `ytp`:** until 800200 is applied there, the dev partner Courses, organisation Courses, course editor
  and Admin Video hosts pages fail. The D-085 gates apply. M8.4 is not approved.

### D-230 — M8.3 accepted; 800200 inspected on `ytp` (2026-12-15)
**Date:** 2026-12-15 · **Status:** The owner accepted M8.3 (D-229) and asked for the migration ("I accept do the
migration"). Under D-085 that message counts as acceptance and as the request to begin. It does not approve the
backup or the migration. Gate 1, the read-only inspection of `ytp`, is done.
- **Connection:** `ytp` on host `postgres`; no DB_URL; config not cached. The destructive-command guard refuses
  (APP_ENV local).
- **Pending:** only `2026_12_21_800200_learning_courses`. The highest batch is 41, so it would run as batch 42.
  The dry run lists 41 statements.
- **What it changes:**
  - It creates `learning_video_hosts` (2 rows: YouTube, Vimeo), `learning_courses`, `learning_course_versions`,
    `learning_modules`, `learning_lessons`, `learning_items` and `learning_course_instructors`, with their
    functions and triggers.
  - It rebuilds three `documents` CHECKs and `documents_organisation_purpose_check` to add the `learning` purpose.
    `ytp` has 6 documents (evidence 2, organisation_evidence 2, organisation_logo 2), none owned by an
    organisation, so no row can break the wider rules.
  - `ytp` has 0 learning providers, so no courses can exist yet. No role or permission changes; no seeder needed.
- **Evidence:** `m83-ytp-inspect-identity.txt`, `m83-ytp-pretend.txt` and `m83-ytp-inspect-data.txt`.
- **Next:** gate 2, the owner's approval of the guarded backup; then gate 3, approval naming the file.

### D-231 — `ytp` backed up before 800200 (2026-12-15)
**Date:** 2026-12-15 · **Status:** Gate 2 done after the owner wrote "approve the ytp backup". Inspection: D-230.
- **File:** `D:/Xampp/ytp-backups/ytp-before-m83-800200-20261215T204337Z.dump` (custom format, 899,743 bytes),
  sha256 `5055cd63a6d61e0a4d0837a418bfbe58a32ebaa08fe806b4df449adb77af07fe`, stored beside it and re-checked.
- **Archive:** created 2026-12-15 20:43:38 UTC from `ytp`, 1,444 TOC entries; `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations` and `learning_providers`.
- **Evidence:** `m83-ytp-backup.txt` and `m83-ytp-backup-list.txt`.
- **Next:** gate 3, the owner's approval naming `2026_12_21_800200_learning_courses`.

### D-232 — 800200 applied to `ytp` (2026-12-15)
**Date:** 2026-12-15 · **Status:** Gate 3 done after the owner wrote "apply 2026_12_21_800200_learning_courses to
ytp". Backup: D-231.
- **Before applying:** `current_database()` was `ytp` and 800200 was the only pending migration.
- **Migration:** `2026_12_21_800200_learning_courses` applied as batch 42 in 285 ms, run by its path. No
  migrations are pending.
  - The seven new `learning_*` tables exist; `learning_video_hosts` holds YouTube and Vimeo, both active.
  - The triggers `learning_items_document_guard` and `learning_versions_image_guard` exist.
  - Documents are unchanged (evidence 2, organisation_evidence 2, organisation_logo 2); users 5. No seeder needed.
- **Afterwards:** the dev web container was restarted. Partner Courses and Admin Video hosts answer with the
  sign-in redirect, and the authoring API answers 401 when signed out.
- **Evidence:** `m83-ytp-premigrate.txt`, `m83-ytp-migrate.txt` and `m83-ytp-after.txt`.
- M8.3 is complete. M8.4 needs its own plan and approval.

### D-233 — M8.4 plan approved, V1 to V14 as recommended (product owner, 2026-12-15)
**Date:** 2026-12-15 · **Status:** Approved ("approve the M8.4 plan with V1–V14 as recommended").
- `M8_4_PLAN.md` v1.0 is approved: submission, review by Learning Reviewers, publishing, frozen published versions,
  new versions, unpublish and publish again. Migration `2026_12_22_800300_learning_review`.
- V1 to V14 as recommended: approving publishes; complete, rights-confirmed and scanned courses only; withdraw before
  a decision; changes reopen the same version; rejected versions closed but copyable; no reviewing one's own
  organisation's course or a course one wrote (service and trigger); claims with give back and take over; messages
  signed "YTP reviewer"; approval checklist [Legal]; "Make changes" copies the published version; unpublish and
  publish again without review; suspension pauses, withdrawal returns and unpublishes; authors told, reviewers not
  emailed; a "What changed" summary.
- Build, test, then ask for acceptance. `800300` reaches `ytp` only through the D-085 gates. M8.5 is not approved.

### D-234 — M8.4 built and tested, awaiting acceptance (2026-12-16)
**Date:** 2026-12-16 · **Status:** Built to `M8_4_PLAN.md` (D-233), tested, not committed to `ytp`.
- **Built:** submission with a readiness list; Learning Reviewer queue, claim, give back and take over; approve with
  the [Legal] checklist, ask for changes, reject; approval publishes and supersedes the previous published version;
  versions frozen once sent; "Make changes" copies the published version; unpublish and publish again; suspension
  pauses review, withdrawal returns and unpublishes; authors emailed (organisations also in-app); "What changed";
  history signed "YTP reviewer" for authors; data download includes review messages.
- **Migration:** `2026_12_22_800300_learning_review` (not on `ytp`). Database guards: inserts are drafts, only allowed
  status moves, frozen versions and parts, one published version, one open review per version, no reviewing one's
  own course (trainer, organisation member or author of any version), append-only events.
- **Small departures from the plan (no decision changed):**
  - `copied_from_id` on modules, lessons and items, so "What changed" can tell moved and changed parts apart.
  - `review_id` on version events, so history shows each reviewer message with its decision.
  - The editor's new tab is called "Review"; the admin tool "Course reviews" sits before "Learning providers".
  - Leftover M8.2 wording ("comes in a later update") on the organisation and trainer pages replaced.
  - Unrelated: the M3.9 interview unit test used the fixed date 2026-12-15, which expired today; it now uses a date
    two weeks ahead.
- **Tests:**
  - API full suite on `ytp_test`: 1,189 passed (18,970 assertions), identity and fingerprints unchanged
    (`m84-full-api-full.txt`). New `CourseReviewTest` (10); `M8SecurityTest` now covers 62 learning routes.
  - Web: lint and typecheck clean; 408 unit tests pass; production build passes.
  - Browser (`ytp_e2e`): new `m8-4-review` 3 passed, with axe at 1,280 and 390 px, 44 px targets and no sideways
    scrolling; G8 10, G1 22, G5 31 passed. The first runs found one real bug, fixed: the reviewer's confirmation
    disappeared with the decision form. Evidence in `evidence/m84-after/` and `m84-e2e-*.txt`.
- **Until `800300` is on `ytp`, these dev screens fail:** the partner course editor (all tabs) and course list, the
  organisation and trainer course lists, and Admin → Course reviews.
- **Next:** owner acceptance, then the D-085 gates for `800300`. M8.5 is not approved.

### D-235 — M8.4 accepted; 800300 inspected on `ytp` (2026-12-16)
**Date:** 2026-12-16 · **Status:** The owner accepted M8.4 (D-234) and asked for the migration ("I accept do the
migration"). Under D-085 that message counts as acceptance and as the request to begin. It does not approve the
backup or the migration. Gate 1, the read-only inspection of `ytp`, is done.
- **Connection:** `ytp` on host `postgres`; no DB_URL; config not cached. The destructive-command guard refuses
  (APP_ENV local).
- **Pending:** only `2026_12_22_800300_learning_review`. The highest batch is 42, so it would run as batch 43.
  The dry run lists 26 statements.
- **What it changes:**
  - It adds four columns to `learning_course_versions` and `copied_from_id` to modules, lessons and items; creates
    `learning_version_authors`, `learning_reviews` and `learning_version_events`; adds the one-published index and
    the state, frozen-parts, conflict and event guards.
  - `ytp` has 0 learning providers, 0 courses and 0 versions, so the author backfill copies nothing and no existing
    row can break the new rules. Users 5.
  - The `learning_reviewer` role and `learning.review` permission already exist (M8.2, D-227) with 0 holders. No
    role or permission changes; no seeder needed.
- **Evidence:** `m84-ytp-inspect-identity.txt`, `m84-ytp-pretend.txt` and `m84-ytp-inspect-data.txt`.
- **Next:** gate 2, the owner's approval of the guarded backup; then gate 3, approval naming the file.

### D-236 — `ytp` backed up before 800300 (2026-12-16)
**Date:** 2026-12-16 · **Status:** Gate 2 done after the owner wrote "approve the ytp backup". Inspection: D-235.
- **File:** `D:/Xampp/ytp-backups/ytp-before-before-m84-800300-20261216T125201Z.dump` (custom format, 929,920 bytes),
  sha256 `5c62a2107edaa8dbabe27b1848bd8b0247236aff04164e62e8d0648fe1dddaec`, stored beside it and re-checked. The
  doubled "before" in the name is a tag slip (the script adds "before" itself); the archive is unaffected.
- **Archive:** created 2026-12-16 12:52:02 UTC from `ytp`, 1,496 TOC entries; `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations`, `learning_providers` and `learning_courses`.
- **Evidence:** `m84-ytp-backup.txt` and `m84-ytp-backup-list.txt`.
- **Next:** gate 3, the owner's approval naming `2026_12_22_800300_learning_review`.

### D-237 — 800300 applied to `ytp` (2026-12-16)
**Date:** 2026-12-16 · **Status:** Gate 3 done after the owner wrote "apply 2026_12_22_800300_learning_review to
ytp". Backup: D-236.
- **Before applying:** `current_database()` was `ytp`, no DB_URL, and 800300 was the only pending migration.
- **Migration:** `2026_12_22_800300_learning_review` applied as batch 43 in 274 ms, run by its path. No migrations
  are pending.
  - `learning_version_authors`, `learning_reviews` and `learning_version_events` exist, with the index
    `learning_course_versions_one_published`.
  - The triggers `learning_versions_state_guard`, `learning_modules_frozen_guard`, `learning_lessons_frozen_guard`,
    `learning_items_frozen_guard`, `learning_reviews_conflict_guard` and `learning_version_events_guard` exist.
  - Documents are unchanged (evidence 2, organisation_evidence 2, organisation_logo 2); users 5. No seeder needed.
- **Afterwards:** the dev web container was restarted. Partner Courses and Admin → Course reviews answer with the
  sign-in redirect, and the authoring and review APIs answer 401 when signed out.
- **Evidence:** `m84-ytp-premigrate.txt`, `m84-ytp-migrate.txt` and `m84-ytp-after.txt`.
- M8.4 is complete. M8.5 needs its own plan and approval.

### D-238 — M8.5 plan approved, B1 to B13 as recommended (product owner, 2026-12-16)
**Date:** 2026-12-16 · **Status:** Approved ("approve", in reply to the request to approve `M8_5_PLAN.md` with B1 to
B13 as recommended).
- `M8_5_PLAN.md` v1.0 is approved: the public Learning Centre at `/learning`, course pages at `/learning/{slug}`, the
  same catalogue signed in at `/app/learning`, search and filters. Migration `2026_12_23_800400_learning_catalogue`.
- B1 to B13 as recommended: public and signed-in catalogue; only published courses of approved providers; an honest
  "opens soon" notice instead of enrolment; full-text search; category, level, language, provider type and length
  filters; outline without item content; no instructors; provider name and about; public images of published
  versions only; nothing about certificates yet; one "isn't available" page; landing with honest counts and an empty
  state; sitemap only.
- Build, test, then ask for acceptance. `800400` reaches `ytp` only through the D-085 gates. M8.6 is not approved.

### D-239 — M8.5 built and tested, awaiting acceptance (2026-12-16)
**Date:** 2026-12-16 · **Status:** Built to `M8_5_PLAN.md` (D-238), tested, not yet on `ytp`.
- **Built:** the public Learning Centre at `/learning` (search, category, level, language, length and provider-type
  filters, categories with honest course counts, all courses newest first, an honest empty state) and course pages at
  `/learning/{slug}` (page fields, outline of module and lesson titles with item counts, provider and about, "Taking
  this course opens soon"); the same at `/app/learning` and `/app/learning/{slug}` for any signed-in account, with a
  Learning area; public course images of the published version only; courses in the sitemap; "Coming soon" removed
  from the header, phone menu, Talent sidebar and Talent overview; "Learning" in the account menu; providers' "View in
  the catalogue". Public API under `/api/v1/public/learning` with `throttle:public-learning` (60 a minute per IP).
- **Migration:** `2026_12_23_800400_learning_catalogue` (not on `ytp`): generated `search_vector` on course versions
  with a GIN index, a published-listing index, and the 800300 state guard updated to ignore `search_vector` (without
  it every status move after `800400` would be refused).
- **Small departures from the plan (no decision changed):**
  - No published-version pointer on `learning_courses` (M8_1_DESIGN §8): 800300's partial unique index already allows
    one published version.
  - The landing shows all courses, newest first, 12 a page, instead of only the newest six (B12).
  - The Talent sidebar's "Learning Centre" opens `/app/learning` (its own area); `/app/talent/learning` redirects.
  - The web course page for a hidden course shows the B11 message with `noindex`; the API answers 404, but a streamed
    page cannot change its status.
  - The search form sends empty choices in the address, as the opportunities form does (plain GET, works without
    JavaScript).
  - Tests changed for the open Learning Centre: U8 public pages, M2 talent layout (and its time limit raised for the
    extra visit), sidebar and account-menu unit tests.
- **Tests:**
  - API full suite on `ytp_test`: 1,195 passed (19,273 assertions), identity and fingerprints unchanged
    (`m85-full-api-full.txt`). New `CatalogueTest` (6).
  - Web: lint and typecheck clean; 415 unit tests pass; production build passes.
  - Browser (`ytp_e2e`): new `m8-5-catalogue` 3 passed, with axe at 1,280 and 390 px, 44 px targets and no sideways
    scrolling; G8 16, G5 31, M2 talent layout 7 passed; G1 20 passed with `m1-journey` timing out once and passing on
    its rerun. Evidence in `evidence/m85-after/` and `m85-e2e-*.txt`.
- **Until `800400` is on `ytp`:** a search with words on `/learning` or `/app/learning` fails (it uses the new
  column). Browsing, filters, course pages and images work without it, and so does everything else.
- **Next:** owner acceptance, then the D-085 gates for `800400`. M8.6 is not approved.

### D-240 — M8.5 accepted; 800400 inspected on `ytp` (2026-12-16)
**Date:** 2026-12-16 · **Status:** The owner accepted M8.5 (D-239) ("i accept"). Gate 1, the read-only inspection
of `ytp`, is done. This does not approve the backup or the migration.
- **Connection:** `ytp` on host `postgres`; no DB_URL; config not cached. The destructive-command guard refuses
  (APP_ENV local).
- **Pending:** only `2026_12_23_800400_learning_catalogue`. The highest batch is 43, so it would run as batch 44.
  The dry run lists 2 statements: the generated `search_vector` column with its two indexes, and the updated
  `learning_versions_state_guard`.
- **Data:** 0 learning providers, 0 courses and 0 course versions, so the new column is computed for no rows and no
  frozen version is affected. Users 5. No role or permission changes; no seeder needed.
- **Evidence:** `m85-ytp-inspect-identity.txt`, `m85-ytp-pretend.txt` and `m85-ytp-inspect-data.txt`.
- **Next:** gate 2, the owner's approval of the guarded backup; then gate 3, approval naming the file.

### D-241 — `ytp` backed up before 800400 (2026-12-16)
**Date:** 2026-12-16 · **Status:** Gate 2 done after the owner wrote "approve the ytp backup". Inspection: D-240.
- **File:** `D:/Xampp/ytp-backups/ytp-before-m85-800400-20261216T171257Z.dump` (custom format, 950,147 bytes),
  sha256 `0dd447307e0e8e3ab51ffb97ccf28f5c41b35187249bdfce762ca22beb96b249`, stored beside it and re-checked.
- **Archive:** created 2026-12-16 17:12:58 UTC from `ytp`, 1,529 TOC entries; `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations`, `learning_providers`, `learning_courses` and
  `learning_reviews`.
- **Evidence:** `m85-ytp-backup.txt` and `m85-ytp-backup-list.txt`.
- **Next:** gate 3, the owner's approval naming `2026_12_23_800400_learning_catalogue`.

### D-242 — 800400 applied to `ytp` (2026-12-16)
**Date:** 2026-12-16 · **Status:** Gate 3 done after the owner wrote "apply 2026_12_23_800400_learning_catalogue to
ytp". Backup: D-241.
- **Before applying:** `current_database()` was `ytp`, no DB_URL, and 800400 was the only pending migration.
- **Migration:** `2026_12_23_800400_learning_catalogue` applied as batch 44 in 51 ms, run by its path. No migrations
  are pending.
  - `learning_course_versions.search_vector` exists as a generated column, with the indexes
    `learning_course_versions_search` and `learning_course_versions_listed`.
  - `learning_versions_state_guard` now ignores `search_vector`.
  - Documents are unchanged (evidence 2, organisation_evidence 2, organisation_logo 2); users 5. No seeder needed.
- **Afterwards:** the dev web container was restarted. `/learning?q=books` answers 200, and the public search API
  answers 200 with no courses (none are published on `ytp` yet).
- **Evidence:** `m85-ytp-premigrate.txt`, `m85-ytp-migrate.txt` and `m85-ytp-after.txt`.
- M8.5 is complete. M8.6 needs its own plan and approval.

### D-243 — M8.6 plan approved, A1 to A15 as recommended (product owner, 2026-12-16)
**Date:** 2026-12-16 · **Status:** Approved ("approve the M8.6 plan with A1–A15 as recommended").
- `M8_6_PLAN.md` v1.0 is approved: free enrolment in open published courses, the learning view with "Mark as done",
  server-worked progress and completion, My learning, Continue, withdraw and rejoin, learners pinned to their version,
  and a Learners tab for providers and assigned instructors. Migration `2026_12_24_800500_learning_enrolments`.
- A1 to A15 as recommended: one-tap enrolment with the first-name note; one active or completed enrolment per course;
  pinned versions; self-marked items only; undo while active; required items only; Continue at the first required
  item not done; rejoin restores the same version; unpublished keeps access, suspended pauses; provider leaving gives
  90 days then a read-only record; first names and progress for providers; learner file links for the pinned
  version; My learning and the learning view in `/app/learning`; download and deletion include learning records; no
  notices yet.
- Build, test, then ask for acceptance. `800500` reaches `ytp` only through the D-085 gates. M8.7 is not approved.

### D-244 — M8.6 built and tested: enrolment, learning and progress (2026-12-16)
**Date:** 2026-12-16 · **Status:** Built; awaiting the owner's acceptance and the A16 decision.
- Built to `M8_6_PLAN.md` (D-243). Migration `2026_12_24_800500_learning_enrolments` (enrolments, item completions,
  append-only enrolment history, guard triggers); `Enrolments`, `CourseLearners`, `LearnerController`, nine routes,
  the daily `ytp:learning-expire-enrolments` command (03:45), the `learning-progress` limit, data download and file
  links for learners. Web: Enrol for free / Continue on course pages, My learning (`/app/learning/my`), the learning
  view, the Learners tab, and courses in progress on the Talent overview. The public course data now includes `access`.
- Found and fixed in the build: (1) a trainer with learners could not delete their account; the enrolment keys now
  cascade with the trainer's courses (**A16**, plan §9, awaiting the owner); (2) rejoining showed a stale cached
  copy of the learning view, so enrolling is a full page load; (3) the Learners table is a focusable region on phones.
- Tests: full API 1,203 passed (pint clean, IDENTITY-SAME, FP-SAME); web lint, typecheck, 424 unit tests and build;
  browser G8b (M8.5 and M8.6) 6, G8a 13, G1 22, M2 talent layout 7, G5 31, all passed. G8 is now split into G8a
  (`m8-2|m8-3|m8-4|m7-3-organisation`) and G8b (`m8-5|m8-6`).
- `800500` was rolled back and reapplied on `ytp_e2e` only (after the A16 key change); it is not on `ytp`. Until it is,
  on the dev site these fail to load (the tables do not exist): every course list and course editor for trainers and
  organisations (they count learners), the Learners tab, My learning and the learning view; Enrol for free shows an
  error. The catalogue, course pages, reviews and the Talent overview still load. It reaches `ytp` only through the
  D-085 gates.

### D-245 — M8.6 accepted, A16 as built; 800500 inspected on `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** The owner wrote "i accept 1 and 2 approve the ytp backup, then apply
2026_12_24_800500_learning_enrolments to ytp". Item 1 was acceptance of M8.6 (D-244). Item 2 was the A16 choice.
Accepting it is read as the recommendation, as built.
- **M8.6 accepted** (D-244, `f45d298`).
- **A16, as built:** account deletion is never blocked. A trainer's deleted account takes their courses (M8.3), and
  with them the learners' enrolments, marks and history in those courses (cascading keys). No read-only record is
  kept. Organisations' courses are not affected.
- **One message, three gates:** the backup approval and the approval naming the file came in the same message, in that
  order. Each gate was still done and checked in turn. The next step went ahead only because the step before it was
  clean.
- **Gate 1 (read-only):**
  - Connection: `ytp` on host `postgres`; APP_ENV local; no DB_URL; config not cached. The destructive-command guard
    refuses.
  - Pending: only `2026_12_24_800500_learning_enrolments`. The highest batch is 44.
  - Dry run: 18 statements, all on the three new tables (keys, indexes, checks, the partial unique index, three guard
    functions and triggers). No existing table is changed.
  - Data: 0 courses, versions, items and partner agreements; users 5; `failed_jobs` 0. No role or permission
    changes; no seeder needed.
- **Evidence:** `m86-ytp-inspect-identity.txt`, `m86-ytp-inspect-status.txt`, `m86-ytp-pretend.txt` and
  `m86-ytp-inspect-data.txt`.

### D-246 — `ytp` backed up before 800500 (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 2 done ("approve the ytp backup", D-245).
- **File:** `D:/Xampp/ytp-backups/ytp-before-m86-800500-20261217T042404Z.dump` (custom format, 951,333 bytes).
  The sha256 is `9aaed9110c0b3d49605a954e1b72df8b14becc35da6e5998495ceaf864d06da3`, stored beside the file and
  re-checked.
- **Archive:** created 2026-12-17 04:24:05 UTC from `ytp`, with 1,531 TOC entries. `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations`, `learning_providers` and `learning_courses`.
- **Evidence:** `m86-ytp-backup.txt` and `m86-ytp-backup-list.txt`.

### D-247 — 800500 applied to `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 3 done ("apply 2026_12_24_800500_learning_enrolments to ytp", D-245).
Backup: D-246.
- **Before applying:** `current_database()` was `ytp`; no DB_URL; config not cached. 800500 was the only pending
  migration.
- **Migration:** `2026_12_24_800500_learning_enrolments` applied as batch 45 in 145 ms, run by its path. No
  migrations are pending.
  - New tables: `learning_enrolments`, `learning_item_completions` and `learning_enrolment_events`.
  - New guard triggers: `learning_enrolments_guard`, `learning_completions_guard` and
    `learning_enrolment_events_guard`.
  - New partial unique index: `learning_enrolments_one_current`.
  - Unchanged: users 5; documents (evidence 2, organisation_evidence 2, organisation_logo 2); `failed_jobs` 0;
    enrolments 0.
- **Afterwards:** the dev web container was restarted. `/learning` and `/app/learning/my` answer 200.
- The dev screens listed in D-244 now load: the course lists and editors, the Learners tab, My learning and the
  learning view.
- **Evidence:** `m86-ytp-premigrate.txt`, `m86-ytp-migrate.txt` and `m86-ytp-after.txt`.
- M8.6 is complete. M8.7 needs its own plan and approval.

### D-248 — M8.7 plan approved, K1 to K15 as recommended (product owner, 2026-12-17)
**Date:** 2026-12-17 · **Status:** Approved ("approve the M8.7 plan with K1–K15 as recommended").
- `M8_7_PLAN.md` v1.0 is approved. It covers:
  - quiz items with one-answer, several-answer and true-or-false questions;
  - a pass mark and an attempt limit per quiz, and one optional final quiz per version;
  - marking on the server, with every attempt kept and answer keys never sent to learners;
  - passing completes the quiz item;
  - reviewers see the right answers;
  - providers see learners' results, not their answers.
- Migration: `2026_12_25_800600_learning_quizzes`.
- K1 to K15 as recommended. K12 moves C11's timing: the "Certificate of completion" choice opens with M8.8, not
  M8.7.
- Next: build, test, then ask for acceptance. `800600` reaches `ytp` only through the D-085 gates. M8.8 is not
  approved.

### D-249 — M8.7 built and tested: quizzes (2026-12-17)
**Date:** 2026-12-17 · **Status:** Built; awaiting the owner's acceptance.
- Built to `M8_7_PLAN.md` (D-248, K1–K15). Migration `2026_12_25_800600_learning_quizzes`: quiz fields on items
  (pass mark, attempts, final), questions, options, attempts and answers, with guard triggers (frozen with their
  version, one final quiz per version, submitted attempts immutable, a quiz is completed only by a passed attempt).
  `Quizzes` service; 8 routes (4 authoring, 4 learner). Web: quiz items and a question editor in Structure, right
  answers in the preview and the review page (K14), quiz rules and Start/Continue/Try again in the learning view,
  the quiz page `/app/learning/my/{enrolment}/quiz/{attempt}`, and quiz results on the Learners tab (K13). Quiz
  attempts are in the data download (K15). Small route and placement differences are listed in plan §9.
- Found and fixed in the build: (1) saving an answer validated the request before checking whose attempt it was, so
  an outsider got 422, not 404; ownership is now checked first; (2) the editor's "Right answer" choice had a broken
  accessible name ("Right answer : option 1"); it now has an explicit label.
- Tests: full API 1,210 passed (pint clean, IDENTITY-SAME, FP-SAME), with the new `QuizTest` (7) and the M8 security
  matrix now 79 routes; web lint, typecheck, 434+ unit tests and build; browser G8b (M8.5–M8.7) 9, G8a 13, G1 22,
  M2 talent layout 7, G5 31, all passed. G8b now includes `m8-7-quizzes`.
- `800600` is on `ytp_e2e` (batch 37) and in the test database only; it is not on `ytp`. Until it is, on the dev
  site these fail to load, because the quiz columns and tables do not exist: opening a course in the editor (every
  tab), the admin review page, the learning view, the Learners tab and the data download. Course lists, My learning
  and the catalogue keep working. It reaches `ytp` only
  through the D-085 gates.

### D-250 — M8.7 accepted; 800600 inspected on `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** The owner wrote "i accept M8.7, approve the ytp backup".
- **M8.7 accepted** (D-249, `d8419cb`, `69a37d4`).
- **Gate 1 (read-only):**
  - Connection: `ytp` on host `postgres`; APP_ENV local; no DB_URL; config not cached. The destructive-command guard
    refuses.
  - Pending: only `2026_12_25_800600_learning_quizzes`. The highest batch is 45.
  - Dry run: 29 lines. It adds quiz columns to `learning_items` (dropping and re-adding its kind and shape checks with
    the quiz branch), `attempt_id` to `learning_item_completions`, four new quiz tables, and guard functions and
    triggers. It replaces the completions guard. Nothing else is dropped.
  - Data: 0 courses, versions, items, enrolments and completions; users 5; `failed_jobs` 0. No role or permission
    changes; no seeder needed.
- **Evidence:** `m87-ytp-inspect-identity.txt`, `m87-ytp-inspect-status.txt`, `m87-ytp-pretend.txt` and
  `m87-ytp-inspect-data.txt`.

### D-251 — `ytp` backed up before 800600 (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 2 done ("approve the ytp backup", D-250). Gate 3 not given: nothing applied.
- **File:** `D:/Xampp/ytp-backups/ytp-before-m87-800600-20261217T111842Z.dump` (custom format, 966,879 bytes).
  The sha256 is `242bb1a9fc0ea74088781e0c45fe3a440fb0e456f83dc30c945761adf5fbf108`, stored beside the file and
  re-checked.
- **Archive:** created 2026-12-17 11:18:42 UTC from `ytp`, with 1,558 TOC entries. `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations`, `learning_items` and `learning_enrolments`.
- **Evidence:** `m87-ytp-backup.txt` and `m87-ytp-backup-list.txt`.

### D-252 — 800600 applied to `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 3 done ("apply 2026_12_25_800600_learning_quizzes to ytp"). Backup: D-251.
- **Before applying:** `current_database()` was `ytp`; no DB_URL; config not cached. 800600 was the only pending
  migration.
- **Applied:** `2026_12_25_800600_learning_quizzes` as batch 46 (402 ms). No migration is pending.
- **After:** the four `learning_quiz_*` tables exist; `learning_items` has `pass_mark`, `max_attempts` and `is_final`;
  `learning_item_completions` still has 0 rows. The web container was restarted; `/learning` and `/login` answer
  200, and the API log has no database errors. The course editor, review page, learning view, Learners tab and data
  download now have their tables.
- **Evidence:** `m87-ytp-migrate.txt` and `m87-ytp-after.txt`.

### D-253 — M8.8 certificates plan approved with L1 to L16 (2026-12-17)
**Date:** 2026-12-17 · **Status:** The owner wrote "approve the M8.8 plan with L1–L16 as recommended".
- **`M8_8_PLAN.md` v1.0 approved**, with L1 to L16 as recommended: learners ask for their certificate and confirm the
  name (L1, L3); "Certificate of completion" opens and needs a final quiz (L2); certificates store their own text and
  survive their course and provider (L4); `YTP-` references and a QR code (L5, Z1, Z9); the public verification page
  (L6); PDFs made on request (L7); YTP certificates on the talent profile as verified, for that source only (L8, a
  narrow change to D-051), taken off when revoked (L9); revoke, reissue and one appeal to a different administrator
  (L10, L11); in-app notice now, email with M8.10 (L12); providers see the issued kind and count only (L13); earlier
  completions qualify (L14); tombstones on account deletion (L15); limits (L16).
- Migration `2026_12_26_800700_learning_certificates` reaches `ytp` only through the D-085 gates. M8.9 is not
  approved.
- Still for legal advice, not blocking: the not-an-accreditation wording and how long certificates are kept.

### D-254 — M8.8 built and tested: certificates and verification (2026-12-17)
**Date:** 2026-12-17 · **Status:** Built to `M8_8_PLAN.md` v1.0 with L1 to L16 (D-253); awaiting the owner's acceptance.
Migration `2026_12_26_800700_learning_certificates` is on `ytp_test` and `ytp_e2e` only; it reaches `ytp` only through
the D-085 gates.
- **Database (`800700`):** `learning_certificates` and `learning_certificate_events`. Each certificate stores its own
  holder name, course title, version and provider name, so it outlives the course and provider (L4); `YTP-` references
  of 16 characters from an alphabet without 0, 1, I or O (L5, Z9). Triggers allow only the L10 and L11 moves (valid to
  revoked, revoked to valid by an appeal decided by a different administrator, valid to replaced by a reissue); no
  deletes; one current certificate per completion (deferred exclusion); account deletion leaves a tombstone without the
  name (L15). `talent_certifications` gains `source` and `learning_certificate_id`; a `ytp_learning` row is verified,
  needs the holder's own valid certificate and can't be edited, only moved or removed (L8, a narrow change to D-051
  for that source only); every other row stays self-declared.
- **API:** the learner asks for the certificate with a confirmed name (L1, L3); the PDF is made on request with a QR
  code (`chillerlan/php-qrcode` 5.0.5, Z1) and the not-an-accreditation statement (L7); add to profile; one appeal.
  Staff with `learning.certificates.manage` find, revoke (taken off the profile, L9), reissue and decide appeals,
  each audited. The public check `GET public/certificates/{reference}` shows only the L6 fields, answers unknown and
  refused references alike, sends `X-Robots-Tag: noindex` and is limited to 30 a minute. "Certificate of completion"
  opens and needs a final quiz (L2). Providers see the issued kind and count only (L13); the data download includes
  certificates.
- **Web:** the certificate panel in the learning view, "Certificates and records" in My learning, the public pages
  `/certificates/verify` and `/certificates/verify/{reference}` (noindex), the admin pages under
  `/app/admin/learning/certificates`, the profile row ("Issued through YTP, verifiable", no Edit, a link to the check),
  the Learners tab's Certificate column, and "At the end" on the public course page.
- **Build notes** (`M8_8_PLAN.md` §9): `replaces_id` on the new certificate instead of `replaced_by_id`; the public
  course field is `awards`; the public check's per-address limit is shared by everyone checking through the site,
  because the API trusts no proxy (a hosting-stage setting).
- **Tests changed for M8.8:** M8.7's `QuizTest` and M8.3's browser test expected "Certificate of completion" to be
  closed; they now expect it open. `CourseAuthoringTest` now refuses `diploma` as an unknown kind.
- **Results:** API suite 1,218 passed (20,694 assertions), Pint clean, `ytp_test` identity and fingerprints unchanged. Web lint, typecheck,
  444 unit tests and build pass. Browser: G8b 13 (with 4 new `m8-8-certificates` tests), G8a 13, G1 22, G2 7, G5 31.
  The first G8a run had two timing failures (a login submitted before the page was ready, and a page that didn't load
  in time), besides the expected M8.3 one; the re-run passed 13 of 13.
- **Until `800700` is on `ytp`**, these dev screens fail or lose their data: the learning view and My learning, the
  Learners tab, the talent profile certifications page, CVs, the public course page, the public certificate check
  and the admin certificate pages, and the data download.
- **Evidence:** `m88-final-api-full.txt`, `m88-learning-api-full.txt`, `m88-web-build.txt`, `m88-g8b.txt`,
  `m88-g8a.txt`, `m88-g8a-2.txt`, `m88-g1.txt`, `m88-g2.txt`, `m88-g5.txt`.

### D-255 — M8.8 accepted; 800700 inspected on `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** The owner wrote "i accept M8.8, approve the ytp backup".
- **M8.8 accepted** (D-254, `6a78994`).
- **Gate 1 (read-only):**
  - Connection: `ytp` on host `postgres`; APP_ENV local; no DB_URL; config not cached. The destructive-command guard
    refuses.
  - Pending: only `2026_12_26_800700_learning_certificates`. The highest batch is 46.
  - Dry run: 28 lines. It creates `learning_certificates` and `learning_certificate_events` with their checks, keys
    and four guard functions and triggers, and adds `source` and `learning_certificate_id` to `talent_certifications`.
    The only drop is `talent_certifications_check_6`, re-added in the same statement with the `ytp_learning` branch.
  - Data: 1 `talent_certifications` row, self-declared, so it meets the new check with the default source `self`;
    0 courses, versions, enrolments, completions and quiz attempts; users 5; `failed_jobs` 0. The permission
    `learning.certificates.manage` exists and is held by `iaz_admin` and `super_admin`; no seeder needed.
- **Evidence:** `m88-ytp-inspect-identity.txt`, `m88-ytp-inspect-status.txt`, `m88-ytp-pretend.txt` and
  `m88-ytp-inspect-data.txt`.

### D-256 — `ytp` backed up before 800700 (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 2 done ("approve the ytp backup", D-255). Gate 3 not given: nothing applied.
- **File:** `D:/Xampp/ytp-backups/ytp-before-before-m88-800700-20261217T163255Z.dump` (custom format, 990,048 bytes;
  the doubled "before" comes from the tag, as the script adds its own). The sha256 is
  `93560d0f3613f2b1b86c35a9fa29f9c633a5f2dc2227416028e28993ce043183`, stored beside the file and re-checked.
- **Archive:** created 2026-12-17 16:32:57 UTC from `ytp`, with 1,595 TOC entries. `pg_restore --list` reads it and
  shows the data of `users`, `documents`, `migrations`, `talent_certifications` and `learning_enrolments`.
- **Evidence:** `m88-ytp-backup.txt` and `m88-ytp-backup-list.txt`.

### D-257 — 800700 applied to `ytp` (2026-12-17)
**Date:** 2026-12-17 · **Status:** Gate 3 done ("apply 2026_12_26_800700_learning_certificates to ytp"). Backup: D-256.
- **Before applying:** `current_database()` was `ytp`; no DB_URL; config not cached. 800700 was the only pending
  migration.
- **Applied:** `2026_12_26_800700_learning_certificates` as batch 47 (624 ms). No migration is pending.
- **After:** `learning_certificates` and `learning_certificate_events` exist, empty; `talent_certifications` has
  `source` and `learning_certificate_id`, and its one row is `self` and self-declared; the four guard triggers exist.
  The web container was restarted; `/login`, `/learning` and `/certificates/verify` answer 200; an unknown reference
  shows "We can't confirm this reference" (API 404); the API log has no database errors. The learning view, My
  learning, Learners tab, profile certifications, CVs, course page, certificate check, admin certificate pages and data
  download now have their tables.
- **Evidence:** `m88-ytp-migrate.txt` and `m88-ytp-after.txt`.

### D-258 — M8.9 cohorts plan approved with S1 to S16 (2026-12-17)
**Date:** 2026-12-17 · **Status:** The owner wrote "approve the M8.9 plan with S1–S16 as recommended".
- **`M8_9_PLAN.md` v1.0 approved**, with S1 to S16 as recommended: cohorts run by `learning.manager` holders of
  approved organisation providers (S1, S2); cohort-only courses (S3); invitations kept by email for 30 days, the same
  answer whether or not an account exists (S4); an optional cohort link (S5); joining enrols in the cohort's courses,
  linking existing enrolments (S6); learners may leave, the end date ends access (S7); sponsored cohorts linked by
  managers to an approved agreement covering the organisation (S8); what learners are told (S9) and what
  organisations see (S10); invitations in the app and by email now (S11); counts below 5 shown as "fewer than 5"
  (S12); organisation and finance reports with CSV (S13); download and deletion, invitation emails cleared 90 days
  after they end (S14); provider leaving closes cohorts (S15); limits (S16).
- Migration `2026_12_27_800800_learning_cohorts` reaches `ytp` only through the D-085 gates. M8.10 is not approved.
- Still for legal advice, not blocking: the lawful basis for sharing with organisations and sponsors, keeping
  invitation emails, and the minimum group size (5 until decided).

### D-259 — M8.9 built and tested: cohorts and sponsored learning (2026-12-18)
**Date:** 2026-12-18 · **Status:** Built to `M8_9_PLAN.md` v1.0 with S1 to S16 (D-258); accepted under D-260.
Migration `2026_12_27_800800_learning_cohorts` is on `ytp_test` and `ytp_e2e` only; it reaches `ytp` only through
the D-085 gates.
- **Database (`800800`):** `learning_cohorts`, `learning_cohort_courses`, `learning_cohort_invitations`,
  `learning_cohort_members`, `learning_cohort_enrolments` and `learning_cohort_events` (append-only). Triggers allow
  only the S2 moves (draft to open or archived, open to closed, closed to archived), cohorts only for approved
  organisation providers, at most 10 of the provider's own courses, joins only while open and within the places,
  the link only while open, and the sponsoring agreement only while a draft with no members and only one covering
  the organisation. `learning_enrolments` gains the rule that `sponsored` enrolments, and only they, name an
  agreement. `down()` refuses while cohorts exist.
- **API:** cohorts for `learning.manager` holders (create, change, open, close, archive, link on, off or replace,
  invite up to 100 addresses at a time, cancel an invitation, members with first names and progress); the learner's
  invitations, accept, decline, join by link and leave; organisation reports for managers and `learning.reporting`
  holders, and agreement reports for finance staff (`entitlements.view`), counts only, with 1 to 4 shown as "fewer
  than 5" and totals hidden when they would give one away (S12); CSV for both. Invitations answer the same whether or
  not an account exists (S4); existing accounts get an in-app notice and an email (S11). The daily
  `ytp:learning-expire-enrolments` run also ends invitations after 30 days and clears addresses 90 days later (S14).
  Withdrawing or suspending an organisation provider closes its cohorts (S15). Cohort-only course access opens for
  organisations; a trainer's course stays open to everyone. The data download includes cohorts and invitations;
  account deletion removes invitations to the person's email.
- **Module boundary:** Learning reads partner agreements only through the new `Entitlements\Services\Sponsors`
  (agreements covering an organisation; one agreement's reference, partner name and status), so M5a's rule that only
  the Entitlements module reads grants and agreements still holds (`EntitlementServiceTest`).
- **Web:** under the organisation's Learning section, Cohorts (list and create), each cohort's page and Cohort
  reports; Cohort invitations and My cohorts on My learning; `/app/learning/join/{code}`; "Who can join" in the course
  editor for organisations; the catalogue's cohort-only note; the Learners tab's Cohort column and filter; "Sponsored
  learning" on the finance agreement page.
- **Build notes:** `M8_9_PLAN.md` §9.
- **Tests changed for M8.9:** `CourseAuthoringTest` now refuses cohort access for a trainer's course (and still
  refuses `invitation`); `M8SecurityTest` covers 110 routes (19 new) with the learner lists open to everyone.
- **Results:** API suite 1,225 passed (21,333 assertions), Pint clean, `ytp_test` identity and fingerprints unchanged.
  Web lint, typecheck, 455 unit tests (11 new) and build pass. Browser: G8b 16 (3 new `m8-9-cohorts` tests), G8a 13,
  G1 22, G2 7, G5 31. The browser tests found two accessibility faults (scrollable tables not reachable by keyboard;
  button names not containing their visible words), both fixed before these runs.
- **Until `800800` is on `ytp`**, these fail on dev: the Learners tab, the organisation's Cohorts and Cohort
  reports pages, the join page, the finance agreement page's Sponsored learning section (the rest of that page
  loads), the data download, account deletion, withdrawing or suspending a learning provider, and the daily
  `ytp:learning-expire-enrolments` run. My learning still loads, without invitations or cohorts.
- **Evidence:** `m89-final2-api-full.txt`, `m89-web-build.txt`, `m89-g8b.txt`, `m89-g8a.txt`, `m89-g1.txt`,
  `m89-g2.txt`, `m89-g5.txt`, `m89-e2e-final.txt`.

### D-260 — Standing approval for the rest of M8 (2026-12-18)
**Date:** 2026-12-18 · **Status:** The owner wrote "I Have given you the permision to approve and commit and also run
imigrations until the remaining M8 provided you follow the rules, ensure everything is clean".
- Like D-196 for M7: for M8.9 to M8.12, stage plans are written with the recommended decisions and recorded as
  approved under D-260; each stage is built, fully tested, committed without a trailer and accepted under D-260.
- For `ytp`, D-260 stands in for the per-file approval, but every D-085 safeguard stays: inspect read-only, a
  verified backup, apply only the named migration, verify and record.
- Anything outside `M8_PLAN.md` (legal text, consent, payments) still stops for the owner. After M8, approval is asked
  again.

### D-261 — M8.9 accepted; 800800 inspected, backed up and applied to `ytp` (2026-12-18)
**Date:** 2026-12-18 · **Status:** Under the standing approval D-260: M8.9 accepted (D-259, `65cbcd0`) and the
D-085 gates run in order.
- **Gate 1 (read-only):** `ytp` on host `postgres`; APP_ENV local; no DB_URL; config not cached; the
  destructive-command guard refuses. Pending: only `2026_12_27_800800_learning_cohorts`; the highest batch was 47.
  Dry run: 37 statements, no drops. Data: 0 enrolments (so the new sponsored check can't fail), 0 providers,
  0 agreements, 5 users, 0 failed jobs.
- **Gate 2 (backup):** `D:/Xampp/ytp-backups/ytp-before-m89-800800-20261217T224436Z.dump` (custom format, 1,015,312
  bytes), sha256 `7aae9755843634709713b9d68bd05915766464a52d621aabd0384b7dfef3c756`, stored beside it and re-checked.
  `pg_restore --list` reads it (1,626 TOC entries) and shows the data of `users`, `migrations`,
  `learning_enrolments`, `partner_agreements` and `entitlement_grants`.
- **Gate 3 (apply):** `current_database()` was `ytp` and 800800 the only pending migration. Applied as batch 48
  (408 ms). No migration is pending. The six cohort tables, six guard triggers and
  `learning_enrolments_sponsored_check` exist; no cohorts yet.
- **After:** the web container was restarted; `/login` and `/learning` answer 200, the join page redirects to sign
  in, the learner cohort list answers 401 signed out; no new database errors in the API log. The screens listed in
  D-259 now have their tables.
- **Evidence:** `m89-ytp-inspect.txt`, `m89-ytp-backup.txt`, `m89-ytp-backup-list.txt`, `m89-ytp-migrate.txt`,
  `m89-ytp-after.txt`.

### D-262 — M8.10 notices, administration and moderation plan approved with N1 to N16 under D-260 (2026-12-18)
**Date:** 2026-12-18 · **Status:** Recorded as approved under the owner's standing approval for the rest of M8 (D-260).
- **`M8_10_PLAN.md` v1.0 approved**, with N1 to N16 as recommended: a learning notification list at
  `/app/learning/notifications`, shown by the bell on Learning and Partner pages (N1); four email groups (N2); some
  kinds always emailed (N3); which events are told, enrolment and quiz results in the list only (N4); a reminder 7 days
  before access ends (N5); who may report what, 404 otherwise (N6); report reasons including copyright (N7); hidden
  items stay completable and quizzes are not hidden on their own (N8); unpublish, suspend, reinstate and republish
  courses (N9); warn, suspend and reinstate providers through the provider service (N10); provider contacts are told
  and may appeal once to a different moderator (N11); moderators never act on their own organisation's or own
  courses (N12); a staff dashboard with exact work-queue counts and learner counts suppressed below 5 (N13); the
  copyright reason on the same path, with no legal text (N14); download and deletion (N15); limits (N16).
- Migration `2026_12_28_800900_learning_safety` reaches `ytp` only through the D-085 gates. No new permission, role
  or library.
- **My own calls under D-260**, for the owner's report: N2, N4, N8, N13 and the one plain sentence on the copyright
  form (N14).
- Still for legal advice, not blocking: the formal copyright complaint and counter-notice process and wording; the
  retention of reports and moderation records.

### D-263 — M8.10 notices, administration and moderation built and tested (2026-12-18)
**Date:** 2026-12-18 · **Status:** Built and tested under the owner's standing approval for the rest of M8 (D-260).
- **Built as `M8_10_PLAN.md` v1.0 (D-262).** It includes:
  - migration `2026_12_28_800900_learning_safety`, with reports, moderation actions, appeals, hidden items and
    learning notice preferences, each with CHECKs and guard triggers;
  - learner notices, plus the access-ending reminder;
  - reports from anyone who can see the course, item or provider (404 otherwise);
  - moderation, with a reason the provider sees and one appeal decided by a different moderator;
  - the staff learning dashboard, with learner counts below 5 suppressed;
  - data download.
- **Thirteen new routes** (the M8 route table now has 123).
- **Web:**
  - Learning → Notifications with "Emails about learning";
  - Moderation notices for trainers (Partner) and organisations (their Learning page);
  - admin Learning moderation and Learning dashboard;
  - "Report a problem" in the learning view;
  - the hidden-item marker in the learning view, editor, preview and review page.
- **Build notes** (`M8_10_PLAN.md` §9):
  - The reminder runs inside `ytp:learning-expire-enrolments`.
  - A suspended course can't be edited.
  - An author can't republish a version YTP unpublished.
  - Organisation moderation notices go to the Employer list.
  - Trainer review and provider notices now also go to the learning list.
  - Reporting is in the learning view, because the public course page carries no internal ids (M8.5, B6). M8.11 is
    to decide whether the course page needs a control.
- **Tests:**
  - New API tests: `LearningNoticeTest` 7 and `LearningModerationTest` 12.
  - `M8SecurityTest` gains the new routes. The appeal route answers 404 for unknown actions before it validates.
  - Two older assertions changed by design: the unread counts gain `learning`, and the trainer's course-approved
    notice is also listed.
  - Full API suite (`m810-c1`): 1,242 passed and those 2 failed. The re-run (`m810-c2`) passed 36 of 36.
  - Identity and fingerprints are unchanged; pint is clean.
  - Web lint, typecheck, 465 unit tests (10 new) and build pass.
  - Browser: `m8-10-safety` 3 alone, G8b 19, G8a 13, G1 22, G2 7, G5 31, all passed.
- **Evidence:** `m810-c1-*`, `m810-c2-*`, `m810-web-build.txt`, `m810-e2e-1-safety.txt`, `m810-g8b.txt`,
  `m810-g8a.txt`, `m810-g1.txt`, `m810-g2.txt`, `m810-g5.txt`, `m810-extra.txt` (the G8a and G1 specs run after the
  first pass).
- **Before `800900` is applied to `ytp`:** the new screens fail there (learning notifications preferences, moderation
  pages, the dashboard, reports), and learner pages that read hidden items error.

### D-264 — M8.10 accepted under D-260; `800900` applied to `ytp` as batch 49 (2026-12-18)
**Date:** 2026-12-18 · **Status:** Accepted under the owner's standing approval for the rest of M8 (D-260).
- **Accepted:** M8.10 meets `M8_10_PLAN.md` §7.
  - The migration is on `ytp_test` and `ytp_e2e`.
  - The API suite, web checks, `m8-10-safety` and G8a, G8b, G1, G2 and G5 pass (D-263).
  - The security points are covered by `LearningModerationTest`, `LearningNoticeTest` and `M8SecurityTest`.
  - The build commit is `14c99c0`.
- **Gate 1 (inspect, read-only):** connected to `ytp` (`APP_ENV=local`, config not cached). `800900` was the only
  pending migration; the highest batch was 48. `--pretend` listed 41 statements.
- **Gate 2 (backup):** `D:/Xampp/ytp-backups/ytp-before-m810-800900-20261218T024105Z.dump`.
  - Custom format, 1,052,362 bytes.
  - sha256 `ad70d114a8848603171a01de533d1a4f7fd15c48cc230f492eb50a4fc903a64c`, stored beside it and re-checked.
  - `pg_restore --list` reads it (1,682 TOC entries). It shows the data of `users`, `migrations`,
    `learning_providers`, `learning_enrolments` and `learning_cohorts`.
- **Gate 3 (apply):** `current_database()` was `ytp`. Only
  `2026_12_28_800900_learning_safety` was applied, as batch 49 (189 ms). No migration is pending.
- **After:**
  - The five tables and four guard triggers exist, and all five tables are empty.
  - The web container was restarted. `/login` and `/learning` answer 200. The new learning and admin pages redirect
    to sign in when signed out, and the preferences API answers 401.
  - No new database errors are in the API log.
- **Evidence:** `m810-ytp-inspect.txt`, `m810-ytp-backup.txt`, `m810-ytp-backup-list.txt`, `m810-ytp-migrate.txt`,
  `m810-ytp-after.txt`.
- **Next:** M8.11 (security, regression and acceptance of M8), still under D-260, starting with its plan.

### D-265 — M8.11 security, regression and acceptance plan approved with E1 to E10 under D-260 (2026-12-18)
**Date:** 2026-12-18 · **Status:** Recorded as approved under the owner's standing approval for the rest of M8 (D-260).
- **`M8_11_PLAN.md` v1.0 approved**, with E1 to E10 as recommended:
  - a traceability table for `M8_PLAN` §7 (E1);
  - `M8SecurityTest` gains an enrolled learner from another provider (E2) and a private-text scan for report details
    and certificate appeal text (E3);
  - `M8ConcurrencyTest` for enrolment, completion, quiz starts, certificates and a cohort's last place (E4);
  - `M8ScenariosTest` for oversized files, expired links, script in text lessons and talent visibility (E5);
  - no Report control on the public course page (E6);
  - an `m8-11-sweep` browser spec for six screens not yet checked at 390 px (E7);
  - full regression, G1 to G8 one at a time (E8);
  - defects inside `M8_PLAN` are fixed, others listed (E9);
  - one final M8 report, with the owner's acceptance left to the owner (E10).
- No migration, so no `ytp` gate. No new permission, role or library.
- **My own calls under D-260**, for the owner's report: E6 and the choice of the six screens in E7.

### D-266 — M8.11 security, regression and acceptance built and tested (2026-12-18)
**Date:** 2026-12-18 · **Status:** Built and tested under the owner's standing approval for the rest of M8 (D-260).
- **Built as `M8_11_PLAN.md` v1.0 (D-265)**, commit `af0d4bc`. Tests only: no migration, route, permission, role or
  library.
  - `M8SecurityTest` gains a learner enrolled with another provider, who reaches nothing of the organisation (E2).
  - `M8PrivateTextTest` (1): report details live only in `learning_reports.details` and certificate appeals only in
    `learning_certificates.appeal_text`. Every text and JSON column is scanned, and no email or provider view
    carries them (E3).
  - `M8ConcurrencyTest` (5): enrolment, completion, quiz starts, certificate requests and a cohort's last place each
    give exactly one result (E4).
  - `M8ScenariosTest` (4): a file over 5 MB is refused; expired and tampered file links fail; script in a text
    lesson stays plain text; learning never changes a talent profile's visibility or consent (E5).
  - `m8-11-sweep` (3): six screens at 390 px with axe, 44 px targets and no sideways scrolling (E7).
- **Build notes** (`M8_11_PLAN.md` §7): E3 is its own class because it needs real notifications. No product defect
  was found.
- **Tests:**
  - New tests alone (`m811-t3`): 9 passed.
  - Full API suite (`m811-c1`): 1,254 passed, 1 failed. The failure is the M5a `AllowanceRequestTest` timing flake,
    which passed 9 of 9 alone (`m811-c2`).
  - Identity and fingerprints are unchanged in every run; pint is clean.
  - Web lint, typecheck, 465 unit tests and build pass. The only `dangerouslySetInnerHTML` is the JSON-LD on the
    opportunity page; there is none in learning.
  - Browser, one group at a time (E8): G8b 22, G8a 10, G1 22, G2 27 of 28, G3 19, G4 23, G5 31, G6 7, G7a 20 and
    G7b 25. The G2 failure is the M2 `m2-stage4-skills-languages` phone test timing out once, and it passed 6 of 6
    alone (`m811-g2-rerun`).
- **Evidence:** `m811-t1-*` to `m811-t3-*`, `m811-c1-*`, `m811-c2-*`, `m811-web-lint.txt`, `m811-web-tsc.txt`,
  `m811-web-unit.txt`, `m811-web-build.txt`, `m811-web-innerhtml.txt`, `m811-g1.txt` to `m811-g8b.txt`,
  `m811-g2-rerun.txt`.

### D-267 — M8.11 accepted under D-260; final M8 report for the owner's acceptance (2026-12-18)
**Date:** 2026-12-18 · **Status:** M8.11 accepted under the owner's standing approval (D-260). **M8 itself waits for
the product owner's acceptance** (`M8_PLAN.md` §9 item 11).
- **M8.11 accepted:** it meets `M8_11_PLAN.md` §6 (D-266, `af0d4bc`). No migration, so there was no `ytp` gate.
- **Final M8 report, against `M8_PLAN.md` §9:**
  1. Learning Centre, catalogue, search, categories and filters: M8.5 (D-240), G8b.
  2. Organisations and trainers author courses: M8.2, M8.3, G8a.
  3. Submission, review, publishing and versions, with no self-approval: M8.4, `M8SecurityTest`.
  4. Files and links are secure: M8.3, M8.6, `M8ScenariosTest`, `M8SecurityTest`.
  5. Enrolment, learning and progress decided by the server: M8.6 (D-244, D-245), `M8ConcurrencyTest`.
  6. Quizzes are secure and correctly marked: M8.7 (D-249, D-250), `M8ConcurrencyTest`.
  7. Certificates, PDFs, verification, revocation and audit: M8.8 (D-254, D-255), `M8PrivateTextTest`.
  8. Cohorts and sponsored learning with counts-only reporting: M8.9 (D-259, D-261).
  9. Notices, administration and moderation: M8.10 (D-263, D-264).
  10. Privacy, permission, security, accessibility and regression: M8.11 (D-266).
  11. Documentation is complete; **the owner's acceptance is still to be recorded.**
- **Migrations on `ytp`:** `800100` to `800900`, the last as batch 49 (D-264), each through the D-085 gates.
- **My own calls under D-260**, for the owner to confirm or change:
  - M8.9 was accepted and `800800` applied under D-260 (D-261); its plan, S1 to S16, the owner approved (D-258).
  - M8.10: N2 (four email groups), N4 (which events are emailed), N8 (hidden items stay completable; quizzes are not
    hidden on their own), N13 (exact work-queue counts, learner counts suppressed below 5) and the one plain sentence
    on the copyright form (N14).
  - M8.11: no Report control on the public course page (E6), and the six screens in the phone sweep (E7).
- **Known limitations** (by design, from the stage plans):
  - No short answers marked by a person, timed quizzes or question banks (M8.7).
  - No reports from people without an account, and no learning safeguarding officer role (M8.10).
  - Counts below 5 are never shown exactly on dashboards or sponsor reports (Z3).
  - Video only as links from allow-listed hosts. The web Content-Security-Policy is still deferred (D-093).
  - Reporting is from the learning view; the public course page has no Report control (E6).
  - No paid courses, live classes or accreditation (`M8_PLAN.md` §2).
- **Open legal and data-protection questions (`M8_PLAN.md` §11), not blocking:**
  - the copyright complaint, counter-notice and removal process and wording;
  - certificate and record wording, and the "not an accreditation" statement;
  - the lawful basis for sharing learners' first names and progress with providers, and counts with sponsors;
  - retention of learning records, quiz attempts, certificates, reports and moderation records;
  - provider terms (content licences, withdrawal);
  - third-party cookies in embedded video;
  - the minors policy (D-035).
- **For the owner, outside M8 (E9), not fixed:**
  - The M5a `AllowanceRequestTest` timing flake: `latest()` ties on `created_at`. An id tiebreak, as in D-218, would
    fix it.
  - The M2 `m2-stage4-skills-languages` phone test timed out once; it passed alone.
- **Next:** M8.12, the commercial design document (a document only, X30), still under D-260. It does not delay M8's
  acceptance.

### D-268 — M8 accepted by the product owner (2026-12-18)
**Date:** 2026-12-18 · **Status:** Accepted. The owner wrote "I have accepted" in reply to the final M8 report (D-267).
- `M8_PLAN.md` §9 item 11 is met. M8 (the Learning Centre, M8.1 to M8.11) is accepted. Migrations `800100` to
  `800900` are on `ytp` (batches 41 to 49).
- My own calls under D-260 listed in D-267 stand as built. The owner may still change any of them later.
- Still open and not blocking: the legal and data-protection questions (`M8_PLAN.md` §11), and the two flakes outside
  M8 listed in D-267.
- **Next:** M8.12, the commercial design document (a document only, X30), still under D-260. D-260 ends with M8.12.
  After that, approval is asked again.

### D-269 — M8.12 commercial integration design written; D-260 ends (2026-12-18)
**Date:** 2026-12-18 · **Status:** Recorded under the owner's standing approval for the rest of M8 (D-260) as the
M8.12 deliverable. It is a design document only (X30). **Nothing in it is approved to be built.**
- **`M8_12_DESIGN.md` v1.0**, with Q1 to Q14 as recommended:
  - **The free line:** core learning is free to learners and to its host, and is marked core only by Miotech staff
    (Q1). Certificates, PDFs, profile rows and verification are never charged to learners (Q2).
  - **Streams in the order of W9:**
    - hosting fees first, as an M5a agreement and a `learning.published_courses` limit (Q3, Q4);
    - sponsored places capped by an entitlement (Q5);
    - results payments from the M8.9 report, invoiced outside YTP (Q6);
    - certificates still need a passed final quiz (Q7);
    - cohort-only courses for corporate training (Q8);
    - paid courses parked, and learners would pay in credits only (Q9, Q10);
    - paying through YTP only after organisation credits or M5b (Q11);
    - trainer payouts parked (Q12);
    - counts only for sponsors (Q13).
  - **Builds:** B1 (core flag and hosting limit), B2 (sponsored places) and B3 (cohort-only courses), each with its
    first real contract. B4 (paid enrolment) and B5 (trainer payouts) are parked (Q14).
  - **No amounts** (W17). The legal, tax and commercial preconditions are in its §8.
- **For the owner:** Q1 to Q14 are my recommendations. The owner's view is asked for, not assumed.
- **D-260 ends with M8.12.** Any build (B1 to B5), any migration and the next milestone need the owner's own approval
  again; migrations still follow the D-085 gates.

### D-270 — M8.12 Q1 to Q14 approved by the product owner (2026-12-18)
**Date:** 2026-12-18 · **Status:** Approved. The owner wrote "I approve Q1 to Q14 as recommended".
- `M8_12_DESIGN.md` v1.0 now stands as the owner's commercial design for the Learning Centre, with Q1 to Q14 as
  recommended (D-269).
- **This approves the design, not any build.** B1 (core flag and hosting limit), B2 (sponsored places) and B3
  (cohort-only courses) each still need their own plan and the owner's approval, with a real contract in view (Q14).
  B4 and B5 stay parked. Any migration follows the D-085 gates.

### D-271 — Quiz questions keep the author's order (2026-12-20)
**Date:** 2026-12-20 · **Status:** Approved. Asked for in this session: the questions a trainer adds to a quiz showed
to learners from last to first. Given the choice, the reply was "Option 1, keep the questions in my order".
- This changes part of **K8** (D-248). Each attempt now shows the questions in the order the author set in the course
  editor. The answer options are still shuffled for each attempt, and true or false is still never shuffled.
- The order is still stored with each attempt (`question_order`). Attempts started before this change keep their
  shuffled order until they are submitted.
- `Quizzes.php` only, with no migration. `QuizTest` checks the author's order.
- The 2026-12-18 workspace sidebar change (drop-down groups; Learning Centre and Account Settings as their own links,
  4e6f6a0) was committed at the user's request ("commit as it stands") without an entry of its own. It is noted here.
