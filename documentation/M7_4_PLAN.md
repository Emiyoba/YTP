# M7.4 Detailed Plan: Discovery and Requests

**Version:** v1.0 (2026-12-11) · **Baseline:** `M7_PLAN.md` v1.1 (D-145), `M7_1_DESIGN.md` (D-146),
`M7_3_PLAN.md` (D-151, accepted D-153).
**Status:** Approved by the product owner on 2026-12-11 with decisions K1 to K7 as recommended (D-156).
Migrations reach `ytp` only through the D-085 gates.

## 1. Goal

A mentee can find mentors and organisations and ask for mentorship:
- **discovery** of published, opted-in mentor profiles and of organisations that offer or support mentorship,
  with transparent filters (no AI matching, H21);
- **requests** to an individual mentor, or to an organisation, which a coordinator passes to one of its
  affiliated mentors;
- a request's **lifecycle**: acceptance, decline, withdrawal, expiry after 7 days (H13), cancellation;
- **capacity** enforced under a lock, so two acceptances can never exceed a mentor's limit;
- **blocking**, so that blocked people can no longer find, request or work with each other (H16).

An accepted request starts a **mentorship** (the relationship). M7.4 records only that it exists and lets
either person end it. Agreements, goals, milestones, sessions and the other tools come in M7.5. Programme
discovery waits for programmes (M7.7).

## 2. What was inspected (2026-12-11, read-only)

- **Mentor profiles (M7.2):** `status` draft, published, paused, hidden, archived; `discoverable` (default
  off); `accepting_mentees`; `max_active_mentees` 1 to 20 (default 3); skills, industries, languages and
  topics; experience band. The discovery view (`ProfilePresenter::discovery`) exists. Today only the owner
  can open it, as a preview.
- **Organisations (M7.3):** `mentorship_mode` none, offers or supports; a mentorship profile that is draft,
  published or hidden. It is shown only while the organisation is verified and not suspended (J2, J3).
  Coordinators hold `mentorship.coordinator`. Affiliations are active, and the mentor chooses whether to show
  each one (J5). `ProfilePresenter::organisation` prepares the organisation view "shown from M7.4".
- **Talent profile for third parties (D-077):** employer talent discovery (`TalentDiscovery::open`) shows the
  filtered profile through the shared section filter. Each opening is recorded and shown to the young person
  (organisation name and date). Applications use the same filter.
- **Entitlements (M5a):** limits are per person or organisation and count over a period (24 hours, a day or
  a month). Definitions are added only by migration (E6). Each feature counts its own use. There is no
  "open at once" kind of limit.
- **Notifications:** M7.3 sends affiliation notices by email (`OpportunityNotice`, workspace `mentor`). The
  mentorship notification list and preferences come in M7.8.
- **Web:** mentees have no mentorship pages. The public `/mentorship` page says "Coming soon". The Mentor
  workspace (`/app/mentor`) has the profile editor and the organisations section (M7.3).
- **Account deletion** hands organisations on (M3.1); M7.2 and M7.3 records go with the account.

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **K1** | What does accepting a request create in M7.4? | **(a) A minimal `mentorships` row** (mentor, mentee, organisation if any, the request, status, dates). It is created in this stage's migration, and M7.5 adds agreements, sessions and the rest to it. Either person can end it. (b) The request just stays "accepted" until M7.5 | (a) Capacity needs something to count ("active mentees"), and the lock in §4.3 needs a real row. The M7.1 table name and states are kept, so M7.5 only adds to it |
| **K2** | Requests to organisations | **(a) Coordinator passes it on.** The mentee sends a request to an organisation that offers mentorship. A coordinator declines it, or offers it to one affiliated mentor with free capacity. That mentor accepts (the mentorship records the organisation) or declines, which returns it to the coordinator. (b) No organisation requests until programmes (M7.7) | (a) M7.3 promised this for M7.4, and `M7_1_DESIGN.md` §4 gives coordinators "handle requests to the organisation". The mentor still consents (`M7_PLAN.md` §4.7) |
| **K3** | Request limits | **(a) A mentee has at most 3 requests waiting at once. A mentor has at most 10 waiting, and is shown as "not taking requests right now" when full. An organisation has at most 50 waiting. Plus a person limit `mentorship.requests` through entitlements: 10 a month free (D-139).** (b) Only the fixed limits | The plan asks for request limits through entitlements (§4.9). Entitlements count per period, so "waiting at once" is a fixed limit, like J4 in M7.3. 10 a month is ample for a free core service and stops spraying |
| **K4** | Sharing the talent profile | **(a) Optional, per request.** The mentee ticks "share my YTP profile". The mentor, or for an organisation request the coordinators and the offered mentor, then see the same filtered view as employers (D-077), only while the request is waiting or the mentorship is active. Each opening is recorded and shown to the mentee, as in M3.7. (b) No profile sharing in M7.4 | `M7_PLAN.md` §4.1 allows it "only if they choose". Reusing the M3.7 view and log adds no new exposure |
| **K5** | Blocking | **(a) Build blocking now.** Either person can block the other from a mentor card, a request or a mentorship. Waiting requests between them are cancelled, an active mentorship between them ends, and they no longer appear to each other in discovery. The blocked person is not told. Reports and safeguarding stay in M7.9. (b) Leave blocking for M7.9 | M7.1 puts `mentorship_blocks` in this stage's migration. Discovery without blocking would show people to someone who has blocked them |
| **K6** | Who may browse discovery? | **(a) Signed-in, verified accounts that have made the adult declaration (P7).** (b) Any signed-in account, with the declaration needed only to send a request | (a) keeps mentorship adults-only from the first screen. The declaration is one confirmation. No public or search-engine pages (`M7_1_DESIGN.md` §7) either way |
| **K7** | Losing the Mentor role | **(a) Waiting requests to that person are cancelled and their active mentorships end** (reason "role removed"; the mentee is told the mentorship ended, not why). This adds to the M7.2 pause and the M7.3 affiliation ending. (b) Mentorships continue until the mentee ends them | An administrator removes the role for a reason, often a safety one. The mentee can ask another mentor |

## 4. Scope

### 4.1 Database (migration `2026_12_11_770300_mentorship_requests`)

| Table | Purpose |
|---|---|
| `mentorship_requests` | `mentee_id`; **either** `mentor_id` (a request to a mentor) **or** `organisation_id` (a request to an organisation; `CHECK` exactly one); `offered_mentor_id` (organisation requests, set by the coordinator); `status` (`CHECK`: pending, offered, accepted, declined, withdrawn, expired, cancelled); `objectives` (1,000, required), `message` (1,000), `background` (500), `frequency` (weekly, fortnightly, monthly), `duration_months` (1, 3, 6), `share_talent_profile`; `expires_at`, `responded_at`, `decline_message` (500), `cancel_reason` (`CHECK`: blocked, role_removed, account_changed) |
| `mentorship_request_topics` | 1 to 3 topics from `mentor_topics` |
| `mentorship_request_events` | Append-only history (who, what, when; trigger refuses `UPDATE` and `DELETE`, as for `audit_logs`) |
| `mentorships` | `mentor_id`, `mentee_id` (`CHECK` they differ, P1), `organisation_id` (nullable), `request_id`, `status` (`CHECK` with the full M7.1 set: active, paused, completed, cancelled, terminated, suspended; M7.4 uses active, completed and cancelled), `started_at`, `ended_at`, `ended_by`, `end_reason`; one active or paused mentorship per pair (partial unique index) |
| `mentorship_profile_views` | Openings of a shared talent profile: `request_id`, `viewer_id`, `organisation_id` (nullable), `viewed_at` (shown to the mentee, K4) |
| `mentorship_blocks` | `blocker_id`, `blocked_id` (`CHECK` they differ; unique pair) |
| `entitlement_definitions` row | `mentorship.requests`: person, limit, month, free 10, max 50 (K3). **This inserts one row into an existing table on `ytp` at the gate** |

Further database rules:
- One waiting request (pending or offered) per mentee and mentor, and per mentee and organisation (partial
  unique indexes).
- No address, location, date-of-birth, NRC, gender or contact column (P6, D-035).
- Requests go with the mentee's account. The deleted person's side of a mentorship is set to null, and an
  active mentorship becomes cancelled (`account_changed`), so the other person keeps the record with
  "Deleted account" (`M7_1_DESIGN.md` §7).

**Recorded difference from `M7_1_DESIGN.md` §6:** requests have no `draft` state. The form is filled and
sent in one step, and nothing is stored before sending. `offered` is added for organisation requests (K2).

### 4.2 Discovery

- **Who can browse:** K6.
- **Mentors shown:** profile published and discoverable; Mentor role held; account active; not blocked in
  either direction; never the viewer themselves.
- **Organisations shown:** a published, visible mentorship profile (J2, J3), mode "offers" or "supports".
  Only "offers" organisations take requests. "Supports" organisations show their profile only (§4.3 of the
  plan).
- **Filters:** topic, language, industry, skill, experience band, organisation, "accepting requests only",
  and a text search on name, headline and bio. Ordered newest published first, and the page says so. 20 per
  page.
- **A mentor card shows** the M7.1 §7 fields: name, headline, experience band, topics, languages, industries,
  shown organisations, and **Accepting requests**, **Full** (capacity reached or 10 waiting, K3) or **Not
  accepting**. It never shows email, phone, documents, availability rules or current mentees.
- **Organisation page:** the M7.3 organisation view (summary, how they mentor, topics, languages, affiliated
  mentors who chose to show it) and, for "offers", a request button.

### 4.3 Requests and mentorships

**To a mentor:**

| Step | Who | Rules |
|---|---|---|
| Send | Mentee | Adult declaration; not to themselves; not blocked either way; mentor accepting and not full; no waiting request to the same mentor and no active mentorship with them; K3 limits (3 waiting, 10 a month through `Entitlements::remaining`) |
| Withdraw | Mentee | While pending |
| Accept | Mentor | Mentor role; profile not hidden or archived; under `SELECT … FOR UPDATE` on the mentor profile, active mentorships below `max_active_mentees`. Creates the mentorship |
| Decline | Mentor | With an optional short message to the mentee |
| Expire | Daily job | 7 days after sending (H13) |

**To an organisation (K2):**

| Step | Who | Rules |
|---|---|---|
| Send | Mentee | As above, to a visible "offers" organisation; at most 50 waiting per organisation |
| Offer | Coordinator | Chooses one active affiliated mentor with free capacity who is not blocked by the mentee; the request becomes `offered` |
| Accept or decline | Offered mentor | Accepting is as above, and the mentorship records the organisation. Declining returns the request to the coordinators |
| Decline | Coordinator | While pending, with an optional message |
| Expire | Daily job | Each wait is 7 days: a lapsed offer returns to the coordinators; a request still waiting 21 days after sending expires |

- The mentee sees "With the organisation" or "A mentor is considering it". The mentor's name is shown only
  once the request is accepted.
- An affiliation that ends does not end a mentorship that began through the organisation. Hand-over of
  programme mentorships is decided in M7.7.
- If the organisation becomes hidden (J3), its waiting requests stay and expire as normal. No new ones can be
  sent.

**Mentorships (K1):** both people see the mentorship (the other's name, the topics, when it started, how it
began). Either person can end it ("completed", with an optional note). Capacity counts every active
mentorship, whether it came from an individual or an organisation request.

**Blocking (K5):** `POST /mentorship/blocks`, `DELETE /mentorship/blocks/{id}`, and a list of people the
viewer has blocked. Sending to someone who has blocked you says "This mentor is not taking requests", the same
as a full mentor.

**Role loss and deletion:** K7, and §4.1 for deletion.

### 4.4 API

Every route uses `auth:sanctum`, `active` and `verified`. Writes use `throttle:mentorship-writes`.

| Route | Who |
|---|---|
| `GET /mentorship/mentors`, `GET /mentorship/mentors/{profile}` (now open to eligible viewers, not only the owner) | K6 |
| `GET /mentorship/organisations`, `GET /mentorship/organisations/{organisation}` | K6 |
| `GET /mentorship/requests` (sent), `POST /mentorship/requests`, `POST /mentorship/requests/{id}/withdraw` | Mentee (K6) |
| `GET /mentorship/requests/received`, `GET /mentorship/requests/{id}` (request and shared profile, K4), `POST …/{id}/accept`, `POST …/{id}/decline` | `mentorship.mentor` (the addressed or offered mentor) |
| `GET /employer/organisations/{organisation}/mentorship/requests`, `…/requests/{id}`, `POST …/{id}/offer`, `POST …/{id}/decline` | `mentorship.coordinator` (M7.3 route group) |
| `GET /mentorship/mentorships`, `POST /mentorship/mentorships/{id}/end` | Either participant |
| `GET|POST /mentorship/blocks`, `DELETE /mentorship/blocks/{id}` | Any eligible account |
| `GET /mentorship/profile-views` | Mentee: who opened their shared profile (K4) |

- A daily command `ytp:mentorship-requests-expire` runs at 04:35 Africa/Lusaka.
- Everything is audited (`mentorship.request.*`, `mentorship.mentorship.*`, `mentorship.block.*`). The audit
  record of a block shows only the blocker.
- **Notifications** (email; shown on the mentorship pages; the notification list and preferences come in
  M7.8):
  - a new request to a mentor, or to an organisation's coordinators;
  - an offer to a mentor;
  - acceptance, decline and expiry to the mentee;
  - a mentorship ended, to the other person.

  Blocks send nothing.
- **Data download:** requests sent and received, mentorships, profile-view records about the person, and
  blocks the person made. Never blocks made against them.

### 4.5 Web

- **Mentee pages (new, `/app/mentorship`, for any eligible account):**
  - **Find a mentor:** filters, cards and the mentor page with "Request mentorship";
  - **Organisations:** the list and the organisation page;
  - **My requests:** status, withdraw;
  - **My mentorships:** end;
  - **Who viewed my shared profile**;
  - **Blocked people**.

  The request form explains what is shared. The adult declaration is asked first (K6), with the online-only
  and adults-only wording from M7.2.
- **Mentor workspace:**
  - **Requests:** received and offered, the request with the shared profile, accept and decline;
  - **Mentees:** active mentorships, end;
  - capacity shown ("2 of 3 places used").
- **Organisation Mentorship tab (M7.3):** a **Requests** section for coordinators: waiting requests, offer to
  an affiliated mentor (only mentors with free capacity are listed), decline.
- **Navigation:** a "Mentorship" link in the app for eligible accounts. The public `/mentorship` page stays
  "Coming soon" until M7 is launched (M7.10, M7.11).
- Accessibility as before: axe, 44 px targets at 390 px, distinct form names.

### 4.6 Tests

- **API (`tests/Feature/Mentorship`):**
  - **Discovery:**
    - only published, discoverable mentors with the Mentor role;
    - blocked people hidden both ways;
    - never the viewer;
    - filters and paging;
    - no contact fields;
    - "Full" at capacity or at 10 waiting;
    - "supports" organisations take no requests;
    - hidden organisations not shown;
    - viewers without the declaration refused (K6).
  - **Requests:**
    - every state move and every refused move;
    - limits 3, 10, 50 and 10 a month (an entitlement grant raises the monthly limit);
    - one waiting request per pair, also under concurrency;
    - expiry at 7 days;
    - organisation offers, declines, return to the coordinators and the 21-day end;
    - a coordinator without the key refused;
    - an offered mentor must be active, affiliated and have capacity.
  - **Capacity:** two acceptances at once for the last place, one succeeds (a real concurrent test, as in
    M4).
  - **Profile sharing (K4):** shown only when chosen, only through the D-077 filter, only while waiting or
    active; each opening recorded and listed for the mentee.
  - **Blocking:**
    - cancels waiting requests and ends an active mentorship;
    - blocks requests in both directions;
    - unblocking restores discovery but not what was cancelled.
  - **Role loss (K7)**, account deletion (the other person keeps "Deleted account") and the data download.
  - **Database guards:**
    - mentor and mentee differ;
    - one active mentorship per pair;
    - the events table is append-only;
    - exactly one of mentor or organisation;
    - no location or contact columns.
  - **Notifications** for each event; none for blocks.
- **Browser (`e2e/m7-4-discovery-requests.spec.ts`, group G7):**
  1. a mentee finds a mentor by topic and sends a request sharing their profile;
  2. the mentor opens the request and the shared profile, and accepts;
  3. both see the mentorship, and the mentee sees the profile view;
  4. a request to an organisation is offered by the coordinator and accepted by the mentor;
  5. a mentee blocks a mentor, who disappears from discovery.

  Plus axe and target checks.
- **Regression:**
  - all API tests;
  - browser groups G7 and G1 (navigation changes), and G5 (the organisation tab gains requests);
  - groups run one at a time because of memory;
  - the full regression at acceptance.

## 5. Not in M7.4

- Agreements, goals, milestones, sessions, booking and other tools (M7.5).
- Programme discovery and applications (M7.7).
- Mentorship notification list and preferences, and relationship messages (M7.8).
- Reports, safeguarding, moderation of requests and profiles, feedback and monitoring (M7.9).
- AI matching (H21).
- Public or search-engine mentor pages.
- Blocking organisations.
- Opening the public `/mentorship` page.

## 6. Done when

Everything in §4 works end to end. The API, web and browser suites pass with identity and fingerprint
evidence. `770300` is applied to `ytp_test` and `ytp_e2e` only. The product owner accepts M7.4. Then `770300`
goes to `ytp` through the D-085 gates. Gate 1 will name the one `entitlement_definitions` row it inserts.
Estimate **1.5 to 2 weeks**.

## 7. Approval asked

1. Decisions K1 to K7 (recommended options, or your choice).
2. The plan in §4, so that M7.4 can be built.
