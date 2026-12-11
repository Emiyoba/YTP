# M7.6 Detailed Plan: Materials and Modules

**Version:** v1.0 (2026-12-11) · **Baseline:** `M7_PLAN.md` v1.1 (D-145, §4.2, §4.6, §4.14, H10 to H12),
`M7_1_DESIGN.md` (D-146), `M7_5_PLAN.md` (D-161; M7.5 complete, `770410` on `ytp` D-169).
**Status:** Approved by the product owner on 2026-12-11 with decisions N1 to N12 as recommended (D-170).
Migrations reach `ytp` only through the D-085 gates.

## 1. Goal

Mentors and mentor organisations can share **learning materials** with mentees inside YTP mentorships,
safely:
- a mentor keeps a **private library** of files (PDF and images) and links, replaces files with new
  versions, and shares items with their own mentees;
- an organisation that offers mentorship keeps an **organisation library**. The organisation owns it, not
  the person who uploaded the file, so it survives staff changes;
- mentors and organisations build **modules**: an ordered set of topics, resources, activities, reflection
  questions and discussion points, which they can assign to a mentee;
- mentees open what was shared, mark items done, answer reflection questions, and see their progress.
  Completion means **taking part, not certification or competence** (H12).

Every download is authorised on the server each time. Files are scanned for malware, as today. Nothing is
public: there is no public library or course catalogue (H10, M8).

## 2. What was inspected (2026-12-11, read-only)

- **Documents (M2):**
  - The `documents` table belongs to **one person** (`user_id`, RESTRICT on delete).
  - Purposes allowed today are `evidence`, `cv`, `organisation_logo` and `organisation_evidence`.
  - Files are PDF, JPEG and PNG of at most 5 MB, plus DOCX for CVs only.
  - Each person has a 50 MB quota covering pending, clean and failed files. Scanning uses ClamAV, with
    retries and a job for stale scans.
  - A download is a 5-minute signed link that also needs the owner's session, and each link issued is
    audited.
  - A deleted document stays as a tombstone (D-039), and its stored file is removed after commit.
- **Account deletion:**
  - It turns every document of the person into a tombstone.
  - Organisation evidence a person uploaded (M3.2) **leaves the organisation** when they delete their
    account, because the file belongs to the uploader.
  - So organisation-owned materials need a change to document ownership (see N2).
- **Organisations (M3, M7.3):**
  - `organisations.mentorship_mode` is `none`, `offers` or `supports`.
  - `organisation_member_permissions` already allows `mentorship.content_manager` and
    `mentorship.programme_manager`, among others. They are granted per member and are separate from the M3
    recruitment roles.
  - Mentors are **affiliated** with organisations without being members (J1, `mentor_affiliations`).
- **Mentorships (M7.4, M7.5):**
  - `mentorships.organisation_id` records the organisation a mentorship came through.
  - Milestones exist (M7.5a); M7.5 left file evidence for milestones to M7.6.
  - The pattern for mentorship pages, the data download and account deletion is in place.
- **Entitlements (M5a, D-139):**
  - Limits must have a period (`rolling_24h`, `day` or `month`). Storage totals are not periodic, so the
    service cannot express them; the documents quota is a setting today.
  - `mentorship.requests` (10 a month) is the existing mentorship feature.
- **Permissions:** `mentorship.mentor` (the Mentor role) covers a mentor's own work. No new role permission
  is needed.

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **N1** | One stage or two? | **(a) Two parts, each built, tested, accepted and migrated separately.** **M7.6a "Personal library":** a mentor's materials (files and links), versions, sharing with their mentees, the mentee's view and progress, and file evidence for milestones. **M7.6b "Organisation libraries and modules":** organisation-owned materials, content managers, modules with ordered items, publishing, assigning modules, and module progress. (b) One stage | (a) is the pattern that worked for M7.5. M7.6a needs no change to document ownership; M7.6b carries that change alone |
| **N2** | How an organisation owns files (M7.6b) | **(a) A document belongs to exactly one person or one organisation.** `documents` gains `organisation_id`, and a check allows exactly one owner (or a tombstone). The uploader is recorded separately. Organisation files survive the uploader's account deletion; the organisation's own quota applies. (b) A link table such as `organisation_evidence`: the file still belongs to the uploader and leaves with them | §4.6 requires organisation libraries to survive staff changes, and (b) cannot do that. (a) is the change named in `M7_PLAN.md` open question 3 |
| **N3** | Formats | **(a) PDF, PNG and JPEG up to 5 MB, as for evidence, plus `https` links.** Video only as links. No DOCX (H11) | It uses the existing type checks and scanner. DOCX still needs its own security assessment |
| **N4** | Storage limits | **(a) A mentor's materials count toward their existing 50 MB documents quota. Each organisation library has 200 MB (a setting). Uploads are throttled to 20 a day per person.** (b) Extend the entitlements service with limits that have no period | (a) needs no change to the entitlements service, which handles only periodic limits. Moving storage into it can be decided later with admin settings (M7.9) |
| **N5** | Who shares with whom | **(a) A mentor shares their own materials only with mentees in their active or paused mentorships. A mentee cannot share library materials; a mentee uploads files only as milestone evidence.** (b) Either person shares materials | (a) matches §4.6 (mentors and organisations provide materials) and keeps the mentee's uploads to their own records |
| **N6** | Access after a mentorship ends | **(a) Access to shared materials and modules ends when the mentorship ends, for any reason. The mentee keeps their own progress and answers, and the item shows as "no longer available".** (b) The mentee keeps access for 90 days after a normal end | (a) is simple and protects the owner's material. (b) helps mentees, but needs a separate rule for blocks, role loss and deletion |
| **N7** | What a module contains (M7.6b) | **(a) The §4.6 item types: topic (text), resource (a library item), activity (text), reflection question and discussion point. Each item may be required. A module is complete when the mentee has marked every required item done.** No tests, grading or scores | This is what `M7_PLAN.md` §4.6 and H12 set out. Anything more belongs to M8 |
| **N8** | Who sees answers to a module's reflection questions | **(a) The mentee chooses, answer by answer, whether to share it with the mentor, as with M7.5 reflections. Answers are not shared by default.** (b) The mentor always sees them | (a) is consistent with M7.5 reflections and with the mentee controlling personal information (§0) |
| **N9** | Using organisation materials (M7.6b) | **(a) A mentor with an active affiliation can share the organisation's published materials and modules with mentees in mentorships that came through that organisation. Content managers manage the library but see no mentee progress.** (b) Affiliated mentors may use them with any mentee | (a) keeps organisation content inside the organisation's own mentorships. Programmes in M7.7 add programme assignment |
| **N10** | Milestone evidence (M7.6a) | **(a) Either person attaches up to 3 files or links to a milestone, and both see them. A file counts toward its uploader's quota, and the uploader can remove it while the milestone is not yet achieved.** (b) Leave it for later | M7.5 named this as M7.6 work. It helps the mentee show what was done before confirming |
| **N11** | Notifications | **(a) One email when a material or module is shared or assigned, saying only "open YTP to see it", with no file and no link. Everything else is M7.8.** (b) No email until M7.8 | It matches M7.5 (`WorkNotices`, email only) and keeps file links out of email |
| **N12** | What the mentor sees of the mentee's use | **(a) For each shared item: when the mentee first opened it, and when they marked it done. The mentee is told this on the material page.** (b) Done only | §4.6 includes progress, and "opened" helps a mentor follow up. Telling the mentee keeps it transparent |

## 4. Scope

### 4.1 Database

- **M7.6a, migration `2026_12_12_770500_mentorship_materials`:**
  - `documents`: a new purpose `mentorship` (PDF, PNG, JPEG), added to the existing purpose, type and MIME
    checks.
  - `mentorship_materials`:
    - columns: owner user; kind `file` or `link`; title (at most 150 characters); description (at most
      1000); topic (optional, `mentor_topics`); status `active` or `archived`; the current version;
      created and updated;
    - the usage declaration: "I created this", "I have permission to share it" or "Openly licensed",
      with the licence name when openly licensed;
    - YTP records the owner, uploader and date. Uploading never transfers ownership to Miotech (§4.6).
  - `mentorship_material_versions`: material, version number, document (`mentorship` purpose) or `https`
    URL, note, who and when. Append-only under the M7.5 history guard; unique (material, version).
  - `mentorship_material_shares`: material, mentorship, who shared and when, withdrawn at and by whom. A
    partial unique index allows one open share per material and mentorship.
  - `mentorship_material_progress`: share, mentee, first opened, done.
  - `mentorship_milestone_evidence`: milestone, document or `https` URL, label, who added it and when,
    removed at. At most 3 open per milestone, checked in the service and by a trigger.
  - No address, location or contact columns.
- **M7.6b, migration `2026_12_13_770510_mentorship_modules`:**
  - `documents.organisation_id` (nullable). A check allows exactly one owner (person or organisation) or a
    tombstone with neither (N2). An organisation file still records `uploaded_by`.
  - `mentorship_materials` gains an owner organisation. A check allows exactly one owner.
  - `mentorship_modules`:
    - owner (person or organisation); title (150); description (1000); objectives (1000); estimated minutes;
    - status `draft`, `published` or `archived`; a revision number that goes up when a published module
      changes.
  - `mentorship_module_items`: module, position, kind (`topic`, `resource`, `activity`, `reflection`,
    `discussion`), title (150), text (at most 4000), material (for `resource`), required, archived at.
    Items of a published module are archived, never deleted, so progress keeps its meaning.
  - `mentorship_module_assignments`: module, mentorship, who assigned it and when, withdrawn at. A partial
    unique index allows one open assignment per module and mentorship.
  - `mentorship_module_item_progress`: assignment, item, done at, answer (reflection items, at most 2000),
    whether the answer is shared, and when it was shared (N8).
- **No role or permission changes:** `mentorship.mentor` and the existing member permission
  `mentorship.content_manager` are enough.

### 4.2 Personal library (M7.6a)

- **Library page in the mentor workspace:**
  - add a file (upload through the existing documents flow, purpose `mentorship`) or a link (allowed
    `https` only, as for meeting links, but with any host);
  - title, description, optional topic and the usage declaration;
  - replace a file or link, which creates a new version (earlier versions are kept and visible to the
    owner);
  - archive (no new shares; existing shares stay) and restore; delete only when the material was never
    shared.
- **Sharing:**
  - from a material, pick active or paused mentorships (N5); or from a mentorship page, "Share from my
    library";
  - withdraw a share, which ends that mentee's access at once;
  - shares point at the material, so the mentee always gets the current version.
- **Mentee view:** a "Materials" section on the mentorship page shows what was shared, who shared it, the
  current version date, opened and done. "Open" issues a 5-minute signed download link, checked on the
  server each time; a link opens in a new tab. "Mark done" and "Not done yet".
- **What the mentor sees:** for each share, first opened and done (N12). The mentee page says "Your mentor
  can see when you open and complete materials."
- **Scanning:** a file can be shared only once it is clean. A file waiting for its scan, or one that failed
  it, shows its state to the owner only.
- **Milestone evidence (N10):** on a milestone, "Add evidence" takes a file or a link. Both people see it;
  the uploader may remove it until the milestone is achieved. Achieved milestones keep their evidence
  (removal refused).
- **Ending a mentorship (N6):** open shares end with the mentorship (end, block, role loss or account
  deletion), in the same transaction as the M7.5 session cancellation. The mentee keeps their progress
  rows.
- **Online-only warning** on titles, descriptions and evidence labels, as in M7.5.

### 4.3 Organisation libraries and modules (M7.6b)

- **Organisation library:**
  - Members with `mentorship.content_manager` in an organisation that offers mentorship add, replace,
    archive and restore its materials and modules.
  - The organisation owns them (N2), with its own 200 MB quota (N4).
  - Content managers see the library and who uploaded each item. They see **no** mentee progress, answers
    or shares to individual mentees.
- **Modules** (owned by a mentor or by an organisation):
  - build: ordered items of the five kinds (N7), each optionally required; a resource item points at a
    library item of the same owner;
  - `draft` → `published` → `archived`. A published module can still change: its revision goes up, removed
    items are archived, and progress on remaining items is kept.
- **Assigning:**
  - A mentor assigns their own published modules, or their organisation's published modules (N9), to a
    mentee in an active or paused mentorship.
  - Withdrawing an assignment ends access. Assigning a module already assigned to that mentorship is
    refused (one open assignment).
  - Assigning a module also opens access to the materials its resource items use, for as long as the
    assignment lasts.
- **Mentee progress:**
  - On the mentorship page, each assigned module shows its items in order.
  - The mentee marks items done; reflection items take an answer, shared with the mentor only if the
    mentee chooses (N8).
  - Progress is shown as "4 of 6 required items done", with no score. The page says that completing a
    module records taking part, not a qualification.
- **Mentor view:** done items and shared answers for their own mentees only.

### 4.4 Data download and account deletion

- **Data download:**
  - a mentor's own materials (metadata and versions, not file contents) and modules;
  - shares and assignments they made;
  - a mentee's received shares and assignments, their progress, their answers and their milestone evidence.
- **Account deletion:**
  - **A mentor's personal materials and modules** are deleted, their files become tombstones (existing
    flow), and shares and assignments end. The mentee's progress on them is deleted with them.
  - **Organisation materials and modules** stay with the organisation (N2); `uploaded_by` becomes empty.
  - **A mentee's** progress, answers and uploaded evidence are deleted. Evidence files become tombstones.

### 4.5 API

- **M7.6a:**
  - `GET`/`POST /mentorship/library`, `GET`/`PUT /mentorship/library/{m}`, `POST …/{m}/versions`,
    `POST …/{m}/archive`, `…/restore`, `DELETE …/{m}`;
  - `POST /mentorship/library/{m}/shares` (mentorship ids), `DELETE /mentorship/material-shares/{s}`;
  - `GET /mentorship/mentorships/{id}/materials`;
  - `POST /mentorship/material-shares/{s}/download` (a signed link), `…/done`, `…/undone`;
  - `POST`/`DELETE` milestone evidence (`/mentorship/milestones/{m}/evidence`).
- **M7.6b:**
  - `…/organisations/{o}/library` (the same actions, `mentorship.content_manager`);
  - `GET`/`POST /mentorship/modules`, `PUT …/{m}`, `…/publish`, `…/archive`, `…/items` (add, change,
    reorder, archive);
  - `POST /mentorship/modules/{m}/assignments`, `DELETE /mentorship/module-assignments/{a}`;
  - `POST /mentorship/module-assignments/{a}/items/{i}/done` (with an optional answer and whether it is
    shared), `…/undone`.
- **Common rules:**
  - every route is checked on the server against the owner, the share or the assignment, and returns 404
    otherwise;
  - files are only ever served through a fresh signed link, and each link issued is audited;
  - writes are throttled (`mentorship-writes`), and uploads at 20 a day (N4).

### 4.6 Web

- **M7.6a:**
  - mentor workspace: a **Library** section (add, replace, versions, archive, share);
  - mentorship page: **Materials** (the mentee opens and marks done; the mentor sees opened and done, and
    shares from the library);
  - milestone cards: **Evidence**.
- **M7.6b:**
  - organisation mentorship page: **Library and modules** for content managers;
  - mentor workspace: a **Modules** builder;
  - mentorship page: **Modules** (assign; the mentee works through the items; the mentor sees progress).
- **Rules:** first data comes from the server page, never from a fetch when the page loads (D-166);
  distinct form names; targets of at least 44 px; no Prettier on `apps/web`.

### 4.7 Tests

- **API (`tests/Feature/Mentorship`):**
  - uploads: malware rejection (an infected result from the test scanner, as in `DocumentsTestCase`), size
    and type limits, the quota and the daily upload limit, sharing refused until a file is clean;
  - **access:** only the owner and the mentees it is shared with can get a download link; withdrawn
    shares, ended mentorships, blocks, other mentees, coordinators and administrators get 404; every link
    issued is audited;
  - versions are append-only, and a share always serves the current version;
  - progress: opened and done; what the mentor sees (N12); answers shared only by the mentee's choice (N8);
  - milestone evidence: at most 3, removal refused once the milestone is achieved;
  - **M7.6b:**
    - organisation ownership survives the uploader's account deletion;
    - content managers see no progress;
    - only affiliated mentors in that organisation's mentorships can assign its modules (N9);
    - one open assignment per module and mentorship, including under concurrency;
    - archived items keep their progress;
  - the data download and account deletion as in §4.4;
  - online-only warnings.
- **Database guards:** exactly one owner per document and material; append-only versions; one open share
  and one open assignment; at most 3 evidence items; no location or contact columns.
- **Browser:**
  - `e2e/m7-6a-library.spec.ts`: a mentor uploads a PDF and adds a link, shares both, then replaces the
    PDF; the mentee opens it and marks it done; the mentor sees opened and done; evidence is added to a
    milestone; a share is withdrawn and the mentee loses access.
  - `e2e/m7-6b-modules.spec.ts`: a content manager adds an organisation material and builds and publishes
    a module; an affiliated mentor assigns it; the mentee completes it with one shared answer and one
    private answer; the mentor sees only the shared one.
  - Both include axe and target checks at 390 px.
- **Regression:** the full API suite, then browser groups G7 and G1, one at a time, for each part.

## 5. Not in M7.6

- Assigning materials or modules to programmes or programme participants (M7.7).
- Notifications beyond the one email in N11, preferences and reminders (M7.8).
- Reporting a material, the copyright complaint and removal process, and admin settings for quotas (M7.9).
- A public library, courses, certificates, tests or grading (M8); DOCX uploads (H11, needs an assessment);
  video hosting (links only).

## 6. Done when

- **M7.6a,** then **M7.6b**, each:
  - its scope works end to end;
  - the API, web and browser suites pass with identity and fingerprint evidence;
  - its migration is on `ytp_test` and `ytp_e2e` only;
  - the product owner accepts it;
  - its migration then goes to `ytp` through the D-085 gates.
- **No role sync is expected:** no new role permission is added.
- **Gate 1 for `770510`** will check the effect of the new `documents` owner check on existing rows. Every
  existing document has a person owner or is a tombstone, so none should be affected; the inspection will
  confirm it.
- **Estimate**, which is not a commitment: about 1.5 to 2 weeks for M7.6a and about 2 weeks for M7.6b.

## 7. Approval asked

1. Decisions N1 to N12 (the recommended options, or your choice).
2. The plan in §4, so that M7.6a can be built, followed by M7.6b after M7.6a is accepted.
