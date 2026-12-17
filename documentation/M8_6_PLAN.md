# M8.6 Detailed Plan: Enrolment, Learning and Progress

**Version:** v1.0 (2026-12-16) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.5, §4.10, X1, X11 to X14, X22, X25,
X26), `M8_1_DESIGN.md` v1.0 (D-214: R1, R2, R8 to R10, R14 to R16, §5 access matrix, §6 enrolment states, §7, §8
migration `800500_learning_enrolments`, §9 API outline), M8.5 (accepted D-240, `800400` on `ytp` batch 44, D-242).
**Status:** **Approved** by the product owner on 2026-12-16 with A1 to A15 as recommended (D-243). Built (D-244), accepted with A16 as built (D-245); `800500` on `ytp` batch 45 (D-247).
Approving it approved this plan with A1 to A15 (§3) as
recommended (or as the owner decides), after which M8.6 is built, tested and offered for acceptance. Migration
`800500` reaches `ytp` only through the D-085 gates.

## 1. Goal

People can take the courses in the Learning Centre:

- A signed-in person **enrols** in a published course for free, from its course page (R1, R9). They are told that
  the provider will see their first name and progress (R14).
- They **learn** in a learning view: the outline, each item (text, file, video link, website link) and a **"Mark as
  done"** button. Progress is worked out on the server from required items only (X14, R10).
- They see their courses under **My learning**, **pick up where they left off**, and can **withdraw** at any time
  (X13).
- They stay on the **version they enrolled in**, even when the provider publishes a newer one (X11, R8).
- **Providers and assigned instructors** see each learner's first name, progress and last activity for their own
  courses (R14).

**Not yet:** quizzes (M8.7), certificates and records of completion (M8.8), cohorts, invitations and sponsored
places (M8.9), learning notices and email preferences (M8.10). A completed course says so, with no certificate.

## 2. What was inspected (2026-12-16, read-only)

| Area | Found | Effect on M8.6 |
|---|---|---|
| `ytp` | 0 providers, 0 courses; `800400` applied (batch 44) | Nothing to convert; enrolment starts empty |
| M8.3 to M8.5 | Item kinds `text`, `file`, `video`, `link`; `required` on each item; published versions and their parts are frozen by triggers; `access` offered as `open` only (the `CHECK` allows `invitation` and `cohort`); file links through `learning/files/{document}/content` (signed, 5 minutes, needs the session); `CourseFiles::mayRead` serves authors, instructors and reviewers | Only **open** enrolment in M8.6. Learners get their own file links for the files of their pinned version. Frozen versions mean completions can safely point at items |
| M8.4 rules | Unpublishing keeps enrolled learners (V11); a withdrawn provider's versions are unpublished (V12); a suspended provider's courses leave the catalogue | M8.6 decides what enrolled learners keep in each case (A9, A10) |
| M5a | `partner_agreements` exists | `learning_enrolments.partner_agreement_id` is added now (nullable) for sponsored places in M8.9; nothing sets it in M8.6 |
| Scheduler | Daily commands run in the `scheduler` service | A daily command ends access 90 days after a provider leaves (A10) |
| M8.5 course pages | "Taking this course opens soon" (B3) | Replaced by Enrol, Continue or Sign in to enrol |

## 3. Decisions (A1 to A15, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **A1** | Who may enrol, and how | Any signed-in, verified, active account (R1), in any **open** published course of an approved provider, with one tap after reading a short note: "Free. The provider will see your first name and your progress." Invitation and cohort courses come with M8.9 | A sign-up form with a reason |
| **A2** | One enrolment per course | One enrolment that is **active or completed** per person and course (database-enforced); repeated or simultaneous taps make one enrolment | Several at once |
| **A3** | Which version a learner takes | The version published when they enrolled, until they finish (X11). A newer version shows "A newer version of this course exists" with no forced move | Move everyone to the newest version |
| **A4** | How an item is completed | Text, file, video and website items: the learner taps **"Mark as done"** (shown as "You marked this done"). Opening, playing or downloading never completes anything; time never counts (X14). Repeated or simultaneous taps record one completion | Opening an item completes it |
| **A5** | Undoing "done" | Allowed while the enrolment is active, so a wrong tap can be fixed; once the course is completed, its items stay done | No undo |
| **A6** | Progress and completion | Progress = required items done ÷ required items, as a whole percentage. When every required item is done the enrolment becomes **completed** (date recorded); optional items never block it | Count optional items too |
| **A7** | Picking up again | "Continue" opens the **first required item not yet done** (or the first item when all are done); YTP does not record which pages a learner opens | Track the last item opened |
| **A8** | Withdrawing and coming back | Withdraw at any time, with a confirmation. Enrolling again in the **same version** brings back the earlier enrolment with its completions; if a newer version has been published since, they start fresh on it | Always start fresh |
| **A9** | Unpublished or suspended | **Unpublished** (V11) or **superseded**: enrolled learners keep full access. **Provider suspended** (or course suspended later by moderation): content is **paused** ("This course is paused while YTP checks it") and returns on reinstatement; progress is kept | Keep access while suspended |
| **A10** | Provider leaving (X26, R15) | Its enrolled learners keep access for **90 days** from the withdrawal (shown with the end date), then the enrolment **expires**: they keep a read-only record (course, version, progress, dates) but not the content. Completed enrolments stay completed | End access at once |
| **A11** | What providers see (R14, X22) | A **Learners** tab on the course (authors and assigned instructors): first name, progress, last activity date and status, per version. Never surnames, emails, profiles or other courses. A count of learners on the course list. Learners are told on the enrol note | Counts only for providers |
| **A12** | Files for learners | Through a learner link (signed, 5 minutes, session needed) only for files of their pinned version while they have access; "view in browser" files open inline, downloadable files download (R7). Videos and websites open on their own sites in a new tab (Z5) | Files open without an enrolment |
| **A13** | Where it lives | `/app/learning` gains **My learning** (active, completed, withdrawn and ended, with progress); the learning view at `/app/learning/my/{enrolment}`; course pages show Enrol, Continue or "Sign in to enrol" (public). The Talent overview's Learning Centre panel shows up to three courses in progress | A separate learner workspace |
| **A14** | Records and deletion (X25) | The data download includes enrolments, versions, status, dates and completions. Deleting an account deletes its enrolments and completions. Learner actions are kept in an append-only enrolment history (not the audit log, which stays for staff and provider actions) | Keep learner records after deletion |
| **A15** | Notices | **None in M8.6.** Enrolment, completion and "access ending" notices come with the learning notice group and preferences in M8.10 (X23); the screens say everything that matters | Email on enrolment and completion now |

## 4. Scope

### 4.1 Database: migration `2026_12_24_800500_learning_enrolments`

- **`learning_enrolments`:** user (cascade on account deletion), course, **pinned version**, `source` `CHECK`
  (`open`, `invitation`, `cohort`, `sponsored`; only `open` used now), `partner_agreement_id` (nullable, for M8.9),
  `status` `CHECK` (`active`, `completed`, `withdrawn`, `expired`), `enrolled_at`, `completed_at`, `withdrawn_at`,
  `access_ends_at` (A10), `last_activity_at`. **Partial unique index:** one `active` or `completed` enrolment per user
  and course (A2).
- **`learning_item_completions`:** enrolment (cascade), item, `completed_at`; unique per enrolment and item.
- **`learning_enrolment_events`:** enrolment (cascade), event (`enrolled`, `withdrawn`, `rejoined`, `completed`,
  `paused`, `resumed`, `access_ending`, `expired`), time. Append-only (trigger).
- **Triggers:** a new enrolment's version must be **published** and belong to the course; a completion's item must
  belong to the enrolment's pinned version and the enrolment must be active; status moves only as design §6
  (active → completed, withdrawn, expired; withdrawn → active; completed → expired is not allowed).
- `down()` refuses while any enrolment exists.

### 4.2 Backend (`Learning` module)

- **`Enrolments`:** `enrol` (A1, A2, A8, under a lock; checks the listing rules of M8.5 and the version's `access`),
  `withdraw`, `mine` (A13), `show` (the pinned version's content and the learner's completions, A3, A9, A10),
  `complete` and `undo` (A4 to A6, idempotent, under a lock), `continueItem` (A7), `progress`.
- **Access rules (A9, A10):** a single `Enrolments::access()` answers "full", "paused" or "ended" for every read; file
  links (A12) use it.
- **Provider leaving:** `CourseReview::providerWithdrawn` sets `access_ends_at` to 90 days ahead on the provider's
  active enrolments; the daily command `ytp:learning-expire-enrolments` moves them to `expired` when that date passes.
- **`CourseLearners`** (A11): the Learners list and counts for authors and assigned instructors (first names only).
- **Data download and deletion (A14):** `LearningExport` adds enrolments and completions; account deletion removes
  them through the foreign keys.
- Rate limit `learning-progress` (120 a minute per user) for marking items; `learning-writes` for enrol and withdraw.

### 4.3 API (`/api/v1`, `auth:sanctum`, `active`, `verified`)

| Routes | Who |
|---|---|
| `POST /learning/courses/{slug}/enrol`; `GET /learning/enrolments` (My learning); `GET /learning/enrolments/{e}` (the pinned version's content and progress); `POST …/{e}/items/{i}/complete`; `DELETE …/{e}/items/{i}/complete` (undo); `POST …/{e}/withdraw`; `POST …/{e}/items/{i}/file-link` | the learner, own enrolment only (others get 404) |
| `GET /learning/authoring/courses/{c}/learners` | the course's authors and assigned instructors |
| `GET /public/learning/courses/{slug}` | unchanged; signed-in callers also get `my_enrolment` (status and progress) through the web page's own call |

`M8SecurityTest` covers every new route: 401 signed out; other learners, providers of other courses, reviewers and
administrators get 404 for someone else's enrolment, with no content in the answer; the Learners list never shows a
surname or email.

### 4.4 Web

- **Course pages** (`/learning/{slug}` and `/app/learning/{slug}`): "Enrol for free" with the A1 note (signed in),
  "Sign in to enrol" (public, returning to the course), or "Continue" with progress when enrolled. The B3 "opens soon"
  notice goes.
- **My learning** (`/app/learning/my`): courses in progress with progress bars and Continue; completed; withdrawn and
  ended, with what each means (A8 to A10).
- **Learning view** (`/app/learning/my/{enrolment}`): the outline with ticks, the current item (text as plain text;
  file with "Open" or "Download"; video with its summary and "Watch on YouTube/Vimeo"; website link with its address),
  "Mark as done" or "Undo", previous and next, progress, the version note (A3), paused and ending notices (A9, A10),
  and Withdraw. Phone first: the outline folds behind a button.
- **Course editor:** a **Learners** tab (A11); course lists show learner counts.
- **Talent overview:** the Learning Centre panel lists up to three courses in progress (A13).
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names differ from field labels, gold never as
  body text, first data from the server page.

### 4.5 Tests

- **API (`ytp_test`, with the identity evidence):**
  - enrolment: who may (A1), only listed open courses, duplicates and simultaneous requests (A2), the version pinned
    and kept after a newer version is published (A3);
  - completion: required and optional items, repeated and simultaneous marks, undo (A5), completion and its date
    (A6), "Continue" (A7), items of another version refused (service and trigger);
  - withdraw and rejoin on the same and a newer version (A8);
  - unpublished, superseded, suspended and reinstated, provider withdrawn, then the 90-day expiry by the daily
    command (A9, A10);
  - files: own pinned version only, view or download, paused and ended access refused (A12);
  - the Learners list: first names only, authors and assigned instructors only (A11);
  - data download and account deletion (A14); `M8SecurityTest` extended.
- **Web unit tests:** enrol note and buttons per state, My learning sections, the learning view (each item kind,
  mark and undo, paused, ending, ended), the Learners tab.
- **Browser (G8, `ytp_e2e`):** a learner enrols from the catalogue, works through a course on a phone and on a
  desktop, undoes a mark, leaves and continues where they stopped, completes it; the provider publishes version 2 and
  the learner stays on version 1; the provider sees the learner's first name and 100 %; a learner withdraws and
  rejoins. G8 reaches about 20 tests: at the Z10 limit, so it is split into **G8a** (providers, authoring and review)
  and **G8b** (catalogue and learning).
- **Regression:** the full API suite; browser groups G1, G5 and G8a/G8b.

## 5. Not in M8.6

- Quizzes (M8.7); certificates, records of completion and adding them to the profile (M8.8).
- Invitation and cohort access, sponsored places and partner reports (M8.9).
- Learning notices and email preferences, reports, moderation and course suspension by staff (M8.10).
- Ratings, comments, discussion, course updates from instructors, and recommendations.

## 6. Estimate and delivery

About **2 weeks** (as re-estimated in `M8_1_DESIGN.md`), delivered as one stage with one migration (`800500`), one
commit for the build and one decision-log entry, then the owner's acceptance and the D-085 gates for `ytp`. No new
permission or role, so no seeder run.

## 7. Done when

1. Migration `800500` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8a, G8b (with the new learning tests), G1 and G5 pass.
3. Security: nobody reads another person's enrolment or content they are not enrolled in; completion comes only from
   the learner's marks on their pinned version; providers see first names and progress only.
4. The owner accepts M8.6; `800500` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide A1 to A15 (the recommended options, or others).
3. Still for legal advice, unchanged (`M8_PLAN.md` §11): the lawful basis for showing learners' first names and
   progress to providers (A11; the enrol note tells learners), and how long learning records are kept. They don't
   block building.

## 9. Found during the build (D-244): A16, decided as recommended (D-245)

| # | Question | Built as (recommended) | Alternative |
|---|---|---|---|
| **A16** | A trainer deletes their account while people are taking their courses. Since M8.3 a trainer's courses go with the account; the first `800500` draft refused that delete, so such a trainer could not delete their account at all (found by the browser test clean-up) | Account deletion is never blocked: the trainer's courses go, and with them the learners' enrolments and marks in those courses (foreign keys cascade). The content is gone either way | Keep a read-only record for learners (course title, dates, status) after the course is deleted; needs a copy of the title on the enrolment and a small migration change before `800500` reaches `ytp` |

An organisation's courses are not affected: they stay with the organisation when a member's account is deleted.
