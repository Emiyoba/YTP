# M7.5 Detailed Plan: Relationships and Online Sessions

**Version:** v1.0 (2026-12-11) · **Baseline:** `M7_PLAN.md` v1.1 (D-145, §4.4, §4.5, §4.9, §4.15, §4.16),
`M7_1_DESIGN.md` (D-146), `M7_4_PLAN.md` (D-156, accepted D-158, `770300` on `ytp` D-160).
**Status:** Approved by the product owner on 2026-12-11 with decisions L1 to L8 as recommended (D-161).
Migrations reach `ytp` only through the D-085
gates.

## 1. Goal

A mentor and mentee in an active mentorship can work together online on YTP:
- agree **how they will work** (the mentorship agreement), with **goals** broken into **milestones** that
  count as achieved only when the mentee confirms them (H23);
- **schedule online sessions**, either by the mentee booking one of the mentor's free times or by either
  person proposing a time, with a **meeting link** from an allowed provider that only participants can see
  (H8, H9);
- reschedule, cancel and record the outcome of sessions, and add them to a calendar without exposing the
  link;
- keep the mentorship going **between sessions**: agendas, shared notes, action items, private notes
  (author only, H30), reflections, a progress timeline, group sessions (H19) and an end-of-mentorship
  summary (H28).

This is the largest M7 stage (`M7_PLAN.md` §8). It is planned once here and, if L1 is approved, built and
accepted in two parts.

## 2. What was inspected (2026-12-11, read-only)

- **Mentorships (M7.4):**
  - The `mentorships` table has mentor, mentee, organisation, request, status, start and end, who ended it,
    the reason and a note.
  - Its states are active, paused, completed, cancelled, terminated and suspended. Only active is used
    today; pause is not built.
  - There is one open mentorship per pair, and capacity counts active and paused mentorships.
  - Changes are written to `audit_logs` only; there is no `mentorship_events` table yet.
- **Availability (M7.2):** `mentor_availability_rules` holds weekly times (weekday 1 to 7, start and end) in
  the mentor's own time zone. It is shown to mentees as "usually available" days. M7.2 says "bookable slots
  come in M7.5". There is no slot or session table.
- **Time zones:** `users.time_zone`, default Africa/Lusaka, is set in account settings (H20).
- **Meeting links in M3.9 interviews:** `video_link` is validated as `https://` only, with no provider list.
  Interviews have no calendar file (J7 left it out).
- **PDF:** `CvPdfRenderer` (Dompdf) renders CVs, and the end-of-mentorship summary can use it.
- **Documents:** uploads with malware scanning exist (M2). They are not needed in M7.5 (see L6).
- **Notifications:** M7.4 sends mentor and mentee notices by email only (`OpportunityNotice`, workspace
  `mentorship`). The mentorship notification list, preferences and the full reminder set come in M7.8.
- **Permissions:** `mentorship.settings.manage` already exists for YTP Administrators and Super
  Administrators (it covers the topics catalogue). The provider allow-list can use it with no role change.
- **Scheduler:** daily mentorship jobs run at 04:30 and 04:35 Africa/Lusaka. Five-minute jobs exist
  elsewhere.

## 3. Decisions asked (recommended option first)

| # | Question | Recommendation | Why |
|---|---|---|---|
| **L1** | One stage or two? | **(a) Two parts under this one plan, each built, tested, accepted and migrated separately.** **M7.5a "Working together":** pause, the agreement, goals, milestones, the provider allow-list, availability and booking, one-to-one sessions, outcomes and the calendar file. **M7.5b "Between sessions":** agendas, shared notes, action items, private notes, reflections, group sessions, the timeline and the end summary. (b) One stage and one acceptance | (a) Each part is about the size of M7.4. You can try sessions sooner, and a smaller change is easier to accept and to roll back. M3.9 used the same pattern (900910/20/30) |
| **L2** | Meeting-provider allow-list | **(a) A `meeting_providers` table**, seeded with Google Meet (`meet.google.com`), Zoom (`zoom.us` and its subdomains) and Microsoft Teams (`teams.microsoft.com`, `teams.live.com`). Holders of `mentorship.settings.manage` can switch a provider off or add one in admin. Links must be `https` with a host on the list. (b) A fixed list in code, with admin changes in M7.9 | The baseline makes the list a setting (§4.4). The permission exists, so no role sync is needed. Switching a provider off stops new links but does not change existing ones |
| **L3** | How bookable times are made | **(a) Calculated from the mentor's weekly availability (M7.2).** The mentor also chooses a session length (30, 45 or 60 minutes) and can mark days off. Mentees in an active mentorship see free times from 24 hours to 28 days ahead, in their own time zone. A time stops being free once any session of the mentor overlaps it. Booking locks the mentor's row and checks for overlap, so two people cannot take the same time. (b) The mentor publishes each slot by hand | (a) The weekly times already exist, so this is no extra work for mentors. `M7_1_DESIGN.md` listed a `mentor_time_slots` table; with (a) only days off need storing (`mentor_days_off`) |
| **L4** | Limits on sessions | **(a) At most 4 upcoming sessions per mentorship. Booking or proposing from 24 hours to 90 days ahead. Lengths of 30, 45, 60 or 90 minutes.** These are fixed limits, not entitlements. (b) No limits | They stop a calendar being filled by mistake or spam, and leave plenty of room for weekly meetings |
| **L5** | Must the agreement come first? | **(a) No. Sessions can be booked as soon as the mentorship is active; the first session is often where they agree.** The agreement is shown as the first step until it is accepted. Goals and milestones need an accepted agreement, because each goal belongs to one. (b) No sessions until an agreement is accepted | (a) avoids a hold-up before the first conversation, while milestones still rest on agreed goals |
| **L6** | Evidence for a milestone | **(a) A short note in M7.5. File evidence comes with uploads in M7.6.** (b) Attach a file through Documents now | The baseline allows "an optional note or file". Files bring scanning, ownership and download rules that M7.6 builds for materials anyway |
| **L7** | Emails and reminders in M7.5 | **(a) Email, as in M7.4, for:** an agreement proposed or accepted; a session booked, proposed, confirmed, rescheduled or cancelled; a milestone waiting for the mentee's confirmation; **one reminder 24 hours before each session** (scheduled job). Never the meeting link: emails say "open YTP to see the link". Due-date, overdue and 7-day reminders, and the in-YTP notification list, come in M7.8. (b) No reminders until M7.8 | A session reminder matters most to whether people turn up. The rest belongs with M7.8's preferences |
| **L8** | Group sessions (M7.5b) | **(a) A mentor can invite 2 to 20 of their own active mentees (H19).** Each invitee accepts or declines. Only those who accepted get the link. Participants see each other's names, never contact details. Programme-wide sessions come in M7.7. (b) Group sessions wait for programmes (M7.7) | (a) is what H19 asks, within the relationships that exist now. Organisation and programme groups need M7.7's membership |

## 4. Scope

### 4.1 Database

**M7.5a: migration `770400_mentorship_sessions`**

- **`mentorship_events`** (append-only): mentorship, actor (null on deletion), event (`started`, `paused`,
  `resumed`, `ended`, `agreement_proposed`, `agreement_accepted` and so on), note, `created_at`. The M7.4
  start and end are written here from now on; earlier rows keep their audit record.
- **`mentorship_agreements`:**
  - Columns: mentorship; version (1, 2, …); status (`proposed`, `accepted`, `superseded`, `withdrawn`);
    frequency; how they communicate (at most 300 characters); expected months (1, 3 or 6); ground rules (at
    most 1000 characters, starting from YTP's default text that includes "online only"); who proposed it;
    when the mentor and the mentee accepted it.
  - There is one accepted version per mentorship (partial unique). A new proposal supersedes the accepted
    version only once both people accept the new one.
- **`mentorship_goals`:** mentorship, the agreement version it came with, title (at most 150 characters),
  description (at most 500), status (`active` or `dropped`), position.
- **`mentorship_milestones`:**
  - Columns: goal; title; what "done" means (at most 500 characters); optional due date; status
    (`suggested`, `planned`, `in_progress`, `marked_done`, `achieved`, `dropped`); who marked it done and the
    note; `confirmed_by`, `confirmed_at`; drop reason.
  - **Database rule:** `achieved` requires `confirmed_by` to be the mentorship's mentee. A trigger refuses
    any other path (`M7_1_DESIGN.md` §8).
- **`mentorship_milestone_events`** (append-only): every state change, with who made it, when and the
  comment.
- **`meeting_providers`:** name, hosts (a text array), active, position. Seeded with the three providers in
  L2.
- **`mentor_days_off`:** mentor profile, date, unique per mentor and date. Also
  `mentor_profiles.session_minutes` (30, 45 or 60, default 60).
- **`mentorship_sessions`:**
  - **Columns:**
    - mentorship (null for group sessions, in M7.5b); kind (`one_to_one`, or `group` from M7.5b);
      organiser, which is always the mentor;
    - title (at most 120 characters); objectives (at most 500); `starts_at` (UTC); duration (30, 45, 60 or
      90 minutes); status;
    - meeting provider and link (at most 500 characters, `https`, host on the list);
    - `booked` (true when the mentee booked one of the mentor's free times); who proposed it; a sequence
      number for calendar updates;
    - the reschedule proposal (new time and who asked); cancellation (who, reason, at most 300 characters,
      and whether it was late, under 24 hours); outcome (who recorded it, when); dispute note (at most 500
      characters).
  - **Statuses**, from `M7_1_DESIGN.md` §6: `proposed` (waiting for the other person), `scheduled`,
    `reschedule_requested`, `completed`, `missed`, `cancelled`, `disputed`.
  - **Rules:** the end must be after the start. **No location, address or phone column** anywhere (H8).
- **`mentorship_session_participants`:** session, user (null on deletion), role (`organiser` or
  `participant`), response (`invited`, `accepted`, `declined`), unique per session and user. One-to-one
  sessions get two rows. M7.5b uses the same table for groups.
- **`mentorship_session_events`** (append-only): every change, including link changes, but never the link
  itself.
- **Overlap rule:** a mentor's scheduled sessions may not overlap. This is checked under a row lock on the
  mentor's profile. A partial unique index on (organiser, `starts_at`) for scheduled sessions is a second
  safety net. No PostgreSQL extension is needed.

**M7.5b: migration `770410_mentorship_tools`**

- **`mentorship_session_agenda_items`:** session; author (null on deletion); text (at most 300 characters);
  done; position. Both participants can add items until the session ends.
- **`mentorship_shared_notes`** and **`mentorship_shared_note_versions`:**
  - One shared note per session and author. Both participants can read every note.
  - The author can edit for 48 hours after first saving it, then it is locked. Each save keeps a version.
- **`mentorship_private_notes`:** author, plus a mentorship or a session; text (at most 2000 characters).
  - **Only the author's routes ever read it (H30).** No query for monitoring, safeguarding, admin or the
    other person joins this table, and a test enforces this.
  - It is deleted with the author's account.
- **`mentorship_action_items`:** mentorship; session (optional); owner (mentor or mentee); title (at most
  200 characters); due date (optional); done and when; who created it. History goes to `mentorship_events`.
- **`mentorship_reflections`:** the mentee; mentorship; session (optional); text (at most 2000 characters);
  shared with the mentor (yes or no, can be changed); created and updated.
- **Group sessions** use the M7.5a tables. Participants are limited to 2 to 20 (L8, a setting value shown in
  admin in M7.9).

### 4.2 Pausing and ending (M7.5a)

- Either person can **pause** an active mentorship (with an optional note) and either can **resume** it.
  The other person is told by email.
- While a mentorship is paused, nobody can book or propose sessions. Scheduled sessions stay unless someone
  cancels them, and the screen offers that. Capacity still counts paused mentorships (as in M7.4).
- **Ending** (M7.4) now also:
  - cancels upcoming sessions, telling both;
  - freezes the agreement, goals, milestones and action items as they are;
  - makes the end summary available (in M7.5b).
- **Blocking, role loss and account deletion** (M7.4) also cancel upcoming sessions. After a block, the
  other person is told only that the session was cancelled.

### 4.3 Agreement, goals and milestones (M7.5a)

- **Agreement:**
  - The mentor proposes it, pre-filled from the request (frequency, duration, topics as starting goals)
    and with YTP's default ground rules. The mentee accepts it or asks for changes with a comment, which
    returns it to the mentor.
  - Changing an accepted agreement creates a new version, which needs both to accept it again. Until then
    the accepted version stays in force.
  - Versions are kept and shown.
- **Goals** come with the agreement, at most 5 per version. They can be marked dropped but are never
  deleted.
- **Milestones** (`M7_PLAN.md` §4.16, H23):
  - The mentor creates them under a goal; at most 10 per goal. The mentee can suggest one, which becomes
    planned when the mentor accepts it.
  - The mentor moves them from planned to in progress.
  - **When the mentor marks one done**, the mentee confirms it (it becomes achieved) or returns it with a
    comment (back to in progress).
  - **When the mentee marks one done**, with an optional note (L6), it is achieved at once, because the
    mentee's own marking is the confirmation. The mentor acknowledges it.
  - Dropping one needs a reason. Every move goes to the history, and nothing is deleted.
  - A progress bar per goal (achieved out of active milestones) shows on both screens.
  - The confirmation runs under a row lock, so two clicks at once cannot double-count.

### 4.4 Availability, booking and sessions (M7.5a)

- **Mentor availability:**
  - The M7.2 weekly times, plus the session length and days off, edited in the Mentor workspace.
  - Free times are calculated in the mentor's zone and shown in each viewer's own zone, with the zone named
    (H20). Africa/Lusaka has no daylight saving, but the calculation handles zones that do.
- **Booking (L3):**
  - A mentee in an active, unpaused mentorship opens "Book a session" and picks a free time. The session is
    scheduled at once, with both as participants, and the mentor is told.
  - The mentor can cancel it.
  - Blocked pairs, paused or ended mentorships, the L4 limits and overlap are all checked under the lock.
- **Proposing:**
  - Either person can propose a time, inside or outside the free times (L4 limits apply).
  - The other confirms it (scheduled) or declines it.
  - A proposal not confirmed before its start time lapses (shown as cancelled with the reason "not
    confirmed").
- **Meeting link:**
  - The mentor (the organiser) adds or replaces it at any time before the end. It must be `https` with a
    host on the active provider list (L2).
  - Only participants receive it, and only from the session's detail endpoint. Lists show "link added" or
    "no link yet", never the link.
- **Rescheduling:** either person proposes a new time. The other accepts (the time changes and the sequence
  goes up) or declines (the old time stays).
- **Cancelling:** either person can cancel, with an optional reason. Under 24 hours before the start it is
  recorded as a late cancellation, with no penalty.
- **Outcome:**
  - After the end time, either participant records the outcome: completed or missed. The other can dispute
    it within 7 days with a note, which records the disagreement (`disputed`) with no automatic penalty.
  - A session with no outcome after its end shows as "Outcome not recorded" and is not changed
    automatically.
  - "In progress" is shown from the clock only (§4.5).
- **Calendar file:**
  - `GET …/sessions/{id}/calendar.ics`, for participants only.
  - It holds the title, the start and end in UTC, a stable UID, and the sequence (so a reschedule updates the
    calendar entry). Its description holds the link to the session page on YTP and the words "online only".
  - **Never the meeting link** (§4.15).
- **Online-only reminder:** text in the agreement, objectives (and in M7.5b agendas and notes) that looks
  like an address or an invitation to meet in person shows a reminder of the online-only rule. This is a
  warning, not a block (§4.4). It is a simple word check on the server, returned with the save, and it is
  tested.
- **Reminder (L7):** a five-minute scheduled job, `ytp:mentorship-session-reminders`, sends one email about
  24 hours before each scheduled session, once only (recorded on the participant row).

### 4.5 Between sessions (M7.5b)

- **Agenda:** both participants add items before the session. The mentor sees them in advance, and items
  can be ticked off during the session.
- **Shared notes:** after a session, either person writes a summary that both see. The author can edit it
  for 48 hours, then it is locked. Earlier versions are kept and the author can see them.
- **Action items:**
  - Created by either person, with an owner (mentor or mentee), an optional due date and a done box.
  - Shown on the mentorship page and on each person's mentorship list ("2 open actions").
  - Due-date reminders come in M7.8.
- **Private notes:** on a mentorship or a session, seen by their author only, ever (H30). They are not in the
  other person's data download, and they are deleted with the author's account.
- **Reflections:** the mentee writes them, and for each one chooses whether to share it with the mentor
  (and can change that later). The mentor sees only shared reflections.
- **Group sessions (L8):**
  - The mentor picks 2 to 20 of their active mentees and proposes a time. Each invitee accepts or declines.
  - The link goes only to those who accepted. Participants see each other's names, never contact details.
  - A block between the mentor and a participant removes that participant. A block between two participants
    does not stop the session, but neither sees the other's agenda items.
- **Progress timeline:** one page per mentorship, in date order:
  - the start, the agreement versions, sessions and their outcomes, milestones and their confirmations,
    action items done, shared reflections, pauses and the end;
  - never private notes or unshared reflections.
- **End-of-mentorship summary (H28):**
  - Available when a mentorship is completed (and also cancelled, so the mentee still gets a record). Both
    can view it, and the mentee can download it as a PDF through the CV renderer.
  - It lists goals, achieved milestones, sessions held and the dates.
  - It states plainly that it records participation, **not** certification or competence. It never shows
    private notes, unshared reflections or meeting links.

### 4.6 API

- **Mentorship (both people):**
  - `GET /mentorship/mentorships/{id}`, with the agreement, goals, milestones, upcoming sessions and the
    other person's display name;
  - `POST …/{id}/pause` and `…/{id}/resume`;
  - `GET …/{id}/timeline` and `…/{id}/summary(.pdf)` (M7.5b).
- **Agreement:**
  - `POST …/{id}/agreements` (the mentor proposes);
  - `POST …/agreements/{agreement}/accept` and `…/request-changes`.
- **Milestones:**
  - `POST …/goals/{goal}/milestones` (the mentor creates; the mentee suggests);
  - `POST …/milestones/{m}/{start|mark-done|confirm|return|drop|accept-suggestion}`.
- **Sessions:**
  - `GET …/{id}/free-times?from=&to=` (the mentee);
  - `POST …/{id}/sessions` (book or propose);
  - `GET /mentorship/sessions/{s}` (the link appears here only, for participants);
  - `POST /mentorship/sessions/{s}/{confirm|decline|reschedule|accept-reschedule|decline-reschedule|cancel|outcome|dispute}`;
  - `PUT …/link`;
  - `GET …/calendar.ics`.
- **Mentor availability:** `GET`/`PUT /mentorship/mentor-profile/availability`, covering weekly times,
  session length and days off.
- **M7.5b:** agenda items, shared notes (with versions), private notes (the author only), action items,
  reflections, and group sessions (`POST /mentorship/sessions` with participant ids, plus
  `…/{s}/respond`).
- **Admin:** `GET`/`POST`/`PUT /admin/mentorship/meeting-providers` (`mentorship.settings.manage`).
- **Common rules:**
  - Every read and write checks that the user is a participant, or for an organisation mentorship a
    coordinator **for states and counts only**. Coordinators never see the link, notes, reflections or
    milestone text (`M7_1_DESIGN.md` §5, H26).
  - Writes are throttled. Each change is written to the audit log and the matching events table.
  - The data download gains agreements, goals, milestones, sessions (without the link), agenda items, the
    person's own shared notes, their own private notes, action items and their own reflections.
  - Account deletion keeps shared records for the other person under "Deleted account", and deletes the
    deleted person's private notes and reflections.

### 4.7 Web

- **Mentorship page** `/app/mentorship/m/{id}`, shared by the mentor and the mentee and opened from both
  lists. It has these sections:
  - Overview (next session, the agreement step, open milestones, pause and end);
  - Agreement (propose, accept, request changes, versions);
  - Goals and milestones (progress bars and the confirmation steps);
  - Sessions (book a free time, propose, upcoming and past, outcome, calendar file).
  - **M7.5b adds** Notes and actions, Reflections (the mentee), the Timeline and the Summary.
- **Session page** `/app/mentorship/sessions/{id}`: the time in the viewer's zone, the link (participants
  only, with "Join" opening the provider in a new tab), objectives, reschedule and cancel. M7.5b adds the
  agenda and notes.
- **Mentor workspace:**
  - Availability gains the session length and days off.
  - "My mentees" gains each mentee's next session and the milestones waiting for confirmation.
  - Group session creation comes in M7.5b.
- **Admin:** a Meeting providers screen (switch off, add a provider), beside the topics catalogue.
- All screens state that mentorship is online only. Every screen passes axe checks and has 44 px targets
  at 390 px.

### 4.8 Tests

- **API (`tests/Feature/Mentorship`):**
  - every state move and refused move for agreements, milestones and sessions;
  - **H23:** a mentor can never make a milestone achieved; the mentee's marking counts as confirmation;
    returning it goes back to in progress; the database trigger refuses a direct update;
  - free times: zones (Lusaka and one zone with daylight saving), days off, overlap, the 24-hour and 28-day
    window;
  - L4 limits; pause and resume; ending, blocking, role loss and deletion cancelling sessions;
  - **link privacy:** never in lists, emails, calendar files, the data download, coordinator views or
    events, and refused for hosts not on the list or not using `https`;
  - the calendar file contents; the reminder sent once;
  - **M7.5b:** the 48-hour note lock and versions; shared and unshared reflections; group session limits
    and responses; the timeline and summary contents; the summary wording.
  - **Private notes (H30):** unreadable by the other person, coordinators and administrators. A test scans
    the code so that no monitoring, safeguarding or admin query touches `mentorship_private_notes`.
- **Concurrency** (as in M4 and M7.4): two bookings of the same free time admit one; two confirmations of
  one milestone record one.
- **Database guards:** append-only events; the achieved rule; one accepted agreement per mentorship; no
  location or contact columns in any new table.
- **Browser:**
  - `e2e/m7-5a-sessions.spec.ts`: the agreement is proposed and accepted; the mentor adds a milestone; the
    mentee books a free time; the mentor adds a link that only participants see; the outcome is recorded;
    a mentor-marked milestone is confirmed.
  - `e2e/m7-5b-tools.spec.ts`: agenda, shared note, action item, private note, a reflection shared and
    then unshared, a group session with two mentees, the timeline and the summary PDF.
  - Both include axe and target checks.
- **Regression:** the full API suite, then browser groups G7 and G1 (the mentorship pages and header) for
  each part, one group at a time.

## 5. Not in M7.5

- Materials, modules and file evidence for milestones (M7.6).
- Programmes, programme sessions and suggested milestones from programmes (M7.7).
- Relationship messages, the in-YTP notification list, preferences, and reminders for due dates, overdue
  items and confirmations waiting 7 days (M7.8).
- Feedback, check-ins, inactivity flags, reports, safeguarding, monitoring dashboards, and admin settings for
  the group size (M7.9).
- YTP's own video calls, recording sessions, and syncing with external calendars (only the `.ics` download).
- Paid sessions and AI summaries (H21, H29).

## 6. Done when

- **M7.5a,** then **M7.5b**, each:
  - its scope works end to end;
  - the API, web and browser suites pass with identity and fingerprint evidence;
  - its migration is on `ytp_test` and `ytp_e2e` only;
  - the product owner accepts it;
  - its migration then goes to `ytp` through the D-085 gates.
- **No role sync is expected:** `mentorship.settings.manage` already exists. Gate 1 for `770400` will name
  the three seeded `meeting_providers` rows.
- **Estimate**, which is not a commitment: about 2.5 to 3 weeks for M7.5a and 2 to 2.5 weeks for M7.5b.

## 7. Approval asked

1. Decisions L1 to L8 (the recommended options, or your choice).
2. The plan in §4, so that M7.5a can be built, followed by M7.5b after M7.5a is accepted.
