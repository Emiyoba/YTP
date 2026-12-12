# M7.8 Detailed Plan: Notifications and Communication

**Version:** v1.0 (2026-12-11) · **Baseline:** `M7_PLAN.md` v1.1 (D-145, §4.4, §4.10, §4.13, §4.14,
§4.17, H14, H16, H24, H30), `M7_1_DESIGN.md` (D-146, migration `770700_mentorship_messages`), and the
M7.3 to M7.7 plans, whose emails were each limited "until M7.8" (M7.7 complete, `770610` on `ytp`, D-187).
**Status:** Approved by the product owner on 2026-12-11 with Q1 to Q15 as recommended (D-189). Built in two
parts: M7.8a (notices, reminders and preferences, `770700`), then M7.8b (messages, `770710`) after M7.8a is
accepted. Migrations reach `ytp` only through the D-085 gates.

## 1. Goal

Mentors, mentees and the organisations they work with are told what they need to know, in YTP and by email,
and can talk inside a mentorship without general direct messaging:
- every mentorship notice is kept in a **mentorship notification list** in YTP, not only sent by email;
- people choose which **emails** they get, by group; the list always keeps everything;
- **reminders** for due and overdue action items and milestones, milestones waiting for confirmation, and
  proposals left unanswered;
- **failed emails** are retried, recorded, and visible in YTP;
- **relationship messages** between a mentor and mentee (H14), and **programme announcements** from a
  programme's managers to its participants and mentors.

## 2. What was inspected (2026-12-11, read-only)

- **Notices today:**
  - `OpportunityNotice` (M3.8) sends email and writes a list entry for one workspace, after commit; the list
    entry is written at once so reminder keys ("one per key and person") work.
  - Every M7 notice (`MentorshipNotices`, `WorkNotices`, `ProgrammeNotices`, about 45 kinds from requests to
    programme sessions) uses workspace `mentorship` but **email only** (`channels: ['mail']`), because no
    mentorship list exists. Coordinators and managers also get the **Employer** list (M7.3, M7.4).
  - The list API (`NotificationController`) serves only `talent` and `employer`; the header bell picks one
    of those from the path.
  - Preferences exist only for job alerts and employers' application notices (M3.10).
- **Reminders today:** one session reminder about 24 hours before (every 5 minutes, email only, never the
  link); request and offer expiry; programme date moves and 7-day lapses. **None** for action items
  (`mentorship_action_items.due_on` exists), milestone due dates, or milestones waiting for confirmation, all
  left to M7.8 by M7.5 (§5 there).
- **Failures:** the queue worker retries 3 times; a job that still fails lands in `failed_jobs`. Nothing
  records which person missed which notice, and nothing shows it in YTP.
- **Communication:** there is no messaging of any kind. Agreements, agendas, shared notes, reflections and
  action items exist (M7.5). The online-only warning helper (`onlineOnlyWarning`) already warns about
  addresses and in-person meetings, and blocks (`mentorship_blocks`) already stop requests and booking.
- **Workspaces:** mentors use the Mentor workspace (`/app/mentor`); mentees use `/app/mentorship`; both
  open mentorship pages at `/app/mentorship/m/{id}`.

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **Q1** | One stage or two? | **(a) Two parts, each built, tested, accepted and migrated separately.** **M7.8a "Notices, reminders and preferences"** (migration `770700_mentorship_notices`). **M7.8b "Messages"** (migration `770710_mentorship_messages`). (b) One stage | The pattern that worked for M7.5 to M7.7; messages are the larger and more sensitive part |
| **Q2** | Where the mentorship list lives | **(a) A third list, `mentorship`, next to Talent and Employer. The bell shows it on the Mentor workspace, the mentee's mentorship pages and mentorship and session pages. One list per person, whether they mentor, are mentored, or both.** Coordinators and managers keep their organisation notices in the Employer list. (b) Put mentor notices in a Mentor list and mentee notices in the Talent list | A person who both mentors and is mentored sees one place. Organisation work stays in the organisation's workspace |
| **Q3** | List and email | **(a) Every mentorship notice goes to the list. Email by default too, except where the list is enough (Q14). People can turn email off per group: requests and matching; sessions; agreements, milestones and action items; materials and modules; programmes; messages. Session reminders and safety notices (blocks, endings, account changes) cannot be turned off by email.** (b) Per notice kind | Groups are understandable; about 45 kinds are not. Session reminders matter most for missed sessions |
| **Q4** | Reminders | **(a) In a daily round at 07:00 Africa/Lusaka, once each: an action item due tomorrow, and overdue the day after (to its owner); a milestone due in 3 days, and overdue the day after (to both); a milestone marked done waiting 7 days for the mentee's confirmation (to the mentee, H23); an agreement proposal or a programme place waiting 5 days (to whoever must answer). The 24-hour session reminder stays as it is.** (b) Also a second session reminder 1 hour before | Matches §4.14. One morning round avoids night-time emails; reminder keys stop repeats |
| **Q5** | Digests and quiet hours | **(a) No digest in M7.8. Instant notices are sent at once; reminders only in the morning round.** (b) A daily digest option | Mentorship volumes are small; a digest adds a setting few will need. Can be added later |
| **Q6** | Failed emails (§4.13) | **(a) When an email still fails after the 3 retries, record it (`mentorship_notice_failures`: person, kind, when, the error class, never the content). The list entry already exists in YTP, so nothing is lost. A failed session reminder shows on the session page ("We could not email you about this session"). Failures are counted for YTP staff in M7.9.** (b) Only `failed_jobs`, as today | §4.13 asks that failures are recorded and a failed session reminder is shown in YTP |
| **Q7** | Relationship messages (H14) | **(a) One conversation per mentorship, between its mentor and mentee only. Open while the mentorship is active or paused; read only after it ends. No group or programme-wide chat.** (b) Also group-session chats | §4.10: relationship messages only, no general messaging. Group chats would expose participants to each other |
| **Q8** | Message rules | **(a) Text only, up to 2,000 characters, server timestamps, no editing. The sender may withdraw a message within 5 minutes; both see "message withdrawn", and the text is kept for safeguarding (M7.9). Text that looks like a phone number, email address, street address or an invitation to meet shows the online-only warning (a warning, not a block). At most 60 messages per hour per person.** (b) Editing allowed | The M6 §3.4 pattern that §4.10 names. Withdrawn text is kept so a report can be checked |
| **Q9** | Attachments | **(a) None in M7.8. Files are shared through the M7.6 library, which already scans and versions them.** (b) Attachments through Documents | §4.10 allowed attachments; M7.6 now covers sharing files safely, and a second upload path doubles scanning, quotas and safeguarding review. This is a change from §4.10 to confirm |
| **Q10** | Telling people about messages | **(a) A list entry for each new message (without its text). An email at most once per conversation every 6 hours while messages are unread, saying only "open YTP to read it". Email can be turned off (the "messages" group).** (b) An email per message | Messages can be frequent; email stays useful without filling inboxes. Emails never carry message text |
| **Q11** | Read state | **(a) Each person sees their own unread count. No read receipts are shown to the sender.** (b) Show "seen" | Less pressure on mentees to answer at once; simpler |
| **Q12** | Who else can read messages | **(a) Nobody in M7.8: not organisation staff, managers or supporters (§4.17), and not the dashboard. M7.9 adds safeguarding staff during an open report, each view audited. The dashboard counts a message as activity for "quiet" (P14) without reading it.** (b) Coordinators of organisation mentorships can read | §4.17 and M7_1 §2: numbers and states, never private content |
| **Q13** | Programme announcements | **(a) A programme's managers post announcements (up to 2,000 characters) to all participants, to its mentors, or both. One way: nobody replies, so participants never see each other. Each makes a list entry and an email (the "programmes" group).** (b) None until later | Programmes need to reach people (§4.7) without a group chat (H29) |
| **Q14** | Organisation-side notices | **(a) List entries in the Employer workspace without email for: a supporter answering, a link offered for review, a programme mentor leaving, a participant leaving. Emails stay as today for coordinators' requests and offers.** (b) Email for all | Organisation staff work in YTP; extra email adds noise. Their action items already have emails |
| **Q15** | Messages in the data download and on deletion | **(a) A person's own messages and announcements they received are in their data download. When an account is deleted, messages stay for the other person with "Deleted account" as the sender, as §4.10 says. Retention: kept as long as the mentorship record; the period is [Legal], as for M6 messages.** (b) Delete messages with the account | §4.10, and the other person keeps their history |

## 4. Scope

### 4.1 Database

- **`770700_mentorship_notices` (M7.8a):**
  - `mentorship_notice_preferences`: user (CASCADE), group (one of the six in Q3), `email` (boolean),
    updated at; one row per person and group; no row means the default (email on).
  - `mentorship_notice_failures`: user (CASCADE), notice kind, failed at, error class (short text); no content,
    no address; index on (user, failed at); kept 180 days (daily purge).
  - It inserts no rows and changes no existing row.
- **`770710_mentorship_messages` (M7.8b):**
  - `mentorship_messages`: mentorship (CASCADE), sender (SET NULL, "Deleted account"), body (check: 1 to
    2,000 characters), sent at (server), withdrawn at (only within 5 minutes, a check against sent at);
    index on (mentorship, sent at).
  - `mentorship_message_reads`: mentorship, user, last read at; one row per person and mentorship.
  - `mentorship_programme_announcements`: programme (CASCADE), author (SET NULL), audience (`participants`,
    `mentors`, `both`), body (1 to 2,000), posted at.
  - Append-only guards: messages cannot be updated except to set `withdrawn_at` once; announcements cannot
    be updated.
  - The programme events subject check gains `announcement`.

### 4.2 Notices and the list (M7.8a)

- `OpportunityNotice` gains a `mentorship` workspace for the list; the M7 notice services send `mail` and
  `database`, with `mail` dropped when the person turned off email for that group (Q3), except the kinds
  that cannot be turned off.
- `NotificationController::WORKSPACES` adds `mentorship`; unread counts include it. List entries keep the
  existing rule: no personal data beyond what the recipient already sees, links only inside YTP.
- New kinds: the reminders (Q4), the organisation list entries (Q14), and (M7.8b) messages and
  announcements.
- Failure recording: a listener on Laravel's `NotificationFailed` (after the last retry) writes
  `mentorship_notice_failures` for workspace `mentorship`; the session page reads whether the person's
  reminder failed.

### 4.3 Reminders (M7.8a)

- Command `ytp:mentorship-reminders`, daily at 07:00 Africa/Lusaka, without overlapping, on one server:
  action items (due tomorrow, overdue), milestones (due in 3 days, overdue), milestones waiting 7 days for
  confirmation, agreement proposals and programme places waiting 5 days. Each has a reminder key so it is
  sent once per person. Paused, ended and blocked mentorships get none.

### 4.4 Messages and announcements (M7.8b)

- Messages: list, send, withdraw (5 minutes), mark read; only the mentorship's mentor and mentee; writing
  only while active or paused; 404 to anyone else. The online-only warning is returned with the send.
- A "Messages" section on the mentorship page with the conversation, unread count and the warning; the
  mentorship lists show an unread badge.
- Announcements: managers post and see them on "Run the programme"; participants see them on their programme
  page (My programmes); programme mentors see them under their programmes.
- Blocking (H16) already ends the mentorship, so messages become read only. Reporting a message comes with
  M7.9.

### 4.5 Data download and account deletion

- Download: notice preferences; own messages (with the mentorship); announcements received or posted.
- Deletion: preferences and failures go with the account; messages and announcements stay with the sender
  shown as "Deleted account" (Q15).

### 4.6 Web

- The mentorship notification list page, and the bell on mentorship pages (Q2).
- "Emails about mentorship" preferences: six switches, with the ones that cannot be turned off shown as such.
- The failed-reminder notice on the session page.
- M7.8b: the Messages section, unread badges, and announcements in the three places in §4.4.
- First data from the server pages (D-166); nothing fetched on mount.

### 4.7 Tests

- **API:** list and email per preference; kinds that cannot be turned off; each reminder once and not for
  paused or ended mentorships; failure recording and the session-page flag; no meeting link or message text
  in any email; message permissions (404 to others, read only after the end), the 5-minute withdraw, the
  rate limit, the warning; read counts; announcements' audiences and that participants never see each
  other; the dashboard never reads message text (extend the P14 query check); data download; deletion;
  the database guards.
- **Browser (`ytp_e2e`):** the list and preferences (M7.8a); a conversation between mentor and mentee and an
  announcement (M7.8b); axe and 44 px at 390 px. Specs titled `M7.8a:` and `M7.8b:`, added to the G7 and G1
  patterns.
- **Regression:** the full API suite, G7 and G1, web unit tests and build, one run at a time, with identity
  and fingerprint evidence.

## 5. Not in M7.8

- Reporting messages, safeguarding access, moderation of messages and announcements, feedback, check-ins,
  inactivity nudges and flags, the YTP staff monitoring screen (M7.9).
- Group-session or programme chats, discussion boards (H29), message attachments (Q9).
- Digests (Q5), SMS, WhatsApp and push notifications.
- A second session reminder (Q4 option b).

## 6. Done when

- **M7.8a,** then **M7.8b**, each: its scope works end to end; the API, web and browser suites pass with
  identity and fingerprint evidence; its migration is on `ytp_test` and `ytp_e2e` only; the product owner
  accepts it; its migration then goes to `ytp` through the D-085 gates.
- **No role sync is expected:** no new role permission is added.
- **Gate 1 for `770700`** has nothing to check against existing rows (two new tables). **Gate 1 for
  `770710`** will check the programme events subject change against existing events.
- **Until each migration is on `ytp`,** the dev screens that read the new tables (mentorship pages, the
  notification bell and list, programme pages) fail against `ytp`, as before.
- **Estimate**, which is not a commitment: about 1.5 weeks for M7.8a and about 1.5 to 2 weeks for M7.8b.

## 7. Approval asked

1. Decisions Q1 to Q15 (the recommended options, or your choice). Q9 changes `M7_PLAN.md` §4.10 (no
   message attachments in M7.8).
2. The plan in §4, so that M7.8a can be built, followed by M7.8b after M7.8a is accepted.
