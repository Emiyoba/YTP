# M2 Technical Plan: Talent Registry, Profile and CV Management

**Status:** Approved by IAZ (architectural review passed 2026-11-28). Implementation proceeds
one stage at a time; each stage needs IAZ review before the next starts.
**Revision:** 4 (2026-11-28): rev. 3 + Stage 3 decisions (education and certifications).
**Product principle (accepted 2026-11-28, D-062):** low barriers to entry, user-controlled talent profiles, employer-led assessment (§0).
**Revision 5 (2026-11-28, Stage 4 plan approved by IAZ, D-072; implementation in two checkpoints):** Stage 4 design in §1b and acceptance criteria (D-055 to D-058, D-061, D-064, D-065, D-069, D-070), and guidance for later stages (§0a, D-068).
**Decisions:** DECISIONS_LOG D-031 to D-058 and D-061 to D-072 (accepted); D-059 and D-060 superseded. Open items: §0b.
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
| **Stage 5** (experience, projects, links) | User-managed employment, internship, volunteering, freelance **and informal** experience, projects (including portfolios and achievements) and links, without approval or evidence; shown as self-declared. The Stage 5 plan will add an informal-work type to the experience types and update its acceptance criterion accordingly |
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

> **Status: final plan, ready for IAZ implementation approval. Not implemented; Stage 4 not started.**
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
| **4.1 Skills and Languages** | Catalogue tables and seed (categories, starter skills, aliases), skill search, user skills and languages (catalogue and custom), Skills and Languages tabs, Summary | Its own implementation commit after IAZ review of 4.1 |
| **4.2 Catalogue administration and aggregated review** | `skills.catalogue.manage` holder role, admin skills and alias screens, `catalogue_terms` review, the "now in the catalogue: link it?" prompt | Its own implementation commit after IAZ review of 4.2 |

Each checkpoint has its own report, regression, browser evidence and approval gate.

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
access record and carries a reason.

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
  (separate signing config, as flagged in M0).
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
| 5 | Experience, projects, links | *(D-068: informal work to be added as a type in the Stage 5 plan, which will update this criterion.)* All 8 experience types and 5 project types accepted, others 422; links `https://` only (`javascript:`, `http:`, `data:` rejected); links rendered with `rel="noopener noreferrer nofollow"`; ownership suite passes |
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
