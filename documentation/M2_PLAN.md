# M2 Technical Plan: Talent Registry, Profile and CV Management

**Status:** Approved by IAZ (architectural review passed 2026-11-28). Implementation proceeds
one stage at a time; each stage needs IAZ review before the next starts.
**Revision:** 4 (2026-11-28): rev. 3 + Stage 3 decisions (education and certifications).
**Decisions:** DECISIONS_LOG D-031 to D-051.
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
| `skills` | `name`, `slug`, `category` (technical, digital, soft, industry-specific), `industry_id?`, `status` (active / pending / retired), `source` (iaz / user / external), `external_scheme?` (e.g. `esco`), `external_code?`, `external_uri?` (D-036) |
| `skill_aliases` | Alternative names per skill (search, later mapping to ESCO) |
| `skill_suggestions` | User-proposed skills, moderated by IAZ (pending / approved / rejected) |

### Talent profile

| Table | Key columns |
|---|---|
| `talent_profiles` (1:1 user) | `category` (student, intern, graduate, professional), `headline`, `bio` (plain text, ≤ 2,000), `province_id?`, `district_id?`, `town?`, `availability` (immediately, within 1 month, within 3 months, not available), `availability_note?`, `open_to` (jobs, internships, attachments, volunteering), `visibility` (`private` default, `discoverable`) |
| `talent_profile_industries` | profile ↔ industries |
| `talent_career_interests` | free-text target roles (ordered, ≤ 10) |
| `talent_education` | Final design in §1a (D-048) |
| `talent_certifications` | Final design in §1a (D-048) |
| `talent_skills` | `skill_id`, `proficiency` (beginner, intermediate, advanced, expert), `years?`; unique (user, skill) |
| `talent_languages` | `language_id`, `speaking`, `writing` (basic, conversational, fluent, native) |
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
| `PUT me/talent/skills`, `PUT me/talent/languages` | Replace sets |
| `POST me/talent/skill-suggestions` | Moderated suggestions |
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
| `GET admin/skill-suggestions`, `POST …/{id}/approve`, `…/reject` | `skills.catalogue.manage` |

**Mobile readiness:** the same JSON endpoints serve a future mobile app via Sanctum tokens (D-022).

### Permissions and roles (least privilege, D-034)

| Permission | Granted to |
|---|---|
| `talent.profile.manage` | `youth` |
| `talent.registry.view` | new staff role **IAZ Registry Officer** only |
| `talent.registry.documents.view` | new staff role **IAZ Verification Officer** only (also has `talent.registry.view`) |
| `skills.catalogue.manage` | `iaz_admin`, `super_admin` |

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
| 4 | Skills catalogue, skills, languages, suggestions | IAZ starter catalogue seeded with `source = iaz`; search returns active skills only; duplicate skill per user rejected; proficiency validated; suggestions visible only to the proposer until approved; approve/reject needs `skills.catalogue.manage` (403 otherwise); `external_scheme`/`external_code` columns present and unused |
| 5 | Experience, projects, links | All 8 experience types and 5 project types accepted, others 422; links `https://` only (`javascript:`, `http:`, `data:` rejected); links rendered with `rel="noopener noreferrer nofollow"`; ownership suite passes |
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
