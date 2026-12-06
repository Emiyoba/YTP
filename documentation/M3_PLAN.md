# M3 Technical Plan: Jobs and Internships

**Status:** Accepted (D-102, 2026-12-03) with the recommended options D1 to D7, and D8 replaced (below).
Each stage is built from this plan, fully tested and committed, then accepted by the product owner
before the next starts (owner's choice, 2026-12-03).
**Owner:** Miotech IT Solutions (D-083). Visible names follow D-101 ("YTP", "Powered by Miotech").
**Source:** the roadmap's M3 scope (`DEVELOPMENT_ROADMAP.md`: employer organisations, verification,
postings, applications and moderation), expanded from the product owner's eight work packages
(2026-12-03). It was checked against the accepted decisions before writing.

## 0. Purpose and fixed rules

**Purpose.** Verified employers publish jobs and internships, receive applications and manage
recruitment. Young people discover opportunities and apply with their profile and CVs. Employer
discovery of talent happens only where the young person has consented.

**Rules already accepted. This plan keeps them and does not reopen them:**

| Rule | Source |
|---|---|
| Applying never requires verification of the young person, or a catalogue match for their skills | D-062, D-068 |
| Employer views say that profile information is self-declared, and employers make their own assessment | D-068 |
| Any verification of young people is optional and separate (not part of M3) | D-051, D-068 |
| Requests for evidence or references go through the young person, who decides what to share | D-068 |
| Profiles are private by default. Employer discovery needs explicit, recorded, withdrawable consent. Profile visibility never exposes CVs or documents | D-040, M2_PLAN §5 |
| Content shown to anyone other than the owner goes through `TalentContentVisibility::visibleToOthers()` (moderated wording stays hidden) | D-077, M2_PLAN §1c |
| Employer is a requestable role, granted only after approval (role requests) | D-030 |
| Least privilege; staff roles assigned only by a super administrator; append-only audit | D-021, D-027, D-034 |
| Moderation is proportionate (report, review, remove, appeal), not pre-approval of content | D-068 (M10 guidance) |
| No new infrastructure: Next.js, Laravel, PostgreSQL, Redis, MinIO, ClamAV | D-090 |

**Four points checked against the records.**

1. **Two separate approvals.** Approving a person's Employer role request (D-030, M1) is not the
   same as verifying an organisation. M3 keeps both, and the screens name them differently: role
   approval admits a person to the Employer workspace; organisation verification is what lets an
   organisation publish.
2. **"Verification Officer" is already taken.** It is the M2 registry role, which can open young
   people's documents (D-089). Organisation verification therefore uses its own permission,
   `organisations.verify`, and never grants registry access. **Owner's decision (2026-12-03):** the
   **YTP Staff** role verifies organisations and approves Employer role requests. YTP Administrator
   and Super Administrator can do both too. No separate Organisation Reviewer role is created.
3. **Organisation owner and recruiter are not platform roles.** They are memberships of one
   organisation. A person can be owner in one organisation and recruiter in another. Platform
   roles (RBAC) stay coarse: who may open the Employer workspace.
4. **The consent text must be updated before employer discovery.** The current employer-discovery
   consent says "employers that IAZ has verified" (D-101 item 4). Talent discovery (stage M3.7)
   cannot start until a new consent version, with a new policy version and text hash, is approved.
   People who agreed to the old version are asked again; old consents do not carry over.

## 1. Stages (each planned in detail, accepted, built, tested and committed in checkpoints)

The stages follow the product owner's eight work packages. Talent discovery is moved after
moderation, because it is the most sensitive stage and depends on the new consent version.

| Stage | Content | Depends on |
|---|---|---|
| M3.1 | Organisations and membership | — |
| M3.2 | Organisation verification | M3.1 |
| M3.3 | Job and internship postings | M3.2 |
| M3.4 | Opportunity discovery (browse, search, filters) | M3.3 |
| M3.5 | Applications and the recruitment workflow | M3.4 |
| M3.6 | Reporting and moderation | M3.3 |
| M3.7 | Employer talent discovery (consented profiles only) | M3.5, new consent version |
| M3.8 | Notifications, security, accessibility, full regression and documentation | all |

### M3.1 Organisations and membership
- **Data.** Tables `organisations` (name, type, description, industry, province, town, website,
  contact email and phone, logo, status) and `organisation_members` (user, role `owner` or
  `recruiter`, invited by, joined at).
- **Who can create an organisation.** A user with the Employer role (approved under D-030) creates
  one and becomes its owner.
- **Membership.**
  - Owners invite colleagues by email. The invitee accepts after signing in, and must hold, or
    request, the Employer role.
  - Owners can change members' roles and remove members.
  - There is always at least one owner (database guard). Nobody can remove the last owner.
- **Limits.**
  - Proposed: 3 organisations per user, 25 members per organisation.
  - The logo is a PNG or JPG, scanned like documents (Stage 6 pipeline, purpose `organisation_logo`).
- **Audit:** `organisation.created`, `.updated`, `.member_invited`, `.member_joined`,
  `.member_role_changed` and `.member_removed`. Field names only, never values.

> **Implementation (2026-12-03):** M3.1 is built and committed (`4680626`). How it implements this
> subsection, and where it is more specific (for example, invitations accepted by the signed-in
> address with no emailed token, and ownership handed on at account deletion), is recorded in D-103
> (accepted 2026-12-03). Migration 900100 is applied to `ytp_test`, `ytp_e2e` and, with approval (D-085), `ytp`.

### M3.2 Organisation verification
- **Status model:** `unverified`, then `pending`, then one of `verified`, `changes_requested` or
  `rejected`. A verified organisation can later become `expired` (after 12 months, proposed) or
  `suspended` (moderation, §M3.6). Every change is recorded with the reviewer, time, reason and
  decision. Rejected and expired organisations can apply again.
- **Evidence by organisation type** (the checklist needs product-owner approval, item D1 in §4):

  | Type | Proposed evidence |
  |---|---|
  | Registered company | PACRA certificate of incorporation or registration, and a ZRA TPIN |
  | NGO or association | NGO Registration Board certificate, or Registrar of Societies certificate |
  | Government or statutory body | Official letter on letterhead from an authorised officer |
  | School, college or university | Registration with the relevant authority (for example HEA or TEVETA) or ministry letter |
  | Informal or small business | Council trading licence or ZRA TPIN, plus a reference |

  Each type also needs the representative's name and position, and a declaration that they are
  authorised to act for the organisation.
- **Evidence files** reuse the Stage 6 pipeline: private storage, ClamAV, quotas and signed
  session-bound links (purpose `organisation_evidence`). Only reviewers and the organisation's
  owners can open them, and every opening by a reviewer is logged.
- **Reviewers.**
  - Holders of the new permission `organisations.verify`: **YTP Staff**, YTP Administrator and
    Super Administrator (owner's decision, 2026-12-03).
  - The permission gives no access to the talent registry or young people's documents.
  - When a reviewer approves an Employer role request, the screen shows the person's organisations
    and their verification status.
  - A reviewer cannot decide on an organisation they belong to (conflict-of-interest guard).
- **Shown publicly:** "Verified organisation" with the date, or nothing. The wording never implies
  that YTP vouches for individual postings.

> **Implementation (2026-12-03):** M3.2 is built. How it implements this subsection, and where it is
> more specific (for example, the name, type and evidence fixed while under review or verified, a
> reason required for every decision, and decisions naming the request they apply to), is recorded
> in D-104 (accepted 2026-12-03). Migration 900200 is applied to `ytp_test`, `ytp_e2e` and, with approval (D-085), `ytp`.

### M3.3 Job and internship postings
- **Who can post.**
  - Members of a **verified** organisation create postings (recommended: item D2).
  - Unverified organisations can prepare drafts but cannot publish them.
- **Fields.**
  - **Common:**
    - title;
    - type (job or internship);
    - description;
    - responsibilities;
    - requirements;
    - qualifications (optional, education level);
    - skills (catalogue skills and custom wording);
    - experience level (entry, junior, mid, senior);
    - location (province and town, or remote);
    - work arrangement (on-site, hybrid, remote);
    - employment type (full-time, part-time, contract, temporary);
    - number of openings;
    - opening and closing dates;
    - application questions (up to 5 short questions, optional).
  - **Compensation:** optional amount or range in ZMW, with the period (hour, month or year).
  - **Internship extra fields:**
    - duration in weeks;
    - paid or unpaid, which must be declared (item D3), with the stipend if paid;
    - supervision (supervisor role);
    - learning objectives;
    - whether it counts as an attachment for study purposes.
- **Lifecycle.**
  - Statuses: draft, then published, then closed (automatically at the closing date, or by hand),
    then archived. A posting can also be removed by moderation.
  - After publication, the core terms (type, pay, location, closing date earlier than now) cannot
    be changed silently. A change of terms is recorded, and applicants are told.
  - No applications are accepted after the closing date (API check and database check).
- **Text safety:** all free text is plain text (no HTML), with length limits, and is escaped on
  display. Links are https only and never fetched by the server.

> **Implementation (2026-12-03):** M3.3 is built. How it implements this subsection, and where it is
> more specific (for example, closing dates at the end of the day in Lusaka and at most 180 days
> ahead, recruiters managing only their own postings, and the recorded no-fees confirmation), is
> recorded in D-105 (accepted 2026-12-03). Migration 900300 is applied to `ytp_test`, `ytp_e2e` and, with approval (D-085), `ytp`.

### M3.4 Opportunity discovery
- **Public browsing (item D4):** published opportunities and verified organisations' pages can be
  seen without signing in. Applying requires signing in as a young person.
- **Search and filters.**
  - PostgreSQL full-text search over title, description and skills (no new search service).
  - Filters: type, province or remote, work arrangement, experience level, industry, paid or
    unpaid, and closing soon.
  - Results are paginated, with empty states that explain what to try instead.
- **Listings show:** organisation, verification status, closing date and status. Closed postings
  stay viewable for 30 days, marked closed, and then drop out of search.
- **Saved opportunities:** a young person can bookmark postings (private to them).
- **Privacy:** search never touches young people's profiles.

> **Implementation (2026-12-03):** M3.4 is built. How it implements this subsection, and where it is
> more specific (for example, the 30 days counted from closing, the paid and unpaid filter rules, and
> the postings guard updated for the generated search column), is recorded in D-106 (accepted).
> Migration 900400 is applied to `ytp_test`, `ytp_e2e` and, with approval (D-085), `ytp`.

### M3.5 Applications and the recruitment workflow
- **Applying.**
  - The young person chooses one of their **saved CV versions**, or uploads a CV through the
    Stage 7 pipeline.
  - Optionally they add up to 5 clean supporting documents, a cover note (up to 3,000 characters)
    and answers to the posting's questions.
  - A review screen shows exactly what the employer will receive, before sending.
- **What is kept.**
  - The application keeps a fixed copy of everything sent: the CV version (already immutable), the
    document ids, the cover note, the answers, and a snapshot of the profile fields shown
    (self-declared label included).
  - Later profile edits do not change a sent application.
  - Documents are shared only through the application. This is the per-document sharing consent
    M2 deferred to M3 (M2_PLAN §5): attaching a document to an application is the young person's
    consent to share that document with that organisation.
- **Rules.**
  - One application per person per posting (database unique).
  - The applicant can withdraw at any time before a final decision.
  - The employer cannot change the application's content.
- **Statuses:** submitted, then under review, then shortlisted, then one of selected or
  unsuccessful. Withdrawn is set by the applicant only. Each change is recorded with who made it
  and when, and the applicant sees the status.
- **Employer side.**
  - Only members of the posting's organisation can see its applications.
  - Recruiters manage applications for postings they created or were assigned to; owners manage
    all of them.
  - CVs and documents open through 5-minute signed, session-bound links, and each opening is
    logged and visible to the applicant ("Viewed by Acme Ltd, 3 December").
  - Recruiters can keep internal notes on an application. The applicant does not see them, and
    they are deleted with the application.
- **Retention (item D5):** recommended to anonymise applications 12 months after the posting
  closes, unless the applicant was selected.

> **Implementation (2026-12-03):** M3.5 is built. How it implements this subsection, and where it is
> more specific (for example, builder CVs copied into the application, sent files kept until the
> withdrawn application is deleted or anonymised, and recruiters handling the postings they
> created), is recorded in D-107 (accepted). Migration 900500 is applied to `ytp_test`, `ytp_e2e`
> and, with approval (D-085), `ytp`.

### M3.6 Reporting and moderation
- **Reporting.** Any signed-in user can report a posting or organisation (fraud, misleading,
  discriminatory, unpaid work presented as paid, other). Reports are rate-limited, and the reporter
  stays anonymous to the employer.
- **Moderation.**
  - A queue for holders of the new permission `opportunities.moderate`. Proposed holders: YTP
    Administrator and Super Administrator.
  - Possible actions: dismiss, hide the posting, remove the posting, suspend the organisation
    (which hides all its postings and stops new applications).
  - Each action needs a reason, is audited, and is sent to the organisation with a way to ask for
    a review (appeal), which is decided by a different person.
- **Proportionate, not pre-approval** (D-068): verified organisations' postings go live
  immediately. Moderation acts on reports and on automatic flags: a posting asking applicants for
  money, or contact details in the title.

> **Implementation (2026-12-04):** M3.6 is built. How it implements this subsection, and where it is
> more specific (for example, suspension kept separate from verification, automatic flags as open
> reports, and the "YTP notices" page), is recorded in D-110 (proposed). Migration 900600 is applied
> to `ytp_test`, `ytp_e2e` and `ytp` (2026-12-04).

### M3.7 Employer talent discovery (consented profiles only)
- **Precondition:** the new employer-discovery consent version is approved and live (§0 point 4).
- **Who can search:** members of **verified** organisations only.
- **Who can be found:** young people whose profile is `discoverable` **and** who have a current
  consent record for the new version. Withdrawal removes them from results immediately.
- **What employers see.**
  - The same filtered content as other third parties (`visibleToOthers()`), labelled
    "Self-declared. Employers make their own assessment."
  - Never shown: email, phone, CVs, documents, referees or consent records.
  - The search matches catalogue skills and custom wording, province, availability and
    education level.
- **Contact goes through the young person.** An employer can **invite the young person to apply**
  to one of its published postings. The young person sees the invitation and decides. Nothing is
  shared until they apply. Invitations are limited (proposed: 20 a day per organisation) and can
  be reported.
- **Transparency.** Each time an employer opens a profile, it is recorded and shown to the young
  person ("Acme Ltd viewed your profile on …"), as for registry access (D-091). The
  organisation's name is shown, never the recruiter's.

> **Implementation (2026-12-04):** M3.7 is built. How it implements this subsection, and where it is
> more specific (consent version 2, fail-closed search on restricted wording, recruiters inviting
> only to their own postings, reported invitations in the M3.6 queue), is recorded in D-112
> (proposed). Migration 900700 is applied to `ytp_test`, `ytp_e2e` and `ytp` (2026-12-04). The version 2 consent text is flagged for
> the product owner's review.

### M3.8 Notifications, security and completion
- **Email notifications** (through the existing mail setup):
  - application received (to the applicant) and new application (to the organisation, as a
    digest);
  - application status changed;
  - invitation to apply;
  - verification decision;
  - posting closing soon or closed;
  - moderation action.
- **In-app:** a simple notification list in each workspace. Recommended over a separate
  notification centre (item D6).
- **Scheduler:** closes postings at their closing date; expires verifications; anonymises
  applications under the retention rule; sends reminders.
- **Tests.**
  - An ownership suite: another organisation's postings, applications or members return 404.
  - Permission tests for every new route.
  - Concurrency tests: duplicate applications, the last-owner guard, applying at closing time.
  - Browser journeys with axe and 44 px touch targets at 390 px.
  - A full regression of M1 and M2.
- **Documentation:** a new `EMPLOYER_OPERATIONS.md` covering the verification checklist,
  moderation and reports. ARCHITECTURE and the decision log are updated at each stage.

> **Implementation (2026-12-06):** M3.8 is built. How it implements this subsection, and where it is
> more specific (one notice type by email and in a per-workspace list, a daily 07:00 round with
> once-only reminders, approval notes kept internal, the Notifications panel replacing the
> overview's "Application activity" placeholder, and the route-table-driven security suite), is
> recorded in D-113 (proposed). Migration 900800 (the `notifications` table) is applied to `ytp_test`,
> `ytp_e2e` and `ytp` (2026-12-07).

## 2. Roles and permissions (proposed)

| Who | How they get it | Can |
|---|---|---|
| Young person (Youth) | Registration | Browse, save, apply, withdraw; see invitations and who viewed their profile; manage consent |
| Employer (platform role) | Role request approved (D-030) | Open the Employer workspace; create an organisation; accept invitations |
| Organisation owner (membership) | Creates the organisation, or promoted by an owner | Manage the organisation, members, verification and all postings and applications |
| Recruiter (membership) | Invited by an owner | Create postings; manage applications for their postings |
| YTP Staff, YTP Administrator, Super Administrator | Existing staff roles (owner's decision, D-102) | `organisations.verify`: review evidence and decide verification. `role_requests.review`: approve Employer and other role requests (newly added to YTP Staff) |
| Opportunity moderation | `opportunities.moderate` (YTP Administrator, Super Administrator) | Review reports, hide or remove postings, suspend organisations |
| Super Administrator | Existing | Assign staff roles; exceptional actions |

New permissions: `organisations.verify`, `opportunities.moderate`. Organisation membership is checked
by policies (`OrganisationPolicy`, `PostingPolicy`, `ApplicationPolicy`), not by RBAC.

## 3. Technical outline
- **Module:** `app/Modules/Opportunities`, containing Organisations, Verification, Postings,
  Applications and Moderation.
- **Data:** about 10 tables, created by migrations in the `9xxxxx` series. Database guards follow
  the M2 pattern: CHECK constraints and triggers for status transitions, the last owner, the
  closing date, one application per posting, and immutable sent applications.
- **API:** `api/v1/employer/*` for organisation members; `api/v1/opportunities/*` for public
  browsing; `api/v1/me/applications` for young people; `api/v1/admin/organisations/*` and
  `admin/opportunity-reports/*` for staff. Route names and payloads are fixed in each stage plan.
- **Web:**
  - Employer workspace: organisation, members, verification, postings, applicants, talent search.
  - Talent workspace: Opportunities and My applications. The "Coming soon" Jobs item becomes
    real.
  - Public pages: opportunity and organisation pages.
  - Staff screens: verification queue and reports queue.
- **Security:**
  - Per-route rate limits.
  - Plain text only.
  - Signed, session-bound file links, with every view by an employer or reviewer logged.
  - No employer access to anything outside its own organisation.
  - Third-party filtering on every profile view.
- **Data handling (Data Protection Act No. 3 of 2021):** employers receive personal data only
  through applications and consented discovery. A legal review of the employer terms and of the
  roles of the parties under the Act is recommended before launch.

## 4. Decisions needed before stage plans (recommended option first)

| # | Decision | Recommendation |
|---|---|---|
| D1 | Evidence checklist per organisation type | The table in M3.2; reviewed by the product owner (and ideally a lawyer) |
| D2 | Must an organisation be verified to publish? | Yes. Unverified organisations can only prepare drafts. This protects young people from fake postings |
| D3 | Unpaid internships | Allowed, but "paid or unpaid" must be declared and shown prominently; postings asking applicants for money are banned |
| D4 | Public browsing without sign-in | Yes for postings and verified organisations; applying needs sign-in |
| D5 | Application retention | Anonymise 12 months after the posting closes (unless selected); applicants can delete a withdrawn application at once |
| D6 | Notifications | Email plus a simple in-app list; no separate notification centre in M3 |
| D7 | New consent wording for employer discovery | Draft a new version naming "verified employers on YTP"; existing consents are not carried over |
| D8 | Who verifies organisations and approves Employer role requests | **Decided:** YTP Staff, YTP Administrator and Super Administrator (permissions `organisations.verify` and `role_requests.review`); the M2 Verification Officer role is not reused |

## 5. Gate for every stage
The same gate as M2:
- every M0, M1 and M2 suite still passes, along with Pint, lint and typecheck;
- browser tests run on `ytp_e2e` only, with approval naming the migrations;
- no migration reaches `ytp` without the staged approval (D-085);
- documentation is updated, a stage report is given, and the product owner accepts before the next
  stage starts.
