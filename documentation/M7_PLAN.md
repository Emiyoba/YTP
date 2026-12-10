# M7 Plan: Mentorship

**Version:** v1.1 (2026-12-09). v1.0 was drafted from the product owner's brief "YTP M7 — Mentorship, Revised
Complete Implementation Plan v2.0" (2026-12-09) and fitted to what YTP already has and to accepted decisions.
v1.1 adds, at the product owner's request, shared milestones that the mentee confirms (§4.16), mentorship
monitoring (§4.17) and interactive mentorship tools (§4.15), with decisions H23 to H30.
**Status:** Approved as the baseline by the product owner on 2026-12-10, with all thirty decisions in §6
(D-145). Each stage is then planned in detail, accepted, built, tested and committed under the usual rules. Migrations reach `ytp`
only through the D-085 gates (inspection, backup approval, an approval naming the files).
**Owner:** Miotech IT Solutions (D-083). YTP remains independently operable by Miotech.
**Roadmap scope (unchanged):** M7 — Mentorship: mentor profiles, requests and sessions (PROJECT_CONTEXT adds
goals). M7 was brought forward ahead of the deferred M6 (D-144). M7.0 to M7.11 below are implementation
stages of that milestone, not new roadmap milestones. The brief's additions (organisations, programmes,
materials and modules) are treated as parts of mentorship within the boundaries in §2.

**Status labels:**

| Label | Meaning |
|---|---|
| **[Accepted rule]** | An existing YTP decision; kept, not reopened |
| **[Recommended]** | Proposed here; awaiting the product owner's approval; not a decision |
| **[Open]** | No recommendation yet; must be decided before the stage that needs it is accepted |
| **[Legal]** | Needs legal or data-protection advice |

## 0. Purpose and fixed rules

**Purpose.** Accessible, structured, online mentorship: individuals and organisations offer mentorship;
people seek it whatever their employment status (student, graduate, employed, entrepreneur, freelancer,
career changer); relationships, online sessions, shared materials and progress are recorded; safeguarding,
reporting and accountability are built in. M7 involves no payments and does not depend on M6.

**Product principles (from the brief):** low barriers; existing YTP identity reused; voluntary; individuals
and organisations; online only; secure materials; mentors control availability and capacity; mentees control
participation and personal information; permission-based organisational access; no compulsory IAZ programme
participation or IAZ approval; no paid mentorship; no unnecessary sensitive data; safeguarding built in.

**[Accepted rule] Rules this plan keeps:**

| Rule | Source |
|---|---|
| Essential youth services are free, including core mentorship | PROJECT_CONTEXT, M4 plan §0 |
| Employer, Mentor and Training Partner roles come from a role request approved by an administrator (today the YTP Administrator); a pending request grants nothing | D-030 (category C in the founding principles: governance assumptions may be redesigned only by a separate decision) |
| Staff roles assigned only by authorised administrators; least privilege | D-021, D-034 |
| No NRC, date of birth or gender without an approved requirement; the age range and minor-consent policy are open | D-035 |
| Partner access to participants' data needs the founding principles §6 controls (written agreement, programme links the participant accepts, participant-chosen scopes, five server-side conditions, multi-factor authentication before personal data, disclosure-controlled reports) and belongs to the separate, unscheduled "Partner Workspaces and Programme Reporting" milestone | Founding principles §6, §13.1, §14 items 3–4 |
| The Training Partner role and workspace stay unchanged until that partner milestone decides its future | Founding principles §6.11 |
| Third parties see a talent profile only through the visibility filter (no restricted entries, private documents or other organisations' links) | D-077 |
| Private files in MinIO, ClamAV-checked, short-lived signed URLs | M2 (D-041, D-090) |
| Append-only audit log | D-027 |
| New personal data goes in the data download; account deletion says what happens to it | D-113 item 9, M4 F13 |
| Limits go through the entitlements service | D-139 |
| No new infrastructure (Next.js, Laravel, PostgreSQL, Redis, MinIO, ClamAV) | D-090 |
| Historical IAZ labels and identifiers are kept; no new IAZ ownership, branding or control | D-083, founding principles §13.2 |

## 1. Readiness inspection (M7.0, done 2026-12-09, read-only)

- **Mentor role:** exists (`mentor`, rank 10, workspace "mentor", permission `workspace.mentor.access` only),
  requestable, not self-registrable (D-030). The mentor workspace is a placeholder page. Nothing else about
  mentorship exists.
- **Training Partner role:** exists (`training_partner`, workspace "partner"), requestable; placeholder page.
- **Accounts:** one identity and sign-in; Youth and Client are self-registrable; a person can hold several
  roles. No age, date of birth or **time zone** is stored. There is **no multi-factor sign-in**.
- **Organisations (M3):** members with roles **owner** and **recruiter**; invitations, verification,
  suspension; joining needs the Employer role; account deletion hands ownership on. Organisation-linked files
  already exist (M3.2 verification evidence, logos).
- **Documents (M2):** each document belongs to a user and has a purpose; ClamAV scanning, signed URLs. CV
  uploads (M2 Stage 7) already accept DOCX and refuse documents with macros.
- **Notifications (M3.8, M3.10):** in YTP and by email, preferences, scheduler; only "sent" or "failed" is
  known for email.
- **Moderation (M2, M3.6):** reports, actions, appeals and content restrictions, written for profiles and
  postings.
- **Entitlements (M5a):** limits per person or organisation with grants.
- **Not present:** messaging between users; blocking; mentorship tables; any partner workspace; any
  organisation permission beyond owner and recruiter.
- **Naming collisions to avoid:** "partner agreements" already means M5a allowance agreements; "Training
  Partner" is a role; "programme" is used by the founding principles §6 for partner programmes. M7 uses
  **mentorship programme** and **supporting organisation** (§4.3) to stay distinct.
- **Related plan:** the deferred M6 plan proposed per-member organisation permissions for marketplace work
  (`M6_PLAN.md` §3.2). M7 would build that mechanism first; it should be general enough for M6 later.

## 2. Scope boundaries

| Area | In M7 | Not in M7 (where it belongs) |
|---|---|---|
| Mentor profiles, requests, relationships, sessions, goals | Yes (roadmap scope) | — |
| Mentor organisations and mentorship programmes | Yes, reusing M3 organisations (§4.2, §4.7) | — |
| Supporting (partner) organisations | Public partnership profile, programme support, resource contributions (§4.3) | Referrals, participant data, individual or aggregate reports: the partner milestone (founding principles §6, §13.1) |
| Materials and modules | Mentorship materials and modules used inside relationships and programmes; participation tracking (§4.6) | Public course catalogue, open resource library, certificates, assessments: **M8 Learning Centre** |
| Communication | Relationship and programme messages only (§4.10) | General social messaging |
| Interactive tools, milestones and monitoring | Agreement, booking, agenda, shared notes and action items, reflections, milestones, timeline, calendar file, end summary, check-ins, monitoring (§4.15 to §4.17) | Programme discussion boards, mentor office hours as a separate feature, AI summaries, badges and points (later) |
| Payments | None | Any paid mentorship (a later decision; M4, M5 rules) |
| Matching | Search and filters | AI matching (M9 or later) |
| Meetings | Online only, through external meeting links | Physical meetings; YTP's own video system |

## 3. Stages (each planned in detail, accepted, built, tested and committed)

| Stage | What |
|---|---|
| M7.0 | **Readiness and architecture inspection** — done in §1; the dependency map is §2 and §4.14 |
| M7.1 | **Product rules and organisational model** — approve this plan's decisions (§6); permission matrix (§4.2); relationship model; online-only and safeguarding rules; data visibility; data model design |
| M7.2 | **Individual mentor profiles** — profile, expertise, topics, languages, availability, capacity, visibility, discovery opt-in |
| M7.3 | **Organisational participation** — "offers mentorship" on M3 organisations; per-member mentorship permissions; mentor affiliation with consent; supporting organisations' public profile and restrictions |
| M7.4 | **Discovery and requests** — mentor, organisation and programme discovery; requests; lifecycle and expiry; capacity enforcement |
| M7.5 | **Relationships and online sessions** — relationships, the mentorship agreement, goals and milestones with mentee confirmation, booking from available times, scheduling, meeting links, participants, agendas, shared and private notes, action items, reflections, rescheduling, cancellation, completion, group sessions, calendar files, the progress timeline and the end-of-mentorship summary (§4.15, §4.16) |
| M7.6 | **Materials and modules** — private libraries, organisation libraries, uploads, scanning, versions, ownership and licence, modules and items, publishing, sharing, assignment, progress |
| M7.7 | **Mentorship programmes** — creation, applications, mentor assignment, participants, programme resources and sessions, the programme monitoring dashboard for the organisation (§4.17) |
| M7.8 | **Notifications and communication** — all mentorship notices, reminders, relationship messages, failure handling |
| M7.9 | **Safety, feedback, monitoring and administration** — reporting, blocking, safeguarding records and permissions, moderation, appeals, private feedback, mentee check-ins, inactivity nudges and flags, the YTP staff monitoring screen (§4.17), audit |
| M7.10 | **Frontend integration and accessibility** — mentor dashboard (relationships, milestones, action items, upcoming sessions, requests), mentee dashboard (milestones to confirm, action items, agendas, sessions, materials), organisation and supporting-organisation screens; axe and 44 px at 390 px |
| M7.11 | **Security, regression and acceptance** — §7 scenarios, the full regression, documentation, acceptance |

## 4. Design

### 4.1 Identity and capabilities

- **One account.** Mentor, mentee and organisation capabilities sit on the existing YTP account; no second
  login. A mentor can also be a mentee (with a different mentor; never their own).
- **Mentees:** any signed-in account that meets the age rule (H17). No talent profile, employment status or
  job-seeker status needed.
- **Mentors:** **[Recommended]** keep D-030: the Mentor role comes from a role request reviewed by a YTP
  administrator (Miotech staff, not IAZ). The review is a safeguarding step for a role that works one-to-one
  with people. Once approved, the person creates a mentor profile. Changing this to self-service needs a
  separate decision changing D-030 (H2).
- **What a mentee shares:** a request or programme application contains what the mentee writes (objectives,
  topics, background) and, only if they choose, a link to their talent profile shown through the D-077
  visibility filter. A mentor or organisation never gets the talent profile automatically.

### 4.2 Mentor organisations and permissions

- **[Recommended]** Reuse M3 organisations; an organisation turns on "offers mentorship". No second
  organisation system.
- **Per-member mentorship permissions**, granted by an owner, separate from the recruitment roles (owner,
  recruiter), and none implied by membership:

| Permission | Allows | Never allows |
|---|---|---|
| Organisation administrator (mentorship) | Organisation mentorship settings; grant the permissions below | Viewing mentorship content or reports it has not been given |
| Programme manager | Create and manage the organisation's programmes; review applications to their programmes | Other organisations' activity; unrelated YTP mentorship |
| Mentor coordinator | Assign affiliated mentors to accepted participants; manage requests to the organisation | Session notes or messages of relationships they are not part of |
| Mentor | Deliver mentorship to assigned mentees | Other mentors' mentees |
| Content manager | Upload and manage the organisation's materials and modules | Participants' progress, feedback or reports |
| Reporting officer | Programme-level counts for the organisation's own programmes | Individual participants' messages, notes, feedback or safeguarding records |

- **Mentor consent:** an organisation cannot make anyone a mentor. The person must hold the Mentor role
  (§4.1), be a member, and accept the affiliation invitation. A mentor can leave the organisation without
  losing their account, their own materials or their personal mentorships; programme relationships they
  delivered are handed to a coordinator.
- **Membership without the Employer role:** M3 requires the Employer role to join an organisation. The same
  question arose in M6 (R5). **Decided (H4, D-145):** keep the M3 rule; members of a mentor organisation need the Employer role. It
  can be revisited by a later decision.
- **Revocation:** removing a member or a permission ends access at once, on the server; organisation
  materials stay with the organisation.
- **Is a mentor organisation a "partner" under founding principles §6?** **[Recommended]** No: a mentee who
  applies to a programme sends the organisation what they choose, as an applicant sends an employer (M3); the
  organisation gets no access to registry data. §6 applies only if an organisation is given access to
  participants' registry data beyond what they send, which M7 does not build (H5). This reading needs the
  owner's confirmation.

### 4.3 Supporting (partner) organisations

The brief's "partner organisations" support mentorship without delivering it. Founding principles §6 places
partner access to participants' data in a separate, unscheduled milestone with prerequisites (written
agreement, programme links, participant scopes, multi-factor authentication, disclosure thresholds, legal
advice). So M7 includes only what needs no participant data:

| Capability | In M7? |
|---|---|
| Public partnership profile and description | **Yes** |
| Shown as supporting a named mentorship programme (with the programme organisation's agreement) | **Yes** |
| A stated number of sponsored places (a description; no money, no allocation of people) | **Yes** |
| Contributing resources, which the programme's content manager reviews before use | **Yes** |
| Taking part in online programme events as an ordinary invited participant | **Yes** |
| Referring participants (even with consent) | **No** — partner milestone |
| Any participant list, profile, conversation, session note or individual report | **No** |
| Aggregate programme reports | **No** — needs §6.8 disclosure controls (threshold undecided); partner milestone |
| Assigning mentors, approving requests, contacting mentees | **No** |

A supporting organisation that wants to deliver mentorship turns on "offers mentorship" and follows §4.2.
**[Recommended]** supporting organisations use M3 organisations with a "supports mentorship" switch; the
existing Training Partner role is not used or changed (founding principles §6.11).

### 4.4 Online-only mentorship

- **[Recommended]** All sessions are online. There is **no** address or physical location field anywhere in
  the mentorship model, and the screens say that YTP mentorship is online only.
- **Meeting links:** an external provider's link per session. **[Recommended]** an allow-list of providers
  by host (for example Google Meet, Zoom, Microsoft Teams), `https` only; the list is a setting.
- **Link privacy:** visible only to the session's participants (and the organiser); never in profiles,
  search, public pages or email previews (emails say "open YTP to see the link"); every API read checks
  participation; replaceable or removable by the organiser.
- **Physical-meeting bypass:** YTP cannot fully stop people agreeing to meet. **[Recommended]** session and
  message text that looks like an address or an invitation to meet in person shows a reminder of the
  online-only rule (a warning, not a block); the terms prohibit arranging physical meetings through YTP;
  reports of attempts go to safeguarding.

### 4.5 Sessions

- **Kinds:** one-to-one, group, programme session, module discussion.
- **Fields:** relationship or programme, title, objectives, start, duration, provider, meeting link,
  participants, status. Stored in UTC.
- **Lifecycle:** proposed → awaiting confirmation → scheduled → (reschedule requested → scheduled) →
  completed; or cancelled; or missed; "disputed" when the participants disagree about a missed or completed
  session (it records the disagreement; no penalty is automatic). "In progress" is shown only from the clock,
  not from the meeting provider.
- **Time zones:** **[Recommended]** each account gets a time-zone setting, defaulting to Africa/Lusaka;
  times are shown in each viewer's zone with the zone named (H20).
- **Group sessions:** **[Recommended]** at most 20 participants by default (a setting); participants do not
  see each other's contact details; only registered participants get the link.
- Both sides are notified of every change (§4.13).

### 4.6 Materials and modules

- **Storage:** Documents (private, ClamAV, signed URLs, size and rate limits). Each download is authorised on
  the server each time; hidden URLs are never the only control; downloads of sensitive materials are logged.
- **Formats:** **[Recommended]** PDF and images (PNG, JPEG) at first, plus external links. DOCX is not enabled
  in M7 without a separate security assessment, even though CV uploads already refuse macro documents (that
  check is a starting point for the assessment). Video only as external links, subject to content rules.
- **Individual libraries:** a mentor's private library; title, description, category, topic; share with
  selected mentees or attach to a relationship; replace (new version kept), archive, withdraw access.
- **Organisation libraries:** owned by the organisation, not the uploader, so they survive staff changes;
  managed by content managers and programme managers; categories, modules, assignment to programmes, publish
  and unpublish, archive.
- **Modules:** title, description, objectives, estimated duration, ordered items (topics, resources, text
  activities, reflection questions, discussion points), completion criteria. No examinations, automatic
  grading or LMS features (M8).
- **Assignment:** to one mentee, a relationship, a programme, or selected programme participants. Mentees
  open materials, mark items done, write reflections where enabled, and see their progress. Completion means
  **participation, not certification or competence**.
- **Visibility:** private (default), organisation, programme, relationship. **[Recommended]** the brief's
  "public" setting is **not** in M7; a public library belongs to M8 (H10).
- **Ownership and licence:** the uploader confirms they may share the material; YTP records owner (person or
  organisation), uploader, date, licence or usage declaration, access setting and versions. Uploading never
  transfers ownership to Miotech. A copyright complaint and removal process is part of M7.9 (**[Legal]** its
  wording).

### 4.7 Mentorship programmes

- Run by a mentor organisation: name, description, objectives, programme manager, focus areas, eligibility,
  application dates, start and end, places, format, mentors, modules and resources, status.
- **Lifecycle:** draft → published → applications open → applications closed → active → completed; or
  suspended; archived.
- **Participation:** open requests, invitations, or applications reviewed by the organisation. Referrals are
  not in M7 (§4.3). Eligibility rules are shown in full before applying.
- **Applications** share only what the applicant writes, plus their talent profile through D-077 if they
  choose.
- **Assignment** of a mentor needs: the mentor's consent and free capacity, the mentee's acceptance,
  organisation membership, programme eligibility and the coordinator's permission. A mentor can decline.
- No YTP staff approval for ordinary programmes; a programme manager controls only their own programmes.

### 4.8 Discovery

- Mentors appear in discovery only after opting in. Filters: expertise, industry, topic, language,
  experience, programme category, mentor type (individual or organisation), availability, organisation.
- Transparent search and filters; no AI matching.

### 4.9 Requests and relationships

- **Request:** mentor, objectives, topics, message, preferred frequency, expected duration, background.
  **Lifecycle:** draft → pending → accepted, declined, withdrawn, expired or cancelled.
  **[Recommended]** pending requests expire after 7 calendar days (H13); limits on open requests per mentee
  through entitlements.
- **Capacity:** a mentor's maximum number of active mentees is enforced under a lock, so two acceptances
  cannot exceed it.
- **Relationship:** individual mentor and mentee; organisation mentor and mentee; or programme and mentee,
  always recording the actual assigned mentor. **Lifecycle:** active, paused, completed, cancelled,
  terminated (by safeguarding), suspended (pending review). Goals agreed at the start in the mentorship
  agreement (§4.15) and reviewed over time (PROJECT_CONTEXT "goals"); each goal is broken into milestones
  (§4.16).

### 4.10 Communication

- **[Recommended]** limited relationship and programme messages (H14), on the pattern designed for M6 order
  messages (`M6_PLAN.md` §3.4): only participants (and safeguarding staff during an open report, each view
  audited); server timestamps; no editing; attachments through Documents; report button; withdrawn messages
  kept for safeguarding; included in the data download; on deletion kept for the other party without the
  deleted person's name.
- No general direct messaging, no contact details shown unless the person chooses to share them.

### 4.11 Feedback

- Private feedback after sessions and at the end of a relationship: usefulness, respectful conduct,
  relevance, reliability, objectives met. **No public star ratings** in M7.
- One negative submission never suspends a mentor; repeated, substantiated concerns open a review.

### 4.12 Safeguarding and safety

- **Reporting** from any profile, message, material, session or programme; reports reach a restricted
  safeguarding queue.
- **Blocking** (new): a person can block another; blocked people cannot request, message, schedule with or
  find each other in discovery; existing relationships between them end.
- **Safeguarding records:** restricted to a new staff permission (**[Recommended]** `mentorship.safeguarding`,
  held by named YTP staff); each view audited; not visible to organisations or supporting organisations.
- **Moderation and appeals:** reuse the M3.6 pattern (actions, notice to the person with the reason, one
  appeal to a different moderator, reinstatement with history kept).
- **Mentor eligibility:** the D-030 role review; **decided (H18, D-145):** no checks beyond the
  role review at launch; revisit before minors are ever allowed.
- **Minors:** **[Recommended]**, provisional, **[Legal]** adults only until a minors safeguarding framework
  is approved, confirmed by a self-declaration "I am 18 or over" on joining mentorship (no date of birth
  stored, D-035) (H17).
- **No physical meetings** through YTP (§4.4).

### 4.13 Notifications

Reuse the notification system: new requests and outcomes, application status, assignments, new module or
resource, upcoming sessions (reminders), rescheduling, cancellation, relationship changes, report and
moderation updates. Email shows no meeting links (§4.4). Failed sends are retried and recorded; a session
reminder that cannot be sent is shown in YTP.

### 4.14 Modules and data (candidates, not approved table names)

- **New `Mentorship` module:** mentor profiles, expertise and topics, availability, bookable time slots and
  capacity, requests, relationships, agreements, goals and milestones (with their confirmation history),
  sessions, participants and agendas, shared notes, private notes, action items, reflections, programmes and
  members, assignments, modules and items, resources, versions and assignments, progress, feedback, check-ins,
  inactivity flags, end-of-mentorship summaries, messages, blocks, reports, safeguarding records, the
  meeting-provider allow-list.
- **Organisation permissions:** a general per-member permission mechanism on M3 organisations, usable by M6
  later (§1).
- **Reused:** Identity and RBAC, organisations, Documents, notifications, moderation, audit, entitlements,
  the data download and deletion, the PDF generation used for CVs (M2 Stage 7) for the end-of-mentorship
  summary.

### 4.15 Interactive mentorship tools

Tools that keep a mentorship active between sessions. All are inside a relationship or programme, visible
only to its participants unless stated otherwise.

| Tool | How it works |
|---|---|
| **Mentorship agreement** | At the start, the mentor proposes and both accept: goals, how often they meet, how they communicate, expected length, ground rules (including online only). Changes need both to accept again; versions are kept |
| **Booking from available times** | The mentor publishes free time slots (in their time zone, shown in the mentee's, H20). A mentee in an active relationship books a slot, which schedules the session at once; the mentor can still cancel. A lock stops two people booking the same slot. Capacity and blocks apply |
| **Session agenda** | Before a session, the mentee (and the mentor) add questions or topics; the mentor sees them in advance |
| **Shared notes and action items** | After a session, either side writes a short summary that both see; the author can edit it for 48 hours, then it is locked (history kept). Action items have an owner (mentor or mentee), a due date and a done box, with reminders before the due date and when overdue |
| **Private notes** | Each person can keep notes on a session or relationship that only they can see (nobody else, ever, including YTP and safeguarding staff: H30) |
| **Reflections** | The mentee writes reflections after sessions or module items and chooses, for each one, whether to share it with the mentor |
| **Progress timeline** | One page per relationship: sessions, agreement, milestones, action items, shared resources and shared reflections, in date order |
| **Calendar file** | Each session can be added to Google, Outlook or phone calendars as an `.ics` file. It contains the title, time and a link to the session page in YTP, **never the meeting link** (§4.4) |
| **Questions between sessions** | Through the relationship messages (§4.10) |
| **End-of-mentorship summary** | When a relationship completes, a recap of goals, milestones achieved and sessions held, which the mentee can download as a PDF. It states participation, **not** certification or competence (H28) |

### 4.16 Milestones (mentor's dashboard, shared, confirmed by the mentee)

- **Created by the mentor** on the mentor's dashboard, linked to a goal in the agreement, with a title, a
  description of what "done" means and an optional due date. **A mentee can suggest a milestone**, which
  becomes active when the mentor accepts it.
- **Shared:** the mentee sees the same milestones, their status and the progress per goal on the mentee's
  dashboard; the mentor sees them across all their mentees.
- **States:** suggested → planned → in progress → marked done (by either side) → **achieved**; or returned
  to in progress; or dropped (with a reason, by agreement).
- **Mentee confirmation (H23):** a milestone counts as achieved **only when the mentee confirms it**. When the
  mentor marks it done, the mentee confirms or returns it with a comment. When the mentee marks it done (with
  an optional note or file as evidence, through Documents), the mentor acknowledges it, and it is achieved
  because the mentee's own marking is their confirmation. A mentor cannot record a milestone as achieved on
  the mentee's behalf.
- **Reminders:** before a due date, when it is overdue, and when a milestone has waited 7 days for
  confirmation.
- **Progress:** a progress bar per goal on both dashboards and on the timeline; achieved milestones appear in
  the end-of-mentorship summary.
- **History:** every state change is kept with who made it and when; nothing is deleted.
- **Programmes:** a programme manager may provide **suggested milestones** for a programme's module or goal,
  which mentors can adopt and adapt; the confirmation rule is the same.
- Milestones record participation and progress, not certification (§4.6, H12).

### 4.17 Monitoring mentorships

Three levels. Each sees **numbers and states, never private content** (messages, shared or private notes,
reflections, feedback, agendas or safeguarding reports).

| Who | Sees | Never sees |
|---|---|---|
| **Mentor and mentee** | Their relationship: sessions held and missed, milestones achieved, overdue or awaiting confirmation, open action items, last activity | — |
| **Mentor organisation** (programme manager; reporting officer for counts only) | Their own programmes: active, paused and completed relationships; sessions per relationship; milestone completion; relationships gone quiet; requests and applications waiting | Any private content listed above; other organisations' programmes |
| **YTP staff** (a new permission, **[Recommended]** `mentorship.monitor`, separate from safeguarding) | Platform health: relationships with no session or activity for a set time, overdue milestones, unanswered requests, early endings, check-in alerts, report counts | Private content. Safeguarding staff see messages and shared content only during an open report (each view audited); private notes never (H30) |

- **Inactivity nudges and flags (H24):** **[Recommended]** after **21 days** with no session or activity, both
  people get a friendly prompt; after **45 days**, the relationship is flagged to the programme manager (for a
  programme) or to YTP staff (for an individual mentorship). Thresholds are settings.
- **Mentee check-ins (H25):** **[Recommended]** every **4 weeks**, the mentee answers "How is your mentorship
  going?" in one tap (with an optional comment). **Only YTP staff see the answers**, never the mentor or the
  organisation. A low score prompts a gentle follow-up from YTP staff and a reminder of how to report a
  concern. Check-ins can be skipped; skipping is never shown to the mentor.
- **Transparency:** mentees and mentors are told, in plain words, what is monitored and who sees it, on
  joining mentorship and on their dashboards.
- **Supporting organisations** see none of this (§4.3).
- **Audit:** opening a relationship's monitoring view as YTP staff or as an organisation is logged.

## 5. Not in M7

Paid mentorship; AI matching; YTP's own video conferencing; physical meetings or location fields; public star
ratings; public resource library, courses, certificates, examinations and grading (M8); partner referrals,
participant data access and partner reports (partner milestone); mentees under 18 (until approved); general
social messaging; programme discussion boards; mentor office hours as a separate feature (open group sessions
can be held as group sessions, §4.5); AI session summaries or matching (M9 or later); badges, points or
leaderboards (H29).

## 6. Decision register (all accepted, D-145, 2026-12-10)

The product owner accepted every recommendation below and chose the recommended option for H4, H18 and H30.
Items marked [Legal] are accepted for building; the legal advice they name is still needed before launch.
Provisional values (H13, H17, H24) can be changed by a later decision.

| # | Decision | Recommendation | Status |
|---|---|---|---|
| H1 | Individual mentors | Support, on the existing account | [Recommended] |
| H2 | How someone becomes a mentor | Keep D-030: role request reviewed by a YTP administrator, then a mentor profile | [Recommended]; self-service needs a D-030 change |
| H3 | Mentor organisations | Support through M3 organisations with per-member permissions (§4.2) | [Recommended] |
| H4 | Membership without the Employer role | **Decided: keep the M3 rule for now.** Members of a mentor organisation still need the Employer role (reviewed by an administrator); no change to M3; revisit if it proves awkward | Accepted (D-145) |
| H5 | Supporting (partner) organisations | Support only the capabilities needing no participant data (§4.3); referrals and reports wait for the partner milestone | [Recommended] |
| H6 | Mentor organisations under founding principles §6 | Not partners under §6, since mentees send what they choose (§4.2) | [Recommended]; owner to confirm |
| H7 | One person as mentor and mentee | Allow (never with themselves) | [Recommended] |
| H8 | Online only | Required; no location fields; warnings on in-person arrangements | [Recommended] |
| H9 | Meeting links | External providers through an allow-list; no own video system | [Recommended] |
| H10 | Resource visibility | Private by default; no public setting in M7 (M8) | [Recommended] |
| H11 | File formats | PDF and images first; DOCX only after a security assessment | [Recommended] |
| H12 | Module completion | Participation tracking, not certification | [Recommended] |
| H13 | Request expiry | 7 calendar days | [Recommended], provisional |
| H14 | Relationship messages | Build limited relationship and programme messages (§4.10) | [Recommended] |
| H15 | Feedback | Private; no public ratings | [Recommended] |
| H16 | Blocking | Build | [Recommended] |
| H17 | Minors | Adults only, self-declared, no date of birth, until a minors framework is approved | [Recommended], provisional; [Legal] |
| H18 | Extra mentor eligibility checks | **Decided: none at launch.** The administrator's review of the Mentor role request is the gate; reporting, blocking, monitoring and check-ins cover safety. Revisit before minors are ever allowed | Accepted (D-145) |
| H19 | Group sessions | Include; at most 20 by default | [Recommended] |
| H20 | Time zones | Per-account setting, default Africa/Lusaka | [Recommended] |
| H21 | Paid mentorship and AI matching | Excluded from M7 | [Recommended] |
| H22 | How stages are approved | Detailed plan, approval, implementation and acceptance per stage (as M4) | [Recommended] |
| H23 | Milestones | Created by the mentor (the mentee may suggest); achieved only when the mentee confirms; disagreement returns it to in progress (§4.16) | [Recommended] (owner's request) |
| H24 | Inactivity thresholds | Nudge both after 21 days without a session or activity; flag after 45 days to the programme manager or YTP staff | [Recommended], provisional |
| H25 | Mentee check-ins | Every 4 weeks, one tap, answers seen only by YTP staff; skippable | [Recommended]; [Legal] (transparency and lawful basis) |
| H26 | Monitoring visibility | Numbers and states only for organisations and YTP staff; no private content (§4.17) | [Recommended] |
| H27 | Interactive tools in M7 | The core set in §4.15: agreement, booking, agenda, shared notes and action items, private notes, reflections, timeline, calendar file, end summary | [Recommended] |
| H28 | End-of-mentorship summary | A downloadable recap stating participation, not certification | [Recommended] |
| H29 | Left for later | Programme discussion boards, mentor office hours as a separate feature, AI summaries, badges and points | [Recommended] |
| H30 | Who may ever see private notes | **Decided: the author only, always.** Nobody else, including YTP and safeguarding staff; safeguarding relies on what a reporter attaches to a report | Accepted (D-145) |

## 7. Tests (M7.11)

From the brief: individual mentor, mentor organisation and supporting organisation set-up; membership,
removal, affiliation and permission separation; requests, acceptance, decline, capacity, relationships,
sessions, rescheduling, cancellation, group participation; uploads, malware rejection, size limits, private
access, organisation ownership, versions, module publishing and assignment, progress, revoked access,
unauthorised downloads; private profile protection, unauthorised access, meeting-link exposure, reporting,
blocking, restricted safeguarding records, supporting-organisation access, member removal; concurrent
requests and capacity changes, duplicate module assignments, notification failures and queue retries,
scheduling conflicts, resource replacement and deletion; regression of M1 to M5.

Added: a supporting organisation trying to read participants, programme lists or reports; a talent profile
shared through a request showing only what D-077 allows; a mentee's talent profile not visible to a mentor
without the mentee's choice; a removed member losing access to materials and links at once; a meeting link
with a host outside the allow-list refused; an address in a session description triggering the reminder;
blocked people unable to find or contact each other; a mentor leaving an organisation keeping personal
materials and relationships; the data download including mentorship records; account deletion with active
relationships; times shown correctly across time zones.

Added in v1.1: a milestone marked done by the mentor staying unconfirmed until the mentee confirms, and
returning to in progress when the mentee disagrees; a mentor unable to record a milestone as achieved for the
mentee; milestone history kept; two mentees booking the same slot at once (one succeeds); booking blocked by
capacity or a block; shared notes locked after 48 hours with history; private notes invisible to the other
person, the organisation and YTP staff; unshared reflections invisible to the mentor; the calendar file never
containing the meeting link; action-item and milestone reminders; inactivity nudges at 21 days and flags at 45
days; check-in answers visible only to YTP staff and skipping never shown to the mentor; an organisation's
monitoring view showing counts and states but no private content, and only for its own programmes; a
reporting officer seeing counts only; monitoring views audited; the end-of-mentorship summary PDF stating
participation only.

Plus API, web unit, browser (axe and 44 px at 390 px), security and the full regression.

## 8. Size and order

The brief estimates **12 to 16 weeks** for three part-time contributors, to be re-estimated after readiness
(done in §1). The v1.1 additions (interactive tools, milestones and monitoring) add an estimated **2 to 3
weeks**, mostly in M7.5, giving **about 14 to 19 weeks**. Order: M7.1 → M7.2 → M7.3 → M7.4 → M7.5 → M7.6 → M7.7 → M7.8 → M7.9 → M7.10 → M7.11, with
overlap where the brief's timeline shows it. The organisational model and material permissions deserve the
most care, as they affect several modules.

## 9. Acceptance (M7 is accepted only when)

1. Individuals create and manage mentor profiles, and can be mentors and mentees.
2. Mentor organisations manage their mentorship with the per-member permissions enforced.
3. Supporting organisations take part only within §4.3.
4. Mentees discover consenting mentors and programmes; requests work end to end; accepted requests create
   relationships; capacity holds under concurrency.
5. All sessions are online; scheduling, rescheduling and cancellation work; links stay private.
6. Mentors and organisations upload secure materials, build modules, keep libraries and assign them; mentees
   use them and see progress.
7. Programmes can be created and run.
8. Notifications are reliable, with failures handled.
9. The interactive tools in §4.15 work; milestones are created on the mentor's dashboard, shared with the
   mentee and achieved only with the mentee's confirmation (§4.16).
10. Mentorships are monitored at the three levels in §4.17, with nudges, flags and check-ins, and no private
   content exposed.
11. Reporting, blocking, safeguarding records, moderation and appeals work.
12. Privacy and permission rules hold (including D-077 and §4.3); security and regression tests pass.
13. Documentation is complete and the product owner's acceptance is recorded.

## 10. Gate

Plan → approved → each stage planned, built with tests, accepted → API, web and browser suites green →
committed without trailers → report. Migrations reach `ytp` only after the D-085 gates.

## 11. Open questions

**For legal or data-protection advice:** minors and the age self-declaration (D-035); the lawful basis for
safeguarding records and for sharing a talent profile with a mentor; retention of messages, session records,
feedback and safeguarding records; the copyright complaint and removal process; terms for mentors, mentees
and organisations, including the online-only rule.

**Technical, for the detailed stage plans:**
1. Can the mentor workspace be driven by the Mentor role as today, with a mentor profile created after
   approval, without changing D-030 behaviour?
2. A general per-member permission table on M3 organisations (shared with M6 later), and which M3 policies
   assume membership implies the Employer role.
3. Documents owned by an organisation: today each document belongs to a user; organisation ownership needs a
   link or owner type, as M3.2 evidence does.
4. Reusing the M3.6 moderation tables or adding mentorship ones.
5. Where the account time-zone setting lives and how existing Africa/Lusaka scheduling uses it.
6. Address and in-person-meeting detection without blocking ordinary text.
7. Meeting-link host validation and storage (never logged in plain text in emails or audit).
8. Capacity locking for concurrent acceptances and assignments.
9. Notification templates that omit meeting links.
10. Data download and account deletion with active relationships, organisation-owned materials and
    safeguarding records.
11. Time slots and bookings across time zones, and the lock that prevents double booking.
12. `.ics` calendar files without meeting links, and how updates or cancellations reach calendars.
13. The daily job for inactivity nudges, flags, check-ins and milestone reminders (scheduler, Africa/Lusaka).
14. Reusing the CV PDF generation for the end-of-mentorship summary.
15. Monitoring queries over counts and states that never touch private content tables.
