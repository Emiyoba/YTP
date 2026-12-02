# M2 Technical Plan: Talent Registry, Profile and CV Management

**Status:** Approved by IAZ (architectural review passed 2026-11-28). Implementation proceeds
one stage at a time; each stage needs IAZ review before the next starts.
**Revision:** 4 (2026-11-28): rev. 3 + Stage 3 decisions (education and certifications).
**Product principle (accepted 2026-11-28, D-062):** low barriers to entry, user-controlled talent profiles, employer-led assessment (§0).
**Revision 5 (2026-11-28, Stage 4 plan approved by IAZ, D-072; implementation in two checkpoints):** Stage 4 design in §1b and acceptance criteria (D-055 to D-058, D-061, D-064, D-065, D-069, D-070), and guidance for later stages (§0a, D-068).
**Revision 6 (2026-11-29, proposed; awaiting IAZ approval):** adds the proposed checkpoint 4.3 custom-entry moderation design (§1c) and its associated decisions (D-075 accepted; D-076 proposed). Not implemented.
**Revision 7 (2026-11-29):** adds the checkpoint 4.3 implementation decisions to §1c (D-077 accepted; D-078 approved in principle; D-076 revision 7 proposed): HMAC exception keys, owner presentation, re-appeal, the redaction-approval permission, the account-deletion guard, visibility enforcement and the migration test procedure. Not implemented.
**Revision 8 (2026-11-29):** status reconciliation after checkpoint 4.3 P1–P4 (D-079, D-080): §1b, §1c and delivery-table status updated. No design change.
**Revision 9 (2026-11-29):** status reconciliation after checkpoint 4.3 P5 (9745c01; D-081, accepted for P5 only): §1c and delivery-table status updated; §0b item 6 (data-protection review of remaining wording copies), the P8 concurrency-test harness and the P3/P4 UUID-route follow-up recorded with P5. No design change; D-076 remains proposed; P6–P8 not started.
**Revision 10 (2026-11-29):** operational status reconciliation after the P5 migrations were applied to the development database (verified; pre-migration backup recorded in §1c). No design change; D-076 remains proposed; P6–P8 not started.
**Revision 11 (2026-11-29):** records the checkpoint 4.3 P6 owner-screen decisions (D-082, accepted for P6 only) and the P6 plan and acceptance criteria in §1c. P6 not implemented; D-076 remains proposed; P7–P8 not started.
**Revision 12 (2026-11-30):** records the Stage 5 plan (D-084, §1d) and the product owner's decision to start Stage 5 before checkpoint 4.3 P7–P8, which remain required and are deferred; records P6 as implemented (`1521e6f`, `8ea12ef`, `8486a13`). Stage 4 remains in progress; D-076 remains proposed.
**Revision 13 (2026-11-30):** status reconciliation after Stage 5 and checkpoint 4.3 P7–P8. Stage 5 implemented and committed (`f2b5db7`, `c763c8d`, `eef271d`, `6dd07db`) and its three migrations applied to the development database after a verified backup; P7 (`5055107`) and P8 (`eea167e`) implemented, tested and committed, so checkpoint 4.3 P1–P8 are complete. Stages 4 and 5 await product-owner approval. No design change; D-076 remains proposed.
**Revision 14 (2026-11-30):** records D-085: the Stage 5 migrations were applied to `ytp` without the required separate approval naming the exact migration files; the product owner retained them and accepted the database state. No design change.
**Revision 15 (2026-11-30):** records D-087: the product owner formally accepted Stage 4, with two documented accessibility exceptions and criterion 14 recorded as partial, and Stage 5. No design change; D-076 remains proposed.
**Revision 16 (2026-11-30):** records the proposed Stage 6 plan (D-088, §1e), awaiting product-owner acceptance. Not implemented. No change to accepted decisions.
**Revision 17 (2026-11-30):** records the product owner's acceptance of the Stage 6 plan (D-088), the registry role names (D-089) and the Stage 7 and Stage 8 planning requirements (D-090, D-091). No design change to the accepted Stage 6 plan.
**Revision 18 (2026-12-02):** records Stage 6 and Stage 7 as accepted (D-093, D-095 to D-097) and the Stage 8 plan (D-098, §1g), built from the product owner's six scope areas and accepted on 2026-12-02.
**Decisions:** DECISIONS_LOG D-031 to D-058, D-061 to D-075 and D-077 to D-080 (accepted); D-081 (accepted for P5 only); D-082 (accepted for P6 only); D-084 to D-097 (accepted); D-098 (accepted, Stage 8 plan); D-099 and D-100 (accepted; Stage 8 and M2 accepted); D-076 (proposed, checkpoint 4.3; full revised-plan approval pending; P1–P8 implemented, tested and committed under phase-by-phase authorisation); D-059 and D-060 superseded. Open items: §0b.
**Milestone references:** taken from the committed `DEVELOPMENT_ROADMAP.md` (source of truth, not renumbered).

| Module named in this plan | Roadmap milestone |
|---|---|
| Jobs and Internships, employer discovery, verification workflow | M3 |
| Payments and Credits | M4 |
| Skills Marketplace | M6 |
| Mentorship | M7 |
| Learning Centre | M8 |
| AI Career Assistant (incl. AI CV optimisation) | M9 |
| IAZ Administration and Analytics | M10 |
| Hardening and launch | M11 |

## 0. Product principle (accepted by IAZ, D-062)

> **Low barriers to entry. User-controlled talent profiles. Employer-led assessment.**

This is a product-policy clarification. It does **not** change the approved architecture
(Next.js, Laravel, PostgreSQL, Redis, MinIO, Docker), M0, M1 or the completed M2 Stages 1–3,
and it does not renumber milestones or stages.

| Part of this plan | Status |
|---|---|
| Architecture, M0, M1, M2 Stages 1–3, D-001 to D-054 | Previously approved; unchanged |
| The principle and its rules (D-062, D-063, D-066, D-067) | **Accepted** product direction |
| Stage 4 design (§1b) and decisions D-055 to D-058, D-061, D-064, D-065, D-069, D-070 | **Approved** (D-072); implemented in checkpoints 4.1 and 4.2 |
| Guidance for Stages 5–7, M3 and M10 (§0a, D-068) | **Accepted** as product-direction guidance; each stage is still planned and approved separately; nothing implemented now |
| D-059, D-060 | Superseded (by D-064 and D-070) |
| Open questions (§0b) | **Need IAZ input** |

**What the principle means in practice:**

- **Low barriers:** youth users register, build and maintain profiles and (from M3) reach
  opportunities without administrative approval or compulsory verification.
- **User-controlled profiles:** users add, edit and remove their own skills, languages,
  education, certifications, experience (employment, internships, volunteering, freelance
  and informal work), projects, portfolios, achievements and CVs, subject only to ordinary
  validation, ownership, privacy and platform-integrity safeguards. **No IAZ approval for
  ordinary profile changes** (D-063).
- **Employer-led assessment:** employers review profiles and CVs, interview, request
  evidence, check references and run practical assessments. Everything a user enters is
  shown as **self-declared**; YTP never states or implies that IAZ certifies a user's
  skills, experience or qualifications (D-066, D-067). Profiles reach employers only within
  the user's privacy and consent settings (D-042).
- **IAZ's role:** platform governance, catalogue maintenance, opportunity facilitation,
  privacy, security, abuse reporting and proportionate moderation, **not** a bottleneck for
  ordinary profile activity (D-067).

**Compatibility check with completed work (no conflict found):** Stage 3 records are locked to
`self_declared` with no review workflow (D-051), which fits the principle; discoverability
already requires the user's own consent (D-042); evidence documents (Stage 6) are optional
attachments, never a precondition; registry access by IAZ staff (Stage 8) is a governance
control with reasons and logs, not an approval step. The employer role request (D-030) is
an employer-side integrity check and does not affect youth users. Completion stays at the
approved 8 items (D-050, D-070).

### 0a. Guidance for later stages (D-068, accepted; not implemented now)

| Stage / milestone | Direction |
|---|---|
| **Stage 5** (experience, projects, links) | User-managed employment, internship, volunteering, freelance **and informal** experience, projects (including portfolios and achievements) and links, without approval or evidence; shown as self-declared. The Stage 5 plan will add an informal-work type to the experience types and update its acceptance criterion accordingly. **Implemented and committed (D-084, §1d)**; accepted by the product owner (D-087) |
| **Stage 6** (documents) | Optional supporting-document capabilities; no record requires a document to appear on the profile; no compulsory verification. Scanning (D-038) still gates file *downloads*, not profile entries |
| **Stage 7** (CVs) | User-controlled CV creation and management (create, edit, version, delete) without approval. Generated CVs contain the user's own content and **no IAZ endorsement, seal or "verified" wording** |
| **M3** (jobs, employer discovery) | Employer discovery and opportunity functionality **subject to user consent**. Employers independently assess candidates. Applying never requires verification or a catalogue match. Employer views state that profile information is self-declared. Catalogue and custom entries are both searchable, subject to data-quality and privacy controls. Any IAZ verification offered is **optional**, shown separately, and never a precondition. Evidence and reference requests go through the user, who decides what to share |
| **M10** (administration) | IAZ administrative oversight, abuse reporting and proportionate moderation (report, review, removal of unlawful or harmful content, appeals), **without** approval of ordinary profile changes. Catalogue analytics use aggregated, de-identified data |

### 0b. Remaining matters that genuinely need IAZ input

Resolved by IAZ direction (2026-11-28) and no longer open: custom skills and languages;
the meaning of the 3-user threshold; standardisation never replacing user entries; 50 skills
and 5 top skills; operational catalogue governance without Board approval per item;
individual record endpoints; the separate Languages tab; two checkpoints with separate
commits; completion kept at 8 items; signed and spoken languages; D-068 guidance.

Still needing IAZ input:

1. ~~Categories~~ **Resolved (D-072):** 13 categories and definitions approved.
2. ~~Catalogue team access~~ **Resolved (D-071):** staff role `iaz_catalogue_editor`.
3. **Starter catalogue content:** reviewed by the designated team before production seeding
   (operational; does not block development, which uses the draft).
4. ~~Remaining parameters~~ **Resolved (D-071):** experience bands, 15 language entries
   (catalogue and custom alike) and three language levels retained.
5. **Later, not for Stage 4:** the exact employer-facing "self-declared" notice (M3);
   whether to add Zambian Sign Language and other languages to the reference list
   (custom entries already cover them).
6. **Data-protection review (D-081):** redaction (checkpoint 4.3 P5) clears only an appeal's
   wording snapshot. The wording may remain in the owner's entry, the restriction record,
   exception hashes, the owner's appeal message, moderator notes, and database backups taken
   before the redaction. Whether, and how, any of these copies must also be removed is for the
   IAZ data-protection review; it is not decided or implemented in 4.3.

Still open from earlier stages: Taiwan (TW) in the countries list, the consent wording, the
age and under-18 rules, ZamStats districts, and the audit retention period.

## Scope

Make **My Talent Profile** and **My CVs** functional inside a new sidebar layout
for the Youth (Talent) workspace. Every other module stays *Coming soon*.
No paid AI, no payments, no employer-facing features (employer discovery is M3).

## 1. Database entities and migrations

New migrations only; M0/M1 migrations are not edited. UUID keys; every owned
record carries `user_id` (multiple records per user).

### Reference data (seeded from versioned config, extended by IAZ)

| Table | Notes |
|---|---|
| `industries` | Curated list |
| `provinces` | Zambia's 10 provinces |
| `districts` | **Imported only from an official dataset; ZamStats (Zambia Statistics Agency) is the preferred source, subject to IAZ confirming the current publication** (D-037). The import records the source and edition. Until then the district field is hidden; profiles store province + town |
| `languages` | Curated, manageable list (D-037), IAZ can extend via config + seeder |
| `countries` | ISO 3166-1 alpha-2 codes with English short names, seeded from a recorded official source (D-049). Same governance as other reference data (D-045) |
| `skill_categories` | Stage 4: see §1b |
| `skills` | Final design in §1b (D-055, D-056). Earlier summary: `name`, `slug`, `category`, `status`, `source`, `external_scheme?`, `external_code?`, `external_uri?` (D-036) |
| `skill_aliases` | Alternative names per skill (search, later mapping to ESCO); see §1b |
| `skill_suggestions` | **Withdrawn** (D-064): replaced by custom entries on profiles and de-identified `catalogue_terms` review; see §1b |

### Talent profile

| Table | Key columns |
|---|---|
| `talent_profiles` (1:1 user) | `category` (student, intern, graduate, professional), `headline`, `bio` (plain text, ≤ 2,000), `province_id?`, `district_id?`, `town?`, `availability` (immediately, within 1 month, within 3 months, not available), `availability_note?`, `open_to` (jobs, internships, attachments, volunteering), `visibility` (`private` default, `discoverable`) |
| `talent_profile_industries` | profile ↔ industries |
| `talent_career_interests` | free-text target roles (ordered, ≤ 10) |
| `talent_education` | Final design in §1a (D-048) |
| `talent_certifications` | Final design in §1a (D-048) |
| `talent_skills` | Final design in §1b (D-057, D-064) |
| `talent_languages` | Final design in §1b (D-058, D-065, D-069) |
| `talent_experiences` | `type` (employment, internship, attachment, volunteering, freelancing, entrepreneurship, leadership, community), `title`, `organisation`, `location?`, `start_date`, `end_date?`, `is_current`, `description?` + verification columns |
| `talent_projects` | `type` (academic, practical, research, achievement, other), `title`, `role?`, `description?`, dates, `url?` |
| `talent_links` | `kind`, `label`, `url` (https only) |

**Verification columns** (education, certifications, experiences; preparation for M3):
`verification_status`, `verified_by?`, `verified_at?`, `verification_note?`.
**Throughout M2 every record is `self_declared` (D-051):** a database CHECK allows only
`self_declared` and requires the other three columns to be NULL; no endpoint, form or
input can change them. The values `submitted`, `verified` and `rejected`, the review
workflow and any "edit resets verification" rule are **M3 considerations**: an M3
migration will widen the constraint when that workflow is approved.
*Product principle note (D-066, D-068):* any M3 verification is **optional**, shown separately from
self-declared information, and never a precondition for a record to appear, for discovery or for applying.

#### 1a. Education and certifications: final design (Stage 3, D-048 to D-051)

**`talent_education`**: `id` (uuid), `user_id` (FK users, cascade on delete), `level`,
`institution_name` (2–150), `qualification` (2–150), `field_of_study?` (≤ 120),
`country_id?` (FK countries, restrict on delete; **optional**, Zambia is only the form default),
`location?` (≤ 100), `start_date`, `end_date?`, `status`, `grade?` (≤ 50),
`description?` (≤ 1,000, plain text), `position`, verification columns, timestamps.
Index (`user_id`, `position`). Maximum 20 per user.

- `level`: secondary school, certificate, diploma, advanced diploma, bachelor's, honours,
  postgraduate diploma, master's, doctorate, other. A user-friendly initial list; **not**
  claimed to be aligned with the Zambia Qualifications Framework.
- `status` and dates (month precision, stored as the first day of the month):

  | Status | End date |
  |---|---|
  | Currently studying (`in_progress`) | Optional; when given it is the expected completion date and may be in the future |
  | Completed | Required; not in the future |
  | Awaiting results | Required; not in the future |
  | Discontinued | Required; not in the future |

  Start date: required, not before 1950-01, at most 12 months ahead, never after the end date.

**`talent_certifications`**: `id`, `user_id` (cascade), `name` (2–150), `issuer` (2–150),
`issued_on?`, `expires_on?` (empty = does not expire), `credential_id?` (≤ 100),
`credential_url?` (https only, ≤ 2,048, never fetched by the server), `position`,
verification columns, timestamps. Index (`user_id`, `position`). Maximum 50 per user.
Issue date: not before 1950-01, not in the future. Expiry: not before the issue date
(may be in the future). An **Expired** label is shown when the expiry month has passed;
it is a date fact only and implies nothing about authenticity or fraud.

**Database constraints** (API validation mirrors all of them and adds the
time-relative rules, which cannot be CHECK constraints in PostgreSQL):

| Table | Constraint |
|---|---|
| both | `verification_status = 'self_declared'` and `verified_by`, `verified_at`, `verification_note` IS NULL (M2) |
| both | dates are the first day of a month |
| education | `level` in the 10 values; `status` in the 4 values |
| education | `status = 'in_progress' OR end_date IS NOT NULL` |
| education | `end_date IS NULL OR end_date >= start_date` |
| education | `start_date >= '1950-01-01'` |
| certifications | `expires_on IS NULL OR issued_on IS NULL OR expires_on >= issued_on` |
| certifications | `issued_on IS NULL OR issued_on >= '1950-01-01'` |
| certifications | `credential_url IS NULL OR credential_url LIKE 'https://%'` |
| both | `position >= 0`; text length limits as above |

API only (relative to the current month in Africa/Lusaka): start ≤ now + 12 months;
completed / awaiting results / discontinued end date ≤ now; issue date ≤ now; the
20 / 50 record limits.

**Deleting** a record removes it permanently; the audit log keeps a field-free entry.
In Stage 6, evidence links (`talent_evidence`) are removed with the record; the documents
themselves follow D-039.

**Not collected (D-035):** NRC or any national ID number, date of birth, gender.

#### 1b. Skills catalogue, skills and languages: final Stage 4 design (D-055 to D-070)

> **Status: final plan, approved by IAZ (D-072). Implemented in checkpoints 4.1 (`adf1244`), 4.2 (`97b1f92`) and 4.3 (P1–P8, §1c); Stage 4 accepted by the product owner with two documented exceptions (D-087).**
> It applies the accepted product principle (§0, D-062): **low barriers to entry,
> user-controlled talent profiles, employer-led assessment.** Where it differs from the
> earlier summary rows in §1 and §2 (marked "see §1b"), this subsection prevails.

**What changes for users:** a youth user can describe **any** skill or language straight
away. They choose from the IAZ catalogue when their item is there, or type their own
wording when it is not. Custom entries appear on the profile immediately and can be used
straight away. Nothing waits for IAZ, and a missing catalogue entry never blocks the
profile or (from M3) applications. The catalogue exists for consistency, search,
filtering and future matching, **not** as a gate (D-064, D-065, D-069).

**Catalogue (IAZ-maintained, D-055, D-056, D-069)**

**Governance (D-069, D-072):** IAZ has approved the 13 initial categories and their definitions
(below, submitted with this plan). A **designated IAZ catalogue team** reviews the starter
catalogue before production seeding and maintains it afterwards (adding skills and
aliases, standardising common terms, retiring entries) as an **operational
responsibility** under these IAZ-approved rules. No Board approval is needed for
individual skills or aliases. Catalogue work never gates, edits or removes a user's
profile entry.

**`skill_categories`** (seeded insert-only like skills, then maintained in the admin
screens by catalogue managers (D-071); stable slugs, active / inactive / retired, never deleted): `id`, `slug` (unique), `name`,
`description`, `status`, `sort_order`. Initial 13 categories, **approved by IAZ (D-072)**:

| Slug | Name | Definition |
|---|---|---|
| `digital-ict` | Digital and ICT | Using, building and supporting computers, software, networks, data systems and digital tools |
| `business-admin` | Business, finance and administration | Running organisations: management, accounting, finance, procurement, human resources and office administration |
| `sales-marketing` | Sales, marketing and customer service | Promoting and selling products and services, and supporting customers |
| `creative-media` | Creative arts, design and media | Visual and performing arts, design, writing, photography, film, broadcasting and content creation |
| `engineering-trades` | Engineering, mining, construction and technical trades | Designing, building, installing, operating and repairing structures, machines, mines and electrical or mechanical systems, including artisan trades |
| `health-care` | Health, care and social services | Supporting people's health and wellbeing: clinical and community health, counselling, social work and care |
| `agriculture-environment` | Agriculture, natural resources and environment | Farming, livestock, fisheries, forestry, conservation and environmental management |
| `education-training` | Education and training | Teaching, training, tutoring, curriculum development and learning support |
| `hospitality-tourism` | Hospitality, tourism and food | Hotels, restaurants, catering, food preparation and processing, travel and tourism services |
| `law-public` | Law, governance and public service | Legal work, compliance, public administration, policy, and community and civic leadership |
| `research-data` | Research, science and data | Scientific and social research, laboratory work, statistics, monitoring and evaluation, and data analysis |
| `transport-logistics` | Transport, logistics and supply chain | Moving, storing and distributing people and goods, including driving, transport operations, fleet management, warehousing, inventory control, freight, cargo handling, clearing and forwarding, distribution and supply chain coordination (procurement administration stays under Business, finance and administration) |
| `transferable` | Transferable and personal skills | Skills used in any job: communication, teamwork, leadership, problem solving, time management and adaptability |

**`skills`**: `id` (uuid, the identifier used for future matching), `slug` (unique,
**immutable**: a trigger rejects changes), `name` (2–80, display, editable by IAZ),
`name_key` (normalised name, **unique**), `skill_category_id` (FK, restrict), `skill_type`
(`technical` | `transferable`), `description?` (≤ 300), `status` (`active` | `inactive` |
`retired`), `source` (`iaz` | `custom_term` | `external`), `replaced_by_skill_id?` (FK skills,
restrict; only when `retired`, never itself), `external_scheme?`, `external_code?`,
`external_uri?` (present, **unused in M2**; scheme and code both set or both NULL; unique
(`external_scheme`, `external_code`)), `created_by?` (FK users, set null), timestamps.

**`skill_aliases`**: `id`, `skill_id` (FK, cascade), `alias` (2–80), `alias_key` (unique),
timestamps. Used for search ("MS Excel" → Microsoft Excel) and later external mapping.

- **Normalisation (`name_key`, `alias_key`, and custom entries):** Unicode NFKC, lower case,
  trimmed, internal whitespace collapsed, punctuation removed **except** `+`, `#` and `.`
  inside a word (so `C++`, `C#` and `.NET` stay distinct from `C`).
- **Catalogue duplicate prevention in the database:** unique `name_key`; unique `alias_key`;
  a trigger rejects an alias equal to any skill's `name_key` and vice versa.
- **Statuses:** only `active` skills appear in search and can be newly chosen; existing
  selections of inactive or retired skills keep working (D-045). A retired skill may name a
  replacement, which the user is **offered**; profiles are never changed automatically.
- **Starter catalogue:** versioned file `database/data/skills.json` (about 200 skills,
  drafted for IAZ review, `source = iaz`), seeded idempotently and **insert-only**; after
  seeding, the database maintained in the IAZ admin screens is the source of truth. The
  designated catalogue team reviews the draft before production seeding; a development
  copy may be seeded locally for testing.
- **External classification (ESCO):** not integrated in Stage 4; the `external_*` columns and
  aliases allow a later, separately approved mapping.

**Profile data (D-057, D-058, D-064, D-065)**

**`talent_skills`**: `id`, `user_id` (cascade), **either** `skill_id` (FK skills, restrict)
**or** `custom_name` (2–80, plain text) with `custom_key` (normalised), never both (CHECK),
`proficiency` (`beginner` | `intermediate` | `advanced` | `expert`), `experience?`
(`lt_1` | `1_2` | `3_5` | `gt_5` years), `is_top` (boolean, default false), timestamps.
Partial unique indexes: (`user_id`, `skill_id`) where `skill_id` is set; (`user_id`,
`custom_key`) where custom. A custom entry whose key equals an **active catalogue name or
alias** is not refused: the form offers the catalogue skill ("Did you mean Microsoft
Excel?"), and the user may still keep their own wording. Maximum **50** skills and **5** top
skills per user (API with a row lock; top count also enforced by a trigger). Listed as top
skills first, then by proficiency, then name. No verification columns.

| Proficiency | Definition shown to the user (self-assessed) |
|---|---|
| Beginner | I am learning this. I have used it in training or with guidance. |
| Intermediate | I can use this on my own for everyday tasks. |
| Advanced | I can handle complex tasks without help and can guide others. |
| Expert | I have deep, proven experience and can teach or lead others in it. |

**`talent_languages`**: `id`, `user_id` (cascade), **either** `language_id` (FK existing
`languages`, restrict; **no new language table and no change to it**) **or** `custom_name`
(2–60) with `custom_key`, never both (CHECK), `mode` (`spoken` | `signed`, default
`spoken`), `level` (`basic` | `intermediate` | `fluent`: speaking or signing, and
understanding), `written` (`none` | `basic` | `intermediate` | `fluent`),
`is_first_language` (boolean; **several allowed**), `position`, timestamps. Partial unique
indexes per user on `language_id` and on `custom_key`. Maximum **15** entries per user in
total, catalogue and custom alike (no separate or lower limit for custom languages), ordered by
the user (exact-set reorder, as in Stage 3). Examples: a user whose language is not yet
listed types "Lamba" and continues; a Deaf user types "Zambian Sign Language", chooses
**Signed**, and it is usable immediately.

| Level | Speaking or signing (and understanding) | Written (reading and writing) |
|---|---|---|
| None | (not offered) | I do not read or write this language |
| Basic | Simple everyday phrases | Short, simple texts |
| Intermediate | Everyday conversations and routine work topics | Everyday messages and documents |
| Fluent | Easily, including complex or formal topics | Complex and formal documents |

Two simple questions per language, in plain words; the form says "signing" instead of
"speaking" when **Signed** is chosen. Self-assessments, not CEFR certification. "First
language" is a separate tick box and a user may tick it for more than one language.

**How custom entries display:** custom skills and languages appear exactly like catalogue
entries on the user's profile, Summary and (later) CVs, with the same "Self-declared"
badge. They are not marked as inferior. The data keeps the distinction between custom
and catalogue entries, and **both** are intended to be available to future employer search
and matching (M3), subject to normal data-quality controls and the user's privacy and
consent settings.

#### Catalogue curation from custom entries (replaces the proposed suggestion queue, D-064)

There is **no approval queue for users.** Instead, IAZ improves the catalogue from what
people actually write:

**`catalogue_terms`**: `id`, `kind` (`skill` | `language`), `term_key` (normalised),
`sample` (one representative spelling, ≤ 80), `status` (`open` | `added` | `aliased` |
`dismissed`), `resulting_skill_id?` / `resulting_language_id?`, `reviewed_by?` (set null),
`reviewed_at?`, `review_note?` (internal, ≤ 500), timestamps. Unique (`kind`, `term_key`).
**This table holds no user identifiers.** The number of users is counted live from the
profile tables. A term enters the review list **only when 3 or more users** use it. This
threshold is **only a trigger for anonymous, aggregated catalogue review** (so a reviewer
cannot single out an individual from a rare term). It is **never** a condition for
displaying or using a custom entry: a skill or language used by one person is shown and
usable exactly like any other (D-069).

- **Standardise:** the catalogue team creates a skill (or, for languages, adds an entry
  via the D-045 config + seeder) or adds the term as an alias of an existing skill.
- **Effect on profiles:** standardisation **never silently replaces or removes** a user's
  original entry. Users with that custom entry see "This is now in the catalogue: link
  it?". Linking is **their choice**, keeps their proficiency and is one click. Nothing
  changes on a profile automatically, and a dismissed term stays on profiles unchanged.
- **Dismiss:** for terms that are not catalogue material (for example a job title). This
  has **no effect on any profile** and sends no message to anyone.
- **Abuse:** offensive or harmful text in custom entries is handled by the platform's
  abuse-reporting and moderation process (M10 requirement, D-067), not by pre-approval.
  Stage 4 applies ordinary safeguards: plain text only, length limits, rate limits,
  rendered escaped.

#### Catalogue administration (D-056)

IAZ admin workspace (`/app/admin/skills`, `/app/admin/catalogue-terms`, needs
`skills.catalogue.manage`, held by `iaz_catalogue_editor`, `iaz_admin` and `super_admin`,
D-071): manage categories (create, edit, status); search and filter skills; create and edit skills (name,
category, type, description); add and remove aliases; change status (active, inactive,
retired, with optional replacement); review frequent custom terms (add, alias, dismiss).
No automatic merging of skills on user profiles. Skills reporting and analytics are M10.

#### Deletion, retirement and history

| Data | Behaviour |
|---|---|
| Skill, category, language | Never deleted once referenced (FK restrict); retired instead |
| Alias | May be removed by IAZ (audited) |
| `talent_skills`, `talent_languages` (catalogue or custom) | User edits and removes freely (removal confirmed in the UI); field-free audit entry kept; removed with the account |
| `catalogue_terms` | Contains no personal data; kept as catalogue history |

#### Stage 4 API (`/api/v1`, D-057, D-069)

Youth routes: `auth:sanctum`, `active`, `verified`, `can:workspace.talent.access`; owned
records resolved within the user's data (404 otherwise). Writes return `{data, completeness}`
like Stage 3. **Approved change from §2 (D-057, D-069):** individual record endpoints replace
the earlier "`PUT` replace set" (finer audit, no lost updates between tabs, consistent with Stage 3).

| Endpoint | Body / notes | Rate limit |
|---|---|---|
| `GET reference/skill-categories` | Active categories | — |
| `GET reference/skills?search=&category=&limit=` | Active skills only; `search` ≥ 2 characters or `category`; names and aliases, case-insensitive, prefix matches first; returns `id`, `name`, `category`, `type`, `matched_alias?`; `limit` ≤ 20 | `reference-search` 60/min/user |
| `GET me/talent/skills` | Catalogue and custom entries; retired skills include `replaced_by`; custom entries include `catalogue_match?` when the term is now in the catalogue | — |
| `POST me/talent/skills` | `{skill_id}` **or** `{custom_name}`, plus `proficiency, experience?, is_top?`; inactive/retired skill → 422; duplicate → 422; 51st → 422; 6th top → 422 | `talent-profile` (30/min) |
| `PATCH me/talent/skills/{id}` | Partial (D-054): `proficiency`, `experience`, `is_top`, `custom_name` (custom only), or `skill_id` (only to link a custom entry to its catalogue match or a retired skill to its replacement) | `talent-profile` |
| `DELETE me/talent/skills/{id}` | 204 | `talent-profile` |
| `GET/POST me/talent/languages`, `PATCH/DELETE …/{id}`, `PUT …/order` | `{language_id}` **or** `{custom_name}`, plus `mode, level, written, is_first_language`; duplicate → 422; 16th → 422; exact-set reorder; `PATCH` may link a custom entry to a reference language at the user's request | `talent-profile` |

Admin routes: `auth:sanctum`, `active`, `verified`, `can:workspace.admin.access`,
`can:skills.catalogue.manage`; rate limit `catalogue-admin` 60/min/user.

| Endpoint | Notes |
|---|---|
| `GET admin/skills?search=&status=&category=` | All statuses, paginated |
| `POST admin/skills`, `PATCH admin/skills/{id}` | Name, category, type, description, status, replacement; slug generated once, never editable |
| `POST admin/skills/{id}/aliases`, `DELETE admin/skills/{id}/aliases/{alias}` | Collision with any name or alias → 422 |
| `GET admin/catalogue-terms?kind=&status=` | Terms used by ≥ 3 users (review trigger only); counts only, no identities |
| `POST admin/catalogue-terms/{id}/add`, `…/alias`, `…/dismiss`, `…/reopen` | Catalogue changes only; never edits profiles |

**Audit events** (field names and record ids only, never typed text or values):
`talent.skill_added|updated|removed|linked`, `talent.language_added|updated|removed|reordered|linked`,
`catalogue.skill_created|updated|status_changed`, `catalogue.alias_added|removed`,
`catalogue.term_added|aliased|dismissed|reopened`.

**Privacy:** skills and languages are private profile data, visible only to the owner in M2
(employer discovery with consent is M3, D-042). Custom text is stored as plain text and
rendered escaped. Catalogue reviewers see aggregated terms only. The Stage 8 data export
includes skills and languages, custom ones included.

#### Stage 4 frontend

Within the existing My Talent Profile layout and design system (no workspace redesign, no new
dependencies):

- **Skills** (`/app/talent/profile/skills`; the "Later update" tab becomes available):
  - "Self-declared" note; empty state "No skills added yet", with guidance to add the
    strongest skills first.
  - **One search box for everything:** an accessible combobox (WAI-ARIA 1.2 pattern, built on
    the existing `Input`): debounced search from 2 characters; catalogue results show the
    name, category and "also known as …"; skills already added show "Added"; the last
    option is always **"Add '<what you typed>' as your own skill"**, so a missing catalogue
    entry never stops the user. A live region announces the result count; fully keyboard operable.
  - Proficiency radio buttons with the definitions, optional experience, "Top skill" box
    (disabled with an explanation at 5).
  - Cards: name, category (catalogue only), proficiency, experience, "Top skill" and
    "Self-declared" badges, Edit and Remove (on-page confirmation, as in Stage 3).
  - Optional prompts, never blocking: "This is now in the catalogue: link it?" for custom
    entries; "No longer in the catalogue" with "Switch to <replacement>" for retired skills.
- **Languages** (`/app/talent/profile/languages`, a separate tab after Skills, approved): the
  same search pattern over the existing languages plus "Add '<typed>' as your language";
  "Spoken" or "Signed"; two simple level questions with definitions; "This is a first
  language" box (any number); ordered list with Move up/down.
- **Summary:** Skills (top skills first, with proficiency) and Languages (with levels and
  first-language marker).
- **Admin:** skills catalogue list/edit and frequent-terms review, in the existing admin
  workspace layout (pattern of the role-requests page).
- **Mobile and accessibility:** 390 px without horizontal scrolling; all controls labelled;
  errors linked to fields; touch targets ≥ 44 px; axe WCAG 2.1 A/AA with no serious or critical
  violations on every new page (empty, filled, desktop, mobile).

#### Profile completion in Stage 4 (D-070)

**Unchanged: the existing 8-item calculation (D-050) is retained.** Skills and languages
are available profile sections but **not** completion requirements; no ninth or tenth
item is added and no existing user's percentage changes. Stage 4 does not change
`ProfileCompleteness`; the existing tests keep asserting the same 8 items and
percentages, and a new test confirms that adding skills or languages leaves the
percentage unchanged. Any future change to the completeness
model must be a deliberate, documented decision that considers existing users.

#### Delivery (D-061, D-069)

| Checkpoint | Contents | Commit |
|---|---|---|
| **4.1 Skills and Languages** | Catalogue tables and seed (categories, starter skills, aliases), skill search, user skills and languages (catalogue and custom), Skills and Languages tabs, Summary | Committed `adf1244` |
| **4.2 Catalogue administration and aggregated review** | `skills.catalogue.manage` holder role, admin skills and alias screens, `catalogue_terms` review, the "now in the catalogue: link it?" prompt | Committed `97b1f92` |
| **4.3 Custom-entry moderation** (§1c) | Exact-term restrictions, owner notices, appeals, the mandatory visibility filter | Committed per phase: `84d158d` (P1–P2), `7f3162d` (P3), `b8491ff` (P4a), `f35268f` (P4b), `9745c01` (P5), `1521e6f`, `8ea12ef`, `8486a13` (P6), `5055107` (P7), `eea167e` (P8); P1–P8 implemented, tested and committed; Stage 4 accepted with two documented exceptions (D-087) |

Each checkpoint has its own report, regression, browser evidence and approval gate.

#### 1c. Checkpoint 4.3: custom-entry moderation (D-075 to D-081)

> **Status:** approach and policy decisions accepted by IAZ (D-075). This detailed design
> (D-076, revision 7) remains **proposed**: full revised-plan approval is pending; P1–P6 are
> implemented, tested and committed under phase-by-phase IAZ authorisation. Implementation
> decisions D-077 to D-080 are accepted; D-081 is accepted for P5 only; D-082 for P6 only.
> **Implemented, tested and committed:** P1–P2 data, permissions, restrictions and the visibility
> filter (`84d158d`); P3 appeals and exceptions (`7f3162d`); P4a identity access, owner notices
> and read-state, renewal and the scheduler (`b8491ff`); P4b account-deletion service and
> database guard (`f35268f`); P5 two-person redaction API and database safeguards (`9745c01`,
> D-081). The P4a and P4b migrations are applied to the development database. P5's two
> migrations (the forward-only decider-check correction, then the safeguards) were applied to
> the development database `ytp` on 2026-11-29 after a verified backup
> (`ytp-pre-p5-2026-11-29.dump`, SHA-256
> `0b14d4dcef2572d6d6fc84c42e4c8cee062a9343a7a2dfa20f8d7ed9b4075d0b`): 23 migrations recorded,
> none pending; the P5 functions, triggers, indexes and corrected check match the tested
> `ytp_test` definitions; the P4b deletion guards are unchanged; and user, identity,
> role and permission, talent, consent, audit and moderation data were verified unchanged.
> The development database has no super administrator account, so redaction has not been
> tested end to end there; creating one needs a separate IAZ decision.
> **Implemented and committed (P6):** owner screens: inline notices and review requests
> (`1521e6f`), the Reviews tab (`8ea12ef`) and the Overview indicator (`8486a13`); web-only, no
> migrations; screens use the neutral wording approved on 2026-11-30 (for example "request a
> review" and a "Reviews" tab); browser and axe coverage was added in P8 (`eea167e`, D-082).
> **Implemented and committed (P7):** moderator screens (`5055107`), web-only, no migrations:
> restrictions (create, correct, lift), the pseudonymous review queue (uphold, exception,
> identity shown in-page only), identity notices (delay renewal, send now) and redaction requests
> (request, approve, reject, cancel), on `/app/admin/moderation` and its sub-pages, gated by
> `content.moderate`, with a "Content moderation" tile on the admin home.
> **Implemented and committed (P8):** browser, accessibility and concurrency (`eea167e`). The
> suite runs only against the disposable database `ytp_e2e` (`infrastructure/scripts/run-e2e-isolated.ps1`
> with `infrastructure/docker/compose.e2e.yml`; `check-stack.ps1 -E2E` uses it); global setup
> refuses to run unless connected to the expected isolated database, never `ytp` (D-082). New
> specs cover the full moderation journey (restrict, owner notice, review request, exception,
> wording change ending the exception, two-person redaction with a run-specific super
> administrator, access refusal) with axe on desktop and mobile; Stage 5; and redaction under
> genuine concurrency: four races over three rounds each resolved to exactly one outcome with no
> server errors and consistent final state (closes D-081 item 12). P8 found and fixed two WCAG
> 2.5.3 (label in name) defects: moderator action buttons and the Reviews tab unread count, now
> enforced by unit tests. Final run (2026-11-30): 63 of 63 passed; `ytp` verified unchanged by
> the runs. `ytp_e2e` is kept for future runs (its removal needs separate approval).
> Follow-up: Review and correct UUID route constraints for the pre-existing P3/P4 moderation admin endpoints (`appeals/{appeal}/…` and `identity-notices/{notice}/…`). Their UUID patterns may not currently be applied because of route declaration order. Ensure malformed identifiers return 404 rather than 500. Track this as separate follow-up work; do not expand P5 scope.
> Reporting by other users is a separate M3 feature. Exceptional registry access is a separate
> Stage 8 question (outside 4.3).

**Principle:** ordinary custom skills and languages stay immediately available with no approval.
Only *exact* custom wordings that IAZ has restricted are hidden from other people. Nothing is
ever deleted or rewritten. Owners always see their own entries, with the restriction and appeal
status, and can edit, remove or appeal them.

**Data** (one new migration; completed migrations unchanged)

| Table | Columns and rules |
|---|---|
| `content_restrictions` | `id`, `kind` (`skill` \| `language`), `term_key` (exact normalised wording), `reason` (5 codes), `internal_note?` (moderators only, ≤ 500), `status` (`active` \| `lifted`), `restricted_by`, `restricted_at`, `lifted_by?`, `lifted_at?`, `lift_internal_note?`. One **active** restriction per (`kind`, `term_key`) (partial unique index). Lifting keeps the row; restricting the same wording again creates a **new** row. No user identifiers. Separate from the anonymous `catalogue_terms` review |
| `content_restriction_reason_changes` | `id`, `restriction_id` (FK), `previous_reason`, `new_reason`, `rationale` (≤ 500), `changed_by`, `changed_at`. Append-only history of reason corrections; the restriction keeps its identity |
| `moderation_appeals` | `id`, `case_reference` (pseudonymous, unique, random, for example `MOD-7K3Q9X`; shown to moderators instead of a name and to the owner for their own case; never an access key), `user_id?` (owner; set NULL on anonymisation), `entry_type`, `entry_id?` (set NULL when the entry is deleted or the account is anonymised), `restriction_id` (FK, restrict), `wording?` (exact snapshot at submission; NULL only after redaction), `term_key?` (NULL only after redaction), `message?` (owner's, ≤ 500; cleared on anonymisation), `status` (`pending` \| `upheld` \| `exception_granted` \| `withdrawn` \| `superseded`), `decided_by?`, `decided_at?`, `decision_note_for_owner?` (≤ 500, shown to the appellant), `internal_note?` (≤ 500, moderators only), `anonymised_at?`, `redacted_at?`, `redaction_request_id?` (FK to the approved request), timestamps. CHECK: `wording` and `term_key` may be NULL only when `redacted_at` is set. Partial unique index: one `pending` appeal per (`entry_type`, `entry_id`) |
| `moderation_exceptions` | `id`, `appeal_id` (FK), `restriction_id` (FK), `entry_type`, `entry_id?`, `wording_hmac` (HMAC-SHA-256 of the exact appealed wording with a dedicated key, so the text is not stored a second time), `hmac_key_version`, `rationale` (moderator, ≤ 500), `granted_by`, `granted_at`, `status` (`active` \| `ended`), `ended_at?`, `end_reason?` (`wording_changed` \| `entry_deleted` \| `restriction_lifted` \| `account_deleted`). Ended exceptions are never reactivated |
| `moderation_redaction_requests` | `id`, `appeal_id` (FK), `requested_by`, `redaction_reason` (`legal_requirement` \| `operational_requirement` \| `data_subject_request`), `request_rationale` (≤ 500), `requested_at`, `status` (`pending` \| `approved` \| `rejected` \| `cancelled`), `decided_by?`, `decided_at?`, `decision_rationale?` (≤ 500). CHECK `decided_by <> requested_by`. Never contains the wording |
| `moderation_identity_access` | `id`, `appeal_id` (FK), `actor_id`, `reason` (required, 10–500), `created_at`, `notice_status` (`sent` \| `delayed` \| `not_deliverable`), `delay_basis?` (`legal` \| `safety`), `delay_reason?` (≤ 500), `delay_review_due_at?`, `notified_at?`, `released_by?` (NULL for an automatic release), `release_type?` (`moderator` \| `automatic`), `not_deliverable_reason?` (`account_deleted`), `not_deliverable_at?`. Append-only for the access itself; only the notice fields change |
| `moderation_notice_delay_reviews` | `id`, `identity_access_id` (FK), `reviewed_by`, `basis` (`legal` \| `safety`), `justification` (≤ 500, fresh for each review), `reviewed_at`, `next_review_due_at`. Append-only history of each 30-day continuation |

Reason codes (D-075): `abusive` Abusive or insulting language · `discriminatory` Discriminatory or
hateful language · `sexually_explicit` Sexually explicit content · `threatening` Threatening content
· `other` Other prohibited content.

**Rules**

1. **Exact match, global, custom entries only.** A restriction matches a custom entry when the
   entry's normalised key equals `term_key` exactly, never part of a word. It affects **every**
   matching custom entry of that kind. Catalogue skills and listed languages are never affected.
   The restrict screen says: "This hides every custom entry with exactly this wording from other
   users."
2. **Saving and rewording.** Every new or edited custom entry is checked at save time. It is always
   saved and shown to its owner; if it matches an active restriction, it is hidden from others and
   the notice appears straight away.
3. **Visible to others** (the single mandatory filter, `TalentContentVisibility::visibleToOthers()`):
   an entry is visible to others if it is a catalogue entry, or its key matches no **active**
   restriction, or it has an **active exception** whose `restriction_id` is the current active
   restriction, whose `entry_id` is this entry, and whose `wording_hmac` equals the HMAC of the
   entry's current wording, computed with the exception's `hmac_key_version`. An exception granted
   under an older (lifted) restriction never overrides a new restriction for the same wording. If
   the key version is unavailable, the check fails closed (the entry stays hidden from others).
4. **Owner notices** (accessible: text label, not colour alone, announced to screen readers):
   - Hidden skill (D-075): "This skill is hidden from other users because it may not comply with
     YTP's content guidelines. You can edit it or request an IAZ review."
   - Hidden language (D-075): "This language is hidden from other users because it may not comply
     with YTP's content guidelines. You can edit it or request an IAZ review."
   - Appeal pending: "Review requested."
   - Appeal upheld: the decision note written for the owner, if any.
   - Exception granted (D-075): "IAZ reviewed this entry and approved it for visibility. This
     exception applies only to this entry and its current wording. Editing the entry ends the
     exception." This is an exception to the visibility restriction only. It is **not**
     certification or verification of the skill or language: the entry keeps its "Self-declared"
     label (D-066).
5. **Appeals never lift a restriction.** A moderator decides either *upheld* (the entry stays
   hidden) or *exception granted*. An exception covers only that entry, with exactly the appealed
   wording, under that restriction record, and never affects other users' entries. The moderator,
   time and rationale are recorded. Lifting a restriction is a separate, explicit action with the
   warning: "All custom entries with exactly this wording may become visible to other users again."
   After an upheld decision the owner may appeal the same wording again, within the limits of
   rule 7 (D-077).
6. **Changes while an appeal is pending, or after an exception.** The appeal keeps its wording
   snapshot.
   - The owner edits the wording: a pending appeal becomes `superseded` and an active exception
     ends (`wording_changed`). The new wording is checked afresh; if it is still restricted, the
     owner may appeal again (within the limits).
   - The owner deletes the entry: a pending appeal becomes `withdrawn` and an active exception ends
     (`entry_deleted`). `entry_id` is set to NULL and the records are kept.
   - The owner withdraws the appeal: `withdrawn`.
   - The restriction is lifted: pending appeals become `superseded` and exceptions end
     (`restriction_lifted`).
   - A decision always refers to the snapshot wording. It can never apply to a different wording.
7. **Appeal limits** (D-075): one pending appeal per entry, and at most 10 appeal submissions per
   user in any rolling 24 hours. The count includes every submission, including withdrawn and
   superseded ones, so repeated edits cannot bypass it. Enforced server-side. The appeal form
   says: "You can request up to 10 reviews in any 24 hours." When the limit is reached the API
   returns 429 with a `Retry-After` header and `retry_at` (when the oldest counted submission
   leaves the 24-hour window), and the page says when the user can try again.
8. **Decision notes.** `decision_note_for_owner` is shown to the appellant. The moderator screen
   reminds: "Visible to the user. Do not include internal discussion, personal information or
   security details." `internal_note` fields are visible only to `content.moderate` holders.
9. **Catalogue conflict safeguard.** Catalogue managers cannot create a skill name or alias, rename
   a skill, or reactivate a skill or alias whose normalised form exactly matches an **active**
   restriction of kind `skill`. They receive a neutral message: "This name can't be used in the
   catalogue. Choose a different name." It reveals nothing about usage, users or moderation, and
   catalogue editors see no restriction records. Restricted wordings also drop out of the anonymous
   catalogue review list without explanation. (Listed languages come from configuration (D-045):
   the configuration review checks them.)
10. **No disclosure of usage.** Restrict and lift responses are identical whether or not anyone uses
    the wording. Moderation listings show no usage counts.
11. **Account deletion** (D-075, retention to be reviewed): appeals are anonymised rather than
    deleted, by the central `AccountDeletionService` (D-078). `user_id` and `entry_id` are set to
    NULL, `message` is cleared and `anonymised_at` is set. Status, reasons, decisions, decision notes, the wording snapshot and timestamps are kept
    as the minimum moderation history, and exceptions end (`account_deleted`). **The wording
    snapshot, decision notes and retention periods are flagged for IAZ data-protection and
    retention review before production;** no final retention period is set here.
12. **Redaction (two-person control, D-075).** Where legally or operationally required:
    - a `content.moderate` holder **requests** redaction of an appeal's wording snapshot, giving a
      reason code and rationale;
    - a **different `super_admin`**, holding `moderation.redaction.approve` (D-077), approves or
      rejects it with a rationale. The requester can never
      approve their own request, even as a `super_admin` (enforced in the API and by a database
      CHECK). Production must have **at least two named, active `super_admin` accounts** so
      independent approval is always possible (see "Operational requirements" below);
    - on approval, the appeal's snapshot (`moderation_appeals.wording` and `term_key`) is cleared,
      `redacted_at` and `redaction_request_id` are set, and the appeal shows "Wording redacted
      from this appeal".

    **Scope:** this redacts **only the historical wording snapshot held by the appeal**. It does
    not delete or alter the owner's original skill or language entry, the global restriction
    record (`content_restrictions.term_key`), or the keyed hash in any exception
    (`moderation_exceptions.wording_hmac`, still needed to match an active exception). Copies of
    the wording may therefore remain in those records, and neither the screens nor the API say
    that the wording has been erased everywhere. A broader erasure request (for example, to remove
    every copy, including the profile entry or restriction record) goes through a **separate,
    audited data-protection process**, subject to IAZ's data-protection review and applicable
    obligations; it is not part of 4.3.

    The request, approval or rejection, rationales, timestamps and outcome are recorded in
    `moderation_redaction_requests`. The redaction process never writes the wording into the
    request, the audit log or any other record, so the audit trail does not reproduce the redacted
    snapshot. Audit entries (`moderation.redaction_requested`, `…_approved`, `…_rejected`,
    `…_cancelled`) hold ids, actors and reason codes only.
13. **Pseudonymous queue.** The appeals queue shows a case reference, the appealed entry type,
    wording snapshot, message, restriction reason and the case's history, but **not** the
    appellant's name. If identity is genuinely needed for one case, the moderator enters a
    documented reason (10–500 characters). The access is recorded in `moderation_identity_access`
    and audited (`moderation.identity_revealed`), and only then are the name and email shown.
14. **Restricting a wording that is also in the catalogue.** Allowed. If the exact wording is also
    an IAZ catalogue name or alias, the moderator sees a warning before confirming: "This wording
    is also a catalogue skill or alias. The restriction affects custom entries only; the catalogue
    entry and its aliases are not affected." The restriction is never blocked for this reason.
15. **Correcting a restriction reason.** A moderator can correct the reason without lifting and
    re-creating the restriction. The restriction keeps its id and history; the previous and new
    reason, moderator, time and rationale are recorded in `content_restriction_reason_changes` and
    audited (`moderation.reason_corrected`). Existing valid exceptions stay in force. Lifting
    remains a separate action.
16. **Identity-access notice (D-075).** The appellant is told in-app, on their own moderation
    page: "An authorised IAZ moderator accessed your identity for case MOD-7K3Q9X on 29 Nov
    2026." No investigation details are given. The notice is sent at the time of access unless the
    moderator records a documented **legal or safety** reason for delaying it (`delay_basis`,
    `delay_reason`, audited as `moderation.identity_notice_delayed`). Delay reasons are never
    shown to the appellant.
    - **30-day review (D-075):** each delayed notice has `delay_review_due_at` 30 calendar days
      ahead. **Before** that deadline a `content.moderate` holder may renew the delay with a
      **fresh** legal or safety justification (`moderation_notice_delay_reviews`, audited as
      `moderation.identity_notice_delay_renewed`), which sets the next deadline 30 days later.
      Renewal at or after the deadline is refused (409). There is no absolute maximum delay.
    - **Release by a moderator** as soon as the justification no longer applies (`release_type`
      `moderator`, `released_by`, `notified_at`, audited as `moderation.identity_notice_sent`).
    - **Automatic release at the deadline (D-075):** if no renewal has been recorded by
      `delay_review_due_at`, the notice is released automatically (`release_type` `automatic`,
      `released_by` NULL, `notified_at`) and audited as `moderation.identity_notice_auto_released`
      with the time and the reason `delay_review_expired`. The user then sees it through the
      normal in-app notice on their moderation page. If the account no longer exists, the notice is
      recorded as `not_deliverable` (`account_deleted`) instead, with the same audit trail.
    - **Idempotent processing:** a scheduled command (`ytp:release-overdue-identity-notices`,
      every 5 minutes) updates each due row with a single conditional update
      (`WHERE notice_status = 'delayed' AND delay_review_due_at <= now()`, inside a transaction
      with a row lock). Only the run that changes the row writes the audit event, so a notice is
      never released, audited or shown twice, even if runs overlap or repeat. As a backstop, the
      same idempotent release also runs before the owner's moderation page or a moderator list is
      served, so a missed schedule run never keeps an expired delay in force.
    - **Upcoming deadlines** (within 7 days) are listed first in the moderation area so moderators
      can renew in time if a justification still applies.
    - **Deleted accounts (D-075):** if the appellant's account is deleted while a notice is delayed,
      or before it can be shown, the notice becomes `not_deliverable` with `account_deleted` and
      the time, audited as `moderation.identity_notice_not_deliverable`. The access record and its
      audit event are kept. Accounts are never recreated and no contact details are kept in order
      to deliver notices.
17. **Case references for owners (D-075).** Owners see the case reference of each of their own
    appeals and can quote it to IAZ support. A case reference is random and is **never** an access
    key: every owner endpoint is scoped to the signed-in user, no owner endpoint accepts a case
    reference, and moderators look cases up only within `content.moderate` routes. Knowing
    someone else's reference reveals nothing.

**Implementation decisions (D-077, D-078)**

*Exception keys (HMAC).* Exceptions store `wording_hmac`, the HMAC-SHA-256 of the **exact**
appealed wording (not the normalised form), and `hmac_key_version`.
- Keys come from a dedicated, versioned secret set, `MODERATION_HMAC_KEYS`
  (`v1:<base64>,v2:<base64>`), with `MODERATION_HMAC_CURRENT` naming the version for new
  exceptions. **Never `APP_KEY`**, so application deployments and `APP_KEY` changes do not affect
  matching.
- Each exception is matched with the key version stored on it, so active exceptions keep
  matching across deployments and rotations.
- **Rotation:** add a new version and make it current. Old versions stay configured while any
  active exception uses them. `ytp:rekey-moderation-exceptions` re-hashes active exceptions under
  the current key, only after confirming the entry's current wording still matches the stored
  HMAC. A version is removed only when nothing references it.
- **Recovery:** keys are backed up with the other production secrets (M11 secrets procedure). If
  an exception's key version is unavailable, matching **fails closed**: the entry stays hidden
  from others until the key is restored or a moderator grants a new exception. A health check
  lists affected exceptions by id and key version only, never their wording.
- **Local and test keys:** developers generate a strong random key in their local `.env` (never
  in Git or reports); `.env.example` has a placeholder only; tests use a fixed test key.

*Owner presentation.* Notices appear inline on Skills and Languages, in a new **IAZ Reviews** tab
under My Talent Profile (case references, decision notes for the owner, identity-access notices)
and as a small indicator on the Overview page. No general notification system is built in 4.3.
Owners never see internal restriction reasons; only the approved neutral notice is shown.

*Owner screens (P6, D-082; implemented in `1521e6f`, `8ea12ef` and `8486a13`, with the neutral
screen wording approved on 2026-11-30).* Web-only: the owner APIs already exist
(P2–P5) and are unchanged; the inline moderation status keeps no appeal id.
- **Skills and Languages:** each card renders its `moderation` status inline with the rule 4
  texts (hidden, "Review requested." with the case reference, the upheld decision note, the
  exception text with the "Self-declared" label kept), and offers "Request a review" with an
  optional message (≤ 500 characters) and the rule 7 limit text. A 429 shows the actual retry
  time from `retry_at` (the API client keeps `retry_at`); other errors are shown against the
  field or as a clear message.
- **Reviews tab** (`/app/talent/profile/reviews`, with a small text unread count): the
  owner's own appeals only, with case reference, the D-082 status label, the wording or "Wording
  redacted from this appeal", entry removed, dates, the owner's decision note and released
  identity notices (rule 16 wording); "Withdraw" for pending appeals (the only place withdrawal
  is offered); loading, empty and error states. After the list is displayed it is marked read
  with that response's `as_of`.
- **Overview:** a small indicator, only when unread updates exist, linking to Reviews.
- **Display rules:** labels map only the five appeal statuses; any other value shows "Status
  unavailable", never one of the five labels and never the raw value; dates are en-GB in the browser's
  time zone, with the time for `retry_at`; the UI never reconstructs redacted wording, shows a
  reason, internal note or moderator identity, or stores appeal content beyond component state.
- **Tests:** component tests for every notice state, the appeal form (limit text, length, 422,
  409, 404, 429 retry time), the reviews list (labels, redaction text, entry removed, identity
  notices, empty and error states, unread markers, mark-read with `as_of`), the tab count, the
  Overview indicator and the API client's `retry_at`; and the existing API tests for the owner
  endpoints. P6 testing is limited to component and API tests: no P6 browser test runs against
  `ytp`, and P6 adds no test-generated records to it. All P6 browser coverage (rendering,
  navigation, empty states, accessibility with axe at desktop and 390 px, and the full owner
  moderation journey) is scheduled for P8's isolated test environment (D-082 item 1).
- **Regression (D-082 item 1):** `infrastructure/scripts/check-stack.ps1` **without** `-E2E`, which
  runs the service health checks (nine services), the scheduler check, the API health endpoint
  (read-only), the web `/status` page, the full API test suite (on `ytp_test`) and Pint. The
  script does not run web checks, so the web unit and component tests (`npm run test`), lint
  (`npm run lint`) and typecheck (`npm run typecheck`) are run separately in `apps/web`. No
  Playwright or other browser test runs against `ytp`; the full browser suite (`npm run e2e`,
  all stages) is deferred to P8's isolated test environment.

*Re-appeal.* After an upheld decision the owner may appeal the same wording again, within the
rolling 24-hour limit. An upheld decision never lifts the restriction or grants an exception.

*Redaction approval.* A dedicated permission, `moderation.redaction.approve`, held **only** by
`super_admin`, is required to approve or reject. The different-person rule stays in the API and in
the database CHECK (`decided_by <> requested_by`).

*Account deletion (D-078, implemented in P4b, D-080).* All account deletion goes through a central
`AccountDeletionService`. In one database transaction it anonymises appeals, ends exceptions
(`account_deleted`), marks delayed (not yet sent) identity notices `not_deliverable`, writes every
audit event through `AuditLogger` (`identity.account_deleted` plus one moderation event per record
changed, ids and codes only), and then deletes the user (profile rows cascade as today).
A database guard on `users` stops other deletion paths:
- **Marker:** inside its transaction the service calls
  `set_config('ytp.account_deletion', '<id of the user being deleted>', true)`. The final `true`
  makes the setting **transaction-local**: it disappears at commit or rollback and never leaks
  to other transactions or pooled connections. The service always runs inside a transaction,
  sets the marker immediately before the delete and clears it immediately after, so one marker
  authorises exactly one deletion (D-080).
- **DELETE:** a `BEFORE DELETE ... FOR EACH ROW` trigger raises an exception unless
  `current_setting('ytp.account_deletion', true)` equals the id of the row being deleted. Bulk
  deletes, stray Eloquent `->delete()` calls and ad hoc SQL fail with a clear message. The marker
  names one user, so it cannot authorise deleting anyone else.
- **TRUNCATE:** row triggers do not fire on TRUNCATE, so a statement-level `BEFORE TRUNCATE`
  trigger on `users` **always** refuses it (the service never truncates). `migrate:fresh` drops
  tables (DROP fires no triggers) and is itself allowed only on `ytp_test` (D-073).
- **What it protects against:** accidental bypasses: a missed code path, an ad hoc `tinker` or
  SQL delete, a bulk delete, a truncate.
- **What it does not protect against:** the marker is a custom PostgreSQL setting that **any
  database role can set**, including the application role, so it is not a security boundary.
  Anyone able to run SQL as the application role could set the marker, and a database owner or
  superuser can disable or drop the trigger. Deliberate misuse by a privileged database operator
  is addressed by operational controls (restricted credentials, audit and access policy;
  separating migration and runtime database roles is an M11 hardening option), not by this guard.
- **Paths:** administrator deletion (future) uses the service; P4b adds no deletion endpoint.
  The E2E teardown uses a new `ytp:delete-e2e-accounts` command that calls the service for
  accounts whose email ends exactly in `@e2e.ytp.test` only, refuses to run in production and
  prints a count only. The API test that deletes a user calls the service; direct SQL is refused
  unless it deliberately sets the marker. `AccountDeletionPathTest` fails if any other
  application class deletes users or sets the marker.

*Visibility enforcement.* The architecture test fails on any reference to `TalentSkill`,
`TalentLanguage`, `talent_skills` or `talent_languages` in `app/` outside an **explicit list of
individual classes**, each with a written justification (no folders, no wildcards): the two
models; the owner-scoped controllers, requests and resources; `TalentContentVisibility`;
`CatalogueReview` (counts only); the moderation services; `AccountDeletionService`. Every listed
class has a behavioural test proving it returns only the owner's own data, or aggregates or
moderation data without profile content. A route-inventory test requires every route using those
classes to be an owner (`me/*`) or moderation route. Each future third-party path (Stage 7, Stage 8,
M3) must use `visibleToOthers()` and add its own behavioural test.

*Scheduler.* The `scheduler` service is added to `docker-compose.yml` with a health check, and
`check-stack.ps1` checks it.

*Notice read-state (D-079).* An additive migration adds a nullable `owner_seen_at` to
`moderation_appeals` and `moderation_identity_access`. A notice is unread while a decided appeal
(upheld or exception granted) or a sent identity notice has no `owner_seen_at` (or, for an appeal,
one older than its decision). `GET me/moderation/appeals` returns a server-generated `as_of`,
captured after the read-time backstop and before the list is read (one second before the current
second, because timestamps are stored in whole seconds). `POST me/moderation/notices/seen` requires
it and marks only the signed-in owner's own decided appeals with `decided_at <= as_of` and sent
identity notices with `notified_at <= as_of`, so anything decided or released after the list was
built stays unread. Invalid or future values return 422. It is idempotent; GET requests never
change read state. Delayed notices are
never counted or shown before release. The read-time backstop of rule 16 may release an overdue
delayed notice when the owner's pages are served, as designed.

*Migration testing and the development database.* Rollback and re-application are tested **only**
against `ytp_test`, with `APP_ENV=testing` and `DB_DATABASE=ytp_test` both passed explicitly and the
connected database confirmed (for example with `php artisan db:show`) before running
`migrate:rollback --step=1` and `migrate`. No rollback or migration experiments run against the
development database `ytp`. Applying the forward migration and the permission sync to `ytp` needs
**separate IAZ approval** after implementation and successful testing. Development data is
preserved.

**Access**

| Who | Can |
|---|---|
| Owner (Youth) | See their own entries with restriction, appeal and exception status; submit, view and withdraw **their own** appeals; see their own case references, decision notes written for them, and identity-access notices (another user's entry or appeal → 404) |
| `content.moderate` (**`iaz_admin`, `super_admin` only**) | Restrict, correct reasons and lift; **request** redaction (approval only by a different `super_admin` with `moderation.redaction.approve`); release delayed identity notices; see the pseudonymous appeals queue (case reference, entry, wording snapshot, message, history); decide appeals; read internal notes; reveal an appellant's identity only with a documented, audited reason |
| `iaz_catalogue_editor`, `iaz_staff`, all others | No access to restrictions, appeals, exceptions, appellant identities or moderation notes (403). Catalogue editors only meet the neutral message in rule 9 |

**Endpoints** (rate limit `moderation` 30/min/user; appeal submissions also limited by rule 7)

- `GET/POST admin/moderation/restrictions` (`{kind, term, reason, internal_note?, confirm_catalogue_overlap?}`), `POST …/{id}/correct-reason` (`{reason, rationale}`), `POST …/{id}/lift` (`{internal_note?, confirm: true}`)
- `GET admin/moderation/appeals?status=`, `POST …/{id}/uphold` and `POST …/{id}/grant-exception` (`{decision_note_for_owner?, internal_note?, rationale}` (rationale required for an exception)), `POST …/{id}/reveal-identity` (`{reason, delay_notice?: {basis: legal|safety, reason}}`), `POST …/{id}/redaction-requests` (`{redaction_reason, rationale}`)
- `GET admin/moderation/redaction-requests?status=`, `POST …/{id}/approve` and `POST …/{id}/reject` (`{rationale}`; `super_admin` only, never the requester), `POST …/{id}/cancel` (requester only, while pending)
- `GET admin/moderation/identity-notices?status=delayed`, `POST admin/moderation/identity-notices/{id}/renew` (`{basis, justification}`; before the deadline only, rule 16), `POST admin/moderation/identity-notices/{id}/release`
- `GET me/moderation/summary` (`{unseen}` for the Overview indicator; read-only), `POST me/moderation/notices/seen` (`{as_of}` from the appeals list; marks only the owner's own notices that existed by then; idempotent; D-079)
- `GET me/moderation/appeals` (own appeals with case references, decision notes and identity-access notices), `POST me/talent/{skills|languages}/{id}/appeal` (`{message?}`), `POST me/moderation/appeals/{id}/withdraw`

**Audit** (ids and reason codes only; never wording, messages or notes):
`moderation.term_restricted`, `moderation.reason_corrected` (previous and new reason codes),
`moderation.term_lifted`, `moderation.appeal_upheld`, `moderation.exception_granted`,
`moderation.exception_ended`, `moderation.identity_revealed`, `moderation.identity_notice_delayed`,
`moderation.identity_notice_delay_renewed`, `moderation.identity_notice_sent`,
`moderation.identity_notice_auto_released`, `moderation.identity_notice_not_deliverable`,
`moderation.redaction_requested`, `moderation.redaction_approved`,
`moderation.redaction_rejected`, `moderation.redaction_cancelled`,
`talent.appeal_submitted`, `talent.appeal_withdrawn`, `talent.appeal_superseded`,
`moderation.appeal_anonymised`. Account deletion also records `identity.account_deleted` (D-080).

**Requirements recorded for later stages** (D-076)

| Stage | Requirement |
|---|---|
| **Stage 7** (CVs) | CV generation, preview and export for anyone other than the owner, and any shared CV link, use `visibleToOthers()`. The owner's own CV builder shows restricted entries with the notice and leaves them out of shared or exported versions |
| **Stage 8** (registry) | Registry officers see the same filtered content as other third parties. Any exceptional investigative access needs its own permission-controlled, audited Stage 8 design decision; it is not part of 4.3 |
| **M3** (discovery, employers) | Search, discovery results, employer-facing profile views and every third-party API response use `visibleToOthers()`. Reporting by other users is designed in M3 |
| **All** | An architecture test fails if any class outside an explicit, justified class-level exception list reads `talent_skills` or `talent_languages` without the filter; each exception and each third-party path has a behavioural test (D-077) |

**Out of scope for 4.3:** reporting by other users (M3), exceptional registry access (Stage 8),
automatic detection or keyword lists, email notifications (D-075), deleting or rewriting content.

**Operational requirements (D-075; for the M11 launch checklist, not code in 4.3):**
- **At least two named, active `super_admin` accounts** in production at all times, held by
  different people, so two-person redaction approval is always possible. If fewer than two are
  active, redaction requests stay pending and the moderation home page shows a warning.
- **Account recovery and succession procedure** (to be written and approved by IAZ before
  launch): designated successors for each `super_admin`; a documented, audited recovery route
  for a lost `super_admin` account (the existing `ytp:create-super-admin` command, run only by the
  infrastructure owner with IAZ authorisation and recorded); prompt removal of roles from people
  who leave; a periodic check that at least two active `super_admin`s exist.
- This does **not** authorise recreating the development super administrator account.

**Infrastructure requirement (implemented in P4a, D-077):** automatic release needs
Laravel's scheduler. The stack had a `queue` service but no scheduler, so 4.3 adds a
`scheduler` service to `docker-compose.yml`: same API image, command
`php artisan schedule:work`, no new dependencies or ports, with a health check that
`check-stack.ps1` verifies (D-077). Until it runs, the read-time backstop above still releases
expired delays.

**Explicitly unresolved (not decided by this checkpoint):**
- **Retention and data protection:** retention periods and treatment of anonymised appeals, wording
  snapshots, decision notes, internal notes, redaction requests and identity-access logs are
  subject to IAZ's data-protection review before production.
- **Broader erasure:** the separate, audited data-protection process for erasing wording beyond
  the appeal snapshot (profile entries, restriction records, exception hashes) and the wider
  treatment of personal data await the same IAZ review. Not designed or implemented in 4.3.
- **Exception hashes are not necessarily anonymous:** `moderation_exceptions.wording_hmac` is
  keyed (D-077), so it cannot be tested without the key; but anyone holding the key can still
  guess short or predictable wording and test it, so the HMAC may still reveal the wording. The IAZ data-protection review must decide the retention and
  eventual deletion of hashes held by **ended** exceptions, as distinct from hashes still needed
  to match **active** exceptions. The matching mechanism itself is unchanged.
- **Prohibited-content clause:** the draft below is subject to separate IAZ and legal review. It is
  **not** adopted policy.

**Tests:**
- **Matching:** exact versus partial-word cases; catalogue entries never affected; both kinds;
  saving and rewording checks.
- **Visibility:** owner visibility and notices; the filter excludes entries for others.
- **Exceptions:** granted for one entry only, other users' matching entries still hidden; an
  exception ends on edit, delete or lift; an exception under a lifted restriction does not override
  a new restriction; ended exceptions are never reactivated.
- **Appeal lifecycle:** pending, edit, delete and withdraw; appeals never lift a restriction.
- **Limits:** one pending per entry; the 11th submission in 24 hours is refused, even after
  edit-supersede and withdraw cycles, with 429, `Retry-After` and a correct `retry_at`.
- **Notes:** decision notes visible to the owner; internal notes only to moderators.
- **Exception wording:** the exception notice is shown and the "Self-declared" label is kept.
- **Pseudonymous queue:** no name or email in queue responses; identity is revealed only with a
  reason (422 without), and each reveal writes an access record and an audit entry.
- **Redaction:** a request alone changes nothing; the requester cannot approve (403, also as
  `super_admin`, and a database CHECK); an `iaz_admin` cannot approve; a different `super_admin`
  approves, the appeal's snapshot is removed and "Wording redacted from this appeal" is shown;
  rejecting keeps the snapshot; the owner's entry, the restriction record and exception hashes
  are unchanged by redaction; the wording never appears in the request or the audit log.
- **Identity notice:** a reveal creates the owner's notice with the date and case reference and no
  investigation details; a delay needs a legal or safety reason, keeps the notice hidden until it
  is released, and both steps are audited.
- **Delay reviews:** renewal before the deadline needs a fresh justification (422 without) and
  writes a review row and an audit event; renewal at or after the deadline → 409; a moderator
  release shows the notice.
- **Automatic release:** at the deadline, with no renewal, the command releases the notice, writes
  `moderation.identity_notice_auto_released` with the time and reason, and the owner sees it; a
  deleted account gives `not_deliverable` instead; running the command twice, two overlapping
  runs and the read-time backstop each release, audit and show the notice **once only**; a renewed
  delay is not released.
- **Deleted accounts:** deleting the appellant's account marks pending or delayed notices
  `not_deliverable` (`account_deleted`), keeps the access record and audit event, and keeps no
  contact details.
- **Case references:** the owner sees their own reference; another user's reference grants nothing
  (no owner endpoint accepts one; other users' appeals → 404).
- **Owner screens (P6, D-082):** Skills and Languages show the exact rule 4 notices and never a
  reason or internal note; an owner can request a review (optional message ≤ 500, limit text shown,
  a 429 shows the retry time); Reviews lists only the owner's appeals with the exact D-082
  labels ("Status unavailable" for any other value, never the raw value), shows "Wording
  redacted from this appeal" and never the redacted wording, and offers
  withdrawal for pending appeals only there; viewing the list marks it read with its `as_of`, so
  later updates stay unread; the Overview indicator appears only while updates are unread; the
  tab shows the unread count; exceptions keep "Self-declared"; en-GB dates in local time;
  accessible (text labels, announced results, linked errors, 44 px targets, 390 px, axe with no
  serious or critical issues, verified in P8's isolated environment); P6 is tested with
  component and API tests only, with no browser tests against `ytp` and no test-generated
  records added to it; regression is `check-stack.ps1` without `-E2E` plus `npm run test`,
  `npm run lint` and `npm run typecheck`, all passing.
- **Catalogue overlap:** restricting a wording that is a catalogue name or alias needs the
  confirmation and works; catalogue entries remain searchable and selectable.
- **Reason correction:** the restriction keeps its id; the history row and audit entry are written;
  existing exceptions stay active.
- **Catalogue safeguard:** create, rename, alias and reactivate are refused with the neutral
  message, and the response is identical whether or not the wording is used.
- **Permissions:** catalogue editor, `iaz_staff`, youth and others 403; guests 401; `iaz_admin`
  and `super_admin` allowed; other users' appeals 404.
- **No disclosure and no deletion:** identical responses whether or not a term is used; profile rows
  unchanged by every moderation action.
- **Account deletion:** the service anonymises and audits, then deletes; deleting a user directly
  (Eloquent, bulk or SQL) is refused without the marker, and a marker for another user is refused;
  TRUNCATE is always refused; the marker does not survive the transaction; the history is kept;
  the E2E command deletes only exact `@e2e.ytp.test` accounts and refuses to run in production.
- **Exception keys:** exact wording; wrong key or changed wording does not match; rotation keeps
  active exceptions matching; rekeying verifies before rewriting; a missing key fails closed and
  the health check lists ids and versions only.
- **Re-appeal and reasons:** an upheld appeal can be followed by another within the limit; owner
  responses never include the restriction reason.
- **Migrations:** rollback and re-application on `ytp_test` only, after confirming the connected
  database.
- **Audit and architecture:** audit content; database rules; the architecture test with its
  explicit exceptions; the route inventory; a behavioural test per exception.
- **Web and browser:** web unit tests; a browser journey (restrict, owner notice, appeal, exception,
  edit ends exception); axe on desktop and mobile; full regression.

**Draft prohibited-content clause for the YTP terms of use** (for separate IAZ and legal review;
not adopted):

> *Content you add to your profile.* You are responsible for the information you add to YTP,
> including skills and languages written in your own words. Do not add content that is abusive or
> insulting, discriminatory or hateful, sexually explicit, threatening, or otherwise unlawful or
> harmful. IAZ may hide content from other users if it may not comply with these guidelines. Hidden
> content stays visible to you, is not deleted, and you can edit it or request a review by IAZ.
> IAZ does not verify or endorse information users add to their profiles.

#### 1d. Stage 5: experience, projects and links (D-084)

> **Status:** implemented and committed: 5.1 `f2b5db7` (experience), 5.2 `c763c8d` (projects),
> 5.3 `eef271d` (links), 5.4 `6dd07db` (Summary and regression); browser and axe coverage in
> P8 (`eea167e`). The three Stage 5 migrations were applied to the development database `ytp` on
> 2026-11-30 after a verified backup (`ytp-pre-stage5-2026-11-30.dump`, SHA-256
> `9b68cf643ffb2a6fbe34ca105392dac4878c74d1b012c1cf7f408ad89ed09628`): 26 migrations recorded,
> none pending; table definitions match the tested `ytp_test` definitions; the new tables start
> empty; user, role, audit, moderation, talent and consent data and the account-deletion guards
> were verified unchanged. They were applied without the required separate approval naming the
> exact migration files; the product owner retained them and accepted the resulting state
> (D-085). Accepted by the product owner (D-087).

**Rules (D-084):**
- **Experience types (9):** employment, internship, attachment, volunteering, freelancing,
  entrepreneurship, leadership, community, informal. **Project types (5):** academic, practical,
  research, achievement, other. **Link kinds (5):** portfolio, linkedin, github, website, other.
- **Limits:** 30 experiences, 30 projects, 10 links per user.
- **Dates:** the Stage 3 rule (D-048), unchanged: `YYYY-MM` against the current Africa/Lusaka
  month; start not before January 1950 and not more than 12 months after the current month; end
  required unless current, not before the start, and not in the future unless current. Experience
  uses `is_current`; project dates are optional, with no current flag (a project's end date cannot
  be in the future).
- **Text:** title and organisation 150, location 100, role 100, descriptions 1,000; link label 80;
  URLs up to 2,048, `https://` only, validated server-side and never fetched; external links
  rendered with `rel="noopener noreferrer nofollow"`.
- **Records:** owner-scoped (others' records 404), user-ordered (`PUT …/order`), audited through
  the existing owned-records events; verification columns on experiences only, fixed at
  `self_declared` (D-051); no moderation workflow; owner-only until visibility rules exist;
  profile completion unchanged at eight items (D-070).

**Checkpoints:**
| Checkpoint | Scope |
|---|---|
| **5.1 Experience** | `talent_experiences` migration (CHECKs for type, dates and `self_declared`); model, request, resource, controller and routes `me/talent/experiences` with `…/order`; the Experience page and manager; API, ownership and component tests |
| **5.2 Projects** | `talent_projects` migration (CHECKs for type, dates and `https://` URL); model, request, resource, controller and routes `me/talent/projects` with `…/order`; the Projects page; shared external-link rendering; tests |
| **5.3 Links** | `talent_links` migration (kind and `https://` CHECKs); model, request, resource, controller and routes `me/talent/links` with `…/order`; a separate Links section within the Projects page (not a profile tab, not mixed into project records); tests |
| **5.4 Summary and regression** | Experience, projects and links on the profile Summary (owner-only); completion still eight items; regression: `check-stack.ps1` without `-E2E`, `npm run test`, `npm run lint`, `npm run typecheck`, `git diff --check` |

**Testing (D-082 approach):** component and API tests at each checkpoint; browser and axe coverage
in P8's isolated environment (passed, `eea167e`). Migrations are tested on `ytp_test` only (rollback and re-application);
applying them to `ytp` needs separate approval after a verified backup. No new dependencies.

#### 1e. Stage 6: private documents and virus scanning (D-088)

> **Status:** accepted (D-088, 2026-11-30); implementation by checkpoints 6.1 to 6.5, each approved
> separately. Where this subsection is more specific than "Documents and CVs" below, §2, §4,
> §6 or §7, it prevails for Stage 6. Stage 6 is accepted before Stage 7 starts.
>
> **Implementation (2026-12-02):** checkpoints 6.1 to 6.5 are committed; how they implement this
> subsection, and where they differ from its wording (for example the quota lock in upload step 3),
> is recorded in D-092 (accepted). Migrations 600100 and 600200 are tested on `ytp_test` and applied
> to `ytp_e2e` and, through the staged approval (D-085), to `ytp`. Stage 6 is formally accepted
> (D-093).

**Accepted basis (unchanged):**
- D-038: fail closed;
- D-039: types, limits, in-use deletion, tombstones;
- D-040: documents private, axe checks;
- D-041: uploaded CVs (Stage 7);
- D-042: the ClamAV image, pinned by digest, with a 2 GiB limit;
- D-068: documents optional;
- §9: `ConcurrentDatabaseReload no`, verification at install.

**Decided in D-088:** the scope, rules and design below.

**Scope:** evidence documents, evidence links, scanning, the Documents tab and record controls,
download, retry, deletion, account-deletion integration and clean-up. `purpose = cv` is reserved
for Stage 7. Exclusions as in D-088 item 1. The only new external dependency is ClamAV.

**Data (tested on `ytp_test`; applied to `ytp` only under D-085):**
- **`…_600100_create_documents_table`:**
  - columns: `id`; `user_id` (nullable, set to null only when the account is deleted);
    `purpose`; `original_name`; `extension`; `mime_type`; `size_bytes`; `sha256`; `storage_key`;
    `scan_status`; `scan_attempts`; `scanned_at`; `scanner_version`; `threat_name`; `deleted_at`;
    timestamps.
  - checks:
    - purpose is `evidence` or `cv`;
    - the four scan states;
    - size from 1 to 5,242,880 bytes;
    - an infected or deleted document has no storage key;
    - a clean document has a scan time;
    - a document without an owner is deleted, with no name, hash or storage key.
  - a pending-scan index and a unique (`id`, `user_id`).
  - transition trigger:
    - pending can become clean, infected or failed; failed can become pending, clean or infected;
    - clean and infected are final;
    - `user_id` may only change to null together with the tombstone;
    - hash and size are immutable.
- **`…_600200_create_talent_evidence_table`:**
  - columns `user_id`, `document_id`, `record_type`, `record_id`;
  - a composite key to `documents` (`id`, `user_id`); unique per document and record;
  - an insert trigger that locks the document (`FOR SHARE`) and requires it to be clean and not
    deleted, with the record owned by the same user;
  - triggers on the four record tables remove links when a record is deleted.

**Lifecycle (short transactions, no row lock during network calls):**
- **Upload (quota reserved before storage):**
  1. the upload route refuses request bodies over 6 MB before they are buffered in full;
  2. access, rate-limit and file checks run on PHP's temporary file, and the SHA-256 is computed;
  3. a short transaction takes a per-user advisory lock, checks that the user's pending, clean
     and failed documents plus this file stay within 50 MB, and inserts the `pending` row with
     its server-generated storage key. The reservation counts at once, so concurrent uploads
     cannot together exceed the quota;
  4. the file is written to `users/{user}/documents/{id}` in the private bucket;
  5. the scan is queued; the upload is audited.

  If the storage write fails, the reserved row is removed and nothing is stored. A row is never
  scanned before its file is stored, because the scan is queued only after the write succeeds. If
  the account is deleted mid-upload, the insert fails on the missing user and nothing is stored.
  The orphan sweep is the backstop for files left by a crash between steps 4 and 5.
- **Scan:**
  1. the job reads the row; it stops if the row is missing, deleted or not pending;
  2. it increments `scan_attempts` in a short transaction;
  3. it streams the file to ClamAV with no transaction open;
  4. it writes the result with a guarded update (`WHERE scan_status = 'pending' AND deleted_at IS
     NULL AND storage_key = ?`). An update affecting no row means the document changed meanwhile,
     and the result is discarded;
  5. for an infected file, the same update clears `storage_key`, and the stored file is deleted
     after commit.
- **Attempts:**
  - at most three in total, matching the worker's `--tries=3`; the job also declares
    `$tries = 3`;
  - back-off of 30 seconds, then 2 minutes;
  - a 60-second job time limit, under the 90-second `retry_after`;
  - after the last failed attempt, `failed()` sets `failed` with a guarded update;
  - unique per document for 30 minutes.
- **Retry:** a guarded update from `failed` to `pending` (resetting `scan_attempts`), then a new
  job; at most three a day per document.
- **Download:** a link is issued only for a clean, undeleted document, to its owner. The streaming
  endpoint re-checks owner, status and tombstone at stream time.
- **Delete:** a short transaction locks the document row (`SELECT … FOR UPDATE`) and checks for
  links: links give 409 with where the document is used; otherwise the tombstone is set and the
  storage key cleared. The stored file is deleted after commit. Attaching takes the same row lock,
  so a document cannot be linked and deleted at once.

**Scanner (ClamAV):**
- the D-042 digest, verified at installation; a 2 GiB memory limit;
- a read-only `clamd.conf` override:
  - TCP 3310; a 6 MB stream limit; a 50 MB scan limit;
  - `AlertExceedsMax yes`, `AlertEncryptedDoc yes`;
  - `ConcurrentDatabaseReload no`; clean results not logged;
- signatures in a named volume, updated by the image's built-in updater;
- no published port.

Only `stream: OK` is clean; `FOUND`, including heuristics, is infected; anything else is an error.
The client is a small PHP class (`zINSTREAM`, `PING`, `VERSION`), with timeouts of 3 seconds to
connect and 30 seconds to read. Scanner availability appears in the health response and in
`GET me/documents`, and never affects API liveness. Memory is measured at checkpoint 6.1 before
the always-on configuration is confirmed (D-088 item 11).

**Security:**
- the content type sent by the browser is ignored; extension, `fileinfo` and the byte-0 signature
  must agree; encrypted PDFs and archives are rejected;
- nothing is decompressed or decoded on the server;
- storage keys come from UUIDs only;
- download names are cleaned and sent as RFC 6266 `filename*`;
- the streamed response sends a fixed type, `attachment`, `nosniff`, a sandbox CSP, `no-store` and
  `Cross-Origin-Resource-Policy: same-origin`;
- links are signed and session-bound;
- routes are UUID-constrained and owner-scoped (404 otherwise);
- uploads are limited to 10 a minute and request bodies on the upload route to 6 MB (nginx);
- credentials, keys and links never appear in logs, responses or job payloads.

**API:**
- `POST me/documents` (upload) and `GET me/documents` (list);
- `DELETE me/documents/{id}` deletes one document (409 with where it is used, if it is linked as
  evidence);
- `POST me/documents/{id}/download` returns `{url, expires_at}`;
- `GET documents/{document}/content` is the signed, session-bound stream;
- `POST me/documents/{id}/retry`;
- `PUT` and `DELETE me/talent/{collection}/{record}/evidence/{document}`, at most five per record.

Record resources list their evidence to the owner only.

**Web:**
- a Documents tab, with the §4 status wording, polling while files are pending, status changes
  announced to screen readers, a notice when the scanner is unavailable and a privacy hint about
  photo metadata;
- a "Supporting documents" section on education, certification, experience and project cards;
- an upload helper in the API client.

**Account deletion:** in its transaction, `AccountDeletionService` collects storage keys, deletes
evidence links and turns the user's documents into tombstones. It then deletes the user and, after
commit, the stored files. Audit records are kept (D-039). The `@e2e.ytp.test` cleanup uses the same
service.

| Tombstone field | Kept or cleared | Why |
|---|---|---|
| `id` | kept | audit entries refer to documents by this identifier only |
| `purpose`, `extension`, `mime_type`, `size_bytes` | kept | what kind of file existed; not identifying |
| `scan_status`, `scanner_version`, `scanned_at`, `threat_name` (infected only) | kept | the security outcome behind audited scan events |
| `created_at`, `deleted_at` | kept | when the file existed |
| `user_id`, `original_name`, `sha256`, `storage_key` | cleared | they identify the person, the file name or the content; a hash could confirm possession of a specific file |

**Sweeps (existing scheduler):**
- every 5 minutes, re-queue documents pending for more than 30 minutes, and mark those pending for
  more than 24 hours as failed;
- daily, delete stored files with no live document (skipping files under an hour old), and delete
  the stored files of documents failed for more than 30 days (tombstones kept);
- infected tombstones are shown to the owner for 30 days.

**Testing:**

| Level | Covers |
|---|---|
| Unit | The scanner reply parser, file signatures, name cleaning |
| API | Types, quota and concurrency; ownership; fails closed; races (delete during scan, attach against delete, retry, account deletion during upload and scan); the triggers; response headers; audit content; account deletion keeping tombstones and audit |
| Integration | Real ClamAV (EICAR, a clean file, an over-limit file, scanner stopped never clean) and MinIO |
| Security | Disguised files, header injection, malformed IDs, another user |
| Browser | `ytp_e2e` with the `ytp-private-e2e` bucket: the journeys, a second user blocked, axe, 390 px, 44 px measured; EICAR built in memory |
| Regression | `check-stack.ps1`, web tests, lint, typecheck, production build |

**Acceptance (Stage 6 row in §8, unchanged, plus):**

| Decision | Criteria |
|---|---|
| D-038 | Nothing usable unless clean; scanner failures are never clean; with the scanner stopped, files stay pending and then fail, with no download; EICAR becomes infected and its file is removed |
| D-039 | Types and limits; a document in use can't be deleted (409 with the list); tombstones and audit survive document and account deletion |
| D-040 | Owner-only (404 for others); never public; axe on the new pages |
| D-041 | Untouched: `cv` reserved only |
| D-042 | The pinned digest is verified; 2 GiB limit; memory measured |
| D-068 | Documents optional; completion still eight items |

**Checkpoints (one approved commit each, no co-author trailer):**

| Checkpoint | Contents |
|---|---|
| 6.0 | This documentation |
| 6.1 | ClamAV service and scanner integration, with the memory measurement |
| 6.2 | Documents API, storage, scanning lifecycle, sweeps and account deletion (migration 600100) |
| 6.3 | Evidence links (migration 600200) |
| 6.4 | Frontend |
| 6.5 | Browser and security tests, the e2e bucket, full regression |

After 6.5, the two migrations are applied to `ytp` through the staged approval (D-085).

**Risks:**
- development-host memory (decided at 6.1);
- ClamAV's first start needs internet access for signatures;
- the host antivirus may interfere with EICAR (tests build it in memory);
- the test suite depends on ClamAV;
- evidence integrity relies on triggers;
- photo metadata is kept (privacy hint).

#### 1f. Stage 7: CVs, immutable versions and PDF (D-090, D-094)

> **Status:** accepted (D-094, 2026-12-02); implementation by checkpoints 7.1 to 7.5. Builds on D-033,
> D-035, D-039, D-041, D-068, D-088 and D-090. Where this subsection is more specific than
> "Documents and CVs" below, §2 or §4, it prevails for Stage 7.
>
> **Implementation (2026-12-02):** checkpoints 7.1 to 7.6 are committed; how they implement this
> subsection, and where they differ from its wording, is recorded in D-095 (accepted; for example
> migration 700200 and version content stored as exact `json` text) and, for referees, D-096.
> Migrations 700100, 700200 and 700300 are tested on `ytp_test` and applied to `ytp_e2e` and, with
> the product owner's approval (D-085), to `ytp`. Stage 7 is formally accepted (D-097).

**Owner decisions (2026-12-02):**
- **Editing:** a built CV selects sections and individual profile items, orders its sections, and
  has its own headline and summary. Item details always come from the profile; the user corrects
  them there and refreshes the CV.
- **Contact details:** the name always; email, town/province and a phone number are each switched
  on per CV. The phone number is typed on the CV only and is never added to the profile. Never a
  photo, NRC, date of birth or gender (D-035, D-090).
- **Templates:** Classic and Modern, both single column (readable by recruiting software), no
  photos. Modern adds a subtle accent colour and sans-serif headings.

**Sections:** contact, summary, experience (work, internships, attachments and volunteering, with
their type shown), education, certifications, skills, languages, projects, links, referees (D-096: optional,
kept in the profile, at most five, each saved with the youth's confirmation of the referee's permission; a CV
can show "References available on request" instead of names). Users include or
exclude each section and each item, and reorder sections; contact is always first.

**Data (tested on `ytp_test`; applied to `ytp` only under D-085):**
- **`…_700100_create_cv_tables`:**
  - `cvs`: `id`; `user_id` (cascade with the account); `title`; `kind` (`built`, `uploaded`);
    `template` (`classic`, `modern`; built only); `draft` (jsonb, built only: the editable choices,
    referring to profile items by id); `pending_document_id` (uploaded only: a file being checked);
    `next_version_number`; timestamps. Unique (`id`, `user_id`). At most 10 per user (D-090 item 2).
  - `cv_versions`: `id`; `cv_id`; `user_id`; `version_number`; `content` (jsonb snapshot with
    **copied** item data); `content_sha256`; `document_id` (uploaded only); `source` (`built`,
    `refreshed`, `duplicated`, `uploaded`); `created_at`. Composite keys to `cvs` (`id`,
    `user_id`) and `documents` (`id`, `user_id`); unique (`cv_id`, `version_number`) and (`id`,
    `user_id`).
  - triggers on `cv_versions`:
    - every UPDATE and TRUNCATE is refused (D-041);
    - an insert locks its CV row, requires `version_number = cvs.next_version_number` and then
      increments it, so numbers are never reused;
    - an uploaded version needs a clean `purpose = cv` document of the same user, and a user has
      at most 10 uploaded versions in total (D-090 item 3).
  - `talent_primary_cv`: `user_id` (primary key), `cv_version_id`; composite key to `cv_versions`
    (`id`, `user_id`) with `ON DELETE CASCADE`, so deleting the primary clears the pointer and
    nothing is promoted (D-041).

**Lifecycle:**
- **Create (built):** title and template; the draft starts with every section and item selected.
- **Edit:** `PATCH` changes the draft only.
- **Preview:** the API returns the draft rendered as the same snapshot structure a version would
  store; the web shows it in the chosen template.
- **Save:** copies the current profile data selected by the draft into a new immutable version.
- **Refresh:** adds profile items created since and drops deleted ones from the draft; versions
  never change.
- **Duplicate:** a new CV series whose draft copies the source draft.
- **Delete a version:** owner only; clears the primary pointer if needed; an uploaded version's
  file is deleted and its document becomes a tombstone; audited with CV id, version number, source
  and snapshot hash, never content (D-041). Deleting a series does this for every version.
- **Uploaded CVs:** PDF or DOCX through the Stage 6 lifecycle with `purpose = cv`. The series
  exists at once with no version; the scan job creates the version only when the file is clean,
  in the same transaction. Pending, failed or infected files never become versions or the
  primary. DOCX files containing macros are refused (the archive's file list is checked without
  extracting anything, and ClamAV alerts on macros). CV files are managed under My CVs, not the
  Documents tab, and cannot be attached as evidence; they count towards the 50 MB quota.

**PDF (dompdf `v3.1.6`, §9):** rendered on download from the version snapshot; never stored.
Remote resources, PHP and JavaScript disabled; `chroot` limited to the template directory; font
cache in `storage/`; DejaVu fonts for Unicode; every value escaped (no user HTML). Downloads use
the Stage 6 pattern: a 5-minute signed, session-bound link, streamed as an attachment with
`nosniff`, a sandbox CSP and `no-store`.

**API (`/api/v1`, owner-scoped, 404 otherwise):** as §2, plus `GET me/cvs/{id}/preview`,
`POST me/cvs/{id}/upload` (a new version of an uploaded series) and
`DELETE me/cvs/{id}/versions/{v}`. Writes use the profile rate limit; downloads a separate limit.

**Account deletion:** in its transaction, CV series and versions are deleted before the documents
become tombstones (their files are removed after commit); audit entries keep counts only.

**Web:** My CVs becomes available in the Talent sidebar: the list of CVs and the primary CV;
create, upload, duplicate and delete; an editor with section and item choices, contact options,
headline and summary, a live preview, and "Save as new version"; version history with download,
set as primary and delete.

**Testing:**

| Level | Covers |
|---|---|
| API | Limits (10 series, 10 uploaded versions); ownership (404); immutability of every `cv_versions` column; numbers never reused; profile edits leave saved versions byte-identical (hash); refresh changes only the draft; primary cleared on delete with no promotion; uploaded lifecycle (pending, failed, infected never a version); macro DOCX refused; account deletion |
| PDF | Both templates render; page breaks with long histories; long names; Unicode; injected HTML stays text; no remote requests; attachment headers |
| Browser | Complete profile → create → preview → save → download PDF → edit profile → save again → the earlier version is unchanged; upload a CV; axe; 390 px |
| Regression | `check-stack.ps1`, `check-web.ps1`, the full e2e suite (in groups) |

**Checkpoints (one commit each, no co-author trailer):**

| Checkpoint | Contents |
|---|---|
| 7.0 | This plan (D-094) |
| 7.1 | Migration 700100, built CVs, drafts, preview, versions, refresh, duplicate, primary, deletion, account deletion |
| 7.2 | dompdf, the two templates, PDF download |
| 7.3 | Uploaded CVs (PDF, DOCX), scan-to-version, macro refusal |
| 7.4 | Web: My CVs |
| 7.5 | Browser tests, full regression, documentation |

After 7.5, migration 700100 is applied to `ytp` through the staged approval (D-085).

#### 1g. Stage 8: registry governance and administration (D-091, D-098)

> **Status:** accepted (D-098, 2026-12-02); implementation by checkpoints 8.1 to 8.7. Builds on
> D-027, D-034, D-040, D-042, D-044, D-087, D-089 and D-091. Where this subsection is more specific
> than "Privacy" above, §2, §5 or the Stage 8 row in §8, it prevails for Stage 8.

**Purpose.** Make the Talent Registry governable and accountable: who may administer it, what is
recorded, who may see those records, how a young person gets their own data, and that the M2 screens
meet the accessibility bar. It adds no youth-facing profile features and is not a general
administration system (M10).

**Owner's scope (2026-12-02), reconciled with the records.** The product owner set six areas, 8.1 to
8.6 below. Four points were checked against the decision log before planning:

1. D-089 is the registry role names and neutral wording; D-091 is the Stage 8 planning requirements
   (the youth sees role, time and reason; the staff account stays in internal audit; least
   privilege). Both are applied as written.
2. The original Stage 8 acceptance criterion is recorded (§8, row 8). It is kept in full and
   extended below.
3. The accepted export is the young person's **own** data (§2 `GET me/data-export`, §5, §8 row 8).
   No staff or bulk export is added in M2. One would need its own decision in M10, because it is the
   easiest way to bypass access controls and privacy choices.
4. Permissions are defined in versioned configuration (`config/rbac.php`), so they change only
   through review and deployment. What can change at runtime, role assignment, is already audited
   (`admin.roles_changed`).

**What already exists (inspected 2026-12-02):**
- `audit_logs` is append-only: database triggers block UPDATE, DELETE and TRUNCATE, and entries
  survive account removal (D-027).
- `AuditLogger` and the read-only staff audit screen exist: `GET admin/audit-logs` with
  `audit.view`, and filters for action, actor, subject and dates. Privacy events are hidden unless
  the viewer has `privacy.records.view` (D-044).
- Roles are defined in `config/rbac.php` and synced by `RbacSeeder`. Staff-workspace roles can be
  assigned only by `super_admin`, never to oneself (`UserPolicy`). The admin Users screen assigns
  roles.
- Consent records, the Privacy tab and account deletion exist.
- Nothing exists yet for registry roles, registry permissions, the registry access log, registry
  endpoints, the youth access history or the data export.

##### 8.1 Registry staff roles and permissions
- **New roles in `config/rbac.php`** (staff workspace, rank 50, so only a super administrator
  assigns or removes them):
  - `registry_officer` ("Registry Officer"), with `talent.registry.view`;
  - `verification_officer` ("Verification Officer"), with `talent.registry.view` and
    `talent.registry.documents.view`.
- **New permission `registry.audit.view`:** see the registry access log, including which staff
  account made each access. It is held by `super_admin` only, by default.
- No other existing role gains a registry permission. `iaz_staff`, `iaz_admin` and `super_admin`
  get no registry access by default. A super administrator who needs access assigns the role to a
  named person, which is itself audited.
- **The seeder records permission changes.** Each run of the role and permission sync that changes
  anything writes `rbac.synced`, with the role and permission names added or removed. Role
  assignment continues to write `admin.roles_changed`.
- **Registry access is governance access, not discovery.** It applies whatever the profile's
  visibility setting is. It never happens silently: it needs a reason, is logged, and is shown to
  the young person.
- **Moderated content stays hidden.** Registry staff see the same filtered profile as other third
  parties (`TalentContentVisibility::visibleToOthers()`, §1c).
- **Never shown to registry staff:** CVs, referees (third-party data), the youth's consent
  records, and documents that are not clean.

##### 8.2 Registry access, audit trail and access log
- **Migration `…_800100_create_registry_access_log`.** Table `registry_access_log`, append-only by
  trigger like `audit_logs`. Columns:
  - `actor_id`, `actor_role`: the role used, which is what the youth sees;
  - `subject_user_id`: null for a search;
  - `resource_type`: search, profile or document;
  - `resource_id`;
  - `reason_category`, from a fixed list: verification, support request from the young person,
    data protection request, safeguarding concern, other;
  - `reason`: 10 to 500 characters, required;
  - `outcome`: granted or denied;
  - `created_at`.

  Like `audit_logs`, it has no foreign keys to users, so entries survive account deletion. How long
  they are kept follows the audit retention decision, which is still open (D-027).
- **Endpoints** (POST, because each one creates a record and carries a reason):
  - `POST admin/registry/search {query, province?, reason_category, reason}`
    - Requires `talent.registry.view`.
    - Searches by part of a name, or by an exact email address.
    - Returns at most 20 minimal results: name, province, and the month the account was created.
    - Writes one entry per search, with no subject.
  - `POST admin/registry/{user}/profile-access {reason_category, reason}`
    - Requires `talent.registry.view`.
    - Returns the filtered profile.
    - Writes one entry.
  - `POST admin/registry/{user}/documents/{document}/access {reason_category, reason}`
    - Requires `talent.registry.documents.view`.
    - Works for clean evidence documents only.
    - Returns a 5-minute signed link that is tied to the staff member's session.
    - Writes its own entry.
- **Rate limits per staff member:** 30 searches, 60 profile accesses and 10 document accesses per
  minute.
- **Every granted access is also written to `audit_logs`** as `registry.searched`,
  `registry.profile_accessed` or `registry.document_accessed`. Those entries carry ids, the
  category and the outcome. The free-text reason is kept in `registry_access_log` only.
- **A missing reason gets a 422** and writes nothing.
- **Recorded denials:** a request that is refused for a missing permission, or for a document that
  is not available, is recorded with outcome denied (`registry.access_denied`). Audit records state
  what happened. They do not copy profile text, document contents or search results.

##### 8.3 Audit visibility and governance
- **General audit screen (`audit.view`).** It continues to hide `privacy.*` events, and now also
  hides `registry.*` events. New filters: outcome and subject type.
- **Registry access log.** `GET admin/registry/access-log` and a new screen. It requires
  `registry.audit.view` and shows the staff account, role, subject, resource, category, reason,
  outcome and time. Filters: staff member, subject, resource type, outcome and dates.
- **Viewing protected records is itself recorded** as `audit.protected_viewed`, with the filters
  used, not the results. This covers the registry access log and audit views that include privacy
  events.
- **Young people (`GET me/registry-access`).** The Privacy tab gains "Who has accessed your
  profile". Each profile or document access shows the role, date and time, what was accessed (your
  profile, or the document's name), and the reason. It never shows the staff member's name or
  account (D-091). Searches are not listed, because a search opens no profile and records no
  subject.

##### 8.4 Data export (the young person's own data)
- **`GET me/data-export`.** A JSON file downloaded directly (no-store, nosniff), limited to 5 an
  hour, and audited as `talent.data_exported` with no content copied.
- **Contains:**
  - the account (name, email);
  - the profile and every profile section, including referees and their own custom entries with
    any moderation status;
  - privacy settings and the consent history;
  - document details (name, type, size, scan state, upload time);
  - CVs, with each saved version's content;
  - their registry access history, by role only.
- **Leaves out:**
  - file contents (documents and CV PDFs are downloaded one by one, as now);
  - other users' data;
  - staff identities;
  - internal audit records;
  - moderators' internal notes;
  - storage keys.
- The export reads only the signed-in user's own rows, and a test proves no other user's data can
  appear.

##### 8.5 Accessibility
- **axe:** no serious or critical violations on every M2 page. That covers all talent profile
  tabs, My CVs and the CV editor, Settings, and the M2 staff screens (skills catalogue, catalogue
  terms, moderation, users and role assignment, audit), plus the new Stage 8 screens.
- **Keyboard-only journeys** for registry search, then giving a reason, then the profile, then a
  document; and for the youth access history and the export. Focus must stay visible throughout.
- **Forms:** labelled fields. Errors are linked to their fields and announced, and status messages
  use live regions.
- **Closing the D-087 exceptions:**
  - measured 44 px touch targets on the main controls of every M2 page at 390 px;
  - an axe scan of the Overview with the unread-review indicator showing.

##### 8.6 Documentation
- **New `documentation/REGISTRY_GOVERNANCE.md`, covering:**
  - roles and permissions, and who assigns them;
  - the procedures for registry access, document verification and responding to a young person's
    access question;
  - a catalogue of audit events and what each means;
  - the visibility rules for audit and the access log;
  - data export;
  - privacy and security controls;
  - operations: assigning and removing roles, reviewing the access log, and retention, which is
    still open.
- ARCHITECTURE, this plan, the roadmap and the decision log are updated as each checkpoint lands.

##### Checkpoints (each committed when its tests pass)

| Checkpoint | Content |
|---|---|
| 8.1 | Roles and permissions, `rbac.synced`, role-assignment and default-permission tests |
| 8.2 | Migration 800100, registry endpoints, reasons, denials, rate limits, audit mirroring |
| 8.3 | Audit visibility, the registry access log, protected-view logging, `me/registry-access` |
| 8.4 | Data export |
| 8.5 | Web: staff registry screens, the access-log screen, audit filters, youth access history, export button |
| 8.6 | Accessibility pass and the D-087 exceptions, Stage 8 browser tests, full regression |
| 8.7 | REGISTRY_GOVERNANCE.md, the implementation record, documentation |

Database changes reach `ytp` only through the staged approval (D-085). That covers migration 800100,
and also the role and permission sync, which is a single targeted `RbacSeeder` run, not a broad seed.
Browser tests run on `ytp_e2e` only after approval naming the migration.

> **Implementation (2026-12-02):** checkpoints 8.1 to 8.7 are committed. How they implement this
> subsection, and where they differ from its wording (for example, the permission is checked in the
> controller so that refusals are recorded, and touch targets come from one mobile style rule), is
> recorded in D-099 (accepted). Stage 8 is formally accepted, completing M2 (D-100). The operating guide is `REGISTRY_GOVERNANCE.md`. Migration 800100 is
> tested on `ytp_test` and applied to `ytp_e2e` and, with the role sync and the product owner's
> approval (D-085), to `ytp`.

##### Stage 8 acceptance criteria
1. **Roles.** `registry_officer` and `verification_officer` exist; only a super administrator can
   assign or remove them; nobody can assign roles to themselves; no default role holds
   `talent.registry.view`, `talent.registry.documents.view` or `registry.audit.view`, except
   `registry.audit.view` held by `super_admin`.
2. **Reasons and logging.** Search, profile access and document access each need a reason
   category and a reason of 10 to 500 characters, or get a 422 and write nothing. Each granted
   access writes exactly one entry in the access log and one mirrored audit entry, with actor,
   role, subject, resource, time, category and reason. Refused attempts are recorded as denied.
3. **Document access** is refused without `talent.registry.documents.view`; it works only for
   clean evidence documents, through a 5-minute session-bound link; CVs and referees are never
   reachable through registry endpoints.
4. **Protection.** The access log rejects UPDATE, DELETE and TRUNCATE (trigger tests). Registry
   events are hidden from `audit.view` without `registry.audit.view`, and viewing protected records
   is itself recorded.
5. **Youth view.** Young people see each access to their profile or documents with role, time,
   resource and reason, never the staff account; nobody sees another user's history.
6. **Export.** The data export contains only the user's data (proved against a second user's
   data), leaves out file contents and staff identities, and is rate-limited and audited.
7. **Content filtering.** Registry profile views show only content visible to third parties
   (moderated items hidden).
8. **Accessibility.** axe finds no serious or critical violations on every M2 page; keyboard-only
   registry and export journeys pass; the D-087 exceptions are closed by measurement.
9. **Gate.** The full browser journey and every M0, M1 and M2 suite pass;
   REGISTRY_GOVERNANCE.md and the documentation are updated (gate in §8).


### Documents and CVs

| Table | Key columns |
|---|---|
| `documents` | `user_id`, `purpose` (cv, evidence), `original_name`, `mime_type`, `size_bytes`, `sha256`, `storage_key`, `scan_status` (pending, clean, infected, failed), `scan_attempts`, `scanned_at?`, `deleted_at?` (tombstone, kept so audit entries still resolve) |
| `talent_evidence` | document ↔ education / certification / experience / project (UUID morphs). Only `clean` evidence documents can be attached |
| `cvs` | A CV "series" owned by a user: `title`, `kind` (uploaded, built), `template?`, `draft` (jsonb, the builder's only editable copy), `next_version_number` (monotonic; numbers are never reused) |
| `cv_versions` | **Immutable saved version** (D-033, D-041): `id`, `cv_id`, `user_id`, `version_number`, `content` (jsonb snapshot: summary, template, ordered sections with **copied** item data), `document_id?` (uploaded CVs; must be `clean`), `source` (built, refreshed, duplicated, uploaded), `created_at`. Unique (`cv_id`, `version_number`) |
| `talent_primary_cv` | One row per user: `user_id` (PK), `cv_version_id`. Composite FK (`cv_version_id`, `user_id`) → `cv_versions` (`id`, `user_id`), so a user can only point at their own version; `ON DELETE CASCADE` clears the pointer if the version is deleted |

#### CV version immutability (D-041)

- A PostgreSQL trigger rejects **every UPDATE** on `cv_versions`: `cv_id`, `user_id`,
  `version_number`, `content`, `document_id`, `source` and `created_at` can never change
  (a saved version has no mutable fields). Profile edits, refreshes and duplicates only
  ever create **new** rows. `TRUNCATE` is also blocked.
- An insert trigger requires a referenced `document_id` to have `scan_status = 'clean'`
  and the same `user_id`.
- **Deleting a saved version** is the only change allowed, and only by its owner via
  `DELETE me/cvs/{id}/versions/{v}`, inside one transaction:
  1. If it is the primary CV, the `talent_primary_cv` row is removed (cascade) and the
     response says the user has no primary CV until they choose one. No other version is
     promoted automatically.
  2. For an uploaded version, its document's object is deleted from storage and the
     document becomes a tombstone (no other record can reference a `purpose = cv` document).
  3. An audit entry `cv.version_deleted` records the CV id, version number, source and the
     SHA-256 of the snapshot (no CV content). Audit entries are never deleted.
  4. The version number is not reused (`next_version_number` only increases).
- Deleting a whole CV series applies the same steps to every version, after confirmation.
- Setting the primary CV: `PUT me/cvs/{id}/versions/{v}/primary` upserts the pointer
  (audited `cv.primary_changed` with old and new version ids).

### Privacy

| Table | Key columns |
|---|---|
| `consent_records` | Append-only (trigger, like `audit_logs`): `user_id`, `purpose` (`employer_discovery` in M2), `policy_version`, `policy_text_sha256`, `action` (granted, withdrawn), `channel` (web, mobile, api), `created_at`. **No IP address or user agent** (D-043). Current state = latest record per purpose |
| `registry_access_log` | Append-only. Every IAZ registry access: `actor_id`, `subject_user_id`, `resource_type` (search, profile, document), `resource_id?`, `reason` (**required**, 10–500 characters), `created_at`. Mirrored to `audit_logs` (`registry.searched`, `registry.profile_accessed`, `registry.document_accessed`) |

## 2. API endpoints and permissions (`/api/v1`)

All `me/*` routes: `auth:sanctum`, `active`, `verified`, `can:workspace.talent.access`.
Owned records are resolved **within the signed-in user's data** (another user's ID → 404).

| Endpoints | Notes |
|---|---|
| `GET/PUT me/talent-profile` | Personal profile |
| `GET me/talent/completeness` | Checklist and guidance, computed server-side |
| `GET/POST me/talent/{education,certifications,experiences,projects,links}`, `PATCH/DELETE …/{id}`, `PUT …/order` | Owned collections |
| `me/talent/skills`, `me/talent/languages` | Individual record endpoints in §1b (replacing "PUT replace set", D-057, D-069) |
| ~~`me/talent/skill-suggestions`~~ | Withdrawn (D-064): users add custom skills directly; see §1b |
| `GET reference/{industries,provinces,languages}`, `GET reference/skills?search=` | Signed-in users; cached |
| `POST me/documents` (multipart), `GET me/documents`, `GET …/{id}/download`, `DELETE …/{id}` | Download returns a 5-minute signed URL **only if `scan_status = clean`** |
| `POST/DELETE me/talent/{collection}/{id}/evidence/{document}` | Attach/detach evidence |
| `GET/POST me/cvs`, `POST me/cvs/upload`, `GET/PATCH/DELETE me/cvs/{id}` | CV series; `PATCH` edits the draft only |
| `POST me/cvs/{id}/versions` | Save the draft as a new immutable version |
| `POST me/cvs/{id}/refresh` | Rebuild the **draft** from the current profile (never touches saved versions) |
| `GET me/cvs/{id}/versions`, `GET …/versions/{v}/download`, `PUT …/versions/{v}/primary`, `POST me/cvs/{id}/duplicate` | Version history, download, primary, duplicate |
| `GET/PUT me/privacy`, `GET/POST me/consents` | Visibility and consent (record + withdraw) |
| `GET me/registry-access` | Which IAZ personnel accessed my profile/documents, when and why |
| `GET me/data-export` | JSON export of my talent data |
| `POST admin/talent/search` `{query, reason}` | `talent.registry.view`; minimal results (name, category, province); one access-log entry per search |
| `POST admin/talent/{user}/profile-access` `{reason}` | `talent.registry.view`; returns the profile; logged (actor, subject, resource, time, reason) |
| `POST admin/talent/{user}/documents/{document}/access` `{reason}` | **`talent.registry.documents.view`** (separate permission); clean documents only; 5-minute URL; rate-limited; logged separately |
| `admin/skills`, `admin/catalogue-terms` (add, alias, dismiss) | `skills.catalogue.manage`; catalogue only, never edits profiles; see §1b |

**Mobile readiness:** the same JSON endpoints serve a future mobile app via Sanctum tokens (D-022).

### Permissions and roles (least privilege, D-034)

| Permission | Granted to |
|---|---|
| `talent.profile.manage` | `youth` |
| `talent.registry.view` | new staff role **IAZ Registry Officer** only |
| `talent.registry.documents.view` | new staff role **IAZ Verification Officer** only (also has `talent.registry.view`) |
| `skills.catalogue.manage` | `iaz_catalogue_editor` (new staff role, assigned and revoked only by `super_admin`), `iaz_admin`, `super_admin` (D-071) |

The registry roles (**IAZ Registry Officer**, **IAZ Verification Officer**, names approved)
are **not** held by `iaz_staff`, `iaz_admin` or `super_admin` by default. Only a
**super administrator** assigns them, to named personnel; nobody can assign roles to
themselves (D-021, D-042). POST is used for registry reads because each one creates an
access record and carries a reason. **Role names (D-089):** the roles are `registry_officer`
("Registry Officer") and `verification_officer` ("Verification Officer"); the earlier names above
and in §8 are kept as originally written and read as these (D-089). Internal audit keeps the
actual staff account; young people see the role, date and time, and reason (D-091).

## 3. Frontend: sidebar layout and journeys (D-031)

Reusable sidebar shell for `/app/talent/*`: persistent left sidebar on desktop,
collapsible drawer on mobile (existing `Sheet` component). The existing header,
branding, workspace switcher and components are kept.

| Sidebar | Route | M2 |
|---|---|---|
| Overview | `/app/talent` | Welcome, profile completion; *Coming soon* panels for latest jobs (M3), application activity (M3), career and learning recommendations (M8), announcements (M10, confirmed) |
| My Talent Profile | `/app/talent/profile/{personal,education,skills,experience,projects,privacy}` | Functional |
| My CVs | `/app/talent/cvs`, `/cvs/new`, `/cvs/[id]` | Functional |
| Jobs & Internships | `/app/talent/jobs` | Coming soon (M3) |
| Skills Marketplace | `/app/talent/marketplace` | Coming soon (M6) |
| Mentorship | `/app/talent/mentorship` | Coming soon (M7) |
| Learning Centre | `/app/talent/learning` | Coming soon (M8) |
| Account Settings | `/app/talent/settings` | M1 account components inside the sidebar layout |

Completion indicator: "Profile completion", with the text "This shows how much of
your profile is filled in. It is not a rating of you or your employability." The
percentage counts equally weighted checklist items for the **currently available
sections** and uses **normal rounding** (half up, e.g. 7 of 8 = 88%) (D-050). From
Stage 3 there are **8 items**: the 7 personal-profile items plus "at least one education
record". Certifications are optional and not counted. The panel explains that the
percentage may change when new sections become available.

**Journeys:** build profile (guided by missing-item hints) · upload CV (pending scan →
ready) · build CV → save version 1 → edit profile → version 1 unchanged → "Refresh from
profile" → review → save version 2 · set primary · grant/withdraw employer-discovery
consent · view who at IAZ accessed my data.

## 4. CV and document storage design

- Private MinIO bucket `ytp-private`, keys `users/{user}/documents/{document}`; original
  names are metadata only. The S3 client signs URLs for the browser-facing endpoint
  (separate signing config, as flagged in M0). For Stage 6 documents, downloads use the
  session-bound signed API link of §1e instead (D-088).
- Uploads: allow-list by extension **and** detected content type. CV: PDF, DOCX.
  Evidence: PDF, JPG, PNG. Rejected: DOC, DOCM, everything else. 5 MB per file,
  10 uploaded CV versions and 50 MB total per user. SHA-256 recorded.
- **Fail closed (D-038):** every document starts `pending`; a queued ClamAV scan sets
  `clean` or `infected` (object deleted, record kept) or `failed` (retried, never usable).
  Only `clean` documents can be downloaded, attached as evidence or used as a CV version.
- **Uploaded CV lifecycle (D-041):**

  | Step | State | What the user can do |
  |---|---|---|
  | 1. Upload accepted (type, size, quota checks) | `documents.scan_status = pending`; `cvs` row created with **no version** | See "Checking file for security…"; nothing else |
  | 2. Queued ClamAV scan | `pending` (retried up to 3 times with back-off on scanner errors) | Same |
  | 3a. Scan passes | `clean` → the job creates `cv_versions` (`source = uploaded`) in the same transaction | Download, set as primary |
  | 3b. Virus found | `infected`: object deleted at once, tombstone kept, audited `document.infected` | See "This file failed the security check and was removed"; upload again |
  | 3c. Scanner unavailable after retries | `failed`: object kept but unusable | See "We could not check this file"; retry or delete |

  A `pending`, `failed` or `infected` document can never become a CV version or the
  primary CV: enforced by the job, the API and the `cv_versions` insert trigger.
- Built CVs: PDF rendered on download from the version snapshot with dompdf (escaped
  HTML template, remote resources disabled). No DOCX export in M2.
- **Deleting safely (D-039):** a document that is in use (CV version or evidence) cannot
  be deleted silently. The API reports where it is used, and the user either detaches it
  first or deletes the whole CV version. Deletion removes the stored object and keeps a
  tombstone row so audit entries still resolve. Audit history is never deleted.

## 5. Privacy, consent and data protection

- Profiles are **private by default**. No employer-facing endpoints exist in M2.
- `discoverable` requires a current `employer_discovery` consent record; withdrawing it
  switches visibility back to `private` in the same transaction. Consent text is versioned
  and its SHA-256 stored, so the exact wording agreed to can be proven.
- **IP address and user agent in consent records (D-043): not collected.** Why: consent
  is given by an authenticated, email-verified account holder, so `user_id`, time,
  policy version and text hash already prove who agreed to what and when; IP and user
  agent add personal data without strengthening that proof. Security context for the
  same action stays in `audit_logs` (`privacy.consent_granted` / `…_withdrawn`), which
  already records IP and user agent for security monitoring.
  **Who can see consent records:** the user (their own history, in the Privacy section)
  and IAZ staff with `audit.view` via the audit log. **Retention:** consent records are
  kept for as long as the account exists plus a period IAZ sets (proposed: 2 years after
  account closure, to answer disputes); the IP/user-agent retention for the related audit
  entries follows the audit-log retention decision still open under D-027.
- **Profile visibility never exposes documents (D-040).** Documents are never public;
  per-document sharing with an employer (M3) will need its own consent.
- Registry access: separate permissions for profiles and documents; **every** search,
  profile access and document access needs a stated reason and is logged with actor,
  subject, resource, time and reason. Document access gives a 5-minute URL, is
  rate-limited, and both kinds are listed to the youth concerned.
- Data minimisation: no NRC, date of birth or gender (D-035). Audit entries record
  changed field names, never biography text or file contents.
- Data export (JSON) in M2; account deletion still awaits IAZ's retention policy.
- **For IAZ review before launch:** the youth age range and handling of under-18 users,
  and Zambia's Data Protection Act No. 3 of 2021 obligations. A legal review is recommended.

## 6. Security risks and mitigations

| Risk | Mitigation |
|---|---|
| IDOR across users | Owner-scoped lookups (404), policies, ownership test suite for every collection |
| Malicious uploads | Allow-list + content sniffing, size limits, fail-closed scanning, no server-side parsing, `attachment` downloads with `nosniff` |
| Signed URL leakage | 5-minute expiry, owner (or reasoned registry access) only, never logged |
| Stored XSS | Plain text only; React escaping; escaped PDF template |
| Malicious links | https only, `rel="noopener noreferrer nofollow"`, server never fetches them |
| PDF injection / SSRF | dompdf with remote resources and scripts disabled, fixed templates |
| Storage exhaustion | Quotas, upload rate limits, orphan clean-up job |
| Over-broad staff access | Dedicated registry roles, not held by admins by default; reason + audit + user-visible log |
| Consent tampering | Append-only consent records (DB trigger) |
| Snapshot tampering | Immutable `cv_versions` (DB trigger) |
| PII in logs | Field names only |

## 7. Testing strategy

- **API:** feature tests per endpoint; ownership/IDOR suite; registry permission and
  reason tests; upload tests (types, renamed binaries, DOCM, size, quotas); fail-closed
  scan states; CV snapshot immutability (profile edits do not change saved versions;
  refresh only changes the draft); document deletion integrity; consent and visibility;
  completeness; audit entries.
- **Integration:** MinIO upload/signed download; ClamAV with the EICAR test file;
  dompdf output (renders, escapes input, no remote fetch).
- **Web (Vitest):** sidebar and drawer, completeness wording, forms, upload states,
  CV builder and version history, consent dialog.
- **E2E (Playwright):** the journeys in section 3, a second user blocked from the
  first user's data, mobile drawer, and **automated accessibility checks with
  `@axe-core/playwright`** on every new page (D-040). Test data cleaned up as in M1.
- **Regression:** all M0/M1 suites pass at every stage.

## 8. Implementation stages, acceptance criteria and completion gates

**Gate for every stage** (in addition to its own criteria): all M0/M1 suites green
(`check-stack.ps1 -E2E`, `check-web.ps1`); Pint, lint and typecheck clean;
`git diff --check` clean; no secrets in the diff; docs updated; stage report with
changed files, test counts and browser evidence; **IAZ approval before the next stage**.

| # | Stage | Acceptance criteria (all must pass) |
|---|---|---|
| 1 | Sidebar layout, Overview shell, Coming soon routes, settings in layout | 8 sidebar items render on every `/app/talent/*` page with the current one marked `aria-current`; at ≤ 1023 px the sidebar is replaced by a drawer that opens, closes (Escape and link click) and traps focus; Overview shows a welcome and *Coming soon* panels with no figures; 4 module routes and `/app/talent/settings` load for Youth; non-Youth users get *Access denied* on every new route; `/app/account` still works; no new dependencies; other workspaces unchanged |
| 2 | Personal profile, reference data, privacy and consent, completeness | New profile is `private`; profile CRUD validated (422 on bad input); provinces seeded (10); districts not shown until an approved ZamStats import exists; discoverable impossible without consent (API test); withdrawal reverts to private atomically; consent records reject UPDATE/DELETE (trigger test); no IP/UA stored; completeness returns missing items and never a "score"; ownership tests 404 for other users |
| 3 | Education and certifications | See the Stage 3 criteria list below (D-048 to D-051) |
| 4 | Skills catalogue, skills, languages, suggestions | **Final list below (D-055 to D-070); two checkpoints, 4.1 and 4.2.** Earlier summary (superseded): IAZ starter catalogue seeded with `source = iaz`; search returns active skills only; duplicate skill per user rejected; proficiency validated; suggestions visible only to the proposer until approved; approve/reject needs `skills.catalogue.manage` (403 otherwise); `external_scheme`/`external_code` columns present and unused |
| 5 | Experience, projects, links | All 9 experience types (including informal work, D-084) and 5 project types accepted, others 422; links `https://` only (`javascript:`, `http:`, `data:` rejected); links rendered with `rel="noopener noreferrer nofollow"`; ownership suite passes |
| 6 | Private documents and ClamAV | ClamAV service pinned by digest with a 2 GiB limit; EICAR upload → `infected`, object removed; clean PDF → `clean`; scanner stopped → `pending`/`failed` and **no** download possible (fail closed, test); renamed `.exe`, `.docm`, `.doc`, > 5 MB and over-quota uploads rejected; download URL expires ≤ 5 min and only for the owner; in-use document deletion refused with usage list; tombstone keeps audit links; peak memory recorded |
| 7 | CVs, versions, PDF | Upload lifecycle follows §4 exactly (pending/failed/infected never usable or primary: API + trigger tests); every UPDATE on `cv_versions` rejected by the database (all 7 fields); profile edit leaves saved versions byte-identical (snapshot hash test); refresh changes only the draft; version numbers never reused; deleting the primary clears the pointer with no auto-promotion; dompdf renders all templates, escapes injected HTML, makes no network requests (test), downloads as `attachment` |
| 8 | Registry roles, access log, data export, accessibility, docs | IAZ Registry Officer and IAZ Verification Officer roles exist, assignable only by a super administrator; no default role holds registry permissions; search, profile access and document access each require a reason (422 without) and write one log entry with actor, subject, resource, time, reason; document access refused without `talent.registry.documents.view`; youth sees their access history; data export contains only the user's data; axe reports **no serious or critical violations** on every M2 page; full E2E journey passes |

### Stage 3 acceptance criteria (final)

1. Several education records (max 20) and certifications (max 50) per user, kept in the user's order; `PUT …/order` accepts only the user's exact set of ids (422 otherwise); the 21st / 51st record is refused (422).
2. Status/date rules (§1a) pass edge-case tests in the API (422) **and** the database (CHECK violation): currently studying with no end date is valid; currently studying with a future expected end is valid; completed, awaiting results and discontinued without an end date are invalid and with a future end date are invalid; start = end is valid; end one month before start is invalid; start 1949-12 and start more than 12 months ahead are invalid; expiry before issue is invalid; expiry equal to issue is valid.
3. Every record is `self_declared`: the database CHECK rejects any other value or a non-null `verified_by` / `verified_at` / `verification_note`; verification fields sent by a client are ignored; the "Self-declared" badge appears on every record; no verification transitions exist.
4. Country is optional: saving without a country is valid; the form preselects Zambia; only active countries can be newly chosen; the countries seed records its source.
5. Ownership suite for both record types: another user's id returns 404 for read, update, delete and reorder, with that user's data unchanged; guests 401; non-Youth roles and unverified users 403; suspended users signed out.
6. `credential_url`: `https://` accepted; `http:`, `javascript:`, `data:` rejected (API and CHECK); rendered with `rel="noopener noreferrer nofollow"`; never fetched.
7. Completion: 8 equally weighted items; education counts, certifications do not; normal rounding (1/8 = 13%, 7/8 = 88%); the "not a rating" and "may change as new sections become available" wording is shown; never stored or exposed.
8. Expired certifications show an "Expired" label derived from the expiry date only, with no wording about authenticity or fraud.
9. Audit entries (`talent.education_*`, `talent.certification_*`) contain field names and record ids only, never values.
10. Axe finds no serious or critical violations on the Education and Certifications pages (empty and filled, desktop and mobile).
11. No new dependencies; no Stage 4+ functionality; Stage 2 privacy and consent tests unchanged (only completion numbers in Stage 2 tests updated for 8 items and rounding).
12. Gate: full M0/M1/Stage 1/Stage 2 regression green; Pint, lint, typecheck clean; stage report with browser evidence; IAZ approval before Stage 4.

### Stage 4 acceptance criteria (final, ready for IAZ implementation approval)

Criteria 1–6 and 8–12 apply at checkpoint 4.1; criterion 7 and the admin parts of 9 and 12 at checkpoint 4.2; 13 and 14 at both.

1. **Catalogue:** the 13 IAZ-approved categories (with definitions) and the starter skills seeded with `source = iaz`; seeding twice changes nothing and never overwrites catalogue-team edits or deletes; `external_scheme` / `external_code` / `external_uri` present and unused.
2. **Catalogue duplicates (API and database):** a skill or alias whose normalised form equals any existing name or alias is refused (unique index or trigger violation); `C++`, `C#`, `.NET` and `C` stay distinct; slug changes rejected by the database.
3. **Search:** only active skills returned; matches names and aliases case-insensitively; inactive and retired never returned; fewer than 2 characters without a category → 422; result limit ≤ 20.
4. **Low barrier (D-062, D-064, D-065, D-069):** a user can add a custom skill and a custom language, used by nobody else, and see and edit it immediately with no IAZ action; no endpoint, status, flag or threshold holds or hides a profile entry.
5. **User skills:** exactly one of catalogue skill or custom name (API and CHECK); only active catalogue skills can be newly chosen; duplicates per user (same skill, or same normalised custom name) → 422 and unique violation; proficiency and experience limited to the defined values (API and CHECK); the 51st skill and 6th top skill → 422; partial `PATCH` per D-054; linking a custom entry to a catalogue skill, or a retired skill to its replacement, happens only at the user's own request.
6. **Languages:** exactly one of existing language or custom name (API and CHECK); `mode` spoken or signed; `level` and `written` validated (API and CHECK); several first languages allowed; duplicates per user → 422 and unique violation; the 16th → 422; exact-set reorder (422 otherwise); the `languages` reference table is unchanged.
7. **Catalogue administration and review (4.2):** skills, aliases and term-review endpoints need `skills.catalogue.manage` (403 for roles without it, 401 for guests); **no admin action edits or removes any profile entry** (test: profiles byte-identical after standardise, alias, dismiss, retire); term review shows counts only, no user identities, and lists only terms used by ≥ 3 users, while a term used by 1 user remains displayed and usable on that user's profile.
8. **Ownership suite** for skills and languages: another user's id → 404 for read, update, delete, link and reorder, with their data unchanged; guests 401; non-Youth and unverified 403; suspended signed out.
9. **Audit:** every event listed in §1b recorded with field names and ids only; no custom text or proficiency values in audit metadata.
10. **Completion unchanged (D-070):** still the 8 items of D-050; adding or removing skills and languages never changes the percentage; all existing completion tests pass unmodified.
11. **Wording (D-066):** every skill and language shows "Self-declared"; no page states or implies that IAZ has checked or certified an entry.
12. **Accessibility:** the search combobox, including the "add as your own" option, is fully keyboard operable with announced results; axe finds no serious or critical violations on Skills, Languages (and, at 4.2, the admin catalogue pages), empty and filled, desktop and mobile; no horizontal scrolling at 390 px.
13. **Scope:** no new dependencies or database extensions; no ESCO integration; no verification workflow; no Stage 5+ functionality; Stage 2 and 3 behaviour, tests and completion numbers unchanged.
14. **Gate (each checkpoint):** full M0/M1/Stage 1–3 regression green; Pint, lint, typecheck and build clean; migrations roll back and re-apply; checkpoint report with browser evidence; IAZ approval before the next checkpoint or stage; one implementation commit per checkpoint.

> **Acceptance (D-087, 2026-11-30):** Stage 4 accepted by the product owner. Criteria 1–13 passed;
> criterion 14 remains **partial** (technical checks passed; the delivery-process deviations
> recorded in D-087 stand). Two documented exceptions are not verified: actual 44 px
> touch-target dimensions have not been measured by tests, and the Overview axe scan has not been
> run with the unread-review indicator visible.

## 9. Dependencies (approved in principle; each installed only in its stage)

| Dependency | Exact version / digest | Licence | Stage | Security checks at install |
|---|---|---|---|---|
| ClamAV | `clamav/clamav:1.5.5@sha256:64e30c0bf976198024deb3dc6d5cfe2485fb969c0f73549ba0fdb364b9469614` (multi-arch index; amd64 manifest `sha256:9b2f34be…dde3`; identical to the `stable` image evaluated) | GPL-2.0 | 6 | Digest re-verified; service on the internal network only (no published port); memory limit 2 GiB; `ConcurrentDatabaseReload no`; signature volume; re-pinning is a deliberate, recorded change |
| `dompdf/dompdf` | `v3.1.6` (released 2026-07-20, ≥ 14 days; PHP ^8.0 compatible) | LGPL-2.1 | 7 | `composer audit` clean; `isRemoteEnabled=false`, `isPhpEnabled=false`, `isJavascriptEnabled=false`, `chroot` limited to the template directory, font cache in `storage/` |
| `@axe-core/playwright` (dev) | `4.14.0` (released 2026-10-15, ≥ 14 days; newest 4.14.1 is too recent) | MPL-2.0 | 2 (no installs in Stage 1) | `npm audit` 0 vulnerabilities; `--save-exact` |

Versions were checked on 2026-11-28 against the registries; if a newer release is
needed at install time, the same ≥ 14-day rule and checks apply and the change is recorded.

### ClamAV evaluation (2026-11-28, temporary container, since removed)

| Measure | Result |
|---|---|
| Image | `clamav/clamav:stable`, ClamAV 1.5.5, 406 MB on disk (D:) |
| Signature database | 168 MB (needs a named volume) |
| Ready after start | ~41 s (signature download + load) |
| Memory, steady state | **1.02 GiB** |
| Memory, peak (database load) | **1.65 GiB** |
| CPU idle | ~0% |
| Detection check | EICAR test file detected, clean file passed |
| Docker VM | 8 CPUs, 7.6 GiB; current YTP stack ~1.2 GiB |

Impact: stack ~2.2 GiB steady and ~2.9 GiB at peak, within the 7.6 GiB VM. Signature
reloads can briefly double clamd's memory; setting `ConcurrentDatabaseReload no`
avoids the double peak (scans pause during reload, which is acceptable locally).
Decision (D-038, D-042): ClamAV becomes a Compose service in Stage 6, pinned by the
digest above, with a 2 GiB memory limit. Machines with less memory for Docker may stop
it; uploads then stay `pending` (fail closed).

## 10. Risks to the M1 architecture

- `/app/talent` becomes a layout with nested routes. `WorkspaceGate` and the header are
  reused; other workspaces are unchanged; existing E2E covers switching.
- Account settings reachable at `/app/account` and `/app/talent/settings` (same components).
- The browser API client needs a multipart upload path (same CSRF handling).
- S3 signing endpoint change (flagged in M0).
- A 10th Compose service (ClamAV) and more queue jobs.
- Two new staff roles: the role administration UI and rank rules already cover them.
- Overview scope creep into M3/M8: placeholders only.
