# UI steps U6 to U8 — proposal for approval

**Version:** v1.0 (2026-12-15) · **Status:** **Approved** by the product owner (D-220, V1 to V6). Follows
UI_MODERNISATION_PLAN v1.0 (D-211); U1, U2, U5 and U4 are built (D-212, D-213, D-216, D-217). M8.2 stays paused
until the owner is happy with the UI (D-215).

**Evidence.** 34 current-state screenshots, at 1,280 px and 390 px, are in
`D:/Xampp/ytp-backups/evidence/u6-u8-audit/`. They were taken on the isolated test database as:
- a young person with a profile, a CV, an application, a saved job and an active mentorship;
- an employer with a verified organisation and three open jobs;
- the administrator;
- a signed-out visitor.

The rules of the UI track still apply to every step:
- **Visual only (Y4):** no API, database or migration changes, and no new npm packages.
- **No invented content (Y6):** only real counts, no stock photos of people.
- **Tests keep working (Y7).**
- **CV screens untouched (D-215).**
- **Records (Y10):** one commit per step, with before-and-after screenshots.

## 1. What the screenshots show

| Screen | Finding |
|---|---|
| Young person's Mentorship (`/app/talent/mentorship`, also `/app/mentorship` for Clients) | One page with 9 blocks: at a glance, three search forms, requests, mentorships, profile views, blocked people. It is 3,021 px tall on desktop and 3,646 px on a phone. This is the same "one long page" the Mentor workspace had before U5. |
| One mentorship (`/app/mentorship/m/[id]`) | 12 blocks: agreement, goals, sessions, messages, materials, modules, action items, reflections, private notes, timeline and more. It is 3,698 px tall on desktop and 4,226 px on a phone. It has **no sidebar** (it sits outside the workspace shell), so the only way out is "Back to mentorship". |
| My Talent Profile | Good structure (summary cards and a completion panel). The 12 section tabs wrap onto two lines on desktop. Empty sections each take a full card saying "No … added yet". |
| Jobs & Internships | **Defects:** at 390 px the search box is squeezed to about 45 px, because it shares a row with three buttons. The saved job's "Saved" button appears cut off by the footer (to be confirmed in a browser). The "Matches your career interest" line sits outside its card, flush against the next heading. The saved job card stretches across the full width, with a large empty area. |
| Employer overview | No figures: notifications, a credits link and the organisation cards. Nothing says how many applications are waiting. |
| An organisation | Eight sections as pill buttons wrapping onto two rows. Opening an organisation lands on the **edit form**, not on a summary. |
| Applications for a posting | A plain list with no counts by status and no way to filter by status. |
| Admin overview | 14 tool cards that repeat the sidebar one for one, then two "Coming soon" cards. Nothing says what is waiting for staff. |
| Public home (`/`) | A full-screen navy hero with only "Log in" and "Create an account". **There is no link to the public jobs list, mentorship or the About page**, so a visitor cannot discover what YTP offers. |
| Public jobs list | Good cards. The filter column has 7 fields; on a phone it pushes the results below one full screen of form. |
| Job page, login | Good. The login page is a plain card on a pale background. |
| Across the app | 87 files hand-build bordered boxes, and only 2 use the shared `Card`. 43 files use the browser's own drop-down menus, which look different from the other fields. |

## 2. U6 — the young person: mentorship, profile and jobs

**U6a. Mentorship split into pages** (the U5 pattern, for mentees)
- `/app/talent/mentorship` becomes an **overview**, with four tiles: active mentorships, upcoming sessions, open
  action items and requests waiting. The existing "At a glance" summary sits below them.
- New pages under the Talent sidebar's **Mentorship** item, which becomes a group:
  - **Find a mentor**
  - **Organisations and programmes**
  - **My requests**
  - **My mentorships**
  - **Privacy and blocking** (who opened your profile, blocked people, moderation notices)
- The Client workspace gets the same pages under `/app/mentorship/...`, from the same components.
- Old links in notices that point to a section of the page are sent to the new page, as in U5.

**U6b. One mentorship in tabs, inside the workspace**
- `/app/mentorship/m/[id]` moves into the workspace shell, so the sidebar and phone menu stay.
- Its 12 blocks are grouped into tabs. Each tab has its own address (`?tab=`), is drawn on the server, and loads only
  its own data:
  1. **Overview** — summary, agreement, goals and milestones
  2. **Sessions**
  3. **Messages**
  4. **Materials and modules**
  5. **Action items**
  6. **Notes and reflections**
  7. **Timeline**
- "What YTP monitors" stays visible on Overview.
- The same tabs serve the mentor's view, so U5's "Requests and mentees" opens straight into them.

**U6c. Profile and jobs polish**
- **Jobs:**
  - Fix the squeezed search box at 390 px: the box takes the full line, with the buttons below.
  - Confirm and fix the footer overlap.
  - Move the recommendation reason inside its card.
  - Show saved jobs in two columns, like the recommendations.
  - Show each application's status as a coloured label (Sent, Under review, Shortlisted, Selected, Not selected).
- **Profile:**
  - On desktop, the 12 section tabs become one scrollable row, with the current tab kept in view.
  - Empty sections are grouped into one "Still to add" card with links, instead of eight "No … added yet" cards.

**Tests.** The browser specs for M7.4–M7.10 open mentorship pages, and their addresses change, as they did for U5.
Check: lint, typecheck, Vitest, G7 in full, G2, G5; screenshots.

## 3. U7 — Employer and Admin

**U7a. Employer**
- **Overview tiles,** per organisation the person belongs to, from existing endpoints:
  - open postings;
  - applications waiting (sent or under review);
  - verification status;
  - credit balance, where payments are on.
- **Inside an organisation:**
  - The sidebar shows the organisation's sections (Overview, Profile, Members, Verification, Postings, Find talent,
    YTP notices, Allowances, Mentorship), instead of the two rows of pills.
  - Opening an organisation lands on a short **Overview** with the counts above. The edit form moves to
    `/organisations/[id]/profile`; old links forward.
- **Applications for a posting:** status chips with counts (All, Sent, Under review, Shortlisted, Selected, Not
  selected). The chips filter the list by address (`?status=`), drawn on the server.

**U7b. Admin**
- The overview opens with **"Waiting for staff"** tiles: organisations awaiting verification, opportunity reports,
  role applications, mentorship safeguarding reports, and content review requests.
  - A tile appears only where an existing list endpoint already returns a total, and only for staff who have that
    tool. Nothing is counted that the API does not give.
- The 14 tool cards become a compact list grouped like the sidebar, so the page no longer repeats the sidebar in
  large cards.

**Tests.** G1 (admin cards are clicked by name in the Administration tools region), G3, G4, G6, G5 (employer
screens); screenshots.

## 4. U8 — Public pages

- **Public header** for visitors who are not signed in: Opportunities, Mentorship, Learning (marked "Coming soon"),
  About, with Log in and Register on the right. On a phone these sit in a menu.
- **Home page:**
  - The hero keeps the tagline, with a **job search box** (it searches `/opportunities`) beside Log in and Register.
  - Below it, the **three latest real opportunities** from the public list, linking to "See all opportunities".
  - **Three pathway cards:** Find work, Find a mentor, For employers.
  - A **trust strip:** organisations are verified by YTP; registration is free for young people; YTP never asks
    applicants for money (words already used on the job pages).
  - No photos of people.
- **Public jobs list:** on a phone the filters go into a "Filters" panel that opens from a button, so results come
  first. The desktop layout stays.
- **Login and registration:** on desktop, a navy brand panel with the YTP mark beside the form. The phone layout
  stays as it is.

**Tests.** G1 (login, registration, the security spec's public pages), G5 (public opportunities); axe at both
widths; screenshots.

## 5. Across all three: kit and consistency (U3 pieces)

- **Section card.** New and touched screens use the shared `Card`, rather than hand-built boxes. The other 87 files
  are converted only where a step touches them, not in one sweep.
- **Drop-down menus stay the browser's own.** They are accessible, they work well on phones, and the browser tests
  select from them 54 times. They get the same height, border and chevron as the other fields.
- **Tabs and filter chips.** One shared component for U6b's tabs and U7a's status chips. Both are links (`?tab=`,
  `?status=`), so they work without loading data in the browser (the no-fetch-on-mount rule).

## 6. Order and size

| Step | Size | Order |
|---|---|---|
| U6 (a, b, c) | Large: about U5 plus U4 | 1 |
| U7 (a, b) | Medium | 2 |
| U8 | Medium | 3 |

Each step is built, checked and committed on its own, with before-and-after screenshots, and the full regression
runs before U8 is accepted.

## 7. Decisions for the product owner

| # | Question | Recommendation |
|---|---|---|
| V1 | Approve U6 as described (mentee pages, mentorship tabs, profile and jobs polish)? | Yes |
| V2 | Should an organisation open on a new Overview page, with the edit form moved to its own Profile page (U7a)? | Yes |
| V3 | Admin "Waiting for staff" tiles only where existing endpoints give a total; otherwise leave the tile out (U7b)? | Yes |
| V4 | Approve U8 as described (public header, home page with real latest jobs, filters panel on phones, login brand panel)? | Yes |
| V5 | Keep the browser's own drop-down menus, restyled, rather than custom menus? | Yes |
| V6 | Approve all three now and build them in order, stopping after each for screenshots, or approve one at a time? | All three, stopping after each |
