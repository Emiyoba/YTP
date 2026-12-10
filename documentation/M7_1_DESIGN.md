# M7.1 Design: Product Rules, Permissions and Data Model (with the M7.2 Detailed Plan)

**Version:** v1.0 (2026-12-10) · **Baseline:** `M7_PLAN.md` v1.1, approved with decisions H1 to H30 (D-145).
**Status:** Accepted by the product owner on 2026-12-10 (D-146): M7.1 accepted and the M7.2 detailed plan
approved. Documentation only: no code, migration or database
change. Approving it accepts M7.1 and approves the M7.2 detailed plan in §9, after which M7.2 is built.
Later stages each get their own detailed plan (H22). Migrations reach `ytp` only through the D-085 gates.

## 1. What M7.1 settles

M7.1 (`M7_PLAN.md` §3) turns the approved plan into rules the code can enforce: the permission matrix
(§3 to §5 below), the relationship model and its states (§6), who sees what (§7), and the data model with the
migrations each stage adds (§8). Table and column names here are the proposed names for implementation;
anything a later stage plan changes is recorded in that plan.

Inspected for this design (2026-12-10, read-only): `config/rbac.php`; the `organisations`,
`organisation_members` and `organisation_invitations` tables (M3, migration `900100`); the reference tables
`industries`, `languages`, `skills`; `users` columns (no time zone, no age); the module layout and
`bootstrap/providers.php`; the Entitlements routes; the web `mentor` and `account` pages (the mentor page is a
placeholder).

## 2. Product rules (consolidated from D-145)

| # | Rule | From |
|---|---|---|
| P1 | One YTP account; mentor and mentee are capabilities, not separate logins; never mentor of oneself | H1, H7 |
| P2 | Mentoring needs the Mentor role, granted by an administrator's review of a role request; no other checks at launch | H2, H18, D-030 |
| P3 | Mentor organisations are M3 organisations with "offers mentorship" on; their members still need the Employer role | H3, H4 |
| P4 | Supporting organisations get only capabilities needing no participant data | H5, founding principles §6 |
| P5 | Mentor organisations are not partners under §6; mentees send only what they choose | H6 |
| P6 | Online only: no address or location field anywhere; meeting links from an allow-list of providers, `https` only | H8, H9 |
| P7 | Adults only, by self-declaration "I am 18 or over"; no date of birth stored | H17, D-035 |
| P8 | Materials are private by default; no public setting; PDF and images first | H10, H11 |
| P9 | Completion and milestones record participation, not certification | H12, H28 |
| P10 | Requests expire after 7 calendar days; capacity enforced under a lock | H13 |
| P11 | Limited relationship and programme messages; private feedback; blocking | H14, H15, H16 |
| P12 | Milestones are achieved only when the mentee confirms | H23 |
| P13 | Monitoring shows numbers and states only; private notes are seen by their author only, ever | H26, H30 |
| P14 | Time zone per account, default Africa/Lusaka; all times stored in UTC | H20 |
| P15 | No payments, no AI matching | H21 |

## 3. Platform permissions (new entries in `config/rbac.php`)

| Permission | Meaning | Roles holding it |
|---|---|---|
| `mentorship.mentor` | Create a mentor profile, publish availability, accept requests, run sessions | Mentor |
| `mentorship.monitor` | YTP staff monitoring screen: counts and states only (§4.17 of the plan) | YTP Staff, YTP Administrator, Super Administrator |
| `mentorship.safeguarding` | Safeguarding queue and records; messages and shared content of a reported relationship during an open report (each view audited); **never private notes** | **None by default**; assigned to named staff by an administrator (like `privacy.records.view`) |
| `mentorship.moderate` | Act on mentorship reports (hide a profile or material, suspend a relationship, decide appeals) | YTP Administrator, Super Administrator |
| `mentorship.settings.manage` | The meeting-provider allow-list, group-size limit, inactivity thresholds, check-in interval | YTP Administrator, Super Administrator |

- **Mentees need no permission.** Any active, verified account that has made the adult declaration can be a
  mentee (P7).
- **The Mentor workspace** keeps `workspace.mentor.access`; `mentorship.mentor` is added to the Mentor role.
- **Role sync:** adding these permissions removes none (checked before the gate as in D-143).

## 4. Organisation permissions (per member, new and general)

A new table, `organisation_member_permissions`, grants permissions to individual members. Membership grants
none of them, and the M3 roles (owner, recruiter) are unchanged. It is general enough for M6 later
(`M7_PLAN.md` §1).

| Key | Allows | Who can grant |
|---|---|---|
| `mentorship.admin` | Turn "offers mentorship" or "supports mentorship" on or off; edit the organisation's mentorship profile; grant and revoke the keys below | The organisation's owners |
| `mentorship.programme_manager` | Create and run the organisation's programmes; review applications; see that programme's monitoring | `mentorship.admin` holders |
| `mentorship.coordinator` | Assign affiliated mentors to accepted participants; handle requests to the organisation | `mentorship.admin` holders |
| `mentorship.mentor` | Mentor on the organisation's behalf; needs the platform Mentor role **and** the person's acceptance of the affiliation | `mentorship.admin` holders invite; the person accepts |
| `mentorship.content_manager` | Upload and manage the organisation's materials and modules; review supporting organisations' contributions | `mentorship.admin` holders |
| `mentorship.reporting` | Counts for the organisation's own programmes only | `mentorship.admin` holders |

Rules: no one grants a key to themselves except an owner taking `mentorship.admin`; revoking a key or removing
a member ends access at once on the server; every grant and revoke is audited; when the last
`mentorship.admin` holder leaves, the owners keep the right to grant it.

## 5. Access inside a relationship (enforced by policy on every read)

| Object | Mentee | Mentor | Organisation (with the key) | YTP monitor | Safeguarding (open report) |
|---|---|---|---|---|---|
| Agreement, goals, milestones, action items | Yes | Yes | States and counts only (programme manager) | Counts only | Yes |
| Sessions (time, status) | Yes | Yes | Counts only | Counts only | Yes |
| Meeting link | Participants only | Yes | No | No | No |
| Agendas, shared notes, timeline | Yes | Yes | No | No | Yes |
| Shared reflections | Yes | Only those the mentee shared | No | No | Yes |
| **Private notes** | Own only | Own only | **No** | **No** | **No** (H30) |
| Messages | Yes | Yes | No | No | Yes |
| Private feedback | Own submission | No (summarised only after enough submissions, decided in M7.9) | No | Counts only | Yes |
| Check-in answers | Own | **No** | **No** | Yes (staff follow-up) | Yes |
| Mentee's talent profile | — | Only if shared, through D-077 | Only if shared in an application, through D-077 | No | No |

## 6. States

| Object | States (→ allowed moves) |
|---|---|
| **Mentor profile** | draft → published (discoverable if opted in) ↔ paused; hidden by moderation; archived |
| **Affiliation** | invited → active, declined; active → ended (by either side) |
| **Request** | draft → pending → accepted, declined, withdrawn, expired (7 days), cancelled (block or account change) |
| **Relationship** | active ↔ paused; active → completed, cancelled; any → suspended (review) → active or terminated |
| **Agreement** | proposed → accepted (both); changes create a new version needing both to accept again |
| **Milestone** | suggested → planned → in progress → marked done → achieved (mentee confirms); marked done → in progress (returned); planned or in progress → dropped (with a reason) |
| **Session** | proposed → awaiting confirmation → scheduled → completed, missed, cancelled; scheduled ↔ reschedule requested; completed or missed → disputed |
| **Time slot** | open → booked (locked) → released (cancelled) |
| **Programme** | draft → published → applications open → closed → active → completed; suspended; archived |

Moves are made only through service methods that check the actor, the current state and the rules, under a
row lock where two people could act at once (capacity, booking, milestone confirmation). Each move writes a
history row; nothing is deleted.

## 7. Data visibility outside relationships

- **Discovery** shows a published, opted-in mentor profile: display name, headline, bio, expertise,
  industries, languages, mentoring topics, experience band, availability summary ("accepting mentees" or
  "full"), organisation affiliations the mentor chose to show. Never email, phone, links to private documents,
  time slots or current mentees.
- **Blocked people** never see each other in discovery and cannot request, message or book.
- **Search engines:** no public mentor pages in M7; discovery is for signed-in accounts only.
- **Data download:** every mentorship record a person authored or took part in (excluding other people's
  private notes and others' check-in answers). **Deletion:** shared records stay for the other party
  without the deleted person's name; the deleted person's private notes are deleted.

## 8. Data model and migrations by stage

Migration numbers: the M2 Stage 7 series already uses `7001xx` to `7003xx`, so M7 uses **`7701xx` and up**.
All tables use UUID keys, `timestampsTz`, foreign keys to `users` and `organisations`, and PostgreSQL `CHECK`
constraints for states, as M3 to M5a do. One migration file per stage.

| Stage | Migration (proposed) | Tables |
|---|---|---|
| M7.2 | `770100_mentor_profiles` | `users.time_zone`, `users.mentorship_adult_declared_at`; `mentor_profiles`; `mentor_profile_skills`, `mentor_profile_industries`, `mentor_profile_languages`, `mentor_topics` (catalogue), `mentor_profile_topics`; `mentor_availability_rules` |
| M7.3 | `770200_organisation_mentorship` | `organisation_member_permissions`; `organisations.offers_mentorship`, `organisations.supports_mentorship`, `organisation_mentorship_profiles`; `mentor_affiliations` |
| M7.4 | `770300_mentorship_requests` | `mentorship_requests`, `mentorship_request_events`; `mentorship_blocks` |
| M7.5 | `770400_relationships_sessions` | `mentorships`, `mentorship_events`, `mentorship_agreements`, `mentorship_goals`, `mentorship_milestones`, `mentorship_milestone_events`, `mentor_time_slots`, `mentorship_sessions`, `mentorship_session_participants`, `mentorship_session_agendas`, `mentorship_shared_notes` (with versions), `mentorship_private_notes`, `mentorship_action_items`, `mentorship_reflections`, `meeting_providers` |
| M7.6 | `770500_mentorship_materials` | `mentorship_materials`, `mentorship_material_versions`, `mentorship_modules`, `mentorship_module_items`, `mentorship_assignments`, `mentorship_progress` |
| M7.7 | `770600_mentorship_programmes` | `mentorship_programmes`, `mentorship_programme_supporters`, `mentorship_programme_applications`, `mentorship_programme_members`, `mentorship_programme_milestone_templates` |
| M7.8 | `770700_mentorship_messages` | `mentorship_messages`, `mentorship_notice_preferences` |
| M7.9 | `770800_mentorship_safety` | `mentorship_reports`, `mentorship_moderation_actions`, `mentorship_appeals`, `mentorship_safeguarding_access_log`, `mentorship_feedback`, `mentorship_checkins`, `mentorship_inactivity_flags`, `mentorship_settings` |

Key database rules (enforced in PostgreSQL, not only in code):
- A relationship's mentor and mentee differ (`CHECK`); one active or paused relationship per mentor and
  mentee pair (partial unique index).
- One pending request per mentee and mentor (partial unique index).
- A time slot can be booked once (unique booking per slot); capacity checked under `SELECT … FOR UPDATE` on
  the mentor profile.
- Milestone `achieved` requires a confirming event by the mentee (`CHECK` on `confirmed_by` matching the
  relationship's mentee, written by the service; a trigger refuses any other path).
- Private notes have an `author_id` and no route other than the author's reads them; the monitoring and
  safeguarding queries never join that table (a test enforces it, `M7_PLAN.md` §11 item 15).
- History tables (`*_events`) are append-only: a trigger refuses `UPDATE` and `DELETE`, as for `audit_logs`.
- No column for address, location, date of birth, NRC or gender anywhere in the module.

## 9. M7.2 detailed plan: individual mentor profiles

**Goal:** a person with the Mentor role creates, publishes and pauses a mentor profile with expertise,
topics, languages, availability and capacity, and opts into discovery. Mentees cannot yet find or request
mentors (M7.4); this stage builds the profile and the account settings it needs.

### 9.1 Backend (new `Mentorship` module, registered in `bootstrap/providers.php`)

- **Migration `2026_12_10_770100_mentor_profiles`:**
  - `users.time_zone` (string, default `Africa/Lusaka`, validated against PHP's time-zone list);
    `users.mentorship_adult_declared_at` (timestamp, nullable).
  - `mentor_profiles`: `user_id` (unique), `headline` (120), `bio` (2,000), `experience_band`
    (`CHECK`: under_2, 2_to_5, 5_to_10, over_10 years), `max_active_mentees` (1 to 20, default 3),
    `accepting_mentees` (bool), `discoverable` (bool, default false), `status` (`CHECK`: draft, published,
    paused, hidden, archived), `published_at`, `hidden_reason`.
  - `mentor_profile_skills` (existing `skills`), `mentor_profile_industries` (existing `industries`),
    `mentor_profile_languages` (existing `languages`); limits 15 skills, 5 industries, 10 languages.
  - `mentor_topics` (a small staff-maintained catalogue: career planning, CV and interviews,
    entrepreneurship, leadership, technical skills, further study, workplace skills, wellbeing at work;
    seeded) and `mentor_profile_topics` (at most 8).
  - `mentor_availability_rules`: weekday, start and end time in the mentor's zone, active flag (at most 14
    rules). Bookable time slots are generated from these in M7.5.
- **Permissions:** `mentorship.mentor` (Mentor role) and `mentorship.settings.manage` (administrators)
  added to `rbac.php`, with the role sync at the gate. `mentorship.monitor`, `mentorship.safeguarding`
  and `mentorship.moderate` wait for M7.9, where they are used.
- **API** (`/api/v1/mentorship`, `auth:sanctum`, `active`, `verified`):
  - `GET|PUT /account/time-zone` (any account); `POST /mentorship/adult-declaration` (any account; once).
  - `GET|POST|PUT /mentorship/mentor-profile`, `POST …/publish`, `POST …/pause`, `POST …/archive`
    (`can:mentorship.mentor`); publishing needs the adult declaration, a headline, a bio, at least one
    topic and one language, and capacity set.
  - `GET /mentorship/topics` (catalogue); staff `GET|POST|PUT /admin/mentorship/topics`
    (`can:mentorship.settings.manage`).
  - `GET /mentorship/mentors/{profile}` returns the discovery view (§7) to the owner as a preview only; open
    discovery comes in M7.4.
- **Rules:** losing the Mentor role pauses the profile automatically (listener on role removal); a suspended
  account's profile is not shown; every change is audited (`mentorship.profile.*`).
- **Data download and deletion:** the profile, its lists and availability are added to the download;
  deletion removes them.

### 9.2 Web (`apps/web`)

- **Mentor workspace** (`/app/mentor`) replaces the placeholder: profile status, completeness checklist,
  and links to **Profile**, **Expertise and topics**, **Availability and capacity**, **Preview**.
- **Account settings:** a time-zone field (searchable list, default Africa/Lusaka).
- **Adult declaration:** a one-time confirmation on first entering mentorship, with plain wording of the
  online-only and adults-only rules.
- Accessibility as before: axe clean, 44 px targets at 390 px width, distinct form names
  (`exact: true` in tests where a label begins another).

### 9.3 Tests

- **API (`tests/Feature/Mentorship`):** only the Mentor role can create a profile; publish refused without
  the declaration or required fields; limits on lists; capacity range; time-zone validation; losing the role
  pauses the profile; preview hides contact details; audit entries; data download contents; deletion; staff
  topic catalogue needs `mentorship.settings.manage`; no location, date-of-birth or gender fields accepted.
- **Browser (`e2e/m7-2-mentor-profile.spec.ts`, new group G7 Mentorship):** a mentor completes and
  publishes a profile, pauses it, sees the preview; a youth account cannot open the mentor workspace; time
  zone saved and shown; axe and target-size checks.
- **Regression:** all API tests; browser groups G1 (accounts, because of the account settings change) and
  G7; the full regression at M7.2 acceptance.

### 9.4 Done when

The profile works end to end as above; API, web and browser suites pass with identity and fingerprint
evidence; the migration is applied to `ytp_test` and `ytp_e2e` only; the product owner accepts M7.2; then
`770100` goes to `ytp` through the D-085 gates. About **1 to 1.5 weeks**.

## 10. Approval asked

1. Accept M7.1: the rules, permissions, access matrix, states and data model above.
2. Approve the M7.2 detailed plan (§9), so building starts.
