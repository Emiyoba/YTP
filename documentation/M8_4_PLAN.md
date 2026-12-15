# M8.4 Detailed Plan: Review, Publishing and Versions

**Version:** v1.0 (2026-12-15) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.4, X5, X10, X11), `M8_1_DESIGN.md` v1.0
(D-214: §2 R4, §3 `learning.review`, §5 access matrix, §6 course version states, §8 migration `800300_learning_review`,
§9 API outline, Z2), M8.2 (complete, D-227) and M8.3 (accepted D-230, `800200` on `ytp` batch 42, D-232).
**Status:** **Approved** by the product owner on 2026-12-15 with V1 to V14 as recommended (D-233).
Approving it approves this plan with V1 to V14 (§3) as recommended (or as the
owner decides), after which M8.4 is built, tested and offered for acceptance. Migration `800300` reaches `ytp` only
through the D-085 gates.

## 1. Goal

A course written in M8.3 can be sent to YTP, reviewed by a Learning Reviewer and published, and every later change
is reviewed again:

- **Authors** (a trainer, or an organisation member holding Learning manager) **send a draft for review**. YTP checks
  that it is complete and that the rights declaration is confirmed, then freezes it.
- **Learning Reviewers** (staff holding `learning.review`, never for their own organisation's course or a course they
  helped write) take submissions from a queue, read the whole course, and **approve and publish**, **ask for changes**
  or **reject**, always with a written reason for the last two.
- A **published version never changes**. "Make changes" starts a new draft copied from it; the published version stays
  live until the new one is approved, then it is **superseded**.
- Authors can **unpublish** a course (no new learners, once enrolment exists in M8.6) and publish it again.
- Authors are told of every decision; the editor shows the course's status and its review history.

**Learners still see nothing in M8.4.** Published courses appear in the Learning Centre and catalogue in M8.5, so the
learner "Coming soon" pages stay as they are until then.

## 2. What was inspected (2026-12-15, read-only)

| Area | Found | Effect on M8.4 |
|---|---|---|
| M8.3 (`800200`) | `learning_course_versions.status` `CHECK` already allows all nine states; partial unique index allows one open version (`draft`, `submitted`, `in_review`, `changes_requested`) per course; `revision`; rights columns; modules, lessons, items with deferred positions | No new states. A second partial unique index allows **one published version** per course. Submitted and later versions are frozen by a trigger |
| M8.3 services | `CourseAuthors` (write or read), `Courses::lockedDraft` (only `draft`), `CourseStructure`, `CourseFiles::releaseIfUnused` already checks every version before removing a file | Editing allowed while `draft` or `changes_requested`. Copying a version shares its files, which stay until no version uses them |
| M8.2 | `learning_reviewer` role with `learning.review` and `workspace.admin.access`; administrators do not hold `learning.review` (Z2). `Providers::notify` sends `OpportunityNotice` to organisation contacts (owners and Learning managers, in-app and email) or to the trainer (email) | Reviewer access is the permission only. Decisions are told the same way |
| `ytp` | 0 learning providers, 0 courses, and **nobody holds the Learning Reviewer role** | Before real use an administrator must give the role to named staff (Admin → Users) |
| Admin workspace | Learning tools group (Providers, Categories, Video hosts) | A fourth tool, "Course reviews", for `learning.review` |
| Browser groups | G8 has 10 tests (M8.3 3, M8.2 4, M7.3 3) | M8.4 adds about 4; G8 stays one group (Z10 splits at 20) |

## 3. Decisions (V1 to V14, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **V1** | Approval and publishing | **Approving publishes** at once (one step, "Approve and publish"; the `approved` and `published` moves are both recorded) | Approval, then the author chooses when to publish |
| **V2** | What a submission needs | Title, summary, at least one objective, category, level, language, hours; at least one module, every module with a lesson, every lesson with an item, at least one required item; the rights declaration confirmed **for this version**; every file and the image **scanned clean** (a file still being checked blocks submission with "Wait for the security check on …"); every video host still active. The editor lists what is missing before the button works | Let incomplete courses be submitted and leave it to the reviewer |
| **V3** | Taking a submission back | Authors can withdraw it at any time **before a decision**, also while a reviewer has it (the history records it and the reviewer's claim ends) | Only before a reviewer takes it |
| **V4** | "Changes requested" | The **same version** opens for editing again; the author changes it and sends it again. Every review stays in the history | A new version for every round |
| **V5** | Rejected | That version is closed for good. Authors can **start a new version from it** (a copy) and submit again; the reviewer sees the earlier rejection. A rejected course is never deleted (C8) | Rejection ends the course |
| **V6** | Who may not review a course | The trainer; **any current member** of the provider organisation; anyone who **ever wrote any version** of the course. Checked by the service and by a database trigger | Current members only |
| **V7** | Two reviewers at once | A reviewer **takes** a submission (it moves to "in review" with their name). They can give it back. Another reviewer can **take over** a claim (recorded), for when someone is away. Claims never expire on their own | Anyone decides; no claims |
| **V8** | The reviewer's message | One message per decision, 20 to 2,000 characters, **required** for "ask for changes" and "reject", optional for approval. Authors see it signed **"YTP reviewer"**; the reviewer's name stays with staff | Show the reviewer's name to authors |
| **V9** | Approval checklist | Approving needs the reviewer to tick a fixed checklist (stored with the decision): accurate and honest about what it offers; nothing harmful, hateful or sexual; no request for learners' contact details, money or documents; files, videos and links fit the course; video summaries useful without the video; rights declared and nothing obviously copied. Wording marked **[Legal]** | Guidance only, no ticks |
| **V10** | Changing a published course | "Make changes" **copies the published version into a new draft** (page, structure, file references; the rights declaration must be confirmed again). The published version stays live until the new one is published, then becomes **superseded** | Edit the published version in place (ruled out by X11) |
| **V11** | Unpublishing | Authors can **unpublish** (no new learners once M8.6 exists; learners already enrolled keep access) and **publish the same version again** without a new review, as long as no newer version was published. Staff suspension of courses comes with moderation (M8.10) | Publishing again needs a new review |
| **V12** | Provider suspended or withdrawn | **Suspended:** open submissions are paused (shown in the queue as "Provider suspended", no decisions) and continue on reinstatement; published versions stay published but the catalogue (M8.5) hides them. **Withdrawn:** open submissions go back to draft and published versions are unpublished, recorded as "provider withdrawn" | Leave everything as it is |
| **V13** | Who is told what | Authors are told of every decision: organisations through their owners and Learning managers (in-app and email, as in M8.2); trainers by email. Reviewers get **no emails**; the admin tool shows how many submissions are waiting and for how long | Email every reviewer on each submission |
| **V14** | Helping the reviewer with a new version | A **"What changed" summary** against the published version: page fields changed, and modules, lessons and items added, removed, moved or changed (by title) | A word-by-word comparison (later, if needed) |

## 4. Scope

### 4.1 Database: migration `2026_12_22_800300_learning_review`

- **`learning_course_versions`** gains `submitted_at`, `decided_at`, `published_at`, `based_on_version_id` (the
  version it was copied from, V5, V10). A **partial unique index** allows one `published` version per course.
- **`learning_version_authors`**: version, user, first written at; unique per version and user. Every write in M8.3's
  services records its author (V6). Existing versions get their creator added by the migration.
- **`learning_reviews`**: version, reviewer, `claimed_at`, `decision` `CHECK` (`approved`, `changes_requested`,
  `rejected`, `released`, `withdrawn`, `taken_over`), `message` (V8), `checklist` (JSON, V9), `decided_at`. A partial
  unique index allows one open review per version.
- **`learning_version_events`**: version, event, from and to status, actor (null for the system), reason, time.
  Append-only (trigger refuses update and delete, as `learning_provider_events`).
- **Triggers:**
  - **frozen versions:** a version whose status is not `draft` or `changes_requested` cannot change except its status,
    the review timestamps and allowed status moves; its modules, lessons and items cannot be inserted, changed,
    moved or deleted;
  - **allowed moves:** the status can only follow design §6 (for example `published` → `superseded` or `unpublished`,
    `unpublished` → `published`, never back to `draft`);
  - **reviewer conflicts (V6):** a review cannot be inserted or decided by the trainer, a current member of the
    provider organisation, or an author of any version of the course.
- `down()` refuses while any review or non-draft version exists, then drops the new tables, columns and triggers.

### 4.2 Backend (`Learning` module)

- **`CourseReview`** (author side): `checkReady` (V2, returns the list of what is missing), `submit` (under a row lock;
  checks access, the revision and readiness; moves `draft` or `changes_requested` → `submitted`), `withdraw` (V3),
  `startNewVersion` (V5, V10: deep copy under a lock, new `version_no`, rights reset), `unpublish` and `republish`
  (V11).
- **`Reviews`** (staff side): `queue` (waiting, mine, others', paused, recently decided), `claim`, `release`,
  `takeOver` (V7), `approve` (V1, V9: checklist complete; `approved` then `published`, previous published version
  `superseded`), `requestChanges`, `reject` (V8 messages). Every move under a row lock, checking `learning.review`,
  the conflict rule (V6) and the current state.
- **`VersionDiff`** (V14): the "What changed" summary between two versions.
- **Provider hooks (V12):** `Providers` suspend, reinstate and withdraw call the course rules.
- **Editing rules from M8.3** widen to `draft` **and** `changes_requested`; `CourseAuthors` read-only reasons gain the
  statuses ("This version is with YTP for review. Withdraw it to make changes.", and similar).
- **Notices (V13):** `CourseNotices` sends each decision through `OpportunityNotice`, with the reviewer's message and
  a link to the course.
- **Audit:** `learning.course.submitted`, `.withdrawn`, `.claimed`, `.released`, `.taken_over`, `.approved`,
  `.changes_requested`, `.rejected`, `.published`, `.superseded`, `.unpublished`, `.republished`,
  `.version_started`, with ids only.
- **Data download (X25):** `LearningExport` adds each version's status and the review messages addressed to the
  person's courses (not reviewer names). Reviewers' own decisions are listed for reviewers.
- Rate limits: `learning-writes` on author actions; reviewer actions under the admin limit.

### 4.3 API (`/api/v1`, `auth:sanctum`, `active`, `verified`)

| Routes | Who |
|---|---|
| `GET /learning/authoring/courses/{c}/readiness`; `POST …/{c}/submit`; `POST …/{c}/withdraw`; `POST …/{c}/versions` (start a new version); `POST …/{c}/unpublish`; `POST …/{c}/republish`; `GET …/{c}/history` | authors (history also instructors) |
| `GET /admin/learning/reviews` (queue); `GET …/reviews/{v}` (the whole version, files by signed link, rights, provider, history, "What changed"); `POST …/reviews/{v}/claim`, `…/release`, `…/take-over`, `…/approve`, `…/request-changes`, `…/reject` | `learning.review` (and not in conflict, V6) |

`M8SecurityTest` covers every new route: 401 signed out; youth, employers, mentors, instructors (for the write
actions), administrators without `learning.review` and reviewers in conflict get 403 or 404, with no course text or
reviewer names in the answer.

### 4.4 Web

- **Course editor:** a status line ("Draft", "With YTP for review", "Changes asked for", "Published", "Not
  published") and a new **Review** tab: what is missing (V2), "Send for review", "Withdraw from review", and the
  history with the YTP reviewer's messages. Published courses show "Make changes" (V10) and "Unpublish" or
  "Publish again" (V11). Course lists show each course's status.
- **Admin → Learning → Course reviews** (`learning.review`): the queue (waiting time, provider, version, "new" or
  "changed"), and a review page with the course page, the structure (the M8.3 preview), the files, the rights
  declaration, "What changed" (V14) and the history; actions Take, Give back, Take over, Approve and publish (with the
  checklist), Ask for changes and Reject (with the message).
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names differ from field labels, gold never as
  body text, first data from the server page.

### 4.5 Tests

- **API (feature tests, `ytp_test`, with the identity evidence):**
  - readiness (each V2 rule, including files still scanning and switched-off hosts);
  - every state move and every refused move, in the service and by the trigger;
  - frozen versions: no change to page fields, structure or files after submission, also directly in the database;
  - conflicts (V6): trainer, organisation member, past author, administrator without the permission;
  - claims (V7), withdraw while claimed (V3), changes requested then resubmitted (V4), rejection and a new version
    (V5), publish and supersede (V1, V10), unpublish and republish (V11), provider suspended, reinstated and
    withdrawn (V12);
  - two reviewers deciding at the same moment (one wins, the other gets 409);
  - notices (V13), audit entries, data download, the "What changed" summary;
  - `M8SecurityTest` extended to every new route.
- **Web unit tests:** the Review tab per status, the readiness list, the checklist, decision forms and messages.
- **Browser (G8, `ytp_e2e`):** a trainer sends a course for review; a Learning Reviewer asks for changes; the trainer
  changes and resends; the reviewer approves and publishes; the trainer makes changes (version 2) and the reviewer
  sees "What changed"; an organisation member cannot review their own organisation's course. Phone and desktop.
- **Regression:** the full API suite; browser groups G1, G5 and G8.

## 5. Not in M8.4

- Anything learners see: the Learning Centre, catalogue and public course pages (M8.5); enrolment, progress and
  learners staying on their version (M8.6).
- Quizzes (M8.7), certificates (M8.8), cohorts (M8.9).
- Reports, moderation, staff suspension of courses, appeals, notice preferences and the staff dashboard (M8.10).
- Comments on single items in a review, and word-by-word comparisons (later, if needed).

## 6. Estimate and delivery

About **2 weeks**, delivered as one stage with one migration (`800300`), one commit for the build and one decision-log
entry, then the owner's acceptance and the D-085 gates for `ytp`. No new permission or role, so no seeder run.

## 7. Done when

1. Migration `800300` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8 (with the new review tests), G1 and G5 pass.
3. Security: every new route is in the route-table suite; nobody reviews their own organisation's course or a course
   they wrote; published versions cannot change, even directly in the database.
4. The owner accepts M8.4; `800300` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide V1 to V14 (the recommended options, or others).
3. Still for legal advice, unchanged (`M8_PLAN.md` §11): the rights declaration and the reviewer checklist wording
   (V9). They don't block building; the wording is marked **[Legal]** on screen until advice arrives.
4. Before reviewing on `ytp`: an administrator gives the Learning Reviewer role to named staff (nobody holds it yet).
