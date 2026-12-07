# M3.9 Plan: Job Alerts, Reposting, Interviews and Search Listing

**Status:** Accepted with every recommended choice (D-128, 2026-12-07); built and tested (D-129, 2026-12-08), awaiting acceptance; `ytp` migrations pending the D-085 gates. The product owner asked for the
plan to be written, the recommended choices approved, the stage built and committed following the rules,
and one report at the end. Migrations reach `ytp_test` and `ytp_e2e` with the test runs; **`ytp` only after
the D-085 gates**, which need an approval naming the files (not given yet).
**Owner:** Miotech IT Solutions (D-083).
**Why:** the four items deferred from M3 (D-113, D-122 item 7, D-126 item 2): useful to young people and
employers and needed before launch.

## 0. Fixed rules (kept, not reopened)

| Rule | Source |
|---|---|
| Notices go into the person's list and by email, after the change is committed; emails link into YTP and show nothing more than the person may already see | D-113 |
| Public opportunities: published, open from the opening date, visible until 30 days after closing; hidden or removed postings and suspended organisations are never public | D-106, M3.6 |
| A posting's type is fixed after publication; a closed or archived posting's content is frozen; changes to core terms after publication are recorded and shown | D-102, M3.3 |
| Only a verified, not suspended organisation publishes | D-104 |
| Owners manage all of an organisation's postings and applications; recruiters only the ones they created | M3.3, M3.5 |
| Application statuses move forward only; organisations never see withdrawn applicants' files | M3.5 |
| Lusaka time for every date shown | D-102 |
| Email is delivered through the existing mail setup (Mailpit in development). Real delivery needs an email provider, a separate launch decision | — |

## 1. Readiness inspection (done 2026-12-07, read-only)

- **No saved searches exist** (only saved postings, `saved_opportunities`). Job alerts therefore start
  with saving a search.
- Search filters (`Discovery::search`): `q` (full text), `type`, `province`, `remote`, `arrangement`,
  `experience`, `industry`, `paid`. Alerts reuse the same query, so an alert never shows anything the
  public list would not.
- Notices: `OpportunityNotice` (mail + list) and `OpportunityNotifier::dailyRound()` at 07:00 Lusaka with
  a key per reminder so a repeated round sends nothing twice.
- Postings: editing a published posting can already move the closing date (recorded as a terms change).
  The database guard allows draft → published → closed → archived only; a closed posting is frozen.
- Applications: submitted → under review → shortlisted → selected or unsuccessful; withdrawn by the
  applicant. No interview record exists.
- Public pages: `/opportunities` and `/opportunities/{id}`, no structured data, no sitemap or robots file;
  the API knows the site address as `FRONTEND_URL`.

## 2. What the stage delivers

### A. Saved searches and job alerts (M3.9.1)

- **Save a search:** on `/opportunities`, a signed-in young person saves the current filters with a
  name. At most **10 saved searches** per person.
- **Alerts are off until turned on** for a saved search (J2). At most **5 saved searches with alerts** (J4).
- **One daily round** (`ytp:job-alerts`, 07:30 Lusaka): for each person, open postings published since
  that search's last round (or since the alert was turned on) that match it. All matches from all their
  searches go into **one notice per person per day** (J1): up to 10 listed by name, then "and N more",
  linking to the saved search.
- **Never repeated:** a posting is alerted to a person once (recorded), and never if they already saved
  or applied for it (J4).
- **Email choice (J3):** every alert goes into the person's list. It also goes by email unless they have
  turned job-alert emails off. Every alert email ends with a **one-click unsubscribe** link (no sign-in);
  the page it opens has one button that turns job-alert emails off. Emails can be turned on again in
  Job alerts.
- **Data:** `saved_searches` (person, name, filters, alerts on or off, alerts since, last round),
  `job_alert_deliveries` (person, posting, when; unique), `job_alert_preferences` (person, email on or off,
  unsubscribe token). Deleting the account removes them.
- **Web:** "Save this search" on `/opportunities` for young people; **Job alerts** page in Jobs &
  Internships (list, rename, alerts on or off, open the search, delete; email on or off).

### B. Copy, extend and reopen postings (M3.9.2)

- **Copy:** any posting the member may manage (any status, except one removed by YTP) becomes a new
  **draft** with the same content, skills and questions; the dates are cleared and must be set again. It
  counts towards the 50 open postings limit. Audited (`posting.copied`, with the source).
- **Extend:** "Extend the closing date" on an open posting: a later date, at most 180 days ahead (the
  existing rule). Recorded as a terms change, as today.
- **Reopen (J5):** a posting **closed early by hand** can be reopened **once**, **within 30 days** of
  closing, with a new closing date in the future (at most 180 days ahead), while the organisation is
  verified and not suspended and the posting is not hidden or removed. Postings closed by their deadline
  are extended before closing, or copied. Reopening keeps the original publication date (so it is not
  "new" again and alerts are not sent again), and is recorded as a terms change and audited
  (`posting.reopened`). The database guard is changed to allow exactly this.
- **Web:** Copy, Extend and Reopen on the posting page, for those who may manage it.

### C. Interview scheduling (M3.9.3)

- **Who and when:** for an application that is **shortlisted**, a member who may manage the posting's
  applications proposes an interview: date and time (Lusaka), length (15 to 240 minutes), and **in person**
  (place), **video** (a link starting with https://) or **phone** (the organisation calls; no number is
  stored), with an optional note. At most 180 days ahead, never in the past.
- **The applicant** accepts, or asks for another time with a short message (J6). The organisation then
  proposes a new time (the old proposal is marked replaced). Either side sees the history.
- **One open interview per application.** The organisation may cancel it, with a reason. When the
  application is selected, unsuccessful or withdrawn, an open interview is cancelled automatically.
- **Notices:** proposed or changed → applicant; accepted or another time asked → the posting's
  organisation recipients; cancelled → applicant (by the organisation) or organisation (automatic).
- **Privacy:** the place, link and notes are seen only by the applicant and the organisation members who
  may see the application. No calendar files in this stage (J7).
- **Data:** `interviews` with database guards (shortlisted at proposal, future time, kind-specific
  details, one open per application, status moves only forward).
- **Web:** an Interview section on the organisation's application page and on the applicant's
  application page.

### D. Google job-listing data and sitemap (M3.9.4)

- **Structured data (J8):** each **open** public opportunity page carries `JobPosting` JSON-LD: title,
  description, date posted, closing time (`validThrough`), employment type (full time, part time,
  contractor, temporary; internships as intern), hiring organisation (name, website, logo when public),
  location (town, province, Zambia) or remote work in Zambia, and pay in ZMW when given. Closed postings
  carry none (Google asks for expired postings to be removed).
- **Sitemap and robots:** `/sitemap.xml` lists the public pages, open opportunities and verified
  organisations' public pages (from a small public API list); `/robots.txt` allows the public pages,
  disallows `/app`, and names the sitemap. The site address comes from `NEXT_PUBLIC_SITE_URL`
  (default `http://localhost:3000`).
- **Not in this stage:** submitting the sitemap to Google Search Console (needs the live domain).

### E. Tests

- API: saved search limits and validation; alert matching (same filters as search), once per posting,
  never saved or applied ones, one notice per person per day, email only when on, unsubscribe by token,
  hidden or removed postings and suspended organisations never alerted; copy, extend and reopen rules
  (permissions, once, 30 days, by hand only, verified, terms change); database guards for each new table
  and the changed posting guard; interviews (permissions, shortlisted only, future, kinds, one open,
  accept or ask another time, cancel, automatic cancel on decision or withdrawal, notices, privacy);
  sitemap list and structured data source fields; the M3 security suite covering every new route.
- Web unit tests (labels, JSON-LD building, filters to saved search). Browser test: save a search and
  turn alerts on, an alert after a new posting is published (email in Mailpit and in the list),
  unsubscribe; copy and reopen a posting; propose, accept and change an interview; JSON-LD on an open
  posting and the sitemap. Accessibility: axe on every new screen, 44 px targets at 390 px.
- Full regression (`check-stack.ps1 -E2E`) at the end.

### F. Documentation

`EMPLOYER_OPERATIONS.md` (copy, extend, reopen, interviews), a short "Job alerts" section for support
staff, `ARCHITECTURE.md`, `DEVELOPMENT_ROADMAP.md`, D-128 (acceptance), D-129 (implementation record).

## 3. Not in this stage

- SMS or WhatsApp alerts; push notifications.
- Calendar invitations (.ics) and reminders before an interview (J7).
- Interviews for applications that are not shortlisted; group interviews or several rounds at once.
- Alerts for employers (for example new matching talent).
- Submitting to Google Search Console; other job boards.
- A real email provider (separate launch decision).

## 4. Migrations

| File | What |
|---|---|
| `2026_12_07_900910_saved_searches_job_alerts.php` | `saved_searches`, `job_alert_deliveries`, `job_alert_preferences` with guards |
| `2026_12_07_900920_posting_reopen.php` | `postings.reopened_at`, `reopen_count`; `postings_guard()` allows the one reopening |
| `2026_12_07_900930_interviews.php` | `interviews` with guards |

`ytp_e2e` receives them with the browser-test run (after a backup); `ytp` only through the D-085 gates.

## 5. Choices (the recommended option was approved for each, D-128)

| # | Choice | Approved | Alternatives not taken |
|---|---|---|---|
| J1 | How often alerts are sent | One daily notice per person with all new matches | Each posting at once; weekly |
| J2 | Alerts on a new saved search | Off until the person turns them on | On for every saved search |
| J3 | Turning emails off | One-click unsubscribe link in every alert email; email on or off in Job alerts; alerts stay in the list | No email choice |
| J4 | Limits | No alert for postings already alerted, saved or applied for; 10 saved searches, 5 with alerts | No limits |
| J5 | Reopening | Only postings closed early by hand, once, within 30 days, new future closing date | Any closed posting; repeatedly |
| J6 | Applicant's answer to an interview | Accept, or ask for another time with a message | Accept or decline only |
| J7 | Calendar files and reminders | Not in this stage | .ics files; day-before reminders |
| J8 | Structured data | Open postings only, with the fields above | Also closed postings marked expired |
