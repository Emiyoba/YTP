# M7.10 Detailed Plan: Dashboards and Accessibility

**Version:** v1.0 (2026-12-14) · **Baseline:** `M7_PLAN.md` v1.1 (D-145: §4.16, §4.17, H23, H26, H30) and M7.2 to
M7.9 (M7.9 complete, `770810` on `ytp`, D-204).
**Status:** Approved under the product owner's standing approval to finish M7 (D-196), with U1 to U8 as
recommended (D-205). One part, **no migration**, so no `ytp` gate.

## 1. Goal

- A **mentor dashboard**: each mentee's progress, milestones waiting for acknowledgement, the mentor's own action
  items, upcoming sessions and requests waiting for an answer.
- A **mentee dashboard**: milestones to confirm, the mentee's action items, upcoming sessions and their agendas,
  progress per goal and newly shared materials.
- **Accessibility across M7:** every mentorship screen a mentee, a mentor and YTP staff use passes axe (WCAG 2.1
  A and AA, no serious or critical problems) and has 44 px targets at 390 px.

## 2. What was inspected (2026-12-13, read-only)

- **Already built:** the mentorship page (M7.4 to M7.9) with goals, milestones, sessions, agendas, action items,
  materials and feedback; the programme dashboard for organisations (M7.7b); staff monitoring (M7.9b).
- **Organisation and supporting-organisation screens** already have axe and 390 px checks in the M7.3, M7.7a and
  M7.7b specs. A supporting organisation sees no participant data (founding principles §6).
- **Last activity:** `Inactivity::lastActivity` (M7.9b) works from timestamps only, so the dashboard can reuse it.

## 3. Decisions (recommended option taken under D-196)

| # | Question | Decision | Why |
|---|---|---|---|
| **U1** | One endpoint or two? | **One:** `GET /mentorship/dashboard` (mentee) and `?as=mentor` (needs `mentorship.mentor`, else 403) | One service, two views of the same data |
| **U2** | Where it shows | **At the top** of the Mentor workspace, `/app/mentorship` and the Talent workspace's mentorship page ("At a glance"), loaded by the server page (D-166: no fetch on mount) | People see it first; it avoids the logout race |
| **U3** | Which mentorships | **Open ones only** (active and paused), the viewer's own, at most 100 | Ended mentorships keep their own page |
| **U4** | What waits | **Mentee:** milestones the mentor marked done (confirm or return, H23). **Mentor:** milestones the mentee marked achieved and the mentor has not acknowledged. **Mentor:** a count of requests and offers waiting for an answer | §4.16 |
| **U5** | Lists and limits | Upcoming sessions in the **next 14 days, at most 10** (one-to-one of open mentorships, and group and programme sessions the viewer takes part in, not removed or declined), with agenda counts and a prompt for mentees to add questions; **the viewer's own** open action items, **at most 20, with the total**; overdue and waiting milestones at most 20; materials shared to the mentee **in the last 30 days, at most 5**, hidden ones left out | Short enough to read on a phone |
| **U6** | Progress | Per mentorship: sessions held and missed, milestones achieved of total (dropped and suggested left out), open and overdue action items, last activity date; per active goal, a `<progress>` bar with a text label | §4.16; the text is what screen readers read |
| **U7** | What it never shows | **No private notes, reflections, messages, feedback, check-ins or meeting links.** The H30 scan covers the new service | H30, §4.17 |
| **U8** | Accessibility sweep | One spec checks, at 390 px, every screen a mentee, a mentor and YTP staff use in mentorship, plus both dashboards at 1280 px. Organisation and supporter screens stay in their own specs | M7_PLAN M7.10 row |

## 4. Scope

- **API:** `Dashboard` service and `MentorshipDashboardController` (`auth:sanctum`, `active`, `verified`).
- **Web:** `MentorshipDashboard` component; types and labels in `lib/mentorship.ts`; added to the three pages.
- **Tests:** API `MentorshipDashboardTest` (both views, only the viewer's open mentorships, the mentor permission);
  web unit tests; browser `e2e/m7-10-dashboards.spec.ts` (titled `M7.10:`, added to G7 and G1); then the full API
  suite, G7, G1, web unit tests, lint, typecheck and build, one run at a time, with identity and fingerprint
  evidence.

## 5. Not in M7.10

- Charts or history over time; ended mentorships on the dashboard; email digests.
- Changes to organisation or supporter screens beyond fixing any accessibility problem found.

## 6. Done when

The dashboards work end to end; the API, web and browser suites pass with evidence; it is committed. No migration,
so nothing goes to `ytp`.
