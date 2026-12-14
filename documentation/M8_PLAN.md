# M8 Plan: Learning Centre

**Version:** v1.0 (2026-12-14) · **Status:** **Approved** by the product owner with X1 to X30 as recommended (D-210). Each stage is
still planned in detail, built, tested, accepted and committed under the usual rules, and
migrations reach `ytp` only through the D-085 gates.
**Owner:** Miotech IT Solutions (D-083).
**Source:** the product owner's M8 brief of 2026-12-14 ("M8 – Learning Centre: Complete Step-by-Step Implementation
Plan"), checked against the accepted rules, the approved revenue plan (D-209) and a read-only readiness inspection.
**Roadmap scope (unchanged):** courses, resources, progress and certificates. M8.1 to M8.12 below are implementation
stages of that milestone, not new roadmap milestones.

Decisions use the letter **X** (X1 to X30, §6). **Status labels:**

| Label | Meaning |
|---|---|
| **[Accepted rule]** | An existing YTP decision; kept, not reopened |
| **[Recommended]** | Proposed here; awaiting the product owner's approval; not a decision |
| **[Legal]** | Needs legal or data-protection advice |

## 0. Purpose and fixed rules

**Purpose.** People find structured learning on YTP, take it, see their progress and earn records of completion that
others can verify. Courses come from several approved providers (organisations and individual trainers), not only
Miotech. The first release is **free and sponsored learning**; paid learning stays a gated later step.

**[Accepted rule] Rules this plan keeps:**

| Rule | Source |
|---|---|
| Core learning never requires payment | PROJECT_CONTEXT; founding principles §3.4 |
| Free core learning; learning hosts partners' content first; own paid courses only on demand; trainer revenue sharing later, under §7.3 | Revenue plan W8 to W10 (D-209) |
| Payments only through M4; subscriptions only through M5b (not approved); no second ledger, wallet or payment record in M8 | D-115, D-133, D-139 |
| Partner benefits are time-limited, approved entitlement grants under partner agreements | D-139 (M5a) |
| Course completions may count as verified results for partner agreements, reported as counts only | Revenue plan W2, W3 |
| One account per person; roles add workspaces; Training Partner and similar roles come from a reviewed role request | D-030 |
| No organisation is indispensable; learners keep their records when a partner withdraws | Founding principles §3.3, §3.15 |
| Partner access only through scopes, permissions and assignments; aggregate reports follow §6.8 (minimum group size still undecided) | Founding principles §6 |
| Learning never depends on Talent Registry discoverability | Founding principles §3.4; D-063 |
| Private files: Documents module, ClamAV, private storage, short-lived signed links, 5 MB per file | M2 Stage 6; D-039 |
| Append-only audit for sensitive actions; RBAC on the server; UUID keys; migrations only | M1; PROJECT_CONTEXT |
| No invented statistics, testimonials or partner logos | PROJECT_CONTEXT |
| No client component fetches its first data on mount (logout race) | D-166 |
| Axe (WCAG 2.1 A and AA, no serious or critical issues), 44 px targets and no sideways scrolling at 390 px | Every stage since M2 |

## 1. Readiness inspection (done 2026-12-14, read-only)

| Area | Found | Effect on M8 |
|---|---|---|
| **Roles** | 13 roles. `training_partner` ("Training Partner", not self-registrable) opens the **Partner workspace**, which today shows only planned features (courses and resources, learner progress). | Individual trainers have a ready role and workspace (X3). Founding principles §6.11 left open whether Training Partner becomes an organisation type: **M8 must settle it** (X3). |
| **Talent workspace** | `/app/talent/learning` is a "Coming soon" page. | Replaced by the Learning Centre (X29). |
| **Organisations (M3)** | Verified organisations, owners and recruiters; `organisation_member_permissions` (per-member keys, M7.3); a `mentorship_mode` column. | Organisation providers reuse the same pattern: a learning mode and learning keys, none implied by membership (X3, X4). |
| **Files** | Documents module with ClamAV, private storage, signed links, 5 MB per file (D-039); M7.6 libraries, versions and organisation-owned files. | Course files reuse it; no new upload path (X8). |
| **Video** | No video storage; M7 links are plain URLs; the web Content-Security-Policy is still deferred (D-093). | Video only as links from allow-listed hosts; embedding needs a frame policy decision (X8). |
| **M7 modules** | Private mentorship modules with items, progress and completion (M7.6b). | Patterns reused; the tables stay separate (X28). |
| **PDF** | `dompdf/dompdf` 3.1.6 (M2 CVs, M7 summary PDF). | Certificate PDFs use it (X17). |
| **Talent certifications (M2)** | `talent_certifications` with `verification_status`, held at `self_declared` by a database check (D-051). | Showing a YTP-issued certificate as verified on a profile needs that rule changed (X20). |
| **Notices** | `OpportunityNotice` with workspace channels and per-group email preferences (M7.8a). | Learning notices use it with a `learning` group (X23). |
| **Entitlements (M5a)** | Feature catalogue, sponsored grants under partner agreements. | Sponsored access is recorded through agreements; no paid access (X12, X21). |
| **Public pages** | M3.4 public opportunity browsing without signing in, rate-limited. | A public course catalogue follows the same pattern (X2). |
| **Moderation (M7.9a)** | Reports, moderation actions with reasons, appeals to a different moderator. | Learning moderation follows the pattern in its own tables (X24). |

## 2. Boundaries

| In M8 | Not in M8 (where it belongs) |
|---|---|
| Courses, modules, lessons, resources; review and publishing; versions | Live classes or video conferencing (later); physical classrooms; student management systems |
| A public catalogue; enrolment; learning; progress; basic quizzes | Short-answer marking, simulations, AI tutoring or course generation (later; M9) |
| Certificates and records of completion with public verification | Accreditation, licensing or recognised qualifications (only with authorised bodies, by separate decision) |
| Organisation providers, individual trainers, staff reviewers | Trainer marketplace and selling services (M6) |
| Cohorts and sponsored learning for organisations | Paid courses, course purchases, learning subscriptions (M8.12 design only; M4, M5b) |
| Counts-only reports for providers and sponsors | Labour-market insights (parked, W15); advanced analytics |
| Learning notices | Mobile apps |
| | Mentorship sessions and modules (M7, kept separate) |

## 3. Stages

The brief's 14 phases are regrouped into 12 stages so that what is needed first is built first (a catalogue needs
courses; courses need providers and review).

| Stage | What | Brief's phase |
|---|---|---|
| **M8.1** | **Detailed design** (`M8_1_DESIGN.md`): data model, permissions matrix, course lifecycle, API contracts, certificate rules, test plan. Approval gate before any code | M8.1 |
| **M8.2** | **Providers, roles and categories:** organisation learning mode and keys; Training Partner trainers; the Learning Reviewer staff role; course categories (staff-managed) | M8.9 (part), M8.2 (categories) |
| **M8.3** | **Course authoring:** courses, modules, lessons and items; files, video links, external links; resource view or download settings; reorder; preview; rights declaration | M8.3, M8.4 |
| **M8.4** | **Review, publishing and versions:** submit, review, request changes, reject, approve, publish; immutable published versions; unpublish | M8.3 (workflow) |
| **M8.5** | **Learning Centre and catalogue:** landing page, public catalogue, search and filters, course pages | M8.2 |
| **M8.6** | **Enrolment, learning and progress:** enrolment types, the learning view, server-recorded completion, progress, resume, withdraw | M8.5, M8.6 |
| **M8.7** | **Quizzes:** multiple choice and true or false, pass marks, attempts, server-side marking | M8.7 |
| **M8.8** | **Certificates and verification:** issue, PDF, reference and QR code, public verification, revocation and reissue, adding to the talent profile | M8.8 |
| **M8.9** | **Cohorts and sponsored learning:** organisation cohorts, invitations, sponsored places under partner agreements, counts-only reports, verified completions | M8.5 (cohorts), M8.10 (institutional reports) |
| **M8.10** | **Notices, administration and moderation:** learning notices and preferences, staff dashboard, reports, moderation and appeals, copyright complaints | M8.10, M8.11 |
| **M8.11** | **Security, regression and acceptance** | M8.13, M8.14 |
| **M8.12** | **Commercial integration design** (document only, gated by M4/M5b and the owner's approval; does not delay acceptance) | M8.12 |

## 4. Design

### 4.1 Who learns

- **Any signed-in YTP account** may learn: youth, clients, employers' staff, mentors. No talent profile, no
  employment status and no discoverability needed (X1).
- **Age:** the existing registration rules apply. M8 has no one-to-one contact between learners and trainers, so it
  needs no adult declaration (unlike M7) (X1). **[Legal]** the general minors policy (D-035) is still open.
- The catalogue can be browsed **without signing in**; content needs an account and an enrolment (X2).

### 4.2 Who provides

| Provider type | How they get there | What they can do |
|---|---|---|
| **Organisation** (training institution, NGO, university, company) | A verified M3 organisation asks to provide learning; Miotech staff approve (X6) | Members holding learning keys create and manage the organisation's courses and cohorts |
| **Individual trainer** | The **Training Partner** role from a reviewed role request (D-030), then a trainer profile | Create and manage their own courses (no cohorts in M8) |
| **Miotech** | A Miotech organisation record, like any provider | Core learning (W8) |

**Organisation learning keys** (granted by an owner; none implied by membership, as M7.3 H4) (X4):

| Key | Allows | Never allows |
|---|---|---|
| Learning manager | Create, edit and submit the organisation's courses; manage cohorts; grant the keys below | Approving its own courses |
| Instructor | For assigned courses: see learners' first names and progress; post course updates | Other courses; learners' emails, profiles or other records |
| Learning reporter | Counts-only reports for the organisation's courses and cohorts | Any learner-level data |

**Staff:** a new **Learning Reviewer** role (`learning.review`) reviews courses; a reviewer never reviews a course
from their own organisation or one they helped write (X5). Moderation uses `learning.moderate` (X24).

### 4.3 Courses

- **Structure (X7):** course → modules → lessons → items. Item kinds: **text**, **file** (PDF or image through the
  Documents module), **video link**, **external link**, **quiz**. Each item can be required or optional; everything can
  be reordered.
- **Video (X8):** links only, from an **allow-list of hosts** (for example YouTube in its privacy-enhanced mode and
  Vimeo), each with a **required text summary** so the lesson works on a slow connection and for screen readers. No
  video uploads in M8. Embedding needs a frame policy for those hosts; until the Content-Security-Policy work is done,
  videos open on the host's site rather than inside YTP. **[Legal]** embedded players may set third-party cookies.
- **Files (X8, X9):** through the Documents module, ClamAV-scanned, 5 MB each; each file is **view in browser** or
  **downloadable**, labelled honestly ("view only" cannot stop copying).
- **Rights (X10):** on submission the provider confirms they own the material or have permission, and names
  third-party material. **[Legal]** the copyright complaint and removal wording (open since M7.9a T9).
- **Course page fields:** title, summary, objectives, image, provider, instructors, category, level, language,
  estimated hours, prerequisites, structure, completion rules, what is issued (certificate, record or nothing), access
  (open, invitation or cohort).

### 4.4 Review, publishing and versions

- **Lifecycle (X11):** draft → submitted → in review → changes requested or rejected (with reasons) → approved →
  published; published courses can be unpublished (no new enrolments) or suspended (moderation).
- **Versions:** a published version is **immutable**. Any change makes a new draft version that is reviewed again.
  **Learners stay on the version they enrolled in** until they finish; new enrolments get the latest. Certificates
  name the version.

### 4.5 Enrolment, learning and progress

- **Access (X12):** every M8 course is **free to the learner**. Access types: **open**, **invitation** and **cohort**
  (an organisation's group, possibly sponsored). Each enrolment records its source (open, invitation, cohort,
  sponsored) and, if sponsored, its partner agreement. No paid enrolment.
- **Rules (X13):** one active enrolment per course and learner (database-enforced); withdraw at any time; a cohort may
  set an access end date.
- **Completion (X14):** only from **server-recorded item completions**: text, file, video and link items by the
  learner marking them done (labelled as self-marked); quizzes by passing. Opening a page, a video or a download never
  completes anything; time spent is never used. Progress = required items done ÷ required items (equal weight).
  Repeated or simultaneous requests record one completion.

### 4.6 Quizzes (M8.7)

- **Basic quizzes (X15):** single-choice, multiple-choice and true or false questions; pass mark and attempt limit
  set per quiz; questions and options shuffled; **answer keys never sent to the browser**; marking on the server;
  every attempt kept. Short answers with manual marking are later.

### 4.7 Certificates and verification

- **What is issued (X16):**
  - **Certificate of completion:** only for courses with a **final quiz** that the learner passed, plus all required
    items.
  - **Record of completion:** for courses without a final quiz (all required items done). It is not called a
    certificate.
  - Both carry a fixed statement that they are **not an accreditation, licence or recognised qualification**.
- **Contents (X17):** holder's name (confirmed by the learner before the first issue), course and version, provider,
  "Issued through Youth Talent Portal", issue date, reference, QR code and verification link. PDF through dompdf.
- **Verification (X18):** a public page reached by an **unguessable reference** or QR code, rate-limited. It shows only
  holder name, course, provider, issue date and status (valid, revoked, replaced). If the holder deletes their
  account, it shows that the record is no longer available, without a name.
- **Revocation and reissue (X19):** by learning administrators with a reason; audited; the holder is told and may
  appeal once; a corrected reissue gets a new reference and the old one shows "replaced".
- **Integrity:** each certificate is tied to the learner, course version, completion record and provider, and cannot
  be changed after issue (database guard).
- **Talent profile (X20):** the learner may add a YTP-issued certificate to their profile's certifications, shown as
  "Issued through YTP, verifiable" with the link. This needs D-051 (certifications are always self-declared) changed for
  this source only.

### 4.8 Cohorts and sponsored learning (M8.9)

- **Cohorts (X21):** an organisation's learning manager creates a cohort of its own courses, with places and dates,
  and invites learners by email or a cohort link. Learners accept or decline; declining is never shown to the
  organisation as a reason (founding principles §6.3).
- **Sponsored:** a cohort can be linked to an M5a partner agreement, so a sponsor's support is recorded and its places
  counted.
- **Who sees what (X22):** instructors and cohort managers see learners' **first names and progress** for their own
  courses and cohorts only (learners are told at enrolment); never emails, profiles or other YTP records. **Sponsors
  and reporters see counts only** (enrolled, started, completed, certificates). Small numbers are suppressed (for
  example "fewer than 5") until the §6.8 minimum group size is decided; YTP has **no suppression rule yet** (the M7.7b
  programme dashboard shows exact counts), so M8 introduces one, and the owner decides whether M7.7b adopts it too.
- **Verified completions (X27):** completions and certificates in a sponsored cohort count as verified results for its
  partner agreement (revenue plan W3), as counts.

### 4.9 Notices, administration and moderation (M8.10)

- **Notices (X23):** enrolment, cohort invitation, new version available, access ending, quiz result, completion,
  certificate issued or revoked, course withdrawn; through `OpportunityNotice` with a `learning` preference group; no
  notice per small action.
- **Staff dashboard:** courses by state, waiting reviews, enrolments, completions, certificates, reports, providers.
- **Moderation (X24):** reports on courses, items and providers; actions (hide an item, unpublish or suspend a course,
  suspend a provider) with a reason the provider sees; one appeal to a different moderator; copyright complaints use
  the same path once the legal wording exists.

### 4.10 Records, deletion and providers leaving

- **Data download and deletion (X25):** the download includes enrolments, progress, quiz attempts and certificates.
  Deleting an account removes learner records; certificates become tombstones (X18).
- **A provider leaving (X26):** its courses take no new enrolments; enrolled learners keep access for **90 days**, then
  keep a read-only record; issued certificates stay valid (founding principles §3.15).

### 4.11 Where it lives (X29)

- **Learners:** `/app/learning` for any signed-in account (like `/app/mentorship`), linked from the Talent workspace
  in place of the "Coming soon" page; the public catalogue at `/learning`.
- **Organisations:** a Learning tab on the organisation pages (like Mentorship).
- **Trainers:** the existing Partner workspace.
- **Staff:** the admin workspace (review, moderation, categories, dashboard).
- **Verification:** a public `/certificates/verify` page.

## 5. Roles and permissions (proposed; settled in M8.1)

| Who | Learn | Create | Review | Cohorts | Learner data | Reports |
|---|---|---|---|---|---|---|
| Any signed-in account | Yes | No | No | Join if invited | Own only | Own |
| Training Partner (individual) | Yes | Own courses | No | No | First names and progress, own courses | Own courses, counts |
| Organisation learning manager | Yes | Organisation's courses | No | Organisation's | As instructor where assigned | Counts |
| Instructor (key) | Yes | No | No | No | First names and progress, assigned courses | No |
| Learning reporter (key) | Yes | No | No | No | None | Counts |
| Sponsor (partner agreement) | No access as sponsor | No | No | No | None | Counts, through staff |
| Learning Reviewer (staff) | Yes | No | Not own organisation's | No | None | No |
| Learning moderator (staff) | Yes | No | No | No | Only what a report needs | No |

## 6. Decisions for the product owner (recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **X1** | Who may learn | Any signed-in account; no talent profile or discoverability; no adult declaration | Youth only |
| **X2** | Public catalogue | Yes: course pages browsable without signing in; content needs an account | Signed-in only |
| **X3** | Who provides courses (settles founding principles §6.11) | Verified organisations with a learning mode, and individual trainers through the Training Partner role; Miotech as an ordinary provider | Organisations only (Training Partner becomes an organisation type) |
| **X4** | Organisation learning keys | Learning manager, instructor, learning reporter; none implied by membership | Reuse owner and recruiter roles |
| **X5** | Who reviews courses | A new Learning Reviewer staff role; never their own organisation's or their own course | YTP Administrators |
| **X6** | Provider approval | Organisations: verified, then a learning request approved by staff. Trainers: the reviewed role request. Every course still reviewed | Automatic for verified organisations |
| **X7** | Course structure | Course → modules → lessons → items (text, file, video link, external link, quiz) | Flat lessons |
| **X8** | Video and files | Video by allow-listed links with a required text summary, opening on the host until the frame policy is done; files through Documents, 5 MB | Video uploads |
| **X9** | Downloads | Per file: view in browser or downloadable, labelled honestly | Always downloadable |
| **X10** | Rights | Declaration on submission; copyright wording waits for legal advice | No declaration |
| **X11** | Versions | Immutable published versions; every change reviewed; learners stay on their version | Edit in place |
| **X12** | Access and price | All M8 courses free; open, invitation or cohort access; enrolment records its source | Paid courses in M8 |
| **X13** | Enrolment rules | One active enrolment per course; withdraw any time; optional cohort end date | No limits |
| **X14** | Completion | Server-recorded item completions only; self-marked items labelled; no time-based completion | Time spent counts |
| **X15** | Quizzes | Basic auto-marked quizzes in M8; short answers later | No quizzes / full assessment engine |
| **X16** | What is issued | Certificate of completion only with a passed final quiz; otherwise a record of completion; never presented as accreditation | Certificates for every course |
| **X17** | Certificate contents | Name confirmed by the learner; course and version; provider; "Issued through YTP"; reference and QR; dompdf | Provider-designed certificates |
| **X18** | Verification | Public, by unguessable reference, minimal fields, rate-limited; deleted accounts show no name | Signed-in employers only |
| **X19** | Revocation | Learning administrators with a reason; holder told; one appeal; reissue gets a new reference | No revocation |
| **X20** | Talent profile link | Learner may add a YTP certificate as a verifiable certification; changes D-051 for this source only | Keep profiles self-declared only |
| **X21** | Cohorts | Organisation cohorts with places, dates and invitations; can link to a partner agreement | No cohorts in M8 |
| **X22** | Learner data for providers | First names and progress for own courses or cohorts; sponsors and reporters counts only, with small numbers suppressed (for example "fewer than 5") until §6.8 is decided | Full names and emails |
| **X23** | Notices | `learning` group through `OpportunityNotice`, with email preferences | A separate notice system |
| **X24** | Moderation | Own reports, actions and appeals, following M7.9a | Reuse M7 tables |
| **X25** | Deletion | Download includes learning records; deletion removes them; certificates become tombstones | Keep learner records |
| **X26** | Provider leaving | No new enrolments; 90 days' access; then read-only record; certificates stay valid | Immediate loss of access |
| **X27** | Verified completions | Cohort completions count as verified results for partner agreements (counts) | Not counted |
| **X28** | M7 modules | Stay separate; no conversion into courses | Merge with courses |
| **X29** | Where it lives | `/app/learning` for learners, `/learning` public, organisation Learning tab, Partner workspace for trainers, admin for staff | Inside the Talent workspace only |
| **X30** | Commercial | M8.12 is a design document only, gated by M4/M5b and the owner's approval | Build paid access now |

## 7. Tests (M8.11, plus each stage's own)

- **Permissions:** route-table security suite like `M7SecurityTest` (signed-out 401; outsiders 403 or 404; no private
  text); learners cannot edit; trainers only their courses; reviewers never their own organisation's; organisations
  never other organisations' learners; keys never implied by membership.
- **Content:** invalid, malicious and oversized files; unauthorised and expired downloads; hosts outside the video
  allow-list refused; no script injection in text lessons; view-only files not offered for download.
- **Learning:** duplicate and simultaneous enrolments; completion only from required items; repeated and simultaneous
  completion requests; version pinning after a new version; withdrawal; cohort end dates.
- **Quizzes:** no answer keys in any response; attempt limits under concurrency; pass marks; shuffling.
- **Certificates:** only eligible learners; one certificate per completion under concurrency; tied to the version;
  verification for valid, revoked, replaced and deleted-holder cases; no extra data on the public page; rate limits;
  records cannot be altered.
- **Privacy:** sponsors and reporters see counts only with small numbers suppressed; instructors see first names and
  progress only; learning never changes talent discoverability; the data download and deletion.
- **Accessibility and devices:** axe, 44 px targets and no sideways scrolling at 390 px on every learner, provider and
  staff screen; text summaries for every video.
- **Regression:** full API, web unit, lint, typecheck, build, and browser groups G1 to G7 plus a new **G8 Learning**,
  one at a time.

## 8. Size

The brief estimates **20 weeks (18 to 24)** for three part-time contributors (10 to 20 hours each a week). M8 reuses
a lot: files and scanning, organisation keys, notices, entitlements and partner agreements, PDF generation,
moderation, and the M7.6b module and progress patterns. It is **re-estimated after M8.1**, as M7 was. Commercial
integration (M8.12) is outside this estimate.

## 9. Acceptance (M8 is accepted only when)

1. The Learning Centre, the public catalogue, search, categories and filters work.
2. Approved organisations and trainers create courses with modules, lessons, items and resources.
3. Submission, review, publishing and versions work; nobody approves their own courses.
4. Files and links are secure; unauthorised users cannot reach restricted content.
5. Learners enrol, learn and see accurate progress; completion is decided by the server.
6. Quizzes are secure and correctly marked.
7. Certificates and records are issued only to eligible learners; PDFs, public verification, revocation and audit work.
8. Cohorts and sponsored learning work, with counts-only reporting.
9. Notices, administration and moderation work.
10. Privacy, permission, security, accessibility and regression tests pass.
11. Documentation is complete and the product owner's acceptance is recorded.

## 10. Gate

Plan approved → M8.1 design approved → each stage planned, built with tests, accepted → API, web and browser suites
green → committed without trailers → report. Migrations (numbered `8001xx` onwards) reach `ytp` only after the D-085
gates.

## 11. Open questions

**For legal or data-protection advice:** the copyright complaint and removal process (with M7.9a T9); certificate and
record wording, and the "not an accreditation" statement; the lawful basis for sharing learners' first names and
progress with providers and counts with sponsors; retention of learning records, quiz attempts and certificates;
provider terms (content licences, withdrawal); third-party cookies in embedded video; the minors policy (D-035).

**Technical, for M8.1:** the frame policy for allow-listed video hosts with the deferred Content-Security-Policy; how a
QR code is generated without a new dependency (or which one); reusing the M7.6 document paths for course files; the
small-number suppression rule (new in M8; whether M7.7b adopts it); whether course search needs PostgreSQL full-text search; the G8 browser
group and its memory use on the development machine.

## 12. Next steps

1. Approved by the product owner with X1 to X30 as recommended (D-210, 2026-12-14).
2. Once approved, it is recorded in `DECISIONS_LOG.md` and M8.1 (the detailed design, read-only until approved)
   begins.
