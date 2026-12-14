# M8.1 Design: Learning Centre Rules, Permissions and Data Model (with the M8.2 Detailed Plan)

**Version:** v1.0 (2026-12-14) · **Baseline:** `M8_PLAN.md` v1.0, approved with decisions X1 to X30 (D-210).
**Status:** **Accepted** by the product owner on 2026-12-14 (D-214), with Z1 to Z10 as recommended and the M8.2 detailed plan approved. Documentation only: no code, migration or database change.
Approving it accepts M8.1 (the rules, permissions, states, data model, API outline, certificate rules and test plan
below), settles Z1 to Z10 (§12), and approves the M8.2 detailed plan (§11), after which M8.2 is built. Later stages
each get their own detailed plan. Migrations reach `ytp` only through the D-085 gates.

## 1. What M8.1 settles

M8.1 (`M8_PLAN.md` §3) turns the approved plan into rules the code can enforce: who may do what (§3 to §5), the states
of every object (§6), who sees what (§7), the data model and the migration each stage adds (§8), the API outline (§9),
the certificate rules (§10) and the answers to the plan's technical questions (§12). Table and column names are the
proposed names for implementation; anything a later stage plan changes is recorded in that plan.

**Inspected for this design (2026-12-14, read-only):**

| Area | Found | Effect |
|---|---|---|
| `config/rbac.php` | 13 roles. `training_partner` ("Organisation offering training…", requestable, not self-registrable) holds only `workspace.partner.access`. No learning permissions. | New permissions and one new staff role (§3). The Training Partner description changes to an individual trainer (X3). |
| `organisation_member_permissions` (M7.3, `770200`) | Per-member keys, limited by a `CHECK` to the five `mentorship.*` keys. `organisations.mentorship_mode` (`none`, `offers`, `supports`). | Learning keys extend the same table and `CHECK` (§4). The learning mode is a separate provider record, not a second mode column (§8). |
| `documents` (M2 Stage 6, widened in `770500` and `770510`) | `purpose` in (`evidence`, `cv`, `organisation_logo`, `organisation_evidence`, `mentorship`); PDF, JPG, PNG; one owner (user or organisation); **organisation-owned files only for `mentorship`**; ClamAV scan; private storage. | Course files get a new purpose `learning` with the same file types, and organisation ownership is allowed for it (§8, M8.3). No new upload path. |
| M7.6b modules (`770510`) | Modules, items, assignments, item progress; one-owner `CHECK`s; published-date `CHECK`. | Patterns reused; tables stay separate (X28). |
| Notifications (`900800`) | Laravel database notifications; the channel (`workspace`) is in the JSON data and indexed; M7.8a added `mentorship` and `mentorship_notice_preferences` (per group, email on or off). | A `learning` channel and `learning_notice_preferences` (§8, M8.10). |
| Partner agreements (M5a, `500100`) | `partner_agreements` (`requested` → `approved`, …), terms, entitlement grants. | Sponsored cohorts link to an approved agreement (§8, M8.9). No payment or grant is created by M8. |
| Moderation (M7.9a, `770800`) | Reports, moderation actions with reasons, appeals to a different moderator. | Learning moderation copies the pattern in its own tables (X24). |
| Talent certifications (`300200`) | A `CHECK` holds every row at `verification_status = 'self_declared'` (D-051). | X20 needs that `CHECK` widened for one new source only (§10.6, M8.8). |
| Search | Opportunities use PostgreSQL full-text search (`search_vector`, `websearch_to_tsquery`). | The catalogue does the same (§12, Z8). |
| Public pages | `public-opportunities` rate limit, 60 a minute per IP. | `public-learning` and `certificate-verify` limits (§9). |
| Dependencies | `dompdf/dompdf` 3.1.6. **No QR code library.** | QR needs a decision (Z1). |
| Data download | `Talent/Services/DataExport.php` plus `MentorshipExport`. | A `LearningExport` added the same way (§7). |

## 2. Product rules (consolidated from D-210)

| # | Rule | From |
|---|---|---|
| R1 | Any signed-in, verified, active account may learn; no talent profile, discoverability or adult declaration | X1 |
| R2 | Course pages can be browsed without signing in; lesson content needs an account and an enrolment | X2 |
| R3 | Providers are approved organisations (learning keys) and individual trainers (Training Partner role); Miotech is an ordinary provider | X3, X6 |
| R4 | Nobody reviews their own course or their own organisation's course; every course version is reviewed before publishing | X5, X11 |
| R5 | Course → modules → lessons → items (text, file, video link, external link, quiz) | X7 |
| R6 | Video only by links from an allow-list of hosts, each with a text summary; opened on the host's site in M8 | X8 |
| R7 | Files through the Documents module, ClamAV, 5 MB, PDF, JPG and PNG; each "view in browser" or "downloadable", labelled honestly | X8, X9 |
| R8 | Published versions are immutable; learners stay on the version they enrolled in | X11 |
| R9 | Every M8 course is free to the learner; enrolment records its source (open, invitation, cohort, sponsored) | X12 |
| R10 | Completion only from server-recorded item completions; self-marked items labelled; time never counts | X14 |
| R11 | Answer keys never leave the server; every quiz attempt kept | X15 |
| R12 | Certificate of completion only with a passed final quiz; otherwise a record of completion; never presented as an accreditation | X16 |
| R13 | Public verification by an unguessable reference with minimal fields; deleted holders show no name | X18 |
| R14 | Providers see first names and progress for their own courses or cohorts only; sponsors and reporters see counts, small numbers suppressed | X22 |
| R15 | A provider leaving: no new enrolments, 90 days' access, then a read-only record; certificates stay valid | X26 |
| R16 | No payment, wallet, price or subscription anywhere in M8 | X12, X30 |

## 3. Platform permissions (new entries in `config/rbac.php`)

| Permission | Meaning | Roles holding it |
|---|---|---|
| `learning.provide` | Have an individual trainer provider record and author its courses (still reviewed) | Training Partner |
| `learning.review` | Review submitted course versions: approve, request changes, reject | **Learning Reviewer** (new staff role, admin workspace) |
| `learning.moderate` | Act on learning reports (hide an item, unpublish or suspend a course, suspend a provider) and decide appeals | YTP Administrator, Super Administrator |
| `learning.providers.manage` | Approve, suspend or withdraw organisation providers; manage course categories and the video host list | YTP Administrator, Super Administrator |
| `learning.certificates.manage` | Revoke and reissue certificates and records, with a reason | YTP Administrator, Super Administrator |
| `learning.monitor` | The staff learning dashboard: counts and states only, never learner-level data | YTP Staff, YTP Administrator, Super Administrator |

- **Learners need no permission** (R1). The learner area `/app/learning` is not a workspace, like `/app/mentorship`.
- **The new role `learning_reviewer`** ("Learning Reviewer", admin workspace, not requestable, assigned by an
  administrator) holds `workspace.admin.access` and `learning.review`. Administrators do **not** get `learning.review`
  by default, so reviewing stays with named people (Z2).
- **Role sync:** adding these removes nothing; checked before the gate, as in D-143.

## 4. Organisation learning keys (per member, in `organisation_member_permissions`)

| Key | Allows | Who grants it |
|---|---|---|
| `learning.manager` | Ask YTP to make the organisation a learning provider; create, edit and submit its courses; manage cohorts; assign instructors; grant the two keys below | The organisation's owners |
| `learning.instructor` | For the courses they are assigned to: learners' first names and progress; post course updates | `learning.manager` holders |
| `learning.reporting` | Counts-only reports for the organisation's courses and cohorts | `learning.manager` holders |

Rules (as M7.3): membership grants none of them; nobody grants a key to themselves, except an owner taking
`learning.manager`; revoking a key or removing a member ends access at once on the server; every grant and revoke is
audited; when the last `learning.manager` holder leaves, the owners keep the right to grant it. A manager **never**
approves the organisation's courses (R4).

## 5. Access matrix (enforced by policy on every read)

| Object | Learner (enrolled) | Provider author (manager or trainer) | Instructor (assigned) | Reporter or sponsor | Reviewer | Moderator (open report) |
|---|---|---|---|---|---|---|
| Course page (published) | Yes (also public) | Yes | Yes | Yes | Yes | Yes |
| Draft and submitted versions | No | Yes | Read only | No | Submitted versions only, not own organisation's | Reported version |
| Lesson content of a published version | Own enrolled version | Yes | Yes | No | Yes (for review) | Reported item |
| Quiz answer keys | **Never** | Yes (authoring) | No | No | Yes (for review) | Reported quiz |
| A learner's enrolment and progress | Own | First name and progress (§7) | First name and progress, assigned courses | **Counts only** | No | Only what the report needs |
| A learner's quiz answers | Own attempts | Scores only | Scores only | No | No | No |
| Certificates | Own | Issued count; holder first name for own courses | No | Counts | No | — (revocation is `learning.certificates.manage`) |
| Learner's email, talent profile, other YTP records | — | **Never** | **Never** | **Never** | **Never** | Only what the report needs |

## 6. States

| Object | States (→ allowed moves) |
|---|---|
| **Provider** | requested → approved, refused (with a reason); approved ↔ suspended (moderation); approved → withdrawn (by the provider or when the Training Partner role is removed) |
| **Course** | active → withdrawn (provider leaving; takes no enrolments, §R15); suspended by moderation |
| **Course version** | draft → submitted → in review → changes requested (→ draft) or rejected, or approved → published → superseded (a newer version published) or unpublished (no new enrolments) |
| **Enrolment** | active → completed, withdrawn (by the learner), expired (cohort end date or 90 days after the provider left) |
| **Item completion** | none → done (once; repeated requests change nothing) |
| **Quiz attempt** | started → submitted (marked on the server); started → abandoned (time-out) |
| **Certificate or record** | valid → revoked (with a reason), replaced (reissue); holder deleted → tombstone |
| **Cohort** | draft → open → closed → archived |
| **Cohort invitation** | sent → accepted, declined, expired, cancelled |
| **Report** | open → actioned, dismissed; appeal: open → upheld, overturned (decided by a different moderator) |

Moves happen only through service methods that check the actor, the current state and the rules, under a row lock
where two requests could race (enrolment, completion, quiz attempt, certificate issue, cohort places). Each move
writes a history row; nothing is deleted except on account deletion (§7).

## 7. Data visibility and records

- **First names only (R14):** providers and instructors see `users.first_name` plus progress (percentage, last
  activity date, completed or not). Learners are told this on the enrol screen.
- **Counts and suppression (X22, Z3):** every count shown to a reporter, sponsor or staff dashboard below **5** shows
  as "fewer than 5", and a total is hidden when it would reveal a suppressed cell. One shared helper does this; tests
  cover it.
- **Public catalogue:** course page fields (`M8_PLAN.md` §4.3), the provider's public name, and the instructors'
  display names the provider chose to show. Never enrolment counts below the suppression threshold.
- **Data download (X25):** enrolments, progress, completions, quiz attempts (own answers and scores) and certificates;
  for providers, the courses they authored.
- **Deletion (X25):** the learner's enrolments, completions and attempts are deleted; their certificates become
  tombstones (reference and course kept, holder name removed) so verification answers honestly (§10.4).

## 8. Data model and migrations by stage

Migration numbers start at **`8001xx`** (`M8_PLAN.md` §10). UUID keys, `timestampsTz`, foreign keys, PostgreSQL
`CHECK`s for states, append-only history tables (a trigger refuses `UPDATE` and `DELETE`, as for `audit_logs`). One
migration per stage, in a new **`Learning`** module.

| Stage | Migration (proposed) | Tables and changes |
|---|---|---|
| M8.2 | `800100_learning_providers` | `learning_providers` (one owner: organisation **or** trainer user, `CHECK`), `learning_provider_events`; `learning_categories` (staff-managed, seeded); the learning keys added to the `organisation_member_permissions` `CHECK`; new permissions and the `learning_reviewer` role through `rbac.php` |
| M8.3 | `800200_learning_courses` | `learning_courses` (stable identity, provider, category, slug), `learning_course_versions` (all page fields, `status`, `version_no`), `learning_modules`, `learning_lessons`, `learning_items` (kind `CHECK`; file items reference `documents`; video items need an allow-listed host and a summary), `learning_course_instructors`, `learning_video_hosts` (seeded allow-list); `documents.purpose` gains `learning`, and organisation ownership is allowed for it |
| M8.4 | `800300_learning_review` | `learning_reviews` (reviewer, decision, reasons), `learning_version_events`; a trigger makes a published version and its modules, lessons and items immutable |
| M8.5 | `800400_learning_catalogue` | `search_vector` on `learning_course_versions` (title, summary, objectives) with a GIN index; the published-version pointer on `learning_courses` |
| M8.6 | `800500_learning_enrolments` | `learning_enrolments` (learner, course, **pinned version**, source, partner agreement, status; partial unique index: one active enrolment per learner and course), `learning_item_completions` (unique per enrolment and item), `learning_enrolment_events` |
| M8.7 | `800600_learning_quizzes` | `learning_quiz_questions`, `learning_quiz_options` (with `is_correct`, never serialised to learners), `learning_quiz_attempts`, `learning_quiz_answers`; a pass mark and attempt limit on quiz items |
| M8.8 | `800700_learning_certificates` | `learning_certificates` (kind `certificate` or `record`, reference unique, holder name confirmed, version, completion, status, `replaced_by_id`); an immutability trigger (only status moves allowed); `learning_certificate_events`; `talent_certifications` gains a `source` and `learning_certificate_id`, and its `CHECK` allows `verified` **only** when the source is `ytp_learning` |
| M8.9 | `800800_learning_cohorts` | `learning_cohorts` (organisation, places, dates, optional `partner_agreement_id`), `learning_cohort_courses`, `learning_cohort_invitations` |
| M8.10 | `800900_learning_safety` | `learning_reports`, `learning_moderation_actions`, `learning_appeals`, `learning_notice_preferences` |

**Key database rules:** one active enrolment per learner and course (partial unique index); one completion per
enrolment and item (unique); one certificate per completed enrolment (unique, with the reissue chain); a version
cannot be approved by a reviewer who belongs to the provider organisation or authored it (checked in the service
and by a trigger that reads the provider and the version's author list); certificate rows cannot change except their
status; no column for address, date of birth, NRC or gender anywhere in the module.

## 9. API outline (`/api/v1`, `auth:sanctum`, `active`, `verified` unless public)

| Stage | Routes | Guard |
|---|---|---|
| M8.2 | `GET|POST /learning/provider` (own trainer record); `POST /organisations/{o}/learning/provider-request`; `GET|POST|DELETE /organisations/{o}/learning/keys`; staff `GET /admin/learning/providers`, `POST …/{p}/approve|refuse|suspend|reinstate`; `GET|POST|PUT /admin/learning/categories` | `learning.provide`; org key `learning.manager` or owner; `learning.providers.manage` |
| M8.3 | `GET|POST /learning/authoring/courses`, `GET|PUT …/{c}/draft`, modules, lessons, items (CRUD and reorder), `POST …/items/{i}/file` (Documents upload), `GET …/{c}/preview` | provider author |
| M8.4 | `POST /learning/authoring/courses/{c}/submit`; staff `GET /admin/learning/reviews`, `POST …/{v}/approve|request-changes|reject`; `POST …/{c}/unpublish` | author; `learning.review` |
| M8.5 | public `GET /public/learning/courses` (search, category, level, language, provider), `GET /public/learning/courses/{slug}`, `GET /public/learning/categories` | `throttle:public-learning` (60 a minute per IP) |
| M8.6 | `POST /learning/courses/{c}/enrol`, `GET /learning/enrolments`, `GET /learning/enrolments/{e}` (content of the pinned version), `POST …/items/{i}/complete`, `POST …/withdraw`; `GET /learning/files/{item}` (short-lived signed link; "view only" served inline) | learner, own enrolment |
| M8.7 | `POST /learning/enrolments/{e}/quizzes/{i}/attempts`, `PUT …/attempts/{a}` (answers), `POST …/attempts/{a}/submit` | learner; attempt limit under a lock |
| M8.8 | `POST /learning/enrolments/{e}/certificate` (confirm name, issue), `GET /learning/certificates/{id}/pdf`, `POST …/add-to-profile`; public `GET /public/certificates/{reference}`; staff `POST /admin/learning/certificates/{id}/revoke|reissue` | holder; `throttle:certificate-verify` (30 a minute per IP); `learning.certificates.manage` |
| M8.9 | cohorts and invitations under `/organisations/{o}/learning/cohorts`; `POST /learning/invitations/{i}/accept|decline`; reports `GET /organisations/{o}/learning/reports` | `learning.manager`; invitee; `learning.reporting` |
| M8.10 | `POST /learning/reports`; staff moderation and appeals under `/admin/learning/moderation`; `GET|PUT /learning/notice-preferences`; `GET /admin/learning/dashboard` | any learner; `learning.moderate`; `learning.monitor` |

Every route joins the route-table security suite (signed-out 401; outsiders 403 or 404; no private text in errors),
like `M7SecurityTest`.

## 10. Certificate rules

1. **Eligibility (R12):** the enrolment is completed (every required item of the pinned version done) and, for a
   certificate of completion, its final quiz passed. Otherwise only a record of completion, or nothing if the course
   issues nothing.
2. **Name:** before the first issue the learner confirms the name to print (defaults to their account name; at most
   120 characters; letters, spaces, hyphens and apostrophes). It cannot be changed afterwards except by staff reissue.
3. **Reference:** `YTP-` plus 16 characters from a 32-character alphabet without look-alike letters, from a secure
   random source (80 bits), unique in the database. It is never derived from an ID or a date.
4. **Verification page** `/certificates/verify/{reference}` (public, rate-limited) shows only: holder name, course
   title and version, provider, kind, issue date and status (valid, revoked with the date, replaced with a link to
   the new reference). After the holder deletes their account: "This record is no longer available", with no name.
   Unknown references and rate-limit refusals give the same plain answer, so references cannot be probed.
5. **PDF** (dompdf): the fields above, the fixed "not an accreditation, licence or recognised qualification"
   statement (wording **[Legal]**), "Issued through Youth Talent Portal", the reference, the verification address
   and (if Z1 allows) a QR code. Generated on request from the stored record, never stored.
6. **Talent profile (X20):** "Add to my profile" creates a `talent_certifications` row with `source = 'ytp_learning'`,
   `verification_status = 'verified'` and the certificate link. The row is read-only to the learner (removable, not
   editable); revocation marks it revoked. Every other source stays self-declared (D-051 unchanged for them).
7. **Revocation and reissue (X19):** `learning.certificates.manage`, with a reason the holder sees; the holder may
   appeal once to a different administrator; a reissue gets a new reference and the old one shows "replaced".

## 11. M8.2 detailed plan: providers, roles and categories

**Goal:** organisations and trainers become approved learning providers, staff get the reviewer role and the
category list, and organisations grant learning keys. No courses yet (M8.3).

### 11.1 Backend (new `Learning` module, registered in `bootstrap/providers.php`)

- **Migration `800100_learning_providers`:**
  - `learning_providers`: `organisation_id` or `user_id` (exactly one, `CHECK`; each unique), `public_name` (2 to
    120), `about` (up to 1,000), `status` (`CHECK`: requested, approved, refused, suspended, withdrawn),
    `decided_by`, `decided_at`, `reason`.
  - `learning_provider_events` (append-only history).
  - `learning_categories`: name, slug, `sort`, `active`; seeded with a short neutral list (Digital skills, Work
    readiness, Entrepreneurship, Communication, Finance basics, Technical and trades, Wellbeing at work).
  - `organisation_member_permissions`: the `CHECK` gains `learning.manager`, `learning.instructor`,
    `learning.reporting`.
- **Permissions and roles:** the six permissions in §3; the `learning_reviewer` role; the Training Partner
  description changes to "Individual trainer offering courses on YTP"; role sync checked before the gate.
- **Rules:**
  - A **trainer** with `learning.provide` creates their provider record, which is approved at once, because the role
    request was already reviewed (X6). Losing the role withdraws it (listener on role removal).
  - An **organisation** must be verified (M3); an owner or `learning.manager` holder sends a provider request;
    `learning.providers.manage` staff approve or refuse it with a reason; the organisation is told by a notice.
  - Every change is audited (`learning.provider.*`, `learning.key.*`, `learning.category.*`).
- **API:** as §9, M8.2 row.

### 11.2 Web

- **Partner workspace** (`/app/partner`): the trainer's provider record (create, edit, status) in place of the
  planned-features list; "Courses" waits for M8.3.
- **Organisation pages:** a **Learning** tab (like Mentorship): provider request and status, and learning keys for
  members (owner and manager only).
- **Admin:** "Learning providers" (requests, approve, refuse, suspend) and "Learning categories", in the admin sidebar
  (U2) under a new "Learning" group, shown by permission.
- First data comes from the server page (no fetch on mount, D-166); axe clean, 44 px targets, no sideways scrolling
  at 390 px; distinct form names.

### 11.3 Tests

- **API (`tests/Feature/Learning`):** only Training Partners create trainer providers; organisations must be verified;
  only owners or managers request; only `learning.providers.manage` decides; nobody grants a key to themselves
  (except an owner taking manager); keys never implied by membership; key revocation ends access at once; role
  removal withdraws the trainer provider; categories need `learning.providers.manage`; audit entries; route-table
  security for every new route.
- **Browser:** new group **G8 Learning** with `e2e/m8-2-providers.spec.ts`: a trainer creates a provider record; an
  organisation requests and staff approve; an owner grants keys; axe and target sizes. Also G1 and G5 (organisation
  pages and roles).
- **Regression:** full API; web unit, lint, typecheck, build; G1, G5 and G8.

### 11.4 Done when

Providers, keys and categories work as above; API, web and browser suites pass with identity and fingerprint
evidence; `800100` is applied to `ytp_test` and `ytp_e2e` only; the product owner accepts M8.2; then `800100` goes to
`ytp` through the D-085 gates. About **1 week**.

## 12. Technical answers and decisions for the product owner (Z1 to Z10, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **Z1** | QR code on certificates (`M8_PLAN.md` §11) | Add one small library, `chillerlan/php-qrcode` (MIT, SVG output with no image extension needed), approved now as an exception to "no new dependencies" | No QR in M8: the PDF prints the reference and the verification address only |
| **Z2** | Who reviews | Only people given the new Learning Reviewer role; administrators do not review by default | Administrators also hold `learning.review` |
| **Z3** | Small-number suppression (new in YTP) | Counts below 5 show "fewer than 5", with complementary totals hidden, in M8 only; M7.7b keeps exact counts until you decide | Apply it to M7.7b now too |
| **Z4** | Video hosts at launch | YouTube (normalised to the privacy-enhanced `youtube-nocookie.com`) and Vimeo; staff may add hosts | YouTube only |
| **Z5** | Video frame policy | No embedded players in M8: a video item shows its summary and opens the host's page in a new tab; embedding is decided with the Content-Security-Policy (M11) | Embed now with a narrow frame policy |
| **Z6** | Trainer provider approval | Immediate once the Training Partner role is held (the role request was reviewed) | A second staff approval for trainers |
| **Z7** | Categories | Seeded neutral list (§11.1), maintained by staff | Free tags by providers |
| **Z8** | Catalogue search | PostgreSQL full-text search like opportunities | Simple title match |
| **Z9** | Certificate reference | `YTP-` + 16 random characters (80 bits) | A shorter code with a check digit |
| **Z10** | Browser group G8 | One new group, split into G8a (providers and authoring) and G8b (learning and certificates) once it passes 20 tests, because of the machine's memory | One group |

**Re-estimate after M8.1 (`M8_PLAN.md` §8):** M8.2 about 1 week, M8.3 2 to 3, M8.4 1 to 1.5, M8.5 1, M8.6 2, M8.7 1.5,
M8.8 1.5 to 2, M8.9 2, M8.10 1.5 to 2, M8.11 1 to 1.5: **about 15 to 18 weeks**, inside the plan's 18 to 24, because
documents, keys, notices, PDF and moderation are reused.

**Still open for legal advice (unchanged, `M8_PLAN.md` §11):** copyright complaints and removal; certificate wording
and the "not an accreditation" statement; the lawful basis for sharing first names and progress; retention of learning
records; provider terms; third-party cookies in video (avoided in M8 by Z5); the minors policy (D-035). None of them
blocks M8.2.

## 13. Approval asked

1. Accept M8.1: the rules, permissions, keys, access matrix, states, data model, API outline and certificate rules
   above.
2. Decide Z1 to Z10 (the recommended options, or others).
3. Approve the M8.2 detailed plan (§11), so building starts.
