# M8.3 Detailed Plan: Course Authoring

**Version:** v1.0 (2026-12-15) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.3, X7 to X10), `M8_1_DESIGN.md` v1.0
(D-214: §2 R4 to R8, §5 access matrix, §6 states, §8 migration `800200_learning_courses`, §9 API outline, Z4, Z5),
and M8.2 (accepted D-225, `800100` on `ytp` batch 41, D-227).
**Status:** **Proposed**, awaiting the product owner's approval. No code, migration or database change has been made.
Approving it approves this plan with C1 to C12 (§3) as recommended (or as the owner decides), after which M8.3 is
built, tested and offered for acceptance. Migration `800200` reaches `ytp` only through the D-085 gates.

## 1. Goal

Approved providers write their courses inside YTP, ready to be sent for review in M8.4:

- A **trainer** (approved provider record) or an organisation member holding **Learning manager** creates a course
  and fills in the course page: title, summary, objectives, image, category, level, language, estimated hours,
  prerequisites, what it issues and who can join.
- They build the **structure**: modules → lessons → items. Items are **text**, **file** (PDF or image, ClamAV-scanned),
  **video link** (allow-listed hosts only, with a required summary) and **external link**. Each item is required or
  optional; everything can be reordered.
- Organisations **assign instructors** (members holding the Instructor key) and choose whether each is shown publicly.
- The author fills in the **rights declaration** (own material or permission; third-party material named). It is
  enforced when the course is sent for review (M8.4).
- The author **previews** the course as a learner will see it.
- Staff maintain the **video host allow-list**.

Nothing is published, reviewed or visible to learners in M8.3. Courses stay drafts until M8.4.

## 2. What was inspected (2026-12-15, read-only)

| Area | Found | Effect on M8.3 |
|---|---|---|
| M8.2 (`800100`) | `learning_providers` (organisation or trainer, status), learning keys, `learning_categories` (7, active flag), `LearningKeys` and `Providers` services | Authoring needs an **approved** provider. Learning manager or trainer authors; Instructor reads (design §5) |
| `documents` | `purpose` `CHECK` (`evidence`, `cv`, `organisation_logo`, `organisation_evidence`, `mentorship`); PDF, JPG, PNG for mentorship; `documents_organisation_purpose_check` allows organisation ownership **only** for `mentorship`; tombstones, never deleted (D-039); ClamAV scan states | New purpose `learning` (PDF, JPG, PNG). Organisation ownership allowed for `mentorship` **and** `learning`. Upload goes through `DocumentService`, as `MentorshipFiles` does |
| M7.6b modules (`770510`) | Modules and items with one-owner `CHECK`s, kind `CHECK`, positions, `estimated_minutes` | Patterns reused; tables stay separate (X28) |
| Opportunities | Plain-text fields cleaned by `plainText`; no HTML stored anywhere in YTP | Text items are plain text (C3) |
| Web | Base UI, Sheet, `ProviderDetailsForm`, server-page first data (D-166), organisation sidebar "Learning" section, Partner workspace | Course list and editor added to both; one shared editor component |
| Browser groups | G8 has 7 tests (M8.2 4, M7.3 3) | M8.3 adds about 6; G8 stays one group (Z10 splits at 20) |

## 3. Decisions (C1 to C12, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **C1** | Who writes an organisation's courses | Members holding **Learning manager**. An owner who wants to write takes the key (owners may give it to themselves, M8.2) | Every owner writes without the key |
| **C2** | Provider not approved (requested, refused, suspended, withdrawn) | Can't create courses. Existing drafts stay **read-only** while suspended or withdrawn; editing comes back if reinstated or re-approved | Drafts stay editable while suspended |
| **C3** | Text item format | **Plain text** with paragraphs, simple bullet lines ("- ") and web addresses turned into links on display. No HTML or Markdown stored. Up to 20,000 characters | Limited Markdown (headings, bold, lists) rendered by a sanitiser |
| **C4** | External links | Any `https` address, shown with "Opens another website" and the site name. Blocking a site comes with moderation (M8.10) | A staff allow-list of sites, like video |
| **C5** | Video hosts | Seeded: YouTube (`youtube.com`, `youtu.be`; stored as the privacy-enhanced `youtube-nocookie.com` address) and Vimeo (Z4). Staff with `learning.providers.manage` add or switch off hosts. Links open on the host's site (Z5). Summary 20 to 2,000 characters, required | YouTube only |
| **C6** | Course image | Optional, JPG or PNG through Documents (`learning`), shown only once the scan is clean; a neutral placeholder otherwise | Required image |
| **C7** | Two authors editing the same course | Each save sends the draft's `revision`. If someone else saved first, the save is refused with "Someone else changed this course. Reload to see their changes." Nothing is overwritten silently | Last save wins |
| **C8** | Removing things | Modules, lessons and items in a draft are removed for good (audited). A course that has never been sent for review can be **deleted** by its authors (its files become tombstones, D-039). After a first submission (M8.4) a course can only be withdrawn | Archive instead of delete |
| **C9** | Limits per course version | 20 modules, 20 lessons per module, 30 items per lesson, 100 files; objectives 1 to 8 lines of up to 200 characters | Higher limits |
| **C10** | Instructors | An organisation's Learning manager assigns members who hold **Instructor**, each with "Show my name on the course page" (off by default, the instructor sets it). Removing the Instructor key or leaving the organisation removes the assignment. A trainer's course names the trainer automatically | Managers choose whether names show |
| **C11** | "What it issues" and "Who can join" before M8.7 and M8.9 | Stored now. The editor offers **record of completion** or **nothing**, and **open** access. "Certificate of completion" opens when quizzes arrive (M8.7); "invitation" and "cohort" when cohorts arrive (M8.9). The database `CHECK` already allows all of them | Leave the columns out until those stages |
| **C12** | Languages | English, Bemba, Nyanja, Tonga, Lozi, Kaonde, Lunda, Luvale, plus "Other" with the name | English only |

## 4. Scope

### 4.1 Database: migration `2026_12_21_800200_learning_courses`

- **`learning_courses`** (stable identity): `provider_id` (restrict), `slug` (unique, from the title at creation,
  never changed), `status` `CHECK` (`active`, `withdrawn`, `suspended`), `created_by`, timestamps. The pointer to
  the published version comes in M8.5 (design §8).
- **`learning_course_versions`**: `course_id` (cascade), `version_no` (≥ 1, unique per course), `status` `CHECK` with
  every design §6 state (`draft`, `submitted`, `in_review`, `changes_requested`, `rejected`, `approved`, `published`,
  `superseded`, `unpublished`). Only `draft` is used in M8.3; the moves come in M8.4. A **partial unique index** allows
  one open draft per course. Also:
  - page fields: `title` (5 to 120), `summary` (20 to 300), `objectives` (JSON list, C9), `category_id`, `level`
    `CHECK` (`beginner`, `intermediate`, `advanced`), `language` and `language_other` (C12), `estimated_hours`
    (0.5 to 200), `prerequisites` (≤ 1,000), `issues` `CHECK` (`certificate`, `record`, `none`), `access` `CHECK`
    (`open`, `invitation`, `cohort`), `image_document_id` (C6);
  - rights: `rights_confirmed_by`, `rights_confirmed_at`, `third_party_material` (≤ 2,000) (X10);
  - `revision` (C7), `created_by`, timestamps.
- **`learning_modules`** (version, position, title 2 to 120, summary), **`learning_lessons`** (module, position,
  title, summary), **`learning_items`** (lesson, position, `kind` `CHECK` (`text`, `file`, `video`, `link`; `quiz`
  added by `800600`), title, `required`, `body` (text), `document_id` and `file_mode` `CHECK` (`view`, `download`),
  `url`, `video_host_id`, `summary`). A per-kind `CHECK` fixes exactly which columns each kind fills (for example, a
  video has a host, an `https` address and a 20+ character summary; a file has a document and a mode). Positions are
  unique per parent (deferrable, so reordering is one statement).
- **`learning_course_instructors`**: course, `organisation_member_id` (cascade, so leaving removes it), `show_name`,
  unique per course and member.
- **`learning_video_hosts`**: `name`, `domains` (text list), `active`; seeded with YouTube and Vimeo (C5).
- **`documents`**: purpose `learning` added to the purpose, extension and type `CHECK`s (PDF, JPG, PNG);
  `documents_organisation_purpose_check` allows `mentorship` or `learning`. A trigger makes a `learning_items` or
  course-image document belong to the course's provider (the trainer, or the organisation).
- `down()` restores every changed `CHECK`. No column for address, date of birth, NRC or gender.

### 4.2 Backend (`Learning` module)

- **`CourseAuthors`** (policy service): who may write (C1, C2), read only (instructors of assigned courses; authors
  when the provider is suspended or withdrawn), or nothing (everyone else gets 404).
- **`Courses`**: create (with version 1 draft), update page fields (C7 revision check, under a row lock), delete a
  never-submitted course (C8), rights declaration.
- **`CourseStructure`**: add, change, remove and reorder modules, lessons and items (C9 limits); the video address is
  checked against active hosts and normalised (YouTube → `youtube-nocookie.com/embed/…` stored with the original
  watch address); external links `https` only (C4).
- **`CourseFiles`**: upload through `DocumentService` (purpose `learning`, owned by the trainer or the organisation),
  5 MB, ClamAV; streaming the file to authors and instructors (short-lived signed link, `view` served inline).
- **`CourseInstructors`** (C10), plus a hook in `LearningKeys::setKeys` that removes assignments when the Instructor
  key is taken away.
- **`VideoHosts`** (staff).
- **Account deletion:** a trainer's never-submitted courses are deleted; their documents become tombstones.
- **Data download (X25):** `LearningExport` lists the courses a person created and their drafts' page fields.
- Every change is audited (`learning.course.created`, `.updated`, `.deleted`, `learning.structure.changed`,
  `learning.instructor.assigned`/`.removed`, `learning.video_host.*`), with ids and field names, never full text.
- Rate limit `learning-writes` (30 a minute, from M8.2) on every write; uploads also use the documents limit.

### 4.3 API (`/api/v1`, `auth:sanctum`, `active`, `verified`)

| Routes | Who |
|---|---|
| `GET /learning/authoring/courses` (mine: as trainer, and for each organisation where I hold Learning manager or Instructor); `POST /learning/authoring/courses` (`provider_id`) | trainer; Learning manager |
| `GET /learning/authoring/courses/{c}`, `PUT …/{c}/draft`, `DELETE …/{c}`, `PUT …/{c}/rights` | authors (GET also assigned instructors) |
| `POST …/{c}/modules`, `PUT|DELETE …/modules/{m}`, `POST …/modules/{m}/lessons`, `PUT|DELETE …/lessons/{l}`, `POST …/lessons/{l}/items`, `PUT|DELETE …/items/{i}`, `PUT …/{c}/order` (the whole tree's order in one request) | authors |
| `POST …/{c}/files` (upload, returns the document and scan state), `GET …/items/{i}/file` (signed link), `POST …/{c}/image` | authors (file reading also instructors) |
| `GET …/{c}/preview` (the learner view of the draft) | authors, assigned instructors |
| `GET|PUT …/{c}/instructors`; `PUT …/{c}/instructors/me` (show my name) | Learning manager; the instructor |
| `GET /learning/video-hosts` (active list for the editor); staff `GET|POST|PUT /admin/learning/video-hosts` | authors; `learning.providers.manage` |

The route-table security suite (`M8SecurityTest`) covers every new route: 401 signed out; youth, employer without
the key, mentor, Learning Reviewer and other organisations' members get 403 or 404 with no course title, organisation
name or draft text in the answer.

### 4.4 Web

- **Training Partner workspace:** a "Courses" sidebar item (`/app/partner/courses`): the list (title, status "Draft",
  last changed) and "Create a course"; the editor at `/app/partner/courses/{id}`.
- **Organisations:** in the "Learning" section, a "Courses" list for Learning managers and instructors
  (`/app/employer/organisations/{id}/learning/courses`), and the same editor.
- **The editor** (one shared component, server page gives the first data, D-166), with tabs:
  1. **Course page** (the fields, image upload with scan status);
  2. **Structure** (modules, lessons and items as nested lists, each with "Move up" and "Move down" buttons and a
     single "Edit" or "Remove"; adding an item asks its kind first; file items show the scan state; video items show
     the host and summary);
  3. **Instructors** (organisations only, C10);
  4. **Rights** (the declaration, wording marked **[Legal]**);
  5. **Preview** (read-only learner view, labelled "Preview: learners can't see this yet").
- Instructors see the editor read-only, with "You can read this course because you are one of its instructors."
- **Admin → Learning:** a third tool, "Video hosts" (add, switch off).
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names differ from field labels, gold never as
  body text, no fetch on mount.

### 4.5 Tests

- **API (feature tests, `ytp_test`, with the identity evidence):**
  - who may create, edit, read or nothing (C1, C2, design §5), including suspended and withdrawn providers, removed
    keys and leaving members;
  - page-field rules and limits (C9, C11, C12), the revision conflict (C7), deleting a never-submitted course (C8);
  - structure: add, change, remove, reorder (one request, no gaps, no duplicates), per-kind database rules;
  - video addresses (allowed hosts, normalisation, switched-off host refused, summary required), `https` links only;
  - files: purpose `learning`, ownership trigger, 5 MB, ClamAV states, signed links, another provider's document
    refused;
  - instructors (C10) and the key-removal hook;
  - account deletion and data download;
  - audit entries;
  - `M8SecurityTest` extended to every new route.
- **Web unit tests:** editor tabs, structure moves, item forms per kind, read-only instructor view, conflict message,
  admin video hosts.
- **Browser (G8, `ytp_e2e`):** a trainer creates a course, fills the page, adds a module, a lesson and one item of
  each kind (the file scanned by the real ClamAV), reorders, previews; an organisation Learning manager creates a
  course and assigns an instructor, who sees it read-only; staff add a video host. Phone and desktop checks.
- **Regression:** the full API suite; browser groups G1, G5 and G8 (M8.3 touches documents, the Partner workspace and
  the organisation sidebar).

## 5. Not in M8.3

- Submitting, reviewing, approving, publishing, unpublishing and new versions of published courses (M8.4). The
  rights declaration is filled in now and enforced at submission then.
- The Learning Centre, catalogue and public course pages (M8.5).
- Enrolment, progress and learner access to lessons (M8.6). Quizzes and the `quiz` item kind (M8.7). Certificates
  (M8.8). Cohorts and invitation access (M8.9). Notices, reports and moderation (M8.10).
- Video uploads and embedded players (Z5). Anything paid (R16).

## 6. Estimate and delivery

About **2 to 3 weeks** (design §12 re-estimate), delivered as one stage with one migration (`800200`), one commit
for the build and one decision-log entry, then the owner's acceptance and the D-085 gates for `ytp`.

## 7. Done when

1. Migration `800200` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8 (with the new authoring tests), G1 and G5 pass.
3. Security: every new route is in the route-table suite; outsiders learn nothing; instructors only read.
4. The owner accepts M8.3; `800200` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide C1 to C12 (the recommended options, or others).
3. Still for legal advice, unchanged (`M8_PLAN.md` §11): the rights declaration wording and copyright removal. They
   don't block building; the wording is marked **[Legal]** on screen until advice arrives.
