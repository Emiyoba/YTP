# Employer operations

How YTP staff run the employer side of the Youth Talent Portal: verifying organisations, moderating
postings and organisations, handling reports and requests for review, and what organisations and
young people are told. Written for M3 (M3_PLAN §M3.8). The decision records hold the full detail:
D-103 (organisations), D-104 (verification), D-105 (postings), D-107 (applications), D-110
(moderation), D-112 (talent discovery) and D-113 (notifications).

Nothing here changes a decision. Where this guide and a decision record differ, the record is right.

---

## 1. Who does what

| Task | Permission | Roles (D-102 item D8) |
|---|---|---|
| Approve the Employer role for a person | `role_requests.review` | YTP Staff, YTP Administrator, Super Administrator |
| Verify organisations | `organisations.verify` | YTP Staff, YTP Administrator, Super Administrator |
| Moderate postings and organisations, decide requests for review | `opportunities.moderate` | YTP Administrator, Super Administrator |

- `organisations.verify` gives **no** access to the talent registry or to young people's documents.
- A reviewer who belongs to an organisation cannot decide its verification (the API answers 403).
- A request for review is decided by a **different** moderator from the one who acted (database guard).
- Approving the Employer role does **not** verify an organisation. The role request screen shows the
  person's organisations and their verification status as a reminder.

## 2. Verifying an organisation

Staff screen: **Administration → Organisations** (the queue of pending requests).

### 2.1 Evidence checklist (D-104 item 2, product-owner item D1)

| Organisation type | Required evidence |
|---|---|
| Registered company | PACRA certificate of incorporation or registration, **and** ZRA TPIN certificate |
| NGO or association | NGO Registration Board certificate, **or** Registrar of Societies certificate |
| Government or statutory body | Official letter on letterhead from an authorised officer |
| School, college or university | Registration with HEA, TEVETA or similar, **or** a ministry letter |
| Informal or small business | Council trading licence **or** ZRA TPIN certificate, **and** a reference letter |

Every type may add an "other supporting document". At most 8 files per organisation. Every request
also names the representative and their position, with their declaration that they may act for the
organisation (declaration version `v1`).

### 2.2 Checking a request

1. Open the request. Each evidence file opens through a short-lived link bound to your session.
   **Every opening is recorded** (`organisation.evidence_viewed`). Open only what you need.
2. Check, for each required document:
   - the organisation's name matches the name on the request (allowing for "Ltd"/"Limited" and similar);
   - the registration or TPIN number is legible and, where a public register exists (PACRA, ZRA),
     matches it;
   - the document is current (not an expired licence or a superseded certificate);
   - the representative's name and position are plausible for the organisation (for example, a
     director or an HR officer, not an unrelated person).
3. Look for warning signs: edited or inconsistent fonts, mismatched dates, a personal email domain for
   a large organisation, a reference letter from the same person, or evidence that asks applicants for
   money.
4. Decide. Every decision needs a **reason**:
   - **Verified**: the reason is an internal note. Owners are told the organisation is verified, but
     never see the note (D-104 item 4, D-113).
   - **Changes requested**: say exactly what is missing or wrong. Owners see the reason, by email and
     in their notifications.
   - **Rejected**: say why. Owners see the reason and can apply again.

The decision names the request it applies to, so a decision never lands on a newer submission.
A verification lasts **12 months**. Owners are reminded 30 days before it expires (D-113), and the
daily command `ytp:organisations-expire-verifications` marks it expired. Expired, rejected and
changes-requested organisations can apply again.

### 2.3 What is shown publicly

Only "Verified organisation · since <date>", or nothing. The wording never implies that YTP vouches
for individual postings.

## 3. Postings (what staff should know)

- Only a verified organisation that is not suspended can publish. Drafts need only a type and a title.
- The publisher confirms that applicants are **never asked to pay** to apply or to be selected.
- Postings go live at once. On publishing and on each edit, YTP checks the text automatically and
  opens an "Automatic flag" report for:
  - wording that asks applicants for money ("registration fee", "send … mobile money", "pay … K500");
  - an email address or a phone number in the title.

  The posting stays live until a moderator acts (proportionate moderation, D-068).
- A posting closes at the end of its closing date (Lusaka time). The command
  `ytp:postings-close-past` runs every five minutes; closed postings stay public for 30 days.
- **Advertising again (M3.9.2, D-128).** Owners, and the person who created a posting, can:
  - **copy** any posting into a new draft (content, skills and questions; dates cleared). A posting
    removed by YTP cannot be copied. Copies count towards the 50 open postings limit;
  - **extend** an open posting's closing date (later, at most 180 days ahead), recorded as a terms
    change;
  - **reopen** a posting they **closed early by hand**, **once**, **within 30 days** of closing, with a
    new closing date, while the organisation is verified and not suspended and the posting is not
    hidden or removed. A posting closed at its deadline is extended before it closes, or copied.
    Reopening keeps the original publication date (so job alerts are not sent again) and is recorded
    as a terms change. The database guard allows nothing else.
- **Interviews (M3.9.3, D-128 J6).** For a **shortlisted** application, the members who may see it
  propose a time (Lusaka), a length (15 to 240 minutes) and in person (a place), video (an https
  link) or phone (the organisation calls). The applicant accepts or asks for another time with a
  message; the organisation proposes again (the old proposal is kept as "replaced") or cancels with
  a reason. One open interview per application; deciding or withdrawing the application cancels it
  automatically. The place, link and notes are seen only by the applicant and those members; staff
  do not see them. No calendar files in this stage (J7).

## 4. Reports

Staff screen: **Administration → Opportunity moderation**.

- Any signed-in person can report a public posting, a verified organisation's page, or (M3.7) an
  invitation to apply they received.
- Reasons: fraud, asks for money, misleading, unpaid work presented as paid, discriminatory, or
  something else (details required).
- Limits: 10 reports an hour per person. A repeat report while the first is open adds nothing.
- **The organisation never sees reports or who made them.** The reporter is kept only to check for
  misuse.
- The queue groups reports by target (a posting, or an organisation as a whole). An invitation report
  shows the posting title and the message, never who received it.

### 4.1 Handling a report

1. Open the target. Read the reports, the posting's text and the earlier actions.
2. Decide what is proportionate:
   - **Dismiss** the open reports when nothing is wrong.
   - **Hide** a posting while a fixable problem is resolved (reversible by a moderator).
   - **Remove** a posting that breaks the rules (for example, asks for money). Only a decision on a
     request for review can bring it back.
   - **Suspend** an organisation for serious or repeated problems (fraud, misuse of invitations).
     Its page and all its postings are hidden, it cannot publish, and nobody can apply. Members still
     see their workspace; applicants still see their applications.
   - **Restore** a posting or **lift** a suspension when the problem is resolved.
3. Every action needs a reason (3 to 2,000 characters). **The organisation sees the reason**, shown as
   from "YTP", never from a named moderator. Write it for the organisation: what was wrong and what they
   can do.

A restricting action marks the target's open reports as actioned.

## 5. Requests for review (appeals)

- Owners can ask once for a review of each restricting action (hide, remove, suspend) while it still
  applies, from the organisation's **YTP notices** page.
- A **different** moderator decides:
  - **Overturn**: the action is reversed (the posting is restored or the suspension lifted);
  - **Uphold**: the action stays.
- The decision needs a reason, which the owners see.

## 6. What organisations and young people are told (M3.8, D-113)

Each notice is sent by email and appears in the person's **Notifications** list in the workspace it
concerns (Talent or Employer). Notices never name a moderator or a reviewer, and never reveal who
reported something.

| Event | Who is told |
|---|---|
| Application sent | the applicant |
| Application moved to under review, shortlisted, selected or unsuccessful | the applicant |
| Invitation to apply | the young person invited |
| Verification decided | the organisation's owners |
| New applications (one daily digest per posting, for the previous 24 hours) | owners and the posting's creator |
| Posting closes within 3 days (once) | owners and the posting's creator |
| Posting closed at its closing date | owners and the posting's creator |
| Moderation action, and the decision on a request for review | the organisation's owners |
| Verification expires within 30 days (once per period) | the organisation's owners |
| Interview proposed or a new time proposed; interview cancelled by the organisation (M3.9.3) | the applicant |
| Interview accepted or another time asked; interview cancelled because the applicant withdrew | owners and the posting's creator |
| Job alert: new opportunities matching saved searches with alerts on (M3.9.1, one a day) | the young person |

The daily notices are sent by `ytp:opportunity-reminders` at 07:00 Lusaka time; reminders are never
repeated. Suspended or deleted accounts are not notified; notifications are deleted with the account.

### Job alerts (M3.9.1, D-128 J1 to J4)

- A young person saves a search on the public Opportunities page (at most 10) and turns alerts on
  for up to 5. Alerts are off until turned on.
- `ytp:job-alerts` runs at 07:30 Lusaka time. For each person it finds open opportunities published
  since alerts were turned on that match their searches (the same rules as the public list, so hidden
  or removed postings and suspended organisations are never included), leaves out any they already
  saved, applied for or were alerted about, and sends **one notice a day** listing them.
- Alerts always go into the person's Talent notifications. They also go by email unless the person
  turned job alert emails off, in Jobs & Internships → Job alerts, or with the **Stop job alert
  emails** link at the end of every alert email (no sign-in; the page has one button, so mail
  scanners that open links change nothing).
- Support questions: "I get no alerts": check that alerts are on for the search and that new matching
  opportunities were published since; "too many emails": turn emails off or turn alerts off for some
  searches. Saved searches are included in the person's data download and go with the account.
- Email delivery uses the platform's mail settings (Mailpit in development). Real delivery needs an
  email provider, a launch decision.

## 7. Scheduled commands

| Command | When | What |
|---|---|---|
| `ytp:organisations-expire-verifications` | daily 03:45 | marks verifications past 12 months expired |
| `ytp:postings-close-past` | every 5 minutes | closes postings past their closing date (and tells the organisation) |
| `ytp:applications-anonymise` | daily 04:00 | anonymises applications 12 months after their posting closed, unless selected |
| `ytp:opportunity-reminders` | daily 07:00 Lusaka | new-application digests, closing-soon and verification-expiring reminders |
| `ytp:job-alerts` | daily 07:30 Lusaka | one job alert per person with new matches from their saved searches (M3.9.1) |

The scheduler container runs `php artisan schedule:work`; mail and notifications go through the
queue worker. If notices stop arriving, check that both containers are healthy and that the mail
settings are correct.

## 8. Audit

Staff actions are in the audit log (Administration → Audit log), including
`organisation.verification_decided`, `organisation.evidence_viewed`, `opportunity.moderated`,
`opportunity.reports_dismissed` and `opportunity.appeal_decided`. M3.9 adds `posting.copied`,
`posting.reopened`, `interview.proposed`, `interview.rescheduled`, `interview.accepted`,
`interview.change_requested`, `interview.cancelled` and the `job_alerts.*` entries (search saved or
deleted, alerts on or off, email on or off with how it was changed). Field names and identifiers only;
reasons are kept in the verification history and the moderation records, not in the audit log.
