# M8.5 Detailed Plan: Learning Centre and Catalogue

**Version:** v1.0 (2026-12-16) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.1, §4.11, X1, X2, X29), `M8_1_DESIGN.md`
v1.0 (D-214: §7 public catalogue, §8 migration `800400_learning_catalogue`, §9 API outline, Z5, Z8), M8.4 (accepted
D-235, `800300` on `ytp` batch 43, D-237).
**Status:** **Approved** by the product owner on 2026-12-16 with B1 to B13 as recommended (D-238).
Approving it approved this plan with B1 to B13 (§3) as
recommended (or as the owner decides), after which M8.5 is built, tested and offered for acceptance. Migration
`800400` reaches `ytp` only through the D-085 gates.

## 1. Goal

Published courses become visible to everyone:

- The public **Learning Centre** at `/learning` replaces the "Coming soon" page: search, categories, filters and the
  newest courses, without signing in (X2).
- Each published course has a **public course page** with what it teaches, who provides it, its level, language,
  hours, prerequisites and an outline of its modules and lessons.
- Signed-in people get the same catalogue at **`/app/learning`** (X29), linked from the Talent workspace in place of
  its "Coming soon" page and from the account menu, for any account (X1).

**Taking a course is not in M8.5.** Enrolment, the learning view and progress come in M8.6. Until then the course
page says so plainly, with no button that pretends to enrol (B3).

## 2. What was inspected (2026-12-16, read-only)

| Area | Found | Effect on M8.5 |
|---|---|---|
| `ytp` | 0 learning providers, 0 courses; nobody holds the Learning Reviewer role | The catalogue launches empty; the empty state must read well (B12) |
| M8.3 and M8.4 | `learning_courses.slug` (unique, fixed at creation); one `published` version per course (partial unique index); providers `approved`, `suspended`, `withdrawn` with a public name and `about`; categories with `active`; levels and nine language codes by `CHECK`; course images through Documents | Course pages use the slug. "The published version" is a status lookup, so the design's published-version pointer is not needed (§4.1) |
| `learning_versions_state_guard` (800300) | Freezes non-draft versions by comparing whole rows (`to_jsonb`) minus allowed columns | A generated `search_vector` is NULL in a BEFORE trigger, so the guard must ignore it, as the opportunities guard does (`900400`). Without that, every status move after `800400` would be refused |
| Course instructors | `learning_course_instructors` links organisation members; no "show publicly" choice | Instructors are not shown publicly in M8.5 (B7) |
| Opportunities (M3.4, M3.9.4) | Public browsing with `throttle:public-opportunities` (60 a minute per IP); full-text search with `websearch_to_tsquery('english', …)` and `ts_rank`; organisation logos served publicly with `throttle:public-images` and a sandbox CSP; a sitemap from `/sitemap-entries` | Same patterns: `public-learning` limit, the same search, course images like logos, courses added to the sitemap |
| Public site | `/learning` is a "Coming soon" feature grid; the header and the phone menu mark Learning "Coming soon"; the Talent workspace's Learning Centre item is marked not available | All three change; the U8 public-pages unit and browser tests that expect "Coming soon" are updated |

## 3. Decisions (B1 to B13, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **B1** | Where the catalogue lives | Public `/learning` (landing and results on one page) and `/learning/{slug}`; signed-in `/app/learning` and `/app/learning/{slug}` with the same content inside the app, so a learner stays signed in when M8.6 adds enrolment. Talent's "Learning Centre" item and the account menu point to `/app/learning` | Public pages only |
| **B2** | What is listed | Only courses with a **published** version whose provider is **approved**. Drafts, versions with YTP, unpublished and superseded versions, and courses of suspended or withdrawn providers are never shown (V12) | Also show "coming soon" courses still in review |
| **B3** | Before enrolment exists | The course page says "Taking this course opens soon on YTP." with no enrol button; signed-out visitors also see "Create a free account" so they are ready. Removed by M8.6 | Keep the catalogue hidden until M8.6 |
| **B4** | Search | PostgreSQL full-text search (Z8): title weighted highest, then summary and objectives, `websearch_to_tsquery('english')`, ranked; plus the provider's public name by a simple match. 2 to 100 characters | Title match only |
| **B5** | Filters and order | Category, level, language, provider type (organisation or trainer) and length (under 2 hours, 2 to 10, over 10), combinable, kept in the address so results can be shared. Order: best match when searching, otherwise newest published first. 12 a page with numbered pages, as opportunities | Category only |
| **B6** | What a course page shows | Title, image, summary, objectives, category, level, language, estimated hours, prerequisites, the provider, when it was last updated (published), and an **outline**: module and lesson titles with the number of items of each kind and how many are required. **No item content**: no text, files, file names, links or video addresses (they come with enrolment) | Show the first lesson as a free sample |
| **B7** | Instructors | **Not shown** in M8.5: no instructor has chosen to appear publicly. A "show me on the course page" choice can come later | Show assigned instructors' full names |
| **B8** | The provider | Public name and "about" text. An organisation provider's name links to its public organisation page (M3) when that page exists; trainers have no public page, so their name is plain text | A new public page per provider |
| **B9** | Course images | Served publicly only when they are the image of a **published** version and scanned clean, through a new route with `throttle:public-images`, `nosniff` and a sandbox CSP, like organisation logos. No image: a plain placeholder with the category's icon | Images only to signed-in people |
| **B10** | What is issued | Not shown in M8.5 ("issues" waits for certificates, M8.8), so no course promises a certificate before YTP can issue one | Show the provider's choice now |
| **B11** | A course that disappears | An old link to an unpublished course, or one whose provider is suspended or withdrawn, shows "This course isn't available on YTP at the moment." with a link to the catalogue, answered as 404 and kept out of search engines | A different message per reason |
| **B12** | The landing part of `/learning` | A short heading (no "Coming soon"), the search box, the active categories that have courses (with honest course counts, which are not personal data), and the newest six courses. When there are no courses: "The first courses are on their way." and a link for organisations and trainers explaining how to offer one. No invented numbers, quotes or logos | A marketing page separate from the catalogue |
| **B13** | Search engines | Course pages go in the sitemap, with their own title and description; nothing else. No structured "Course" data until enrolment and certificates exist | Add structured data now |

## 4. Scope

### 4.1 Database: migration `2026_12_23_800400_learning_catalogue`

- **`learning_course_versions.search_vector`**: a stored generated `tsvector` (title weight A; summary and objectives
  weight B, `english`) with a GIN index. If the generated expression cannot use the objectives column (JSON), a
  trigger-maintained column instead; the build decides and records which.
- **`learning_versions_state_guard`** updated to ignore `search_vector` when it checks frozen versions (§2).
- An index for the listing: published versions by `published_at`.
- **No published-version pointer** on `learning_courses` (a small departure from `M8_1_DESIGN.md` §8): M8.4's
  partial unique index already guarantees one published version, and a second copy of that fact could drift.
- `down()` restores the 800300 guard and drops the column and indexes. No data changes; no seeder.

### 4.2 Backend (`Learning` module)

- **`Catalogue`** service: `search(filters, page)` (B2, B4, B5), `course(slug)` (B6, B11), `categories()` (active,
  with counts of listed courses), `newest(6)`, `sitemapEntries()`.
- **`CataloguePresenter`**: the public shapes. Never user ids, names, emails, document ids or file names, item
  bodies, links or video addresses, instructors, reviewer details, version history or enrolment numbers.
- **Public image** (B9): streams the published version's clean image.
- Rate limit `public-learning`, 60 a minute per IP (design §9).
- The opportunities sitemap endpoint adds course slugs and their `published_at` (or a sibling endpoint the web
  sitemap also reads).

### 4.3 API (public, no sign-in)

| Route | Notes |
|---|---|
| `GET /public/learning/courses` | `q`, `category`, `level`, `language`, `provider_type`, `length`, `page`; validated (unknown values 422) |
| `GET /public/learning/courses/{slug}` | 404 for anything B2 excludes |
| `GET /public/learning/courses/{slug}/image` | `throttle:public-images`; 404 unless B9 holds |
| `GET /public/learning/categories` | Active categories with listed-course counts |

`M8SecurityTest`'s route table gains the public routes: they answer signed out, never return the private fields above,
and return 404 (not 403) for hidden courses so their existence is not revealed.

### 4.4 Web

- **`/learning`** (public) and **`/app/learning`** (signed in): search box, filter panel (a sheet on phones), results
  as cards (image, title, provider, level, hours, language, category), pagination, and the landing parts (B12) when no
  search or filter is set. Server-rendered from the address; no fetch on mount.
- **`/learning/{slug}`** and **`/app/learning/{slug}`**: the course page (B6), the provider (B8), the outline, the B3
  notice, and B11 when unavailable. Page title and description from the course.
- **Navigation:** the public header and phone menu drop "Coming soon" from Learning; the Talent workspace's Learning
  Centre item becomes available and opens `/app/learning`; the account menu gains "Learning". The old
  `/app/talent/learning` page redirects to `/app/learning`.
- **Providers:** a published course in the authoring list and the editor's Review tab gets "View in the catalogue".
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names differ from field labels, gold never as
  body text.

### 4.5 Tests

- **API (`ytp_test`, with the identity evidence):**
  - listing rules (B2): each hidden state, suspended and withdrawn providers, a new published version replacing the
    old one in results, unpublish and publish again;
  - search (B4) and every filter and their combinations (B5), ordering, paging, invalid values;
  - the course page (B6, B11) and that no private field appears anywhere (B6, B7) — checked against a course that has
    files, video items, instructors, reviews and a rights declaration;
  - images (B9): a published image is served; a draft's, a superseded version's or an unscanned image is 404;
  - the `search_vector` column and the updated guard: frozen versions still cannot change, status moves still work;
  - rate limits; the sitemap entries; `M8SecurityTest` extended.
- **Web unit tests:** the filter form and its address, result cards, the empty states (B12), the course page with and
  without an image, the B3 and B11 notices, navigation changes, the updated U8 public-page tests.
- **Browser (G8, `ytp_e2e`):** signed out, search and filter the catalogue and open a course page; the same at
  `/app/learning` signed in, reached from the Talent workspace; an unpublished course's old link shows B11. Phone and
  desktop. G8 reaches about 16 tests, under the split at 20 (Z10).
- **Regression:** the full API suite; browser groups G1 (public pages), G5 and G8.

## 5. Not in M8.5

- Enrolment, the learning view, progress and learners staying on their version (M8.6).
- Quizzes (M8.7), certificates and "what is issued" (M8.8), cohorts (M8.9).
- Course reports, moderation, notice preferences and the staff dashboard (M8.10).
- Ratings, reviews by learners, recommendations, skill paths and structured search data.

## 6. Estimate and delivery

About **1 week**, delivered as one stage with one migration (`800400`), one commit for the build and one decision-log
entry, then the owner's acceptance and the D-085 gates for `ytp`. No new permission or role, so no seeder run.

## 7. Done when

1. Migration `800400` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8 (with the new catalogue tests), G1 and G5 pass.
3. Security: only published courses of approved providers are visible; no private field reaches a public answer;
   hidden courses answer 404; frozen versions still cannot change.
4. The owner accepts M8.5; `800400` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide B1 to B13 (the recommended options, or others).
3. Unchanged for legal advice (`M8_PLAN.md` §11): none of the open questions blocks M8.5; the public pages show
   only what providers wrote for publication and what YTP reviewers approved.
4. For courses to appear on `ytp`, after M8.5: providers must be approved (M8.2), and an administrator must give the
   Learning Reviewer role to named staff so courses can be reviewed (M8.4).
