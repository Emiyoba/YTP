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
