# M7.9 Detailed Plan: Safety, Feedback, Monitoring and Administration

**Version:** v1.0 (2026-12-12) · **Baseline:** `M7_PLAN.md` v1.1 (D-145: §4.11, §4.12, §4.17, H15, H16, H18,
H24, H25, H26, H30), `M7_1_DESIGN.md` (D-146: §3 permissions, §5 access, migration `770800_mentorship_safety`),
and M7.2 to M7.8 (M7.8 complete, `770710` on `ytp`, D-198).
**Status:** Approved under the product owner's standing approval to finish M7 (D-196), with T1 to T16 as
recommended (D-199). Built in two parts: M7.9a (reports, safeguarding, moderation, appeals; `770800`), then
M7.9b (feedback, check-ins, inactivity, monitoring, settings; `770810`). Migrations reach `ytp` only through
the D-085 safeguards, with D-196 in place of the per-file question.

## 1. Goal

- Anyone in mentorship can **report** a mentor profile, a mentorship, a message, a material, a session, a
  programme or an announcement. Reports reach a restricted **safeguarding queue**.
- **Safeguarding staff** can read a reported relationship's messages and shared content while the report is
  open, each view recorded. **Private notes are never readable by anyone but their author (H30).**
- **Moderators** act proportionately (warn, hide a profile, material or programme, suspend or end a
  mentorship), always with a reason the person sees; the person can **appeal** once, to a different moderator.
- **Private feedback** after sessions and at the end of a mentorship; no public ratings (H15).
- **Mentee check-ins** every 4 weeks, seen only by YTP staff (H25).
- **Inactivity nudges** after 21 days and **flags** after 45 days (H24).
- A **YTP staff monitoring screen** with numbers and states, never private content (H26).
- **Settings** for the thresholds; everything audited.

## 2. What was inspected (2026-12-12, read-only)

- **Already built:** blocking (M7.4, `mentorship_blocks`, K5: ends open mentorships, stops requests, booking
  and discovery). Mentor profile status `hidden` with `hidden_reason` (M7.2; owners cannot change a hidden
  profile). Mentorship statuses `suspended` and `terminated` exist in the check but are unused. Programme
  `suspended` is the organisation's own pause (M7.7a), not moderation.
- **Moderation pattern:** M3.6 (`Opportunities\Services\Moderation`): reports with a partial unique index per
  reporter and target while open; actions with a reason, audited, notified, `reverses_id`; one appeal per
  restricting action decided by a different moderator who is not a member of the organisation; reporters
  anonymous to the reported side.
- **Permissions:** `mentorship.mentor` and `mentorship.settings.manage` exist. `M7_1_DESIGN.md` §3 reserved
  `mentorship.monitor` (YTP Staff, Administrator, Super Administrator), `mentorship.moderate` (Administrator,
  Super Administrator) and `mentorship.safeguarding` (no role by default; named staff only). Staff-workspace
  roles are assigned only by a super administrator.
- **Notices:** `MentorshipNoticePreference::ALWAYS_EMAILED` lists kinds whose email cannot be turned off.
- **Activity data:** messages (`sent_at`), sessions, milestone events, shared notes, action items, mentorship
  events. The programme dashboard (M7.7b) already computes "gone quiet" without reading content.
- **H30 scan:** an architecture test fails if `app/` names the private notes table outside its own service.

## 3. Decisions (recommended option taken under D-196)

| # | Question | Decision | Why |
|---|---|---|---|
| **T1** | One stage or two? | **Two parts.** **M7.9a** reports, safeguarding, moderation and appeals (`770800_mentorship_safety`). **M7.9b** feedback, check-ins, inactivity, monitoring and settings (`770810_mentorship_monitoring`) | The pattern of M7.5 to M7.8; safety first |
| **T2** | What can be reported, by whom | **A mentor profile:** any signed-in account. **A mentorship or session:** its mentor, mentee or participants. **A message:** the other person in the conversation (not one's own). **A material:** the people it is shared with or assigned to. **A programme:** any signed-in account. **An announcement:** its recipients. Reasons: unsafe or harmful; harassment or bullying; inappropriate content; asked to meet in person or move off YTP; spam or a scam; copyright; other. Details up to 2,000 characters. At most 10 reports a day per person; one open report per person and target | §4.12 "from any profile, message, material, session or programme"; access rules stop reports being used to probe what people cannot see |
| **T3** | Reporting and blocking together | **The report form offers "Also block this person"**, which uses the existing block (K5) | Saves a second step for someone who feels unsafe |
| **T4** | Who sees the reporter | **Never the reported person or their organisation.** Staff with `mentorship.safeguarding` or `mentorship.moderate` see the reporter, recorded for misuse checks | M3.6 rule |
| **T5** | Permissions and roles | **`mentorship.safeguarding`** (the queue and relationship content during an open report) and **`mentorship.moderate`** (actions and appeals). **A new staff role "Mentorship Safeguarding Officer"** holds both plus `workspace.admin.access`; only a super administrator assigns it to named staff. **`mentorship.moderate`** is also added to YTP Administrator and Super Administrator, **without** safeguarding. **`mentorship.monitor`** (M7.9b) goes to YTP Staff, YTP Administrator and Super Administrator | `M7_1_DESIGN.md` §3: safeguarding held only by named staff; a role is how YTP gives named staff a permission. Needs the role sync at the gate |
| **T6** | Safeguarding access | **While a report is open and linked to a mentorship** (its target, or the mentorship a message, session or material share belongs to), a safeguarding officer can open, section by section: messages (withdrawn ones included), the agreement and goals, milestones, sessions (never the meeting link), agendas, shared notes, action items and the reflections the mentee shared. **Each opening writes an access record and an audit entry.** Closing the report ends access. **Private notes, unshared reflections, check-in answers of other mentorships and feedback comments are never shown** | §4.10, §4.17, M7_1 §5, H30 |
| **T7** | Moderation actions | **Warn the person** (a recorded notice, no restriction); **hide or restore a mentor profile** (status `hidden`; restoring returns it paused for the mentor to republish); **suspend, reinstate or end a mentorship** (`suspended`: nothing can be written, sessions cancelled; reinstating returns it active; ending sets `terminated` with end reason `moderation`); **hide or restore a material** (nobody but its owner can open it, it cannot be shared, and its shares stop showing it); **hide or restore a programme** (not shown in discovery and closed to applications; running mentorships continue). Every action needs a reason (up to 1,000 characters) that the person sees, closes the open reports on the target, is audited and emailed (email cannot be turned off) | §4.12, M3.6 proportionate moderation; messages and announcements are append-only, so a report about them is acted on through the person, the mentorship or the programme |
| **T8** | Appeals | **One appeal per restricting action** (not a warning), by the person it restricts (for a programme: its managers), while it still applies, up to 2,000 characters. **Decided by a different moderator**, who did not take the action and is not a member of the organisation concerned. Overturning reverses the action, with history kept | §4.12 "one appeal to a different moderator" (M3.6) |
| **T9** | Copyright complaints | **The "copyright" reason on a material** goes to the same queue; the moderator can hide it; the owner can appeal. **[Legal]** the formal complaint and counter-notice wording is flagged for legal advice; no legal text is added | `M7_PLAN.md` §11, M7.6 §5; wording outside the plan is not decided here |
| **T10** | Private feedback (H15) | **After a completed session**, each side may answer (once): useful, respectful, relevant, reliable (1 to 5) and an optional comment up to 1,000 characters. **When a mentorship ends**, each side may answer once, adding "objectives met" (yes, partly, no). **The person written about never sees individual answers or comments.** A mentor sees a summary (averages, rounded, no comments) **only after 5 answers from at least 3 different mentees.** YTP staff with `mentorship.monitor` see counts and averages; low "respectful" answers are counted for them | M7_1 §5 left the summary threshold to M7.9; a threshold stops anyone working out who said what |
| **T11** | Repeated concerns | **One negative answer never restricts anyone.** When a person gets "respectful" 2 or lower from at least 2 different people within 90 days, an **automatic report** ("repeated concerns from feedback") opens in the safeguarding queue for review | §4.11 |
| **T12** | Check-ins (H25) | **Every 28 days** of an active mentorship, the mentee gets "How is your mentorship going?" with three answers (going well, okay, not going well) and an optional comment up to 500 characters. It can be skipped, and is closed unanswered after 14 days. **Only YTP staff with `mentorship.monitor` see answers.** "Not going well" appears as a check-in alert; staff record a follow-up, which sends the mentee a gentle message with how to report a concern. Skipping is never shown to anyone | H25 |
| **T13** | Inactivity (H24) | **Activity** is the latest of: the mentorship starting or resuming, a message, a session held or booked, a milestone change, a shared note, an action item change. **Active mentorships only** (paused ones are left alone). After **21 days** without activity both people get one friendly nudge; after **45 days** the mentorship is **flagged**: to its programme's managers on their dashboard (a programme mentorship) or to YTP staff (an individual one). New activity clears the flag. Thresholds are settings | H24; reuses what the programme dashboard already counts |
| **T14** | The staff monitoring screen (§4.17) | **For `mentorship.monitor`:** counts of active, paused, suspended and ended mentorships; flagged and nudged mentorships; overdue milestones; requests waiting over 3 days; early endings (ended within 30 days) in the last 30 days; check-in alerts; open reports; failed emails (M7.8a); low "respectful" feedback. **A list of flagged individual mentorships and check-in alerts** with names, dates and states, never content. **Opening a mentorship's monitoring detail is audited** | §4.17; staff need names to follow up |
| **T15** | Settings | **A staff settings page (`mentorship.settings.manage`):** nudge days (7 to 60, default 21), flag days (14 to 120, default 45, more than nudge days), check-in days (14 to 90, default 28). Each change audited | §4.17 "Thresholds are settings" |
| **T16** | Transparency, download, deletion | **Plain words on the mentorship page and the Mentor workspace** saying what is monitored and who sees it ([Legal]: lawful basis wording to be checked, as H25 says). **Download:** reports the person made (not the outcome for others), actions about them and their appeals, their own feedback answers and check-ins. **Deletion:** the reporter, author or viewer becomes "Deleted account"; check-ins of the deleted mentee go with the account; actions about a deleted person stay without their name | `M7_1_DESIGN.md` §7, D-113 item 9 |

## 4. Scope

### 4.1 Database

- **`2026_12_18_770800_mentorship_safety` (M7.9a):**
  - `mentorship_reports`: reporter (SET NULL), automatic (bool), target type (check: `mentor_profile`,
    `mentorship`, `message`, `material`, `session`, `programme`, `announcement`), target id, subject person (SET
    NULL), mentorship (SET NULL), programme (SET NULL), reason (check: the T2 list plus `repeated_concerns`),
    details (up to 2,000), status (`open`, `actioned`, `dismissed`), handled by, handled at, timestamps. A
    partial unique index: one open report per reporter and target.
  - `mentorship_safeguarding_views`: report (CASCADE), viewer (SET NULL), section (check), viewed at.
    Append-only.
  - `mentorship_moderation_actions`: target type (`person`, `mentor_profile`, `mentorship`, `material`,
    `programme`), target id, subject person (SET NULL), organisation (SET NULL), action (check: the T7 list),
    reason (1 to 1,000), moderator (SET NULL), report (SET NULL), reverses (self), created at. Append-only
    (the one update allowed clears a deleted person).
  - `mentorship_appeals`: action (unique, CASCADE), submitted by (SET NULL), message (1 to 2,000), status
    (`pending`, `upheld`, `overturned`), decided by, decision reason, timestamps.
  - `mentorship_materials.hidden_at`, `hidden_reason`; `mentorship_programmes.moderation_hidden_at`,
    `moderation_reason`.
  - The mentorships end-reason check gains `moderation`.
  - It inserts no rows and changes no existing row.
- **`2026_12_19_770810_mentorship_monitoring` (M7.9b):**
  - `mentorship_feedback`: mentorship (CASCADE), session (CASCADE, nullable), author (SET NULL), about (SET
    NULL), author role, kind (`session`, `end`), four scores 1 to 5, objectives met (end only), comment (up to
    1,000), created at. One per author and session, and one end answer per author and mentorship. Append-only.
  - `mentorship_checkins`: mentorship (CASCADE), mentee (CASCADE), due at, answer (`well`, `okay`, `not_well`),
    comment (up to 500), answered at, closed at (skipped or lapsed), follow-up by, follow-up note, followed up at.
  - `mentorship_inactivity`: mentorship (CASCADE, unique), last activity at, nudged at, flagged at, flagged to
    (`programme`, `ytp`), cleared at.
  - `mentorship_settings`: one row per key (`nudge_days`, `flag_days`, `checkin_days`) with an integer value
    and checks; seeded with the defaults (three rows).

### 4.2 Backend

- **M7.9a:** `Reports` (who may report what, T2; limits; automatic reports, T11), `Safeguarding` (the queue,
  report detail, section reads under T6 with access records), `MentorshipModeration` (T7 actions and
  reversals, T8 appeals), notices (always emailed), and the effects: hidden profiles out of discovery and
  requests, suspended mentorships read-only with sessions cancelled, hidden materials unopenable and
  unshareable, hidden programmes out of discovery and applications.
- **M7.9b:** `Feedback` (T10, T11), `CheckIns` (T12), `Inactivity` (T13), `Monitoring` (T14; counts and
  states only, never joining content tables; a query test checks it), `MentorshipSettings` (T15), and the daily
  command `ytp:mentorship-monitoring` at 07:30 Africa/Lusaka (nudges, flags, check-ins, lapses, repeated
  concerns), without overlap, on one server.

### 4.3 API (all `auth:sanctum`, `active`, `verified`)

- `POST /mentorship/reports` (throttled); `GET /mentorship/moderation` and
  `POST /mentorship/moderation/{action}/appeal` for the person's own actions.
- Staff, under `workspace.admin.access`: `admin/mentorship/safeguarding/*` (`mentorship.safeguarding` or
  `mentorship.moderate` for the queue; sections only with `mentorship.safeguarding`),
  `admin/mentorship/moderation/*` (`mentorship.moderate`), `admin/mentorship/monitoring/*`
  (`mentorship.monitor`), `admin/mentorship/settings` (`mentorship.settings.manage`).
- M7.9b: `POST /mentorship/sessions/{id}/feedback`, `POST /mentorship/mentorships/{id}/feedback`,
  `GET|POST /mentorship/check-ins`, `GET /mentor/feedback-summary`.

### 4.4 Web

- A "Report" button and dialog on mentor cards and profiles, mentorship pages, messages, materials, sessions,
  programme pages and announcements, with "Also block this person" where a person is concerned.
- "Moderation notices" for the person (reason, appeal).
- Staff pages: **Mentorship safeguarding** (queue, report detail, sections), **Mentorship moderation**
  (actions, appeals), **Mentorship monitoring** (M7.9b), **Mentorship settings** (M7.9b), linked from the
  administration home by permission.
- M7.9b: feedback forms after sessions and at the end, the check-in card for mentees, the feedback summary for
  mentors, the flagged list on the programme dashboard, and the transparency text (T16).
- First data from the server pages (D-166); nothing fetched on mount.

### 4.5 Tests

- **API:** who can report what (and 404 for what they cannot see); limits and duplicates; reporter anonymity;
  the queue and sections only with the permissions; access records for each section; **no route or query
  touches private notes** (the H30 scan); each action's effect and reversal; appeals by a different moderator
  only; notices; the data download and deletion; feedback once per session and end, the summary threshold,
  repeated concerns; check-ins every 28 days, only staff see answers, skipping hidden; nudges and flags at the
  thresholds and clearing on activity; monitoring counts never reading content (query check); settings
  validation; the database guards.
- **Browser (`ytp_e2e`):** M7.9a: report and block a mentor, a safeguarding officer opening a section, a
  moderator hiding a profile and the mentor appealing. M7.9b: feedback after a session, a check-in, the
  monitoring screen. Axe and 44 px at 390 px. Specs titled `M7.9a:` and `M7.9b:`, added to G7 and G1.
- **Regression:** full API suite, G7, G1, web unit tests, lint, typecheck and build, one run at a time, with
  identity and fingerprint evidence.

## 5. Not in M7.9

- Legal wording for copyright notices, the lawful basis and retention periods ([Legal], `M7_PLAN.md` §11).
- Public ratings (H15); automatic suspension from feedback (T11); hiding individual messages or announcements
  (append-only; T7).
- Dashboards beyond what M7.9 needs (M7.10).

## 6. Done when

- **M7.9a,** then **M7.9b**, each: its scope works end to end; the API, web and browser suites pass with
  identity and fingerprint evidence; its migration is on `ytp_test` and `ytp_e2e`; it is committed; its
  migration then goes to `ytp` under the D-085 safeguards (D-196).
- **Role sync:** M7.9a adds permissions and a role, so the gate runs `RbacSeeder` after the migration and
  checks that no existing role loses a permission. M7.9b adds `mentorship.monitor` to three roles, likewise.
