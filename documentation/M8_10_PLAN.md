# M8.10 Detailed Plan: Notices, Administration and Moderation

**Version:** v1.0 (2026-12-18) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.9, X19, X23, X24, X10), `M8_1_DESIGN.md`
v1.0 (D-214: §3 permissions `learning.moderate` and `learning.monitor`, §5 access matrix, §6 report states, §7 counts
and suppression, §8 migration `800900_learning_safety`, §9 API outline, Z3), M7.9a moderation (D-199, T2 to T9),
M7.8a notice preferences (D-189), M8.9 (accepted, `800800` on `ytp` batch 48, D-261).
**Status:** **Approved** under the owner's standing approval for the rest of M8 (D-260) with N1 to N16 as
recommended (D-262). Nothing was built before this record.
Migration `800900` reaches `ytp` only through the D-085 gates.

## 1. Goal

The Learning Centre gets the last pieces it needs to run safely in public:

- **Learning notices (X23):** learners, trainers and cohort invitees get a **learning notification list**, and emails
  they can turn off by group. The events that matter are told; small actions the person just did are not emailed.
- **Staff learning dashboard:** YTP staff see the state of the Learning Centre in counts: courses by state, reviews
  waiting, providers, enrolments, completions, certificates, reports and appeals. Never a learner's name.
- **Reports and moderation (X24):** anyone signed in can report a course, an item or a provider. YTP moderators act
  in proportion (warn a provider, hide an item, unpublish or suspend a course, suspend a provider), always with a
  reason the provider sees; the provider can ask once for a review by a different moderator.
- **Copyright:** "Someone else's work used without permission" is a report reason on the same path. No formal
  complaint or counter-notice wording is added: that waits for legal advice (X10, `M8_PLAN.md` §11).

**Not yet:** the formal copyright complaint and counter-notice process and any legal text ([Legal]); reports from
people without an account; a learning safeguarding officer role (learning has no private conversations); exact
counts below 5 on the dashboard (Z3).

## 2. What was inspected (2026-12-18, read-only)

| Area | Found | Effect on M8.10 |
|---|---|---|
| `ytp` | `800800` applied (batch 48); no learning providers, courses, enrolments, certificates or cohorts | Nothing to convert |
| Learning notices today | Four kinds are sent: course review decisions and provider decisions (organisations through the Employer list; trainers **by email only**, workspace `learning`), and cohort invitations (workspace `learning`, in the app and by email) | `learning` notices are written but `NotificationController::WORKSPACES` is `talent`, `employer`, `mentorship`: **no list shows them**. M8.10 adds the list (N1) |
| Notice preferences (M7.8a) | `mentorship_notice_preferences` (user, group, email); a channel filter registered in `OpportunityNotice::$channelFilters`; some kinds always emailed | Learning copies it: `learning_notice_preferences` and a `learning` filter (N2) |
| The bell | Picks the list by path: mentorship paths show `mentorship`; otherwise Talent or Employer | `/app/learning` and `/app/partner` show the learning list (N1) |
| Certificates (M8.8) | Revoke, reissue and the holder's one appeal exist; **nobody is told** of a revocation or reissue | Notices added (N3); the certificate appeal stays where it is |
| Course states | `learning_courses.status` allows `suspended`; nothing sets it. Enrolments already answer "paused" for a suspended course or provider; the catalogue lists only active courses | Moderation sets it (N9); no schema change for the state |
| Published versions | A trigger freezes a published version's modules, lessons and items; authors can unpublish and republish (V11) | Hiding an item needs its own table, not a column on the frozen item (N8). A version unpublished by a moderator can't be republished by its author (N9) |
| Provider suspension (M8.2) | `Providers::suspend` and `reinstate` (`learning.providers.manage`) with a notice | Moderation calls the same service, adds the action record and the appeal path (N10) |
| Moderation (M7.9a) | Reports, actions with reasons, appeals to a different moderator, append-only guards, a per-person "Moderation notices" page | Learning copies the pattern in its own tables (X24) |
| Permissions | `learning.moderate` (Administrators) and `learning.monitor` (Staff, Administrators) are already in `rbac.php` (M8.2) | No new permission or role, so no seeder run |
| Counts | `SmallCounts` (M8.9, Z3) | Used for learner counts on the dashboard (N13) |

## 3. Decisions (N1 to N16, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **N1** | Where learning notices are listed | A **learning notification list** at `/app/learning/notifications` for every signed-in account (like mentorship's), with "Emails about learning" under it. `learning` joins the notification workspaces; the bell shows it on `/app/learning` and `/app/partner` pages. Organisation providers keep getting their notices in the **Employer** list, as today | Notices in the Talent list |
| **N2** | Email groups | Four groups, each on by default: **Courses** (enrolled, new version, access ending, course paused, resumed or closing), **Progress and certificates** (completion, certificate issued, quiz result), **Cohort invitations**, **Providing courses** (review and provider decisions, reports' outcomes for trainers). The list always keeps every notice | One switch for all learning email |
| **N3** | Always emailed | Moderation decisions and appeal outcomes, certificate revocation, reissue and appeal outcomes, and cohort invitations (the invitation itself, S11). These can't be turned off | All can be turned off |
| **N4** | Which events are told (X23, "no notice per small action") | **Enrolled:** list only (the learner just did it). **Quiz result:** list only (shown on screen at once). **Completed**, **certificate or record issued**, **new version published**, **access ends in 7 days**, **course paused by YTP**, **course resumed**, **course closing** (provider left; access for 90 days): list and email. **Certificate revoked or reissued**, **appeal decided:** always emailed. Trainers' review and provider decisions now also reach their list | Email for everything |
| **N5** | Access ending | A daily job tells each learner once, **7 days** before an active enrolment's access ends (cohort end date or provider leaving), with the date. Completed enrolments aren't told | No reminder |
| **N6** | What can be reported, by whom | **A course:** any signed-in account, if the course is listed or they are enrolled in it. **An item:** a learner enrolled in that version. **A provider:** any signed-in account, if the provider is approved or they are enrolled in one of its courses. Anything else answers 404, so reports can't probe. Never one's own course or provider. At most **10 reports a day** per person; one open report per person and target | Courses only |
| **N7** | Reasons | Harmful or unsafe; inappropriate; false or misleading (for example a claim of accreditation); spam or a scam; **someone else's work used without permission (copyright)**; other. Details up to 2,000 characters, required for copyright and other. The reported provider never learns who reported | M7.9a's reasons unchanged |
| **N8** | Hiding an item | A moderator can hide a **text, file, video or link item** of a published version. Learners see "YTP has hidden this item" instead of its content, and can still mark it done, so moderation never stops anyone finishing. A **quiz** can't be hidden on its own: the course is suspended instead. The item stays hidden in that version; a new version copies it with a "Hidden by YTP in version N" marker for the author and the reviewer | Hidden items stop counting towards completion |
| **N9** | Courses | **Unpublish:** no new learners; enrolled learners carry on; the author can't republish that version, only send a new version for review. **Suspend:** the course leaves the catalogue, nobody new enrols, enrolled learners are paused (progress kept, told), and its author can't send it for review until it is reinstated. **Reinstate** undoes a suspension; **republish** undoes a moderator's unpublish (if no newer version was published) | One "take down" action |
| **N10** | Providers | **Warn** (no restriction; told, with the reason); **suspend** and **reinstate**, through the existing provider service, so its courses pause and its cohorts close as today (S15). A suspension by moderation has the moderation record, the reason and the appeal path | Moderation can't touch providers |
| **N11** | Who is told, and who appeals | The **provider**: a trainer, or an organisation's owners and learning managers. Learners of a suspended or reinstated course are told it is paused or back (N4). Restricting actions (hide, unpublish, suspend) can be appealed **once** by any of those provider contacts; a warning can't. The appeal goes to a **different moderator**: not the one who acted, not the trainer concerned, not a member of the organisation. Reversals are new actions pointing to the one they undo | Appeals to the same moderator |
| **N12** | Conflicts | A moderator never acts on a report about their **own course, their own organisation's course or provider**: the queue shows it, but the actions are refused, as a reviewer never reviews their own (R4) | — |
| **N13** | Staff dashboard (`learning.monitor`) | Counts and states only: courses by version state, reviews waiting (and the oldest wait in days), providers by state, cohorts by state, open reports and pending appeals (moderation and certificates): **exact**, because they are YTP's own work queues. Enrolments (active, completed, withdrawn, ended), completions and certificates (valid, revoked) in total and in the last 30 days: **suppressed below 5** (Z3). No names, no per-course learner counts. Each count links to its queue only for staff who hold that queue's permission | Everything suppressed / everything exact |
| **N14** | Copyright (X10) | The copyright reason uses the same queue and actions; the moderator can hide the item or unpublish the course; the provider can appeal once. The form says only: "Tell us which work is yours or who owns it, and where it appears in the course." **[Legal]:** the formal complaint, counter-notice and their wording wait for legal advice; no legal text is added | Wait for legal advice before any copyright reason |
| **N15** | Data download and deletion | The download adds the person's learning reports (target kind, reason, details, open or closed; never the outcome for others), moderation actions about their provider records, and their email choices. Deleting an account keeps reports and actions (the person's link is cleared) and removes their email choices | — |
| **N16** | Limits | Reports 10 a day per person (and 10 a minute); appeals one per action; appeal message 1 to 2,000 characters; reasons for actions 1 to 1,000; the queue shows 100 at a time, oldest first | — |

## 4. Scope

### 4.1 Database: migration `2026_12_28_800900_learning_safety`

- **`learning_reports`**: reporter (nullable on account deletion), target type (`course`, `item`, `provider`) and id,
  `course_id`, `provider_id` and `organisation_id` (for the queue and conflicts), reason (`harmful`, `inappropriate`,
  `misleading`, `spam`, `copyright`, `other`), details (up to 2,000), status (`open`, `actioned`, `dismissed`),
  handled by and at, timestamps. One open report per reporter and target (partial unique index). Never deleted
  (guard).
- **`learning_moderation_actions`**: target type and id, `provider_id`, `organisation_id`, action (`warn_provider`,
  `hide_item`, `restore_item`, `unpublish_course`, `republish_course`, `suspend_course`, `reinstate_course`,
  `suspend_provider`, `reinstate_provider`), reason (1 to 1,000), moderator, report, `reverses_id`, created at.
  Append-only (the only update clears people on account deletion).
- **`learning_appeals`**: one per action; submitted by, message, status (`pending`, `upheld`, `overturned`),
  decided by, decision reason, decided at.
- **`learning_hidden_items`**: item (unique), the action that hid it, reason, hidden at. Removed when restored.
- **`learning_notice_preferences`**: user, group (`courses`, `progress`, `cohorts`, `providing`), email on or off;
  unique per user and group; removed with the account.
- `down()` refuses if any report or action exists, then drops the tables.

### 4.2 Backend (`Learning` module)

- `LearningNoticePreference` model with the channel filter (N2, N3), registered in `LearningServiceProvider`;
  `NotificationController::WORKSPACES` gains `learning`.
- `LearnerNotices` service: enrolled, quiz result, completed, certificate issued, revoked, reissued, appeal decided,
  new version (to active enrolments on older versions when a version is published), course paused, resumed,
  closing; sent after commit. `ytp:learning-access-reminders` daily job (N5), one notice per enrolment (`key`).
- Trainers' review and provider decisions go to their list as well as by email.
- `LearningReports` (create with the visibility rules of N6, limits, duplicate refusal) and `LearningModeration`
  (act, dismiss, appeal, decide; conflicts N12; proportionate effects N8 to N10; notices N11), each move audited.
- Effects: `Enrolments` and the learner view withhold hidden items' content (marking done still works);
  `Quizzes` and `CourseStructure` never treat a quiz as hideable; `CourseReview::republish` refuses a version a
  moderator unpublished; `submit` refuses while the course is suspended; the editor, preview and review payloads
  carry the "hidden by YTP" marker.
- `LearningDashboard` (N13) with `SmallCounts`.
- `LearningExport` and account deletion (N15).

### 4.3 API (`/api/v1`)

| Route | Who |
|---|---|
| `POST learning/reports` | any signed-in, verified account (N6) |
| `GET learning/moderation`, `POST learning/moderation/{action}/appeal` | the provider contacts concerned |
| `GET`/`PUT learning/notice-preferences` | any signed-in account |
| `GET admin/learning/moderation/reports`, `GET …/reports/{r}`, `POST …/reports/{r}/dismiss`, `POST …/actions`, `GET …/lists` (recent actions, pending appeals), `POST …/appeals/{a}/decide` | `learning.moderate` |
| `GET admin/learning/dashboard` | `learning.monitor` |

`GET me/notifications?workspace=learning` and the unread counts come through the existing notification routes. All
new learning routes join the M8 route-table security test (signed out 401; outsiders 403 or 404; no private text).

### 4.4 Web

- **Learning area:** "Notifications" in the Learning nav with the list and "Emails about learning"; "Moderation
  notices" for providers (trainers in the Partner workspace; organisations on their Learning page).
- **Report:** a "Report" control on the public course page (signed in), on each item in the learning view and on
  the provider's name, opening a short form with the reasons (N7) and what happens next.
- **Admin:** **Learning dashboard** (counts, links), **Learning moderation** (queue, a report with the course, item
  or provider it concerns, the actions with a required reason, dismiss, recent actions, pending appeals with
  "decide" only for a different moderator).
- **Hidden items:** the learning view, the editor and the review page show the marker.
- First data from the server page (D-166); axe, 44 px targets, no sideways scrolling at 390 px.

### 4.5 Tests

- **API:** `LearningNoticeTest` (each event, groups and always-emailed kinds, the list and unread counts, the
  reminder once), `LearningReportTest` (who can report what, 404 probing, limits, duplicates, reporter never shown),
  `LearningModerationTest` (each action's effect, conflicts, appeal to a different moderator, reversals, notices,
  hidden items still completable, a moderator's unpublish can't be republished by the author),
  `LearningDashboardTest` (counts, suppression, no learner data, permission), database guards, data download and
  deletion, and the route-table security matrix.
- **Web unit tests:** report form, email preferences, moderation queue actions, dashboard suppression labels.
- **Browser** (`m8-10-safety`, group G8b): a learner reports an item on a phone; a moderator hides it and the
  learner sees the marker and still finishes; the trainer appeals and a different moderator decides; the staff
  dashboard shows "fewer than 5"; the learning notification list and email switches. Axe at 1,280 and 390 px.
- **Regression:** full API suite; G8a, G8b, G1, G2, G5.

## 5. Not in M8.10

The formal copyright complaint and counter-notice process ([Legal]); reports from people without an account; a
learning safeguarding role; exact small counts for staff (Z3); moderating cohorts (a cohort shows only an
organisation's own published, reviewed courses); notices to sponsors.

## 6. Estimate and delivery

About **1.5 to 2 weeks**, as one stage with one migration (`800900`), no new library, permission or role (so no
seeder run), one commit for the build and one decision-log entry, then acceptance under D-260 and the D-085 gates
for `ytp`.

## 7. Done when

1. Migration `800900` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8a, G8b (with the M8.10 tests), G1, G2 and G5 pass.
3. Security: people report only what they can see; the provider never learns who reported; moderators never act on
   their own organisation's or own courses; appeals go to a different moderator; the dashboard shows no learner and
   suppresses learner counts below 5; email choices never hide a notice from the list.
4. M8.10 is accepted under D-260; `800900` then reaches `ytp` only through the D-085 gates.

## 8. Approval

Recorded under D-260 with N1 to N16 as recommended (D-262). My own calls, for the owner's report: the four email
groups (N2), list-only notices for enrolment and quiz results (N4), hidden items still completable and quizzes not
hideable (N8), exact operational counts on the dashboard (N13), and the one plain sentence on the copyright form
(N14). Still for legal or data-protection advice, unchanged and not blocking the build: the copyright complaint and
counter-notice process and wording; retention of reports and moderation records.

## 9. Build notes (D-263)

Built as planned, with these calls made under D-260:

- **Access reminder (N5)** runs inside the existing daily `ytp:learning-expire-enrolments` command, which now also
  prints "Access reminders sent: N". There is no new command or schedule entry. It is sent once per enrolment per
  end date, keyed `learning_access_ending:{enrolment}:{date}`.
- **A suspended course can't be changed at all**, not only kept from review. The editor says "YTP suspended this
  course while it is checked, so it can't be changed for now."
- **A version YTP unpublished can't be republished by its author.** The author gets "YTP unpublished this version.
  Start a new version and send it for review instead." Only "Publish the course again" by a moderator lists it again.
- **Organisation moderation notices** go to the Employer notification list (path: the organisation's
  Learning → Moderation notices page). Trainers' notices go to the learning list (path: Partner → Moderation notices).
  Trainer review and provider notices from M8.2 to M8.4 now also go to the list, as well as by email.
- **Reporting is in the learning view.** A "Report a problem" panel lets the learner choose the course, its provider
  or any item. The public course page has no Report control in M8.10, because it carries no internal ids (M8.5, B6).
  A signed-in person who hasn't enrolled can still report through the API. M8.11 should decide whether the course
  page needs the control.
- **Hidden items (N8)** are kept in their own table because published versions are frozen. The learner sees "YTP has
  hidden this item while it is checked. You can still mark it as done." The editor, preview and review page show
  "Hidden by YTP in this version", and a copied item shows "Copied from an item YTP hid in version N".
- **Data download** adds `reports_made`, `moderation_notices` and `notice_preferences`.
