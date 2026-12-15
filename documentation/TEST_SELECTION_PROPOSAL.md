# Proposal: Choosing Tests From the Files That Changed

**Status:** Proposed (2026-12-09). Not approved; nothing is built. If approved, the decision is recorded in
`DECISIONS_LOG.md` with the next number.
**Owner:** Miotech IT Solutions (D-083).
**Why now:** on 2026-12-09 the full regression (`check-stack.ps1 -E2E`) took over an hour: API 994 tests
in 13.4 minutes, browser 126 tests in 52.1 minutes. Afterwards the machine ran so low on memory that a
background task was stopped. The only real problems it found were in the new M5a test file, and running the
M5a group alone would have found them too. Its only other failure was a timeout that passed in 10.7 seconds
when re-run on its own. The suite grows with every stage (71 browser tests at M2 Stage 6, 126 now), so a
full run after every change will keep getting slower.

## 0. Fixed rules (kept, not reopened)

| Rule | Source |
|---|---|
| Browser tests run only on `ytp_e2e`, through `run-e2e-isolated.ps1`; never on `ytp` | P8, D-081, D-082 |
| API tests run only on `ytp_test`; the database safety guard stays as it is | D-082, `DatabaseSafety` |
| One test run at a time; never two runs together on `ytp_test` or `ytp_e2e` | working rule since M3.6 |
| Every API run keeps full, unfiltered before/after identity output and `ytp`/`ytp_e2e` fingerprints | working rule since Stage 6.2 |
| Migrations reach `ytp` only through the D-085 staged gates | D-085 |
| Full browser runs are split into groups because the development machine lacks the memory for one run | D-093 |

This proposal **does not reduce what is tested at acceptance**. It changes what is run *between*
acceptances.

## 1. What was inspected (2026-12-09, read-only)

- **API:** 11 modules under `apps/api/app/Modules`. Each has a matching folder in `tests/Feature` (plus
  `tests/Unit/Documents`, `tests/Unit/Payments` and `tests/Integration`). `php artisan test <path>` already
  runs one folder.
- **How the modules use each other**, from `use App\Modules\…` lines:

  | Module | Uses |
  |---|---|
  | Audit | none |
  | Payments | none |
  | Credits | Payments, Talent |
  | Entitlements | Audit, Opportunities |
  | Finance | Audit, Credits, Payments |
  | Registry | Audit, Cvs, Documents, Talent |
  | Cvs | Audit, Documents, Opportunities, Talent |
  | Documents | Audit, Cvs, Opportunities, Talent |
  | Identity | Audit, Cvs, Documents, Opportunities, Talent |
  | Opportunities | Audit, Cvs, Documents, Entitlements, Talent |
  | Talent | Audit, Credits, Cvs, Documents, Entitlements, Opportunities, Payments, Registry |

  The core modules (Talent, Opportunities, Cvs, Documents, Identity) all depend on each other. A change to
  any of them reaches most of the API anyway, so **choosing API tests by module saves little**. The time and
  memory are spent in the browser suite.
- **Browser:** 27 spec files, 126 tests, one worker in order (`playwright.config.ts`). `run-e2e-isolated.ps1`
  already accepts `-Grep` (used on 2026-12-09 to re-run the CV and M5a groups alone). Each run switches the
  API, queue and scheduler to `ytp_e2e` and back, and restarts the web dev server. This costs about
  1–2 minutes per run.
- **Web unit tests:** Vitest. `vitest related <files>` runs only the tests that import the changed files.

## 2. What it delivers

**A. Six fixed browser groups** (written down once; today they are chosen by hand at each acceptance)

| Group | Specs | Tests |
|---|---|---|
| G1 Accounts and security | `m1-journey`, `security`, `session-header` | 18 |
| G2 Talent profile | `m2-stage1-talent-layout`, `m2-stage2-profile-privacy`, `m2-stage3-education`, `m2-stage4-skills-languages`, `m2-stage5-experience-projects` | 28 |
| G3 Documents, CVs and registry | `m2-stage6-documents`, `m2-stage7-cvs`, `m2-stage8-registry` | 19 |
| G4 Catalogue and moderation | `m2-stage4-catalogue-admin`, `m2-stage4-moderation`, `m2-stage4-redaction-concurrency`, `m3-stage6-moderation` | 23 |
| G5 Employers and opportunities | `m3-stage1` to `m3-stage5`, `m3-stage7-talent`, `m3-stage8-notifications`, `m3-9-alerts-interviews`, `m3-10-instant-alerts` | 31 |
| G6 Payments and allowances | `m4-payments`, `m4-8-prices`, `m5a-allowances` | 7 |

`run-e2e-isolated.ps1` gets a `-Group G3` option next to `-Grep`. Running all six, one after another, is the
full regression.

**B. A map file**, `infrastructure/test-map.json`, that says which tests a changed file needs:

| Changed file | Runs |
|---|---|
| `apps/api/app/Modules/<X>/**` | API tests of X **and of every module that uses X** (worked out from the `use` lines each time, so it stays current); the browser groups for X |
| Shared backend: `config/**`, `routes/**`, `bootstrap/**`, `database/**`, `app/Http/**`, `app/Providers/**`, `app/Support/**`, `composer.lock`, `phpunit.xml` | All API tests |
| Shared web: `src/lib/auth/**`, `src/lib/api*.ts`, `src/lib/navigation.ts`, `src/lib/workspaces.ts`, `src/components/ui/**`, the app shell (`app-header`, `workspace-shell`, `workspace-sidebar`, `workspace-switcher`, `notification-bell`), `src/proxy.ts`, `(app)/app/layout.tsx`, `package-lock.json` | All six browser groups |
| Test support: `e2e/support.ts`, `global-setup.ts`, `global-teardown.ts`, `playwright.config.ts` | All six browser groups |
| `infrastructure/docker/**`, `docker-compose.yml` | Full check-stack |
| Web area files, e.g. `components/employer/**` or `app/(app)/app/employer/**` | The matching group (G5 here) and `vitest related` |
| A spec file | That spec only |
| `documentation/**` | Nothing |
| **Any file the map does not cover** | **Full check-stack** (safe by default) |

Proposed browser groups for each module: Identity → G1 (and its login pages count as shared web);
Talent → G2, G3; Cvs, Documents, Registry, Audit → G3; Opportunities → G5; Entitlements → G5, G6;
Credits, Payments, Finance → G6.

**C. The script**, `infrastructure/scripts/check-changed.ps1`

1. Lists changed files: `git diff --name-only <base>` plus untracked files. `<base>` defaults to `HEAD`
   (work not yet committed). It can be a commit, to check a whole step.
2. Prints a **plan** first: each test it will run and the file that caused it. With `-Plan` it stops here.
3. Refuses to start if any `artisan`, `pint`, `phpunit` or Playwright process is already running.
4. Runs, one at a time, stopping at the first failure:
   1. Pint on the changed PHP files, if any.
   2. The chosen API tests on `ytp_test`, with before/after identity and fingerprint files, as
      `run-api-full.sh` does now.
   3. Web lint, type-check and `vitest related` for the changed web files.
   4. Each chosen browser group through `run-e2e-isolated.ps1 -Group`, on `ytp_e2e`. The identity script is
      copied into the API container again before every after snapshot, because each run recreates that
      container.
5. Ends with one summary: what ran, what passed, evidence file paths and hashes, and what was **not** run.

**D. A map check** (one API test or one script switch) that fails when a module folder, a spec file or a
top-level web area is not in the map. A new spec or module can then never be skipped without anyone
noticing.

## 3. When each level is used (recommended)

| Moment | What runs | Typical time |
|---|---|---|
| While building a step | `check-changed.ps1` | 5–25 min |
| Before each commit | `check-changed.ps1` **plus all API tests** (13 min, no browser: catches the cross-module breaks shown in §1) | 15–35 min |
| Stage or milestone acceptance; before any migration on `ytp`; after dependency upgrades | Full regression: all API tests and all six browser groups, one group at a time | about 1 hour 15 min, spread over six runs |

**Example, today's M5a work:** the changes touch `rbac.php`, `routes/api.php` and `bootstrap/providers.php`
(all API tests), `lib/auth/types.ts` (shared web, so all browser groups), and the employer and finance
areas. The script would have chosen the full regression, which is correct for a change to permissions and
login types. Selection saves the most on the smaller, area-only changes that make up most daily work, such
as the two test fixes made after today's run (one spec, about 5 minutes instead of over an hour).

## 4. Not in this proposal

- No change to the tests themselves, the databases, the safety guard or the D-085 gates.
- No CI server. This is a local script, like `check-stack.ps1`.
- No parallel running. Playwright stays at one worker, and API tests stay in a single process.

## 5. Risks and how they are covered

| Risk | Cover |
|---|---|
| A change breaks something the map does not link to it | All API tests before every commit; full regression at every acceptance; unknown files run everything |
| The map goes out of date | Module links are read from the code each time; the map check fails on anything unmapped |
| A green partial run is taken for full coverage | The summary always lists what was **not** run; acceptance reports still need the full regression |

## 6. Size and order

About one working day:
1. The groups and `-Group` option.
2. The map and map check.
3. `check-changed.ps1` with `-Plan`.
4. A dry run of `-Plan` against the last ten commits, to compare its choices with what those commits
   needed.
5. A short section in `DEVELOPMENT_SETUP.md`.

## 7. Choices for the owner (recommended option first)

1. **Before each commit:** (a) selected tests plus all API tests; (b) selected tests only.
2. **Acceptance:** (a) full regression in the six groups, as now; (b) selected tests plus one
   smoke test per group.
3. **A migration file changed:** (a) all API tests plus the groups of the module it belongs to;
   (b) full regression.
4. **Build now or later:** (a) after M5a is accepted, so it does not delay M5a; (b) now, before M5a.6.
