# Talent Registry: governance and operations

**Status:** M2 Stage 8 (D-098, M2_PLAN §1g). YTP is owned and operated by Miotech, and IAZ takes
part under the partnership arrangements (framework v1.4, D-083). This guide is for staff who
administer the registry and for the maintainers who run the platform.

**Principle.** The registry is accountable, not hidden. Staff can open a young person's data only
with a role that allows it and a stated reason. Every access is recorded. The young person can see
who looked by role, when, and why.

## 1. Roles and permissions

Roles and permissions are defined in `apps/api/config/rbac.php` and nowhere else. They change only
through code review and deployment.

**Registry permissions:**

| Permission | What it allows | Held by default |
|---|---|---|
| `talent.registry.view` | Search the registry and open a young person's profile, with a reason each time | Registry Officer, Verification Officer |
| `talent.registry.documents.view` | Open a young person's checked supporting documents, with a reason each time | Verification Officer |
| `registry.audit.view` | Read the registry access log, including which staff account made each access | Super Administrator |
| `audit.view` | Read the general audit log; registry and privacy events are excluded | IAZ Staff, IAZ Administrator, Super Administrator |
| `privacy.records.view` | See privacy and consent events in the audit log | Nobody (reserved) |

**The registry roles:**
- **Registry Officer** (`registry_officer`) holds `talent.registry.view`.
- **Verification Officer** (`verification_officer`) holds `talent.registry.view` and
  `talent.registry.documents.view`.

**Who has registry access.**
- No other role has registry access, including the Super Administrator. A Super Administrator who
  needs it assigns themselves nothing; they assign the role to a named person.
- The existing role labels "IAZ Staff", "IAZ Administrator" and "IAZ Administration" are historical
  identifiers, kept as they are (D-083).

**Assigning and removing roles.**
- Only a Super Administrator can assign or remove the two registry roles, as with every staff role.
- Nobody can change their own roles.
- Use the admin Users screen and open the person.
- Each change is recorded as `admin.roles_changed`, with the roles added and removed and who made
  the change.

**When permissions change.**
- Changing `config/rbac.php` and deploying it has no effect until the role sync is run:
  `php artisan db:seed --class=RbacSeeder`.
- A sync that changes anything records `rbac.synced`, naming the roles and permissions added or
  removed.
- Running the sync against `ytp` is a database change, so it needs the staged approval (D-085).

## 2. Procedures

### 2.1 Opening a profile or document (Registry and Verification Officers)
1. Open **Talent registry** from the administration home page.
2. Fill in **Reason for access**:
   - **Category:** verification, support request from the young person, data protection request,
     safeguarding concern, or other.
   - **Reason:** 10 to 500 characters. Write what you need and why. Do not add personal details
     that are not needed. The young person will read this text.
3. Search by part of a name, or by an exact email address. Results show only the name, province
   and the month the account was created, at most 20 at a time. The search itself is recorded.
4. Open a profile. You see what other users would see:
   - wording restricted by moderation is hidden;
   - the email address, CVs, referees and consent records are never shown.
5. **Verification Officers only:** open a checked supporting document. The download link works for
   5 minutes and only in your own session. Files that are still being checked, removed, or uploaded
   as CVs cannot be opened.
6. Every search, profile opening and document opening uses the reason shown on the screen at that
   moment. Change it whenever your purpose changes.

### 2.2 When access is refused
- A missing or too-short reason is refused, and nothing is recorded.
- A refusal because of the role, or because a document is not available, is recorded as **denied**.
- Repeated refusals for one staff member are a signal to review their role or their training.

### 2.3 Answering a young person's question about access
1. The young person can see each access in **My Talent Profile → Privacy → Who has accessed your
   profile**. It shows the role, the date and time, what was opened, and the reason. It never shows
   the staff member's name or account (D-091).
2. When they ask who it was, a Super Administrator looks up the entry in the **Registry access log**
   (filter by the young person, or by date). The Super Administrator decides what to tell them,
   under the Data Protection Act No. 3 of 2021 and the partnership arrangements.
3. Young people can download their own data at any time from the Privacy tab (§5).

### 2.4 Reviewing the access log (Super Administrator)
- Review the **Registry access log** regularly, at least monthly. Filter it by outcome and by what
  was accessed.
- Look for:
  - accesses without a plausible reason;
  - unusual volume from one account;
  - repeated refusals;
  - accesses outside working hours.
- Each view of the log is itself recorded (`audit.protected_viewed`), so oversight is also
  accountable.

## 3. Audit events

`audit_logs` is append-only: database triggers block UPDATE, DELETE and TRUNCATE. Entries survive
account deletion. They record ids, the names of fields that changed, and outcomes. They never
contain passwords, tokens, download links, document contents, biography text or a registry reason.

| Group | Events | Meaning |
|---|---|---|
| Sign-in and account | `auth.*`, `account.*` | Registration, sign-in (including failed, blocked and throttled attempts), password reset, email verification, changes to name, email or password (D-027) |
| Administration | `admin.user_suspended`, `admin.user_reactivated`, `admin.roles_changed`, `admin.super_admin_created`, `role_request.submitted` | Account and role administration |
| Roles and permissions | `rbac.synced` | A role sync changed roles or permissions (names added or removed) |
| Registry | `registry.searched`, `registry.profile_accessed`, `registry.document_accessed` | A granted registry access (ids, reason category, outcome; the reason text is in the access log) |
| Registry | `registry.access_denied` | A refused registry access: no permission, or the document is not available |
| Protected views | `audit.protected_viewed` | Someone viewed the registry access log, or an audit view that can include protected events (filters only) |
| Profile records | `talent.*` (for example `talent.referee_added`, `talent.evidence_attached`, `talent.data_exported`) | The owner changed their own records or downloaded their data |
| Privacy | `privacy.visibility_changed`, `privacy.consent_granted`, `privacy.consent_withdrawn` | Visibility and consent; hidden without `privacy.records.view` (D-044) |
| Documents and CVs | `document.*`, `cv.*` | Uploads, scan results, downloads issued, deletions, CV versions |
| Catalogue and moderation | `catalogue.*`, `moderation.*` | Skills catalogue maintenance; restrictions, exceptions, appeals, redactions, identity notices |
| Account deletion | `identity.account_deleted` | An account was deleted through the deletion service |

## 4. Who can see what

| Record | Who can see it | Shows the staff account |
|---|---|---|
| General audit log | `audit.view`, without `registry.*` and `privacy.*` events unless the viewer also holds `registry.audit.view` or `privacy.records.view` | Yes, to permitted viewers |
| Registry access log (`registry_access_log`) | `registry.audit.view` | Yes |
| A young person's access history | That young person only | No: role, time, resource and reason only |
| Data export | That young person only | No |

**About `registry_access_log`.**
- Like `audit_logs`, it is append-only: database triggers block UPDATE, DELETE and TRUNCATE.
- It has no foreign keys to users, so entries survive account deletion.
- A database check requires a granted access to have a reason category, a reason of 10 to 500
  characters, and a role.

## 5. Data export

A young person downloads their own data from **Privacy → Download my data**
(`GET /api/v1/me/data-export`, format `ytp-data-export/1`).

**Included:**
- the account;
- the profile and every profile section, including referees, and their own custom entries with
  their moderation status (never the reason for a restriction);
- privacy settings and consent history;
- document details;
- CVs, with each saved version;
- registry access, by role.

**Excluded:**
- file contents (documents and CV PDFs are downloaded one by one);
- storage keys;
- other users' data;
- staff identities;
- internal audit records;
- moderators' notes.

**Limits:** at most 5 an hour per user. Each download is recorded as `talent.data_exported`.

**No staff or bulk export exists in M2.** Adding one would need its own decision (M10), because it
would bypass these controls (D-098).

## 6. Privacy and security controls (summary)
- **Least privilege:**
  - registry permissions belong only to the two registry roles, plus `registry.audit.view` for the
    Super Administrator;
  - the permission is checked on every request, so a refusal can be recorded.
- **Reasons and transparency:**
  - a reason is required for every registry access;
  - the young person sees each access to their own data.
- **Documents:**
  - only clean evidence documents can be opened;
  - the link lasts 5 minutes, is signed, and is tied to the staff member's session;
  - the file is streamed with nosniff, a sandbox CSP, no-store and same-origin resource policy.
- **Rate limits per staff member, per minute:** 30 searches, 60 profile openings and 10 document
  openings.
- **Moderation:** registry staff see only what other users would see (`TalentContentVisibility`).
- **Records cannot be altered:** append-only audit and access logs.

## 7. Operations and maintenance
- **Deployment:** apply migrations, then run the role sync (`RbacSeeder`). For `ytp`, both go
  through the staged approval (D-085): a read-only inspection, then a verified backup, then
  approval naming the exact files.
- **Monitoring:** `registry.access_denied` and `audit.protected_viewed` are the first signals to
  check.
- **Retention (open):** how long audit entries and registry access records are kept is still open
  (D-027). Until it is decided, nothing is deleted. Both logs are append-only by design.
- **Tests:**
  - API tests: `tests/Feature/Registry` (roles, access, visibility, export).
  - Browser tests: `apps/web/e2e/m2-stage8-registry.spec.ts`, which also measures touch targets.
