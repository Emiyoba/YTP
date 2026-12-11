# M7.7 Detailed Plan: Mentorship Programmes

**Version:** v1.0 (2026-12-11) · **Baseline:** `M7_PLAN.md` v1.1 (D-145, §4.2, §4.3, §4.7, §4.16, §4.17,
H5, H19, H23, H26), `M7_1_DESIGN.md` (D-146), `M7_3_PLAN.md`, `M7_4_PLAN.md`, `M7_5_PLAN.md`, `M7_6_PLAN.md`
(D-170; M7.6 complete, `770510` on `ytp`, D-178).
**Status:** Approved by the product owner on 2026-12-11 with decisions P1 to P15 as recommended (D-179).
Migrations reach `ytp` only through the D-085 gates.

## 1. Goal

An organisation that offers mentorship can run **mentorship programmes**:
- a programme manager creates a programme with its aims, eligibility, dates and number of places, and
  publishes it;
- people find it and **apply**, sharing only what they write (and their YTP profile through D-077 if they
  choose);
- the organisation accepts applicants, who confirm their place, and a coordinator **matches** each
  participant with an affiliated mentor, who agrees first;
- each match is an ordinary YTP mentorship (M7.5 tools, M7.6 materials) that records the programme;
- the programme provides **resources** (the organisation's modules and materials), **programme sessions**
  and **suggested milestones**;
- supporting organisations can be shown as **supporters**, without any participant data (§4.3);
- the organisation sees a **programme dashboard** of numbers and states, never private content (§4.17).

No YTP staff approval is needed for an ordinary programme (§4.7). There are no payments, and sponsored
places are a description only.

## 2. What was inspected (2026-12-11, read-only, `ytp_test`)

- **Organisations (M3, M7.3):**
  - `organisations.mentorship_mode` is `none`, `offers` or `supports`. Only a verified, unsuspended
    organisation shows its mentorship profile (J2, J3).
  - `organisation_member_permissions` already allows `mentorship.programme_manager`,
    `mentorship.coordinator`, `mentorship.content_manager` and `mentorship.reporting`. The programme
    manager and reporting keys were added in M7.3 "for use from M7.7" and do nothing yet.
  - Mentors are **affiliated** (`mentor_affiliations`), not members (J1); at most 50 per organisation (J4).
- **Requests (M7.4):**
  - Requests to an organisation are offered by a coordinator to one affiliated mentor with free capacity,
    who accepts or declines (K2). Offers lapse after 7 days and return to the coordinators.
  - Sharing the YTP profile is optional, shown through D-077, and each view is recorded in
    `mentorship_profile_views`, which is keyed by request.
  - M7.4 left the hand-over of programme mentorships to M7.7.
- **Mentorships (M7.4, M7.5):**
  - `mentorships` has `mentor_id`, `mentee_id`, `organisation_id` (SET NULL when the organisation is
    deleted) and `request_id`. There is no programme link.
  - End reasons allowed are `by_mentor`, `by_mentee`, `blocked`, `role_removed` and `account_deleted`.
  - Capacity counts every active mentorship against `mentor_profiles.max_active_mentees` (1 to 20), under a
    lock.
- **Sessions (M7.5):** `mentorship_sessions.kind` is `one_to_one` or `group`; a group session has no
  mentorship and 2 to 20 participants (L8). Participants see each other's names, never contact details.
- **Milestones (M7.5a):** each belongs to a goal of an accepted agreement; achieved only when the mentee
  confirms (H23, a database check).
- **Materials and modules (M7.6):** organisation modules and materials reach a mentee through
  `mentorship_module_assignments` and `mentorship_material_shares`, both keyed by mentorship. Under N9, an
  affiliated mentor may use them only in mentorships that came through that organisation.
- **Not present:** any programme table; any organisation-side view of mentorships; any monitoring query.
  Inactivity flags, check-ins and the YTP staff monitoring screen are M7.9 (`M7_1_DESIGN.md` §8).

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **P1** | One stage or two? | **(a) Two parts, each built, tested, accepted and migrated separately.** **M7.7a "Programmes and places":** programmes, managers, programme mentors, discovery, applications, places, matching, programme mentorships, leaving and hand-over. **M7.7b "Running a programme":** programme resources, programme sessions, suggested milestones, supporters, and the organisation's programme dashboard. (b) One stage | (a) is the pattern that worked for M7.5 and M7.6. M7.7b only adds to programmes that M7.7a has already proven |
| **P2** | Who manages a programme? | **(a) A member with `mentorship.programme_manager` creates a programme and becomes its first manager. They can add other key holders as managers. A manager controls only the programmes they manage. `mentorship.admin` holders can see every programme and add or remove managers, so a programme never has nobody.** (b) Every key holder manages every programme | §4.7: "a programme manager controls only their own programmes" |
| **P3** | How people join | **(a) Applications only, in two modes the manager chooses: "reviewed" (a manager accepts or declines each one) and "first come" (accepted automatically while places remain).** No invitations and no referrals in M7.7. (b) Add invitations by email address | Inviting needs a way to find mentees, which YTP deliberately does not offer. Referrals belong to the partner milestone (§4.3) |
| **P4** | Eligibility | **(a) Plain text the manager writes (at most 8 points), shown in full before applying. The applicant ticks "I meet these requirements". YTP checks nothing automatically.** (b) Structured rules (age, location, status) | YTP stores no date of birth or similar data (D-035, P7). Structured rules would need data that is deliberately not kept |
| **P5** | What the mentee accepts | **(a) An accepted applicant confirms their place within 7 days, which is their acceptance. A coordinator then offers them to an affiliated programme mentor, who accepts or declines as in K2. Accepting creates the mentorship. The mentee is told the mentor's name then, and can end it at any time.** (b) The mentee also accepts each proposed mentor | §4.7 asks for the mentee's acceptance, the mentor's consent and free capacity. (a) asks the mentee once and keeps matching quick; ending stays open to them as for every mentorship |
| **P6** | Programme mentors | **(a) A manager invites active affiliated mentors to a programme; each accepts or declines. Only accepted programme mentors can be offered participants. Normal capacity applies across all their mentorships; the programme may also set a per-mentor limit.** (b) Any affiliated mentor can be offered participants | Mentor consent (§4.2). Capacity is already enforced under a lock (M7.4) |
| **P7** | Limits | **(a) Places 1 to 500. At most 20 programmes that are not archived per organisation. A person has at most 3 applications waiting at once. Fixed limits, not entitlements.** (b) Entitlements | Like K3 and L4: they stop mistakes and spam. Programmes are free, so nothing is sold (D-139) |
| **P8** | When a programme completes | **(a) Its mentorships complete with it (end reason `programme_completed`), with an email 14 days before the end date. The end-of-mentorship summary is available as usual. Mentor and mentee can carry on afterwards through an ordinary request.** (b) Mentorships continue without the programme | A programme has an end. (a) makes the dashboard true and gives both people their summary |
| **P9** | Hand-over when a mentor leaves (§4.2) | **(a) If a programme mentor leaves the programme, their affiliation ends or they lose the Mentor role, their programme mentorships end (`mentor_left_programme`). Each participant goes back to "waiting for a mentor" for the coordinators, and keeps the earlier mentorship's history as their own.** Nothing private moves to a new mentor. (b) The mentorship continues outside the programme | §4.2 hands programme relationships to a coordinator. A new mentor must not inherit another mentor's notes or reflections |
| **P10** | Programme resources (M7.7b) | **(a) A manager attaches the organisation's published modules and materials to the programme. When a participant's programme mentorship starts, they are assigned to it automatically through the M7.6 tables. Removing a resource withdraws those assignments.** Progress and answers stay with the mentee and mentor, as in N8. (b) A separate programme library | (a) reuses M7.6 without a second access model and completes N9 ("programmes in M7.7 add programme assignment") |
| **P11** | Programme sessions (M7.7b) | **(a) A manager or a programme mentor can schedule a session for the programme (kind `programme`), inviting all participants or a chosen set, plus programme mentors. At most 50 people (a setting). Participants see the organiser's name and the number attending, not each other's names.** Links stay private as in §4.4. (b) Use group sessions (20, names shown) | H19's limit of 20 is for a mentor's own mentees. A programme may be larger, and people in it have not met, so names stay hidden |
| **P12** | Suggested milestones (M7.7b) | **(a) A manager writes milestone templates (title, what done means, suggested week). A programme mentor adopts one into a goal of an accepted agreement, where it becomes a normal planned milestone that they can change. The mentee confirms as always (H23).** (b) Milestones are added to every programme mentorship automatically | §4.16 says mentors adopt and adapt. Goals belong to each agreement (L5), so they cannot be pushed in |
| **P13** | Supporters (M7.7b) | **(a) A manager invites a "supports mentorship" organisation, whose `mentorship.admin` accepts. The programme page shows the supporter, a short statement and a stated number of sponsored places. The supporter sees only its own statement and the programme's public page.** Resource contributions are **links only**, reviewed by a content manager of the programme's organisation; an accepted link becomes an organisation material, with the supporter named and its usage declaration. No files from supporters. Supporters taking part in programme sessions is left out. (b) Supporters also upload files and attend sessions | §4.3 allows these without participant data. Supporter files would need a second organisation's quota and ownership inside another organisation's library. Session attendance would show participants to the supporter |
| **P14** | The organisation's dashboard (M7.7b) | **(a) Managers see their programmes: applications waiting, participants waiting for a mentor, mentorships active, paused and completed, and per mentorship the mentor and mentee names, sessions held and missed, milestones achieved, overdue or awaiting confirmation, modules completed, and days since the last activity ("quiet" after 21 days, H24). Reporting officers see the same as totals only, no names. Each opening is audited.** Flags, nudges and check-ins stay in M7.9. (b) Totals only for everyone | §4.17 gives the programme manager per-relationship states and the reporting officer counts. Nothing from notes, messages, reflections, agendas or answers is read |
| **P15** | Emails | **(a) Under the N11 pattern ("open YTP to see it"): application received (to the applicant), accepted or declined, place to confirm, offer to a mentor, matched (to both), programme mentor invitation, the 14-day completion notice, and programme session invitations. Managers are not emailed about each application; the dashboard shows them.** Everything else is M7.8. (b) No email until M7.8 | It matches M7.5 and M7.6, and the applicant and mentor need to know when to act |

## 4. Scope

### 4.1 Database

- **M7.7a, migration `2026_12_14_770600_mentorship_programmes`:**
  - `mentorship_programmes`:
    - organisation (CASCADE); title (150); summary (300); description (4000); objectives (1000); topics
      (`mentor_topics`, at most 5, a link table); eligibility (at most 8 points of 200); admission mode
      `reviewed` or `first_come`; places (1 to 500); per-mentor limit (optional, 1 to 20);
    - applications open and close dates; start and end dates (end after start, at most 18 months);
    - status `draft`, `published`, `applications_open`, `applications_closed`, `active`, `completed`,
      `suspended` or `archived` (M7.1 §6), with the dates of each move; created by (SET NULL);
    - no address, location or contact columns.
  - `mentorship_programme_managers`: programme, organisation member (CASCADE), added by and when. Unique
    pair.
  - `mentorship_programme_mentors`: programme, mentor (user), affiliation, status `invited`, `active`,
    `declined` or `left`, invited by, dates, leave reason. A partial unique index allows one open row per
    programme and mentor.
  - `mentorship_programme_applications`: programme, applicant, statement (2000), eligibility confirmed,
    share talent profile, status `submitted`, `accepted`, `declined`, `withdrawn`, `confirmed`, `lapsed`
    (place not confirmed in 7 days) or `cancelled`, decided by, decision message (500), dates. A partial
    unique index allows one open application per programme and person.
  - `mentorship_programme_members`: programme, application, mentee, status `waiting_for_mentor`,
    `offered`, `matched`, `left`, `removed` or `completed`, the offered mentor and offer expiry (7 days),
    the current mentorship, dates and reasons. One open row per programme and mentee.
  - `mentorships.programme_id` (nullable, SET NULL); new end reasons `programme_completed`,
    `programme_closed` (the organisation deleted), `mentor_left_programme`, `removed_from_programme`,
    `left_programme`.
  - `mentorship_profile_views` gains an optional `programme_application_id`, with a check that exactly one
    of request or application is set.
  - Event history: `mentorship_programme_events` (append-only under the existing guard) for every move of a
    programme, application, member or programme mentor.
- **M7.7b, migration `2026_12_15_770610_programme_delivery`:**
  - `mentorship_programme_resources`: programme, module or material (exactly one), added by and when,
    removed at. A partial unique index allows one open row per programme and item.
  - `mentorship_module_assignments` and `mentorship_material_shares` gain `programme_resource_id`
    (nullable), so programme assignments can be withdrawn together and told apart in the mentor's view.
  - `mentorship_sessions`: kind `programme` added; `programme_id` (nullable); a check that a programme
    session has a programme and no mentorship.
  - `mentorship_programme_milestone_templates`: programme, title (150), what done means (500), suggested
    week (1 to 78), position, archived at. `mentorship_milestones` gains `template_id` (SET NULL).
  - `mentorship_programme_supporters`: programme, supporting organisation, statement (500), sponsored
    places (0 to 500, a description), status `invited`, `active`, `declined` or `ended`, dates.
  - `mentorship_programme_contributions`: programme, supporting organisation, submitted by, title,
    description, `https` URL, usage declaration, status `submitted`, `accepted` or `declined`, reviewed by,
    the material created on acceptance.
  - `mentorship_materials` gains `contributed_by_organisation_id` (SET NULL) for attribution.
- **No role or permission changes.** The organisation keys from M7.3 are enough.

### 4.2 Programmes and places (M7.7a)

- **Creating:** in the organisation's mentorship page, a member with `mentorship.programme_manager` creates
  a draft, fills it in and publishes it (P2). Publishing needs the organisation to offer mentorship, be
  verified and unsuspended (J2), at least one active programme mentor, and dates that make sense.
- **Lifecycle:** published (visible, "applications open on …") → applications open → applications closed
  → active → completed. The daily job opens and closes applications on their dates and completes the
  programme on its end date (P8). A manager can also open or close applications, start or complete early
  (with a reason), and suspend (no new applications or matches; mentorships carry on) or resume. A
  programme can be archived once completed, or deleted while still a draft. An organisation that is
  suspended or loses verification hides its programmes (J3).
- **Programme mentors (P6):** managers invite affiliated mentors; each accepts or declines in the mentor
  workspace; either side can end it (P9 then applies).
- **Discovery:** programmes appear in mentorship discovery (M7.4) for the same accounts (K6), with filters
  for topic, organisation and "applications open". The programme page shows everything in §4.1 except the
  manager and mentor names; it shows the number of places left in "first come" mode.
- **Applying:** the applicant writes a statement, confirms eligibility (P4), and may share their YTP profile
  (K4 pattern: managers and coordinators of that organisation see the D-077 view while the application is
  open or the person is a member; each view is recorded and shown to the applicant). At most 3 waiting
  applications (P7). Blocks (K5) between the applicant and any programme mentor do not stop applying, but
  that mentor is never offered them.
- **Deciding:** in "reviewed" mode, managers accept or decline with an optional message; accepting is
  refused once confirmed places plus places awaiting confirmation reach the limit (under a lock on the
  programme). In "first come" mode, acceptance is immediate while places remain. The applicant then
  confirms within 7 days (P5), or the place lapses and is freed. Withdrawing is possible until matched.
- **Matching:** a coordinator offers a waiting participant to one active programme mentor with free
  capacity, under their programme limit and not blocked either way. The mentor accepts (creating the
  mentorship with `organisation_id`, `programme_id` and capacity checked under the existing lock) or
  declines (back to waiting). An offer lapses after 7 days. This is the K2 flow, reused.
- **Leaving and hand-over (P9):** a participant can leave the programme (their programme mentorship ends,
  `left_programme`); a manager can remove one with a reason they see (`removed_from_programme`). When a
  programme mentor leaves, loses the affiliation or the Mentor role, each of their programme mentorships
  ends (`mentor_left_programme`) and the participant returns to waiting for a mentor. Ending a programme
  mentorship in any ordinary way (M7.4) also returns the participant to waiting unless they left.
- **Mentorship pages** show "Part of [programme] by [organisation]", and the programme's end date.

### 4.3 Running a programme (M7.7b)

- **Resources (P10):** managers attach published organisation modules and materials. Each programme
  mentorship gets them as M7.6 assignments and shares, made by the system in the same transaction as the
  match, and again for resources added later. The mentor sees "from the programme" and cannot withdraw
  those; the manager's removal withdraws them for everyone. Content managers still see no progress.
- **Programme sessions (P11):** organised by a manager or programme mentor, for all participants or a
  chosen set, at most 50 people. Each invitee accepts or declines; only those who accepted see the link.
  Lists show the organiser and the count, not other participants. Reminders and the calendar file as in
  M7.5. Cancelling or completing the programme cancels its future sessions.
- **Suggested milestones (P12):** managers write and order templates; in a programme mentorship, the mentor
  sees "Suggested by the programme" next to each goal and adopts one into a goal. The milestone records the
  template for the dashboard.
- **Supporters (P13):** managers invite a supporting organisation; its `mentorship.admin` accepts with a
  statement and an optional number of sponsored places. Either side can end it. A supporter can submit link
  contributions to programmes it supports; a content manager of the programme's organisation accepts
  (creating an organisation material with the supporter named) or declines with a message. The supporter
  sees the status of its own contributions only.
- **Dashboard (P14):** a **Programmes** view on the organisation's mentorship page:
  - managers: their programmes, with the counts and the per-mentorship rows in P14;
  - reporting officers: totals for all the organisation's programmes, without names;
  - built from states, counts and timestamps only. The queries never join private notes, shared notes,
    reflections, agendas, messages, module answers or feedback, and a test checks the SQL for it
    (`M7_PLAN.md` §11 item 15);
  - every opening is audited (`mentorship.programme.dashboard_viewed`).
- **Transparency (§4.17):** the programme page and the participant's mentorship page say, in plain words,
  what the organisation sees.

### 4.4 Data download and account deletion

- **Data download:** a person's applications (with statements and decisions), memberships, programme mentor
  rows, programme sessions they were invited to; for managers, the programmes and templates they created
  (as organisation records, without other people's applications).
- **Account deletion:**
  - **An applicant or participant:** applications and memberships are deleted; their programme mentorships
    follow the existing deletion flow (`account_deleted`).
  - **A programme mentor:** P9 runs first (participants return to waiting), then the existing flow.
  - **A manager:** the programme stays with the organisation; `created_by` and `added_by` become empty. If
    they were its last manager, `mentorship.admin` holders are shown "This programme has no manager".
- **Organisation deletion:** programmes go with it. Their open mentorships end first (`programme_closed`),
  so both people keep them in their history; then the M7.6b order (files, modules, materials) runs.

### 4.5 API

- **M7.7a:**
  - organisation side (`/mentorship/organisations/{o}/programmes`): list, create, show, update, publish,
    open, close, start, complete, suspend, resume, archive, delete (draft); `…/{p}/managers`;
    `…/{p}/mentors` (invite, end); `…/{p}/applications` (list, show, accept, decline, profile view);
    `…/{p}/members` (list, offer, remove);
  - mentor side: `GET /mentorship/programme-invitations`, accept or decline; `GET`/accept or decline
    programme offers alongside request offers;
  - applicant side: `GET /mentorship/programmes` (discovery), `GET /mentorship/programmes/{p}`,
    `POST …/{p}/applications`, `GET /mentorship/programme-applications`, `…/{a}/withdraw`, `…/{a}/confirm`,
    `…/{a}/leave`.
- **M7.7b:** `…/{p}/resources`, `…/{p}/sessions`, `…/{p}/milestone-templates`, `…/{p}/supporters`,
  `…/{p}/contributions` (review); supporter side `/mentorship/organisations/{o}/supported-programmes` and
  contributions; mentor `POST /mentorship/goals/{g}/milestones/adopt`; `…/{o}/programme-dashboard` and
  `…/{p}/dashboard`.
- **Common rules:** organisation routes reuse the M7.3 key check (404 for non-members, 403 without the
  key); a programme a manager does not manage is 404 to them; applicant routes see only their own rows;
  writes throttled (`mentorship-writes`); every state change audited with ids only.

### 4.6 Web

- **M7.7a:**
  - organisation mentorship page: **Programmes** (list, editor, mentors, applications, members and matching);
  - discovery: programme cards and a programme page with "Apply";
  - mentee: **My programmes** (applications, confirm a place, leave);
  - mentor workspace: programme invitations and programme offers.
- **M7.7b:** programme editor tabs for **Resources**, **Sessions**, **Suggested milestones** and
  **Supporters**; the **Dashboard**; the supporter's **Supported programmes**; "Suggested by the
  programme" on goals.
- **Rules:** first data from the server page, never a fetch on load (D-166); distinct form names; targets
  of at least 44 px; no Prettier on `apps/web`.

### 4.7 Tests

- **API (`tests/Feature/Mentorship`):**
  - permissions: only programme managers create; a manager sees only their programmes; admins see all;
    coordinators match; reporting officers see totals only; non-members 404; supporting organisations get
    nothing beyond §4.3;
  - lifecycle moves and the daily job; publishing conditions; hidden on organisation suspension;
  - applications: limits, one open per programme, eligibility confirmation, profile sharing and recorded
    views, places under concurrency (two acceptances for the last place: one wins), first-come mode, lapse
    after 7 days;
  - matching: mentor consent, capacity and per-programme limit under a lock, blocks, offer lapse;
  - P8 completion and P9 hand-over, including the mentor losing the role or affiliation;
  - **M7.7b:** automatic assignments and their withdrawal; programme session limits and hidden names; link
    privacy; template adoption keeping H23; supporter invitations, link contributions and review; the
    dashboard shows no private content (SQL check) and is audited;
  - data download, account deletion and organisation deletion as in §4.4.
- **Database guards:** one open application, member and programme mentor row; programme dates; the
  programme session check; exactly one item per resource row; append-only events; no location or contact
  columns.
- **Browser:**
  - `e2e/m7-7a-programmes.spec.ts`: a manager creates and publishes a programme with one mentor; a mentee
    finds it and applies; the manager accepts; the mentee confirms; a coordinator offers them to the
    mentor, who accepts; both see the programme mentorship.
  - `e2e/m7-7b-programme-delivery.spec.ts`: a module attached to the programme appears in the mentorship; a
    programme session with two participants hides names; a suggested milestone is adopted; the dashboard
    shows counts and a reporting officer sees totals only.
  - Both include axe and target checks at 390 px.
- **Regression:** the full API suite, then browser groups G7 and G1, one at a time, for each part. G7 and
  G1 gain `M7\.7a:` and `M7\.7b:`.

## 5. Not in M7.7

- Invitations by email and referrals (P3, partner milestone); structured eligibility (P4).
- Supporter files, supporters in sessions, and any participant data, lists or reports for supporters (§4.3).
- Inactivity flags and nudges, check-ins, the YTP staff monitoring screen, reports, moderation of programmes
  (M7.9).
- Programme messages and notification preferences (M7.8); discussion boards (H29).
- Certificates of completion (H12, H28, M8).

## 6. Done when

- **M7.7a,** then **M7.7b**, each:
  - its scope works end to end;
  - the API, web and browser suites pass with identity and fingerprint evidence;
  - its migration is on `ytp_test` and `ytp_e2e` only;
  - the product owner accepts it;
  - its migration then goes to `ytp` through the D-085 gates.
- **No role sync is expected:** no new role permission is added.
- **Gate 1 for `770600`** will check the new `mentorships` end-reason check and the
  `mentorship_profile_views` check against existing rows; every existing view has a request, so none should
  be affected. **Gate 1 for `770610`** will check the session kind change against existing sessions.
- **Until each migration is on `ytp`,** the dev screens that read the new tables (programmes, discovery,
  the organisation mentorship page and mentorship pages) fail on the dev database, as before.
- **Estimate**, which is not a commitment: about 2 weeks for M7.7a and about 1.5 to 2 weeks for M7.7b.

## 7. Approval asked

1. Decisions P1 to P15 (the recommended options, or your choice).
2. The plan in §4, so that M7.7a can be built, followed by M7.7b after M7.7a is accepted.
