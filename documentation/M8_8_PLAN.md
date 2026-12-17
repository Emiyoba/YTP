# M8.8 Detailed Plan: Certificates and Verification

**Version:** v1.0 (2026-12-17) · **Baseline:** `M8_PLAN.md` v1.0 (D-210: §4.7, X16 to X20, X25, X26),
`M8_1_DESIGN.md` v1.0 (D-214: R12, R15, §5 access matrix, §6 certificate states, §8 migration
`800700_learning_certificates`, §9 API outline, §10 certificate rules, Z1 QR code, Z9 reference), `M8_7_PLAN.md`
(K11 final quiz, K12 "Certificate of completion" opens with M8.8), M8.7 (accepted D-250, `800600` on `ytp` batch 46,
D-252).
**Status:** **Accepted** (D-255), built and tested (D-254); `800700` on `ytp` batch 47 (D-257, backup D-256). **Approved** by the product owner on 2026-12-17 with L1 to L16 as recommended (D-253). Nothing was built before
this approval. Migration `800700` reaches `ytp` only through the D-085 gates.

## 1. Goal

A finished course can give the learner something they can show, and anyone can check it:

- **Learners** who complete a course get a **certificate of completion** (the course has a final quiz they passed)
  or a **record of completion** (no final quiz), as the course version says (X16). They confirm the name to print,
  download a PDF, and may add it to their talent profile, where it shows as "Issued through YTP, verifiable" (X20).
- **Anyone** can check a certificate on a public page by its reference or QR code. The page shows only the holder's
  name, the course, the provider, the date and whether it is valid, revoked or replaced (X18).
- **Learning administrators** can revoke a certificate with a reason, or reissue a corrected one. The holder sees the
  reason and may appeal once to a different administrator (X19).
- **Providers** choose "Certificate of completion" for a course (K12) and see who has received one.
- Certificates **outlive** the course and the provider (R15), and become a nameless record if the holder deletes their
  account (X25).

Every certificate and record carries the fixed statement that it is **not an accreditation, licence or recognised
qualification** (X16). The final wording is still for legal advice (§8).

**Not yet:** email notices about certificates (M8.10, X23), certificates for cohorts and sponsors' counts (M8.9),
provider-designed certificates, expiry dates, bulk revocation.

## 2. What was inspected (2026-12-17, read-only)

| Area | Found | Effect on M8.8 |
|---|---|---|
| `ytp` | `800600` applied (batch 46); 0 courses, versions, items and enrolments; 5 users | Nothing to convert; no completions waiting for a certificate |
| "What learners get" (`issues`, C11) | The version `CHECK` already allows `certificate`, `record`, `none`; `ISSUES_OFFERED` is `record`, `none`; the editor's label says certificates come later | The choice opens; readiness needs a final quiz when it is chosen (L2) |
| Final quiz (K11) | At most one per version, and it must be required, so a completed enrolment has passed it | A completed enrolment on a "certificate" version is always eligible; no extra check at issue |
| Keys to courses (A16) | Enrolments, versions and courses cascade: a trainer's deleted account takes their courses and learners' enrolments | Certificates must not hang off those keys, or they would vanish too (L4) |
| Permission | `learning.certificates.manage` exists (M8.2) and is held by YTP Administrator and Super Administrator | No new permission or role; no seeder run |
| `talent_certifications` (M2) | A `CHECK` holds every row at `self_declared` (D-051); `issued_on` must be the 1st of a month; `credential_url` must be `https` | The `CHECK` changes for the new source only; the rest is kept (L8) |
| Where certifications show | Talent profile, CVs (snapshots), applications seen by employers, the talent registry (staff) | A YTP certificate added to the profile shows in all of them, with its label |
| PDF and QR | `dompdf/dompdf` 3.1.6 is installed; `chillerlan/php-qrcode` was approved in Z1 (D-214) but is not installed yet | Added to `composer.json` and the lock file in this stage |
| Rate limits | `public-learning` 60 a minute per IP | New `certificate-verify`, 30 a minute per IP (§9 of the design) |
| Data download and deletion | The download has enrolments, progress and quiz attempts; deletion removes them | Certificates join the download; deletion makes them tombstones (L15) |

## 3. Decisions (L1 to L16, recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **L1** | How it is issued | **The learner asks for it** once the course is completed: the learning view and My learning offer "Get your certificate" (or record). They confirm the name, and it is issued at once. Nothing is issued without that step | Issued automatically on completion, with the account name |
| **L2** | "What learners get" choice (K12) | The editor offers **Certificate of completion**, **Record of completion** and **Nothing**. Choosing a certificate needs a final quiz: readiness says "A certificate of completion needs a final quiz." The default stays "Record of completion". A learner gets what their **pinned version** says | Offer certificates only to organisations, not trainers |
| **L3** | The printed name | Before the first issue, the learner confirms the name. It defaults to their account first and last name; 2 to 120 characters; letters (any language), spaces, hyphens, apostrophes and full stops. It **cannot be changed afterwards** except by a staff reissue (L10) | The account name, always, with no confirmation |
| **L4** | Certificates outliving courses | A certificate **stores what it says** at issue: holder name, course title, version number, provider's public name, kind and date. Its links to the course, version and enrolment are kept while they exist and **set empty** if they are deleted (a trainer's account deletion, A16). It stays valid (R15) and the verification page reads the stored text | Certificates are deleted with their course |
| **L5** | Reference and QR (Z1, Z9) | `YTP-` + 16 characters from a 32-character alphabet without look-alike letters (80 bits, secure random), unique, shown in groups of four (`YTP-ABCD-EFGH-JKLM-NPQR`), never from an id or a date. The QR code (`chillerlan/php-qrcode`, SVG) holds the verification address | No QR code; the PDF prints the address only |
| **L6** | Verification page | Public `/certificates/verify` (type a reference) and `/certificates/verify/{reference}`. It shows holder name, course and version, provider, kind, issue date and status: **Valid**, **Revoked on {date}** (never the reason) or **Replaced** (with a link to the new one). Unknown references and rate-limit refusals give the same plain answer: "We can't confirm this reference." Not indexed by search engines | Show the reason for a revocation too |
| **L7** | PDF | Made on request from the stored record, never stored. A4 landscape: "Certificate of completion" or "Record of completion", the name, course and version, provider, "Issued through Youth Talent Portal", date, reference, QR code, the verification address and the not-an-accreditation statement. Only the holder can download it; a revoked one can't be downloaded | Store a PDF at issue |
| **L8** | Talent profile (X20) | "Add to my profile" creates a certification row with `source = 'ytp_learning'`, `verification_status = 'verified'` and the certificate's id. Name = course title; issuer = the provider's public name; credential id = the reference; issue date = the 1st of the month (the M2 rule). The link is built from the reference, not stored. The learner can **remove** it but not edit it. The `CHECK` allows `verified` only for this source: every other source stays self-declared (D-051 unchanged for them). Records of completion can be added too, labelled as records | Certificates only, not records |
| **L9** | Profile after revocation or reissue | A revoked certificate is **taken off the profile** (the holder is told why, L12). A reissue moves the profile row to the new certificate. An appeal that restores a certificate doesn't re-add it: the holder can add it again | Keep it on the profile marked "Revoked" |
| **L10** | Revoke and reissue (X19) | People with `learning.certificates.manage` find a certificate by reference. **Revoke** needs a reason (10 to 1,000 characters) the holder sees. **Reissue** is for corrections (the name, mainly): it needs a reason, takes a corrected name, gives a **new reference**, and the old one shows "Replaced". Only a valid certificate can be reissued. Both are audited | Revoke only; corrections by revoking and the learner asking again |
| **L11** | Appeal (X19) | The holder may appeal a revocation **once** (up to 1,000 characters). A **different** administrator from the one who revoked it decides (checked by the database): **keep revoked** (with a reason) or **restore** (valid again, same reference). Staff see open appeals in a list | Appeals wait for M8.10's moderation appeals |
| **L12** | Telling the holder | In the app now: the certificate shows its status and the reason in the learning view, My learning and the holder's certificate list. **Email** notices come with the `learning` notice group in M8.10 (X23) | Send an email now through the existing mail setup |
| **L13** | What providers see (§5) | The Learners tab gains a column: "Certificate issued", "Record issued" or nothing, per learner, and a count of issued ones. Never the reference, the printed name or revocation reasons | Also the reference, so providers can verify |
| **L14** | Earlier completions | A learner who completed before M8.8 can ask for theirs like anyone else, if their pinned version issues one. (`ytp` has none yet) | Only completions after M8.8 |
| **L15** | Download and deletion (X25) | The data download lists each certificate: kind, reference, course, version, provider, printed name, date, status and any revocation reason and appeal. Deleting the account **tombstones** certificates: name and account link removed; reference, course, provider, dates and status kept; verification says "This record is no longer available" with no name. Profile rows go with the account | Delete certificates with the account |
| **L16** | Limits | Verification 30 a minute per IP (`certificate-verify`); issuing, PDFs and appeals use `learning-writes`; issuing is under the enrolment lock, so simultaneous requests give one certificate | — |

## 4. Scope

### 4.1 Database: migration `2026_12_26_800700_learning_certificates`

- **`learning_certificates`:** `id`; `kind` (`certificate`, `record`); `reference` (unique, `CHECK` on its shape);
  `user_id`, `enrolment_id`, `course_id`, `version_id` (nullable, set empty on delete, L4, L15); `holder_name`
  (nullable only as a tombstone); `course_title`, `version_no`, `provider_name` (stored at issue); `issued_at`;
  `status` (`valid`, `revoked`, `replaced`); `revoked_at`, `revoked_by`, `revocation_reason`; `replaced_by_id`;
  `appeal_text`, `appealed_at`, `appeal_decided_by`, `appeal_decided_at`, `appeal_outcome` (`kept`, `restored`),
  `appeal_reason`.
  - A partial unique index: **one current certificate per enrolment** (`replaced_by_id IS NULL AND enrolment_id IS
    NOT NULL`).
  - `CHECK`s: the status fields fit together (revoked has a date, a person and a reason; replaced has a successor);
    an appeal only on a revoked or restored certificate; the name rule (L3); a tombstone has no name and no account.
- **Guard trigger** (immutability, design §8): after insert, only these changes are allowed: valid → revoked;
  revoked → valid by an appeal decided by a different person than the revoker; valid → replaced with a successor;
  adding the appeal once; the tombstone (name and account emptied together); keys set empty by a deletion. Anything
  else is refused. Deleting a certificate is refused except as part of a whole-database reset in tests.
- **`learning_certificate_events`:** append-only (`issued`, `revoked`, `appealed`, `appeal_kept`, `restored`,
  `reissued`, `added_to_profile`, `removed_from_profile`), actor (set empty on delete), reason, time. A trigger
  refuses updates and deletes.
- **Issue guard trigger:** a certificate can be inserted only for a **completed** enrolment whose pinned version
  issues that kind (`certificate` or `record`), with the stored fields matching the version and provider.
- **`talent_certifications`:** gains `source` (`self`, default, or `ytp_learning`) and `learning_certificate_id`
  (nullable, unique, cascade). The D-051 `CHECK` becomes: self-declared as now, **or** `source = 'ytp_learning'` with
  `verification_status = 'verified'` and a certificate id. A trigger refuses edits to a `ytp_learning` row other
  than deleting it, and refuses adding one for someone else's or a non-valid certificate.
- **`down()`:** aborts if any certificate or `ytp_learning` profile row exists, then restores everything.

### 4.2 Backend (`Learning` module, with small changes in `Talent`)

- **`Certificates` service:** `eligibility(Enrolment)` (none, certificate, record; already issued), `issue` (lock the
  enrolment, validate the name, make the reference, store the snapshot, write the event), `mine(User)`, `pdf`,
  `verify(reference)` (the public view, L6), `addToProfile`, `revoke`, `reissue`, `appeal`, `decideAppeal`.
- **`CertificatePdf`:** dompdf with an HTML template and the QR SVG (L7); the verification address from the web base
  URL setting.
- **Course editor:** `ISSUES_OFFERED` gains `certificate`; readiness adds "A certificate of completion needs a final
  quiz." (L2). The version comparison already lists "What learners get".
- **Learning view and My learning:** each enrolment carries `certificate` (none, or kind, reference, status, issued
  date, name, revocation reason, appeal state, on profile or not) and `can_get` (certificate, record or nothing).
- **Learners tab:** `CourseLearners` adds the issued kind per learner and the count (L13).
- **Talent:** `CertificationResource` adds `source` and, for YTP rows, the verification address; the update route
  refuses YTP rows (409, "Certificates issued through YTP can't be edited. You can remove them."); CVs and the
  applications view show the label "Issued through YTP, verifiable".
- **Data download and deletion:** `LearningExport` adds `certificates`; account deletion tombstones them (L15) before
  the enrolments go.
- **Audit:** revoke, reissue and appeal decisions go to the audit log, as other staff actions.

### 4.3 API (`/api/v1`)

| Who | Routes | Guard |
|---|---|---|
| Holder | `POST /learning/enrolments/{e}/certificate` (name; issue), `GET /learning/certificates`, `GET /learning/certificates/{c}`, `GET /learning/certificates/{c}/pdf`, `POST /learning/certificates/{c}/profile`, `POST /learning/certificates/{c}/appeal` | own enrolment or certificate, else 404; `learning-writes` |
| Public | `GET /public/certificates/{reference}` | `throttle:certificate-verify`; unknown and refused look the same (L6) |
| Staff | `GET /admin/learning/certificates?reference=`, `GET /admin/learning/certificates/appeals`, `GET /admin/learning/certificates/{c}`, `POST …/{c}/revoke`, `POST …/{c}/reissue`, `POST …/{c}/appeal` (decide) | `workspace.admin.access` and `learning.certificates.manage` |

Removing a YTP certificate from the profile uses the existing `DELETE /talent/certifications/{id}`. Every new
`/learning` and `/admin/learning` route joins `M8SecurityTest`; the public route gets its own tests.

### 4.4 Web

- **Learning view:** when the course is completed, a "Your certificate" (or "Your record of completion") panel: the
  form "Get your certificate" with "Name to print" (filled in), the note "This name can't be changed afterwards", and
  a confirmation. Once issued: the reference, "Download the PDF", "Add to my profile", "Check it on the verification
  page", and the status with any reason and "Appeal this decision".
- **My learning:** a "Certificates and records" region listing each one with its status and links.
- **Course editor, Details:** "What learners get" offers the three choices; readiness shows the L2 sentence.
- **Course page (catalogue):** already says what the course gives; the certificate wording gains the
  not-an-accreditation line.
- **Public pages:** `/certificates/verify` (a form, "Reference") and `/certificates/verify/[reference]`; plain, no
  sign-in, `noindex`, from the server (no fetch on mount).
- **Talent profile, Certifications:** YTP rows show "Issued through YTP, verifiable" with the link, no Edit button,
  and Remove.
- **Learners tab:** the certificate column and count (L13).
- **Admin, Learning → Certificates:** find by reference, the certificate with its history, Revoke, Reissue (with the
  corrected name), and the open appeals list with Keep revoked and Restore.
- 44 px targets, axe at 1,280 and 390 px, no sideways scrolling, form names that differ from their fields, gold never
  as body text, first data from the server page, full page loads after state changes.

### 4.5 Tests

- **API (`ytp_test`, with the identity evidence):**
  - eligibility: certificate with a passed final quiz, record without, nothing for "Nothing" and for unfinished
    courses; the pinned version decides; earlier completions (L14);
  - issuing: name rules, the default name, one certificate under simultaneous requests, the snapshot, the reference
    shape and uniqueness;
  - the database: the issue guard, immutability (every forbidden change refused), the reissue chain, the appeal by a
    different person, tombstones, the events table append-only;
  - surviving: a trainer's account deletion leaves the certificate valid and verifiable (L4); a provider suspended
    or leaving too (R15);
  - verification: valid, revoked, replaced, tombstone, unknown and rate-limited (same answer); no other fields;
  - PDF: holder only, not when revoked, contains the reference and statement;
  - profile: add, the label, no edits, remove, removed on revocation, moved on reissue; the `CHECK` still refuses
    `verified` for every other source;
  - staff: revoke, reissue, appeal (once, different person), permissions, audit;
  - providers see the column and count only (L13); data download and deletion (L15); `M8SecurityTest` extended.
- **Web unit tests:** the certificate panel states, the name form, the verification page states, the profile row,
  the admin screens.
- **Browser (`ytp_e2e`), group G8b** (about 12 tests after this stage):
  - a learner completes a course with a final quiz, gets a certificate on a phone, downloads the PDF, adds it to
    the profile; a visitor verifies it by QR address and by typing the reference;
  - an administrator revokes it, the learner sees the reason and appeals, a second administrator restores it; a
    reissue with a corrected name shows "Replaced" on the old reference;
  - the provider sees "Certificate issued" on the Learners tab.
- **Regression:** the full API suite; browser groups G8a, G8b, G1, G2 (the talent profile) and G5, one at a time.

## 5. Not in M8.8

- Email notices (M8.10, L12); cohort and sponsor counts of certificates (M8.9, X27).
- Provider-designed certificates, logos or signatures; expiry dates; bulk revocation; certificates in other
  languages.
- Accreditation of any kind (`M8_PLAN.md` §2).

## 6. Estimate and delivery

About **1.5 weeks**, as one stage with one migration (`800700`), one new library (`chillerlan/php-qrcode`, approved in
Z1), one commit for the build and one decision-log entry, then the owner's acceptance and the D-085 gates for `ytp`.
No new permission or role, so no seeder run.

## 7. Done when

1. Migration `800700` is on `ytp_test` and `ytp_e2e`, and the full API suite, web lint, typecheck, unit tests and
   build pass.
2. G8a, G8b (with the certificate tests), G1, G2 and G5 pass.
3. Security: only eligible learners get certificates, one per completion under simultaneous requests; certificates
   can't be changed except by the allowed status moves; the public page shows nothing beyond L6 and can't be used to
   probe references; providers never see references or names beyond first names; every other profile row stays
   self-declared.
4. The owner accepts M8.8; `800700` then reaches `ytp` only through the D-085 gates.

## 8. Approval asked

1. Approve this plan.
2. Decide L1 to L16 (the recommended options, or others). L8 changes D-051 for the `ytp_learning` source only.
3. Still for legal advice, unchanged (`M8_PLAN.md` §11), not blocking the build: the wording of the
   not-an-accreditation statement (the build uses "This is not an accreditation, licence or recognised
   qualification." until advised), and how long certificates and their tombstones are kept.

## 9. Build notes (D-254)

Small differences from §4, none of which changes a decision:

| Plan | Built | Why |
|---|---|---|
| `replaced_by_id` on the old certificate | `replaces_id` on the new one (unique, self-reference); the old one moves to `replaced` only when a successor points at it | A row never has to be updated to point forwards, so the issue guard can check the copy against a valid predecessor in one insert |
| The public course page unchanged | It gains "At the end: A certificate of completion" or "A record of completion" (public field `awards`) | Learners know before enrolling what they get; the internal field name `issues` stays out of public answers, as the M8.5 privacy test requires |
| Public check limited to 30 a minute per address (L6) | The limit is per IP as seen by the API; the web server's own fetch for `/certificates/verify/{reference}` comes from one address, so through the site the limit is shared by all visitors | The API trusts no proxy header (as for the public catalogue). Typing references through the site is still slowed; a trusted-proxy setting is for the hosting stage |
| Profile row edit refused | The Edit button is hidden for certificates issued through YTP; the API answers 409 "Certificates issued through YTP can't be edited. You can remove them." | Defence in depth, the database also refuses (`talent_certifications_ytp_guard`) |
