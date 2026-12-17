# M8.9 Detailed Plan: Cohorts and Sponsored Learning

**Version:** v1.0 (2026-12-17) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.8, X12, X13, X21, X22, X27),
`M8_1_DESIGN.md` v1.0 (D-214: R9, R14, §4 learning keys, §5 access matrix, §6 cohort and invitation states, §7
counts and suppression, §8 migration `800800_learning_cohorts`, §9 API outline, Z3 suppression), `M8_6_PLAN.md`
(A1 open enrolment only, A2 one enrolment per course, A10 expiry), M5a (`partner_agreements`, D-139), M8.8
(accepted D-255, `800700` on `ytp` batch 47, D-257).
**Status:** **Approved** by the product owner on 2026-12-17 with S1 to S16 as recommended (D-258); **built and tested** (D-259); **accepted**, `800800` on `ytp` batch 48 (D-261). Nothing was built before
this approval.
Migration `800800` reaches `ytp` only through the D-085 gates.

## 1. Goal

An organisation that offers learning can run a group of learners through its courses, and a partner who sponsors it
can be shown what came of it, in counts:

- **Organisations** (members holding `learning.manager`) create a **cohort**: a name, some of their own published
  courses, a number of places and dates. They invite learners by email or share a cohort link (X21).
- **Learners** see the invitation in My learning, with who will see what, and accept or decline. Accepting enrols them
  in the cohort's courses. Declining is never explained to the organisation (founding principles §6.3).
- **Sponsored cohorts:** a cohort can be linked to an approved M5a **partner agreement** that covers the organisation.
  Its enrolments are recorded as sponsored, and its completions and certificates count as **verified results** for
  that agreement (X27, revenue plan W3).
- **Reports, counts only (X22):** the organisation's `learning.reporting` holders and managers see invited, joined,
  started, completed and certificates per cohort and course; YTP finance staff see the same per agreement. Counts
  below 5 show as "fewer than 5" (Z3).
- **Courses only for a cohort:** a course can be set to take learners only through a cohort.

**Not yet:** learning notice preferences and the learning email group (M8.10, X23; invitations are the one exception,
S11), cohorts for individual trainers (X3), paid places (M8.12), sponsors signing in to YTP, learner-level data for
sponsors or reporters (never, X22).

## 2. What was inspected (2026-12-17, read-only)

| Area | Found | Effect on M8.9 |
|---|---|---|
| `ytp` | `800700` applied (batch 47); 1 organisation; 0 learning providers, courses, enrolments and certificates; 0 partner agreements and sponsored grants; 0 learning keys | Nothing to convert |
| `learning_enrolments` (M8.6) | `source` (`open`, `invitation`, `cohort`, `sponsored`; only `open` used), `partner_agreement_id` (nullable, unused), `access_ends_at`; a trigger keeps learner, course, version and **source** fixed; one active or completed enrolment per learner and course (A2) | Cohort enrolments use `cohort` or `sponsored` and the agreement id. A learner already enrolled keeps their enrolment: it is linked to the cohort, not re-created (S6) |
| Course access (M8.3) | `learning_course_versions.access`: the `CHECK` allows `open`, `invitation`, `cohort`; `ACCESS_OFFERED` is `open` only; enrolment refuses anything but `open` ("This course takes learners by invitation only.") | The editor offers "Only through a cohort"; `invitation` stays unused (S3) |
| Expiry (A10) | A daily job moves active enrolments past `access_ends_at` to `expired`; completed ones stay completed | A cohort's end date sets `access_ends_at` on its enrolments (S5) |
| Learning keys (M8.2) | `learning.manager`, `learning.instructor`, `learning.reporting` exist in `LearningKeys`; owners grant `learning.manager` | No new key. Managers run cohorts; reporters read counts |
| Partner agreements (M5a) | `partner_agreements` (`requested` → `approved`, …, `cancelled`), with `partner_name`, dates; organisations are added to an agreement as sponsored `entitlement_grants` (`agreement_id`, `organisation_id`), managed by finance staff (`entitlements.grants.manage`, `entitlements.view`) | A cohort may link only to an **approved, current** agreement under which the organisation holds an approved, unrevoked grant (S8) |
| Invitations elsewhere (M7.3) | Mentor affiliations: invite by email; the same answer whether or not an account exists (`invite_not_sent` audited); 14-day expiry; notice in-app and by email | Cohort invitations follow it, but are kept by email so a person who registers later still finds theirs (S4) |
| Suppression | No helper exists; the M7.7b programme dashboard shows exact counts (Z3 keeps it so) | A shared `SmallCounts` helper, used by every M8.9 report (S12) |
| Organisation Learning tab | `/app/employer/organisations/{id}/learning` with Courses | Gains **Cohorts** and **Reports** |
| Learners tab (M8.6 to M8.8) | First name, status, progress, quizzes, certificate, version | Gains a **Cohort** column and filter (S13) |

## 3. Decisions (S1 to S16, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **S1** | Who runs cohorts | Members of an **approved organisation provider** holding `learning.manager`. Individual trainers have none (X3) | Trainers too |
| **S2** | What a cohort is | A name (3 to 120 characters), an optional note to learners (up to 1,000), **1 to 10** of the organisation's own **published** courses, **places** (1 to 1,000), a start date and an optional end date. States (design §6): **draft** (editable; no invitations work) → **open** (invitations and the link work) → **closed** (no one new joins; learning goes on) → **archived** (out of the lists). Courses and places can change while open; places never below the number joined | One course per cohort |
| **S3** | Courses only for cohorts | The editor's access choice offers **Open to everyone** and **Only through a cohort**. A cohort-only course is listed in the catalogue with "Only through an organisation's cohort" and no enrol button. Changing access makes a new version, reviewed as any change (X11). `invitation` stays unused | Cohort-only courses hidden from the catalogue |
| **S4** | Inviting | Managers type or paste up to **100 email addresses** at a time (500 per cohort). Each becomes an invitation **kept by email**, valid **30 days**, until the cohort closes. The answer is the same whether or not a YTP account exists. An existing account is told (S11); a person who registers later with that **verified** email finds it in My learning. A manager can cancel an invitation that is still open | Existing accounts only, as M7.3 |
| **S5** | Cohort link | A manager can turn on a **cohort link** (a secret, unguessable code), turn it off or replace it. Any signed-in, verified account with the link can join while the cohort is open and has places. Off by default | Email invitations only |
| **S6** | Joining | Accepting (or joining by link) shows the cohort, the organisation, its courses, the dates and what is shared (S9), then enrols the learner in each course at its **current published version**, under the cohort lock so places are never exceeded. A course they are **already enrolled in** keeps that enrolment and progress and is linked to the cohort (its source stays as it was). Enrolments made by the cohort have source `cohort`, or `sponsored` with the agreement id (S8) | Joining enrols one course at a time, as the learner chooses |
| **S7** | Leaving and dates | A learner can **leave** a cohort: its enrolments are withdrawn as today (progress kept). Managers can't remove a learner who joined. The cohort's **end date** sets `access_ends_at` on the cohort's enrolments (A10's daily job ends them; completed ones stay completed). Enrolments linked from earlier keep their own dates | Managers may remove learners |
| **S8** | Sponsored cohorts | A manager may link a cohort, while it is draft, to an agreement that is **approved, current**, and under which the organisation holds an **approved, unrevoked** sponsored grant. Managers see only the partner's name, never the agreement's terms. The link is fixed once anyone joins. If the agreement is cancelled later, the cohort goes on and its counts stay, marked "agreement cancelled" | Finance staff link cohorts to agreements |
| **S9** | What learners are told | On the invitation: "{Organisation} will see your first name and your progress in these courses." For a sponsored cohort also: "This cohort is supported by {partner}. They see only totals, never your name." Shown before accepting and in the cohort's page | — |
| **S10** | What the organisation sees per invitation | The email typed, and **sent**, **joined** or **not joined** (declined, expired and cancelled look the same). After joining: the learner's first name and progress in the cohort's courses (R14). Never their account email if different, profile or other records | Show "declined" separately |
| **S11** | Telling invitees | An invitation is sent **in the app and by email** to an existing account now, as M7.3 affiliation invitations are (it is the invitation itself, not a reminder). Other learning notices and the preferences wait for M8.10 | In the app only until M8.10 |
| **S12** | Counts and suppression (Z3) | Shared helper: a count from 1 to 4 shows as **"fewer than 5"**; 0 shows as 0; a total is hidden when it and the visible counts would reveal a suppressed one. Used by every M8.9 report; M7.7b keeps exact counts (Z3) | Exact counts |
| **S13** | Reports | **Organisation** (managers and `learning.reporting` holders): per cohort and per course: invited, joined, started, completed, certificates or records issued; with a **CSV** of the same counts. **Finance staff** (`entitlements.view`), on the agreement page: the same counts for its sponsored cohorts, with **verified completions** (completed enrolments and valid certificates, X27); CSV too. The Learners tab gains a Cohort column and filter for authors and instructors | Reports on screen only |
| **S14** | Data download and deletion | The download lists the learner's cohorts (name, organisation, joined and left dates) and invitations sent to their email. Deleting an account removes their memberships and invitations; counts drop accordingly. An invitation's email is **cleared 90 days** after it ends (joined invitations keep only the account link) | Keep invitation emails |
| **S15** | Provider leaving or suspended (X26) | A withdrawn or suspended provider's cohorts close: no one new joins; enrolments follow A10 (90 days); counts stay | Cohorts stay open |
| **S16** | Limits | 20 cohorts open per organisation; 500 invitations per cohort; inviting 10 requests a minute per member; joining by link 10 a minute per account; codes of 24 characters, secure random | — |

## 4. Scope

### 4.1 Database: migration `2026_12_27_800800_learning_cohorts`

- **`learning_cohorts`**: organisation, provider, name, note, places, `starts_on`, `ends_on`, status
  (`draft`, `open`, `closed`, `archived`), `partner_agreement_id` (nullable), link code (nullable, unique) and
  `link_enabled`, created by, timestamps. Checks: lengths, places 1 to 1,000, `ends_on` after `starts_on`, link
  enabled only with a code.
- **`learning_cohort_courses`**: cohort and course (unique pair), position; 1 to 10 per cohort, checked by a deferred
  trigger; only the organisation's own courses.
- **`learning_cohort_invitations`**: cohort, email (nullable once cleared), `user_id` once joined, status (`sent`,
  `joined`, `declined`, `expired`, `cancelled`), sent by, sent, decided and expiry times. One open invitation per
  cohort and email (partial unique index).
- **`learning_cohort_members`**: cohort and user (unique pair), `joined_at`, `left_at`, through (`invitation`,
  `link`), invitation id.
- **`learning_cohort_enrolments`**: member and enrolment (unique), so linked earlier enrolments count (S6).
- **`learning_cohort_events`**: append-only history (created, opened, closed, archived, edited, invited, cancelled,
  joined, declined, left, link turned on, off or replaced, agreement linked).
- **Guards (triggers):** cohort status moves only forward (draft → open → closed → archived); the agreement link is
  fixed once a member exists; places never below the members; a member's enrolments are their own and in the cohort's
  courses; a `sponsored` enrolment needs the agreement id; events are append-only.
- `down()` refuses if any cohort exists, then drops the tables.

### 4.2 Backend (`Learning` module, with a small read in `Entitlements`)

- `Cohorts` service: create, edit, open, close, archive, link an agreement, turn the link on, off or replace it;
  every move checks `learning.manager` for the organisation and the provider's state, under a row lock, with an event
  and an audit entry.
- `CohortInvitations`: invite (same answer either way, S4), cancel, list; expire after 30 days or at close;
  `forUser` finds open invitations by the account's verified email.
- `CohortJoining`: accept, decline, join by link, leave; places under the cohort lock; enrolments through the
  existing `Enrolments` service with source and agreement; `access_ends_at` from the end date.
- `SmallCounts` helper (S12) and `CohortReports` (organisation and agreement), with CSV.
- `Enrolments`: cohort-only courses refuse open enrolment ("This course takes learners only through a cohort.").
- `CourseReview` and the editor: `ACCESS_OFFERED` becomes `open`, `cohort`.
- `Providers`: withdrawing or suspending a provider closes its cohorts (S15).
- `LearningExport` and account deletion: cohorts and invitations (S14); a daily job clears old invitation emails.
- Notices: `OpportunityNotice` "learning_cohort_invited" to an existing account (in the app and by email, S11).

### 4.3 API (`/api/v1`)

| Route | Who |
|---|---|
| `GET/POST employer/organisations/{o}/learning/cohorts`, `GET/PATCH …/cohorts/{c}`, `POST …/{c}/open`, `…/close`, `…/archive`, `PUT …/{c}/courses`, `PUT …/{c}/agreement`, `POST …/{c}/link` (on, off, replace) | `learning.manager` |
| `GET/POST …/cohorts/{c}/invitations`, `POST …/invitations/{i}/cancel` | `learning.manager` |
| `GET employer/organisations/{o}/learning/agreements` (partner names only, S8) | `learning.manager` |
| `GET employer/organisations/{o}/learning/reports`, `…/reports.csv` | `learning.manager`, `learning.reporting` |
| `GET learning/invitations`, `POST learning/invitations/{i}/accept`, `…/decline` | the invitee (verified email) |
| `GET learning/cohorts/join/{code}`, `POST learning/cohorts/join/{code}` | any signed-in, verified account |
| `GET learning/cohorts`, `POST learning/cohorts/{c}/leave` | the member |
| `GET admin/entitlements/agreements/{a}/learning`, `….csv` | `entitlements.view` |

All refuse by the access matrix (design §5). The M8 route-table security test covers the learning routes; the
agreement route (under `admin/entitlements`, outside that test's pattern) is checked in `CohortReportTest`.

### 4.4 Web

- **Organisation Learning tab:** **Cohorts** (list; create; a cohort's page with courses, places, dates, the agreement,
  invitations with their status, the link, and open, close and archive) and **Reports** (counts, CSV), in the
  existing organisation pages. First data from the server page.
- **Course editor:** the access choice (S3). **Catalogue:** "Only through an organisation's cohort" and no enrol button.
- **My learning:** **Invitations** (accept with what is shared, decline without a reason) and **My cohorts** (courses,
  dates, leave). The join page `/app/learning/join/{code}`.
- **Learners tab:** Cohort column and filter.
- **Admin agreement page:** a "Learning" section with the counts and CSV.

### 4.5 Tests

- **API:** `CohortTest` (create, edit, states, courses, places under parallel joins, links, sponsored linking rules,
  provider leaving), `CohortInvitationTest` (same answer either way, later registration finds the invitation,
  expiry, cancel, decline unexplained, limits), `CohortReportTest` (counts, suppression and complementary totals,
  CSV, agreement counts, verified completions), database guards, data download and deletion, and the M8 route-table
  security matrix (the count rises by the new routes).
- **Web unit tests:** the cohort editor, invitations list, joining with what is shared, reports with "fewer than 5".
- **Browser** (`m8-9-cohorts`, group G8b): a manager creates a sponsored cohort and invites two learners; one joins
  on a phone and sees what is shared, the other declines; the manager sees "joined" and "not joined" only; a learner
  joins by link; the reports show "fewer than 5"; finance staff see the agreement's counts. Axe at 1,280 and 390 px.
- **Regression:** full API suite; G8a, G8b, G1, G2, G5.

## 5. Not in M8.9

Learning notice preferences and the learning email group (M8.10); cohorts for individual trainers; paid places
(M8.12); sponsors signing in; learner-level data for sponsors or reporters; cohort discussion or messaging; certificates
issued in the cohort's name; applying the suppression helper to M7.7b (Z3, the owner's call).

## 6. Estimate and delivery

About **2 weeks**, as one stage with one migration (`800800`), no new library, no new permission or role (so no
seeder run), one commit for the build and one decision-log entry, then the owner's acceptance and the D-085 gates for
`ytp`.

## 7. Done when

1. Migration `800800` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8a, G8b (with the cohort tests), G1, G2 and G5 pass.
3. Security: only managers of the organisation run its cohorts; places can't be exceeded by simultaneous joins;
   inviting doesn't reveal whether an account exists; organisations see first names and progress only, never why
   someone didn't join; reporters and finance staff see counts only, with small numbers suppressed; a cohort links
   only to an agreement covering its organisation.
4. The owner accepts M8.9; `800800` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide S1 to S16 (the recommended options, or others). S4 keeps invitation emails for people without an account
   (cleared 90 days after the invitation ends, S14); S11 sends invitation emails before M8.10's preferences.
3. Still for legal or data-protection advice, unchanged (`M8_PLAN.md` §11), not blocking the build: the lawful basis
   for sharing learners' first names and progress with organisations and counts with sponsors; keeping invitation
   emails of people without an account; the minimum group size (§6.8), until which the build uses 5.

## 9. Build notes (D-259)

Small differences from §4, none of which changes a decision:

| Plan | Built | Why |
|---|---|---|
| Organisations see who was invited | Each invitation shows "Sent", "Joined" or "Not joined"; a decline, an expiry and a cancellation all show "Not joined" (S10) | The organisation can't tell a "no" from an invitation that lapsed |
| Inviting answers how many were sent | "N invitations sent", plus how many already had an open invitation or had joined; never which addresses have an account (S4) | Repeat invitations to the same address are skipped, not resent |
| A learner who joins by the link | An open invitation to their email is marked joined at the same time | One person, one place; the invitation list stays truthful |
| Leaving withdraws the cohort's enrolments (S7) | Only enrolments the cohort made; an open enrolment the learner already had is linked, kept and not withdrawn | Leaving a cohort never takes away a course the learner chose themselves |
| Learners tab "Cohort" column (S13) | The column and a "Show" filter appear only when some learner came through a cohort; filtering happens in the page | No new API call; the list is already the provider's own |
| Organisation's Learning page | "Run cohorts" shows to learning managers of an approved provider; "Cohort reports" to managers and reporting members | Matches who the API lets in |
| Scrollable tables | The members table and both report tables are focusable, labelled regions | Axe `scrollable-region-focusable` on a phone (found in the browser test) |
| Button names with the cohort's name | Visible text plus a screen-reader-only ": cohort name" | Axe `label-content-name-mismatch`: the accessible name must contain the visible words |
