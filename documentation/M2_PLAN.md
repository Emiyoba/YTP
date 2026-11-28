# M2 Technical Plan: Talent Registry, Profile and CV Management

**Status:** Approved by IAZ (architectural review passed 2026-11-28). Implementation proceeds
one stage at a time; each stage needs IAZ review before the next starts.
**Revision:** 3 (2026-11-28): rev. 2 + IAZ final documentation amendments 1–6.
**Decisions:** DECISIONS_LOG D-031 to D-043.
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
| `skills` | `name`, `slug`, `category` (technical, digital, soft, industry-specific), `industry_id?`, `status` (active / pending / retired), `source` (iaz / user / external), `external_scheme?` (e.g. `esco`), `external_code?`, `external_uri?` (D-036) |
| `skill_aliases` | Alternative names per skill (search, later mapping to ESCO) |
| `skill_suggestions` | User-proposed skills, moderated by IAZ (pending / approved / rejected) |

### Talent profile

| Table | Key columns |
|---|---|
| `talent_profiles` (1:1 user) | `category` (student, intern, graduate, professional), `headline`, `bio` (plain text, ≤ 2,000), `province_id?`, `district_id?`, `town?`, `availability` (immediately, within 1 month, within 3 months, not available), `availability_note?`, `open_to` (jobs, internships, attachments, volunteering), `visibility` (`private` default, `discoverable`) |
| `talent_profile_industries` | profile ↔ industries |
| `talent_career_interests` | free-text target roles (ordered, ≤ 10) |
| `talent_education` | `level`, `institution_name`, `programme`, `field_of_study?`, `start_date`, `end_date?`, `status` (in progress, completed, awaiting results, discontinued), `grade?`, `description?`, `position` + verification columns |
| `talent_certifications` | `name`, `issuer`, `issued_on?`, `expires_on?`, `credential_id?`, `credential_url?` + verification columns |
| `talent_skills` | `skill_id`, `proficiency` (beginner, intermediate, advanced, expert), `years?`; unique (user, skill) |
| `talent_languages` | `language_id`, `speaking`, `writing` (basic, conversational, fluent, native) |
| `talent_experiences` | `type` (employment, internship, attachment, volunteering, freelancing, entrepreneurship, leadership, community), `title`, `organisation`, `location?`, `start_date`, `end_date?`, `is_current`, `description?` + verification columns |
| `talent_projects` | `type` (academic, practical, research, achievement, other), `title`, `role?`, `description?`, dates, `url?` |
| `talent_links` | `kind`, `label`, `url` (https only) |

**Verification columns** (education, certifications, experiences; preparation for M3):
`verification_status` (`self_declared` default, `submitted`, `verified`, `rejected`),
`verified_by?`, `verified_at?`, `verification_note?`. In M2 nothing can move a record
out of `self_declared`; the UI shows the badge. Submission is an M3 feature.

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
your profile is filled in. It is not a rating of you or your employability."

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
| 3 | Education and certifications | Multiple records per user with ordering; date rules (end ≥ start, `is_current`); `verification_status` defaults to `self_declared` and cannot be changed by any M2 endpoint (test); badges shown; ownership/IDOR suite passes for both collections |
| 4 | Skills catalogue, skills, languages, suggestions | IAZ starter catalogue seeded with `source = iaz`; search returns active skills only; duplicate skill per user rejected; proficiency validated; suggestions visible only to the proposer until approved; approve/reject needs `skills.catalogue.manage` (403 otherwise); `external_scheme`/`external_code` columns present and unused |
| 5 | Experience, projects, links | All 8 experience types and 5 project types accepted, others 422; links `https://` only (`javascript:`, `http:`, `data:` rejected); links rendered with `rel="noopener noreferrer nofollow"`; ownership suite passes |
| 6 | Private documents and ClamAV | ClamAV service pinned by digest with a 2 GiB limit; EICAR upload → `infected`, object removed; clean PDF → `clean`; scanner stopped → `pending`/`failed` and **no** download possible (fail closed, test); renamed `.exe`, `.docm`, `.doc`, > 5 MB and over-quota uploads rejected; download URL expires ≤ 5 min and only for the owner; in-use document deletion refused with usage list; tombstone keeps audit links; peak memory recorded |
| 7 | CVs, versions, PDF | Upload lifecycle follows §4 exactly (pending/failed/infected never usable or primary: API + trigger tests); every UPDATE on `cv_versions` rejected by the database (all 7 fields); profile edit leaves saved versions byte-identical (snapshot hash test); refresh changes only the draft; version numbers never reused; deleting the primary clears the pointer with no auto-promotion; dompdf renders all templates, escapes injected HTML, makes no network requests (test), downloads as `attachment` |
| 8 | Registry roles, access log, data export, accessibility, docs | IAZ Registry Officer and IAZ Verification Officer roles exist, assignable only by a super administrator; no default role holds registry permissions; search, profile access and document access each require a reason (422 without) and write one log entry with actor, subject, resource, time, reason; document access refused without `talent.registry.documents.view`; youth sees their access history; data export contains only the user's data; axe reports **no serious or critical violations** on every M2 page; full E2E journey passes |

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
