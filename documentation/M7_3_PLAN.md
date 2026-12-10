# M7.3 Detailed Plan: Organisational Participation

**Version:** v1.0 (2026-12-10) · **Baseline:** `M7_PLAN.md` v1.1 (D-145), `M7_1_DESIGN.md` (D-146).
**Status:** Approved by the product owner on 2026-12-10 with decisions J1 to J5 as recommended (D-151).
Migrations reach `ytp` only through the D-085 gates.

## 1. Goal

M3 organisations can take part in mentorship:
- an organisation turns on **offers mentorship** (it delivers mentorship) or **supports mentorship** (it
  supports mentorship without delivering it, `M7_PLAN.md` §4.3);
- owners give members **mentorship permissions**, separate from the recruitment roles;
- the organisation keeps a **mentorship profile** (what it offers, topics, languages);
- mentors are **affiliated** with the organisation only by their own acceptance.

Mentees cannot yet find organisations or send them requests (M7.4); programmes come in M7.7; materials in
M7.6. M7.3 builds the organisation side those stages rely on.

## 2. What was inspected (2026-12-10, read-only)

- **Membership (M3.1, `Memberships`):** owners invite by email; accepting needs the Employer role
  (`workspace.employer.access`), kept by H4; at most 25 members (including open invitations) per
  organisation and 3 organisations per person; the last owner can never leave or be removed (database
  guard); roles `owner` and `recruiter`; every change audited.
- **Organisations:** types company, NGO, government, education, informal; verification statuses
  (unverified, pending, verified, changes requested, rejected, expired, suspended) valid for 12 months;
  moderation can suspend an organisation (`suspended_at`).
- **Account deletion** hands ownership to the longest-standing member or deletes an organisation with no
  one left.
- **Web:** the organisation pages have a navigation bar (`organisation-nav.tsx`: overview, members,
  verification, postings, talent, notices, allowances).

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **J1** | How is a mentor linked to an organisation? | **(a) Affiliation without membership.** A mentor (Mentor role, mentor profile) accepts an affiliation invitation; they do **not** join `organisation_members` and get no access to the organisation's workspace, postings or applicants. (b) Membership: mentors join as members with a mentorship permission, which under H4 means every affiliated mentor also needs the Employer role | (a) keeps H4 and M3 unchanged and asks nothing extra of mentors. **This replaces the organisation key `mentorship.mentor` in `M7_1_DESIGN.md` §4** with the affiliation |
| **J2** | Who may turn mentorship on? | **Only verified, unsuspended organisations** can publish "offers" or "supports mentorship"; an unverified organisation can prepare its mentorship profile as a draft | Programmes reach young people; verification is the existing check that the organisation is real |
| **J3** | What happens on suspension or lost verification? | **The mentorship profile is hidden at once**; affiliations stay but are not shown; no new affiliation invitations; everything returns when the suspension is lifted or verification renewed | Follows how suspension already hides postings |
| **J4** | Limits | **5 affiliations per mentor; 50 affiliated mentors (including open invitations) per organisation**; invitations valid 14 days | Mirrors M3's member limits, sized for mentoring networks; changeable later |
| **J5** | What does an affiliation show? | **The mentor chooses** whether their profile names the organisation (default yes); the organisation's profile lists only affiliated mentors whose profiles are published and who chose to show it | Mentor consent (`M7_PLAN.md` §4.2) |

## 4. Scope

### 4.1 Database (migration `2026_12_1x_770200_organisation_mentorship`)

| Table or column | Purpose |
|---|---|
| `organisations.mentorship_mode` | `none` (default), `offers`, `supports` (`CHECK`); an organisation does one or the other |
| `organisation_member_permissions` | `organisation_member_id` (cascade when the member leaves or is removed), `permission` (`CHECK` in the five keys below), `granted_by`, `granted_at`; unique per member and permission |
| `organisation_mentorship_profiles` | One per organisation: `summary` (2,000), `how_we_mentor` (1,000), `status` (`draft`, `published`, `hidden`), `hidden_reason`, `published_at` |
| `organisation_mentorship_profile_topics`, `…_languages` | Links to `mentor_topics` and `languages` (at most 8 and 10) |
| `mentor_affiliations` | `organisation_id`, `user_id` (the mentor), `status` (`invited`, `active`, `declined`, `ended`, `expired`), `invited_by`, `invited_at`, `expires_at`, `responded_at`, `ended_at`, `ended_by`, `end_reason`, `show_on_profile`; one open or active affiliation per pair (partial unique index) |

No address, location or contact-detail columns are added (P6). Everything goes with the organisation
(cascade); a mentor's affiliations go with their account.

### 4.2 Organisation permissions (from `M7_1_DESIGN.md` §4, adjusted by J1)

| Key | Allows | Granted by |
|---|---|---|
| `mentorship.admin` | Turn mentorship on or off; edit and publish the mentorship profile; grant and revoke the keys below | Owners (owners always may, so the organisation never loses control) |
| `mentorship.coordinator` | Invite and end mentor affiliations | `mentorship.admin` holders |
| `mentorship.programme_manager` | Programmes (used from M7.7) | `mentorship.admin` holders |
| `mentorship.content_manager` | Materials (used from M7.6) | `mentorship.admin` holders |
| `mentorship.reporting` | Counts for the organisation's own programmes (used from M7.7) | `mentorship.admin` holders |

- Members still need the Employer role (H4), so these keys go to existing members only.
- **No key is implied by membership or by being an owner**, except that owners may grant themselves
  `mentorship.admin`.
- Removing a member deletes their keys at once (cascade); every grant and revoke is audited.
- The three keys used by later stages can be granted now, so organisations can prepare; they allow nothing
  until their stage is built.

### 4.3 API

**Organisation side** (`/employer/organisations/{organisation}/mentorship`, Employer workspace, member of the
organisation, plus the key named):

| Route | Key |
|---|---|
| `GET /` — settings, profile, the caller's own keys | any member |
| `PUT /mode` — none, offers, supports (J2: publishing needs verified and unsuspended) | `mentorship.admin` |
| `GET /permissions`, `PUT /permissions/{member}` | `mentorship.admin` (owners for `mentorship.admin` itself) |
| `PUT /profile`, `POST /profile/publish`, `POST /profile/unpublish`, `GET /profile/preview` | `mentorship.admin` |
| `GET /affiliations`, `POST /affiliations` (by the mentor's email), `POST /affiliations/{id}/revoke`, `POST /affiliations/{id}/end` | `mentorship.coordinator` (offers mentorship only) |

**Mentor side** (`/mentorship/affiliations`, `mentorship.mentor`): list invitations and affiliations;
accept, decline, leave; choose `show_on_profile`.

**Rules:**
- An invitation goes only to an account holding the Mentor role with a mentor profile. To avoid revealing
  who is registered, the organisation always sees "Invitation sent if this person is a YTP mentor";
  nothing is sent otherwise.
- Accepting needs the adult declaration (H17).
- Invitations expire after 14 days (J4); a daily job marks them expired.
- Organisation suspension or lost verification hides the mentorship profile and stops new invitations
  (J3); the mode and affiliations stay. Lifting the suspension or renewing verification restores them.
- Losing the Mentor role ends the person's active affiliations (with the reason recorded), as well as
  pausing their profile (M7.2).
- The mentor's preview (M7.2) lists organisations they chose to show; the organisation's preview lists
  affiliated mentors with published profiles who chose to show it.

**Notifications:** an affiliation invitation, its acceptance, decline or ending, in YTP and by email, using
the existing notification system (the full mentorship notification set comes in M7.8).

**Data download:** a mentor's affiliations (organisation, status, dates).

### 4.4 Web

- **Organisation pages:** a new **Mentorship** tab in the organisation navigation:
  - mode switch (offers, supports, none), with the verification condition explained;
  - mentorship permissions per member (checkboxes per key, with plain explanations);
  - the mentorship profile form, publish and preview;
  - affiliated mentors: invite by email, open invitations, active affiliations, end affiliation.
- **Mentor workspace:** an **Organisations** section: invitations to accept or decline, current
  affiliations, "show on my profile", leave.
- Accessibility as before: axe, 44 px targets at 390 px, distinct form names.

### 4.5 Tests

- **API (`tests/Feature/Mentorship`):**
  - **Permissions:** keys only by the right granter; an owner without `mentorship.admin` cannot edit until
    they grant it to themselves; a recruiter gets nothing by default; removing a member removes their keys.
  - **Mode and visibility:** publishing refused for unverified, suspended or expired organisations;
    suspension hides the profile and blocks invitations, and lifting it restores them.
  - **Affiliations:**
    - invitation to a non-mentor sends nothing but returns the same message;
    - accepting needs the Mentor role and the adult declaration;
    - limits 5 and 50; expiry after 14 days;
    - one open or active affiliation per pair (also under concurrency);
    - leaving or ending is audited;
    - losing the Mentor role ends affiliations;
    - an affiliated mentor gets no access to the organisation's workspace, postings or applicants.
  - **Previews** show only consenting, published mentors.
  - **Notifications** sent for affiliation events.
  - **Data:** the data download; organisation deletion and account deletion.
  - **No location or contact columns** in the new tables.
- **Browser (`e2e/m7-3-organisation-mentorship.spec.ts`, group G7):**
  1. an owner turns on mentorship for a verified organisation and grants keys;
  2. a coordinator invites a mentor;
  3. the mentor accepts and chooses to show the organisation;
  4. both previews show the link;
  5. the coordinator ends the affiliation.

  Plus axe and target checks.
- **Regression:** all API tests; browser groups G5 (employers and opportunities, because the organisation
  pages change), G1 and G7, run one at a time because of memory; the full regression at acceptance.

## 5. Not in M7.3

Discovery and requests to organisations (M7.4); programmes, programme support by supporting organisations
and sponsored places (M7.7); materials and resource contributions (M7.6); safeguarding reports and
moderation of mentorship profiles (M7.9); any participant data for supporting organisations (never in M7,
§4.3 of the plan).

## 6. Done when

Everything in §4 works end to end; the API, web and browser suites pass with identity and fingerprint
evidence; `770200` is applied to `ytp_test` and `ytp_e2e` only; the product owner accepts M7.3; then
`770200` goes to `ytp` through the D-085 gates. Estimate **1.5 to 2 weeks**.

## 7. Approval asked

1. Decisions J1 to J5 (recommended options, or your choice).
2. The plan in §4, so M7.3 can be built.
