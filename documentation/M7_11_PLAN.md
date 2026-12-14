# M7.11 Detailed Plan: Security, Regression and Acceptance

**Version:** v1.0 (2026-12-14) · **Baseline:** `M7_PLAN.md` v1.1 (D-145: §7 tests, §9 acceptance, §10 gate) and M7.2 to
M7.10 (M7.10 complete, D-205).
**Status:** Approved under the product owner's standing approval to finish M7 (D-196), with V1 to V8 as recommended
(D-206). One part, **no migration**, so no `ytp` gate.

## 1. Goal

Show that M7 meets `M7_PLAN` §7 and §9 before the product owner's acceptance: every §7 scenario is tested, the M7
routes hold against outsiders, private text stays where it belongs, and nothing from M1 to M5 has regressed.

## 2. What was inspected (2026-12-14, read-only)

- **Tests already built:** 15 mentorship API test classes (143 tests) from M7.2 to M7.10; 13 M7 browser specs (G7,
  and G1 for the header and session); the M3 and M4 route-table security suites (`M3SecurityTest`, `M4SecurityTest`).
- **Routes:** 222 M7 routes under `api/v1/mentorship`, `api/v1/admin/mentorship` and
  `api/v1/employer/organisations/{organisation}/mentorship`, all behind `auth:sanctum`, `active` and `verified`.
- **Browser groups not run during M7:** G3, G4 and G6 (G2 and G5 last ran at M7.4).

## 3. Decisions (recommended option taken under D-196)

| # | Question | Decision | Why |
|---|---|---|---|
| **V1** | How is §7 shown to be covered? | A **traceability table** (§4) mapping each §7 scenario to the tests that cover it; new tests only for gaps | Most scenarios were tested in their own stage |
| **V2** | Route security | **`M7SecurityTest`**, reading the routes from the route table like M3.8: every M7 route refuses signed-out callers (401); an outsider holding the mentor, youth and employer roles, in nobody's mentorship and no organisation's member, gets 403 or 404 on every route with a real id (or exactly the answer an unknown id gets), never a success outside the three public pages, never a server error, and no private text in any answer | New routes are covered automatically |
| **V3** | Private text | In the same class, after a full flow made through the API: the meeting link, message, private note, unshared reflection, shared note and agenda text are stored **only in their own table and column** (every text and JSON column of every table is scanned, including audit, events, notifications and jobs) and appear in **no email** | H30 and §4.5 checked from the outside, not one screen at a time |
| **V4** | Time zones | **`MentorshipTimeZonesTest`**: a mentor in London and a mentee in Lusaka across the 28 March 2027 clock change; free times, the booking, both people's notices and reminders, and the calendar file | §7 "times shown correctly across time zones" was tested only in Lusaka |
| **V5** | Cross-stage gaps | **`M7ScenariosTest`**: a removed member loses the organisation library at once, including a signed file link issued before the removal; a mentor who leaves an organisation keeps their own materials and mentorships | §7 "Added" scenarios not tested end to end |
| **V6** | Regression | Full API suite; web unit tests, lint, typecheck and build; **all seven browser groups (G1 to G7), one at a time**, on `ytp_e2e`; identity and fingerprints before and after every API run | §7 "regression of M1 to M5"; machine memory (D-093) |
| **V7** | Defects found | Fixed in M7.11 if inside `M7_PLAN`; anything outside it is listed for the owner, not fixed | D-196 limits |
| **V8** | Acceptance | One final M7 report (D-207) lists every own call made under D-196, known limitations and the open legal questions; **§9 item 13 (the owner's acceptance) stays with the product owner** | D-196: one report at the end |

## 4. Traceability (`M7_PLAN` §7)

API classes are in `apps/api/tests/Feature/Mentorship`; browser specs in `apps/web/e2e`.

| §7 scenario | Covered by |
|---|---|
| Individual mentor set-up; mentor and mentee in one account | `MentorProfileTest`; `m7-2-mentor-profile` |
| Mentor organisation and supporting organisation set-up; membership, removal, affiliation, permission separation | `OrganisationMentorshipTest`; `m7-3-organisation-mentorship`; **`M7ScenariosTest`** (removal) |
| Requests, acceptance, decline, capacity, relationships | `MentorshipRequestsTest`; `MentorshipConcurrencyTest`; `m7-4-discovery-requests` |
| Sessions, rescheduling, cancellation, scheduling conflicts | `MentorshipSessionsTest`; `m7-5a-sessions` |
| Group participation | `MentorshipToolsTest` (group sessions); `ProgrammeDeliveryTest`; `m7-5b-tools` |
| Uploads, malware rejection, size limits, private access, organisation ownership, versions | `MentorshipLibraryTest`; `MentorshipModulesTest`; `ClamAvScannerTest`; `m7-6a-library` |
| Module publishing and assignment, progress, duplicate assignments, revoked access, unauthorised downloads | `MentorshipModulesTest` (one open assignment: service check and unique index); `m7-6b-modules` |
| Resource replacement and deletion | `MentorshipLibraryTest` (versions); `MentorshipModulesTest` (deletions) |
| Private profile protection, unauthorised access, meeting-link exposure | `MentorshipRequestsTest`; `MentorshipSessionsTest`; **`M7SecurityTest`** |
| Reporting, blocking, restricted safeguarding records, moderation and appeals | `MentorshipSafetyTest`; `MentorshipRequestsTest` (blocking); `m7-9a-safety` |
| Supporting-organisation access (participants, programme lists, reports) | `ProgrammeDeliveryTest` (supporters); `MentorshipRequestsTest` (supporting organisations); `m7-7b-programme-delivery` |
| Concurrent requests and capacity changes | `MentorshipConcurrencyTest` |
| Notification failures and queue retries | `MentorshipNoticesTest` (failed emails recorded and shown) |
| Talent profile shared only through D-077, never without the mentee's choice | `MentorshipRequestsTest`; `MentorshipProgrammesTest` (shared profile) |
| Removed member loses materials and links at once | **`M7ScenariosTest`**; `OrganisationMentorshipTest` (keys) |
| Meeting link host outside the allow-list refused | `MentorshipSessionsTest` |
| Address in a session description triggers the reminder | `MentorshipSessionsTest`, `MentorshipToolsTest`, `MentorshipLibraryTest`, `MentorshipMessagesTest` (online-only warning) |
| Blocked people cannot find or contact each other | `MentorshipRequestsTest`; `MentorshipToolsTest` (group blocks); `MentorshipMessagesTest` |
| Mentor leaving an organisation keeps personal materials and relationships | **`M7ScenariosTest`**; `MentorshipModulesTest` (shared items kept) |
| Data download includes mentorship records; account deletion with active relationships | the `data_download…` and `…deletion…` tests in every class |
| Times across time zones | **`MentorshipTimeZonesTest`**; `MentorshipSessionsTest` (UTC answers) |
| Milestones: mentor marks done, mentee confirms or returns; mentor cannot achieve for the mentee; history | `MentorshipSessionsTest`; `MentorshipConcurrencyTest`; `m7-5b-tools` |
| Two mentees booking one slot (one succeeds); booking blocked by capacity or a block | `MentorshipConcurrencyTest`; `MentorshipSessionsTest` |
| Shared notes lock after 48 hours with history; private notes and unshared reflections invisible | `MentorshipToolsTest` (including the code scan); **`M7SecurityTest`** |
| Calendar file never contains the meeting link | `MentorshipSessionsTest` |
| Action-item and milestone reminders; inactivity nudges (21 days) and flags (45 days) | `MentorshipNoticesTest`; `MentorshipMonitoringTest` |
| Check-ins seen only by staff; skipping never shown to the mentor | `MentorshipMonitoringTest` |
| Organisation monitoring shows counts and states only, own programmes; reporting officer counts only; monitoring views audited | `ProgrammeDeliveryTest` (dashboard); `MentorshipMonitoringTest` |
| End-of-mentorship summary PDF states participation only | `MentorshipToolsTest` (timeline and summary) |
| Dashboards | `MentorshipDashboardTest`; `m7-10-dashboards` |
| Axe and 44 px targets at 390 px | every M7 spec; `m7-10-dashboards` (sweep) |
| Regression of M1 to M5 | full API suite; G1 to G6 |

## 5. Not in M7.11

- New features or screens. Legal and data-protection questions (`M7_PLAN` §11) stay open for the owner.
- The test-selection proposal (`TEST_SELECTION_PROPOSAL.md`) stays a separate, unapproved proposal.

## 6. Done when

The new tests pass; the full API suite, web checks and G1 to G7 pass with evidence; it is committed; the final M7
report is written for the product owner's acceptance.
