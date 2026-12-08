# M3.10 Plan: Alerts Straight Away and Recommended Opportunities

**Status:** Proposed (2026-12-08), for the product owner's approval. Nothing is built until it is
approved; migrations reach `ytp` only through the D-085 gates (an approval naming the files).
**Owner:** Miotech IT Solutions (D-083).
**Source:** the product owner, 2026-12-08: "write the M3.10 plan with all five items, but let both get
alerts right away, the notifications should also show on the platform". The owner compared YTP with
SEEK: job seekers are emailed jobs that match their interests, CV and field as soon as they are posted,
and employers often post the same job on several platforms, so YTP must tell them about applicants
first.

## 0. What changes, and why

| Today (M3.8, M3.9) | After M3.10 |
|---|---|
| Organisations hear about new applications once a day, at 07:00 Lusaka (D-113) | Owners and the posting's creator are told **straight away**, in YTP and by email |
| Job alerts from saved searches arrive once a day, at 07:30 (D-128) | Job alerts arrive **straight away** when a matching opportunity is published |
| A young person must save a search to get alerts | **Recommended opportunities** are also matched from their Talent Profile, with no search needed |
| | **Every notice appears in YTP** (the Notifications list and an unread count in the header), whether or not email is on |

**Fixed rules carried over:** notices go out only after the change that caused them is committed;
suspended or deleted accounts are not notified; email links into YTP and shows nothing more without
signing in; one notice per opportunity per person (never the same opportunity twice); never an
opportunity the person already applied for or saved; only opportunities the public list would show
(published, open, verified organisation not suspended).

## 1. Stages

### M3.10.1 Employers told about each application straight away
- When an application is sent, the organisation's owners and the posting's creator get a notice in YTP
  and an email **at once** (queued after commit, normally within a minute).
- **No flooding from popular postings (in YTP):** while a person has an *unread* "new applications"
  notice for a posting, the next application updates that notice ("3 new applications for Accounts
  Assistant") instead of adding another. Once read, the next application starts a new notice.
- **No flooding (email):** the first application to a posting is emailed at once; further applications
  to the same posting within the next 60 minutes are gathered into **one** email at the end of that
  hour (T2). A posting with 200 applications in a day sends at most about 24 emails, not 200.
- **Each person's choice:** "Tell me about each application" (default) or "Send me one summary a day"
  (the 07:00 summary, as now). Set in the Employer workspace, per organisation.
- The 07:00 daily summary is kept for those who choose it.

### M3.10.2 Job alerts straight away
- When an opportunity is published, YTP checks it against every saved search with alerts on and tells
  each matching young person **at once**, in YTP and by email (if email is on).
- **Each person's choice:** "Straight away" (default for everyone, existing alerts included) or "Once a
  day" (the 07:30 round, as now).
- **Limit per person (T4):** at most 10 alert emails a day sent at once; anything more goes into one
  summary the next morning. Notices in YTP are not limited.
- Reopening (M3.9.2) keeps the original publication date, so it never sends an alert again.

### M3.10.3 Recommended opportunities from the Talent Profile
- **What is matched** (the person's own profile, used only for them):
  - the kind of work they are open to (jobs, internships, attachments, volunteering), which must match;
  - their province, or opportunities that are remote; must match unless the opportunity is remote;
  - their skills (catalogue skills, and custom skills by name) against the opportunity's skills, and
    their career interests against its title and description. At least one must match.
- Opportunities are ranked by how much matches; only the clear matches are sent (T5).
- **When:** straight away when an opportunity is published, like job alerts, under the same daily
  email limit. An opportunity found both by a saved search and by the profile is sent **once**.
- **On the Jobs & Internships page:** a "Recommended for you" list (up to 10), with a short reason for
  each ("Matches your skill: Bookkeeping · Lusaka"). It is shown only to the person.
- **Consent (T6):** recommendations in YTP are on for every young person with a Talent Profile, because
  they use only the person's own data and are seen only by them; **emails about recommendations need
  the person to turn them on** (one click from the Jobs page or the first recommendation notice). Both
  can be turned off at any time.
- Profiles with nothing to match (no "open to" choice and no skills or career interests) get no
  recommendations, and the Jobs page says what to add.

### M3.10.4 Notices on the platform and settings screens
- **Unread count** on the Notifications link in the header of every workspace, refreshed when the page
  changes and every 60 seconds while a page is open; marked read as today.
- **Talent → Jobs & Internships → Job alerts:** "Straight away / Once a day"; recommendations on or
  off; recommendation emails on or off; job alert emails on or off (as now). Unsubscribe links in
  emails keep working with one click.
- **Employer → organisation → Notices:** "Each application / One summary a day".
- The personal data download includes these choices.

## 2. Data (indicative; numbered at build time)

| Change | Purpose |
|---|---|
| `job_alert_preferences`: `frequency` (`instant`, `daily`), `recommendations_enabled`, `recommendations_email` | the young person's choices |
| `job_alert_deliveries`: `source` (`alert`, `recommendation`), `channel` (`instant`, `daily`) | still one row per person and opportunity (no repeats); records how it was found and sent |
| `employer_notice_preferences` (person, organisation, `mode`) | each application or daily summary |
| `application_email_batches` (person, posting, window start, count, sent at) | the hourly email grouping; unique per person, posting and window |

Database guards as for M3.9 (choices limited to the listed values; one batch per window; delivery rows
never changed or deleted except with the account).

## 3. Running it

- A queued job per published opportunity (`MatchNewOpportunity`) finds alert and recommendation matches
  in batches; repeated runs send nothing twice (the unique delivery row decides).
- A five-minute sweep sends the hourly application email batches that are due.
- The 07:00 and 07:30 rounds stay for people who chose "once a day" and for the overflow beyond the daily
  email limit.
- Load: matching runs on publication only (tens of opportunities a day), against saved searches with
  alerts (at most 5 per person) and profiles that are open to that kind of work.

## 4. Tests and acceptance

- API: each application → instant notice and email to owners and the creator; recruiters hear only
  about their own postings; unread notice updated, not duplicated; hourly email grouping; the daily
  choice; publication → instant alert; once-a-day choice; daily limit and overflow; recommendation
  matching (each rule, ranking threshold, consent, nothing to match); one delivery per opportunity
  across alerts and recommendations; never applied or saved ones; suspended organisations and accounts;
  repeated jobs harmless; data download.
- Web: settings screens, unread count, "Recommended for you" list, reasons; axe and 44 px at 390 px.
- Browser: an organisation sees a notice within a minute of an application; a young person with
  matching skills sees an alert and a recommendation in YTP and in Mailpit after a posting is
  published; the full regression.
- Documentation: EMPLOYER_OPERATIONS (notices table), architecture, roadmap, decisions, M3.10 report.
  D-113 (daily digest) and D-128 J3 (daily alerts) are updated by the approval decision.

## 5. Decisions (recommended option first; the owner's instructions are already applied)

| # | Decision | Recommended | Alternatives |
|---|---|---|---|
| T1 | Employer notices | Straight away, in YTP and by email, for owners and the posting's creator (owner's instruction) | Daily (as now) |
| T2 | Busy postings | Unread YTP notice updated in place; first email at once, then one email per posting per hour | An email for every application; no grouping |
| T3 | Job alerts | Straight away by default for everyone, with "once a day" as a choice (owner's instruction) | Keep daily by default |
| T4 | Daily email limit per young person | 10 instant alert and recommendation emails; more go into the next morning's summary | 5; 20; no limit |
| T5 | What counts as a recommendation | Same kind of work, same province or remote, and at least one skill or career interest matching | Skills only; any one rule |
| T6 | Consent | In YTP on by default (own data, seen only by them); recommendation emails only when the person turns them on | Emails on by default; everything off by default |
| T7 | Unread count | Refreshed on page change and every 60 seconds | Live push (websockets), later |
| T8 | Order of work | M3.10 before M5 | After M5 |

## 6. Gate

Plan → approved → built with tests → API, web and browser suites green → committed without trailers →
one report. The new migrations reach `ytp` only after the D-085 gates.
