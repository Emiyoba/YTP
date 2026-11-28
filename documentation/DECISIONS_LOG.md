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
