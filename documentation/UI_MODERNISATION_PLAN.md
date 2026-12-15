# UI Modernisation Plan (UI track)

**Version:** v1.0 (2026-12-14) · **Status:** **Approved** by the product owner (D-211); U5 approved and M8.2 paused until the UI is settled (D-215). Built: U1 (D-212), U2 (D-213), U5 (D-216), U4 (D-217); U6 to U8 to be proposed. The track runs alongside the
milestones. Each step is built, checked with before-and-after screenshots, and committed on its own.

## 1. Purpose

Make the YTP web app (`apps/web`) look and feel like a modern, professional platform. The change is visual only.
This plan follows the read-only UI audit of 2026-12-14 (32 screenshots at 1,280 px and 390 px, taken as the demo
accounts, plus a code review). The product owner supplied two references: a dashboard showcase image, used for
inspiration only, and the YTP logo.

## 2. Audit findings (summary)

| Area | Finding |
|---|---|
| Brand | The logo was a text placeholder (`components/site/logo.tsx`). There were no YTP app icons and no gold accent token. |
| Navigation | Only the Talent workspace has a sidebar and a phone menu. The Mentor, Employer, Admin, Client and Partner workspaces stack every feature on one page. |
| Mentor workspace | One page with 13 sections, 6,897 px tall at desktop width. |
| Talent overview | Says jobs are "Coming soon" although jobs have been live since M3. Shows none of the person's own activity. |
| Mentee mentorship | Three search forms and six lists stacked in a column about 550 px wide. |
| Consistency | The shared `Card` is used in 2 files, while about 90 files hand-roll bordered boxes. 44 files use browser `<select>` menus. Buttons, links, headings and progress bars vary. |
| Good | No sideways scrolling at 390 px. 44 px touch targets. Skip link. The public opportunity cards are a good model. |

## 3. Decisions (Y1 to Y10)

| # | Decision |
|---|---|
| Y1 | **The name stays "Youth Talent Portal"** (`site.name`). The logo is **the mark only** (the figure, star and swoosh). The words beside it are text, written from `site.name` and `site.poweredBy`, so they always match the app. The "Youth Talent Platform" lettering in the showcase image is not used. |
| Y2 | **Mark asset.** The owner's transparent PNG (747 × 714) is cropped to its content and padded to a square. It is stored in `apps/web/public/brand/` at several sizes, with app icons (`icon.png`, `apple-icon.png`, `favicon.ico`) generated from it. On the navy header the mark sits on a white rounded tile, because its blue figure has too little contrast against navy. |
| Y3 | **Gold accent** `--brand-gold` (taken from the mark) for highlights, progress, active markers and small accents only. It is never used for body text on white, which fails contrast. |
| Y4 | **Visual only.** No API, database, migration or business-rule changes in this track. No new npm dependencies. Components added through the shadcn CLI are new files built on the `@base-ui/react` package that is already installed. |
| Y5 | **Steps.** U1 brand foundation; U2 one app shell (a sidebar and phone menu in every workspace, an account menu, the workspace switcher as a menu); U3 component kit (built as U2 and U4 need it); U4 Talent overview dashboard. Approved to build: **U1, U2 and U4** (with the U3 pieces they need). U5 (Mentor workspace split), U6 (mentee mentorship, profile and jobs polish), U7 (Employer and Admin) and U8 (public entry pages) each need the owner's approval after U4. |
| Y6 | **No fabricated content.** Only real counts from existing APIs, no ratings, and no stock photos of people. Features from milestones not yet built (Skills Marketplace, Learning catalogue, a general inbox) stay honest "coming soon" items or empty frames. |
| Y7 | **Tests keep working.** Accessible names and roles used by the browser tests are kept (see the distinct-form-names rule). Each step runs lint, typecheck and Vitest, plus the browser groups that touch the changed screens, and the whole regression before U4 is accepted. Prettier is not run on `apps/web`. |
| Y8 | **Alongside M8.** The shell (U2) lands before M8.5, so the Learning Centre screens are built on it. If both touch the same file, the milestone's behaviour wins and the UI step adapts. |
| Y9 | **Dark mode** is out of scope. The unused dark tokens stay as they are. |
| Y10 | **Records.** Each step gets its own commit (no trailers) and a decision-log entry, with before-and-after screenshots shown to the owner. |

## 4. Steps

| Step | Scope | Checks |
|---|---|---|
| U1 | Mark asset and app icons; `Logo` shows the mark on a white tile with the text name; `--brand-gold` token | lint, typecheck, Vitest; G1 (header, login); screenshots |
| U2 | `WorkspaceSidebar` and phone menu in every workspace, with nav lists per workspace; header account menu; switcher as a menu; even content widths | lint, typecheck, Vitest; G1 to G7; screenshots at 1,280 and 390 px |
| U3 | Page header, stat tile, empty state, section card, Select, Tabs, Menu, Avatar, Progress (shadcn base-nova) | unit tests for new parts |
| U4 | Talent overview: real counts (applications, saved, next session, unread notices), recommended opportunities, profile completion; removes the stale "Coming soon" | lint, typecheck, Vitest; affected groups; full regression; screenshots |
| U5–U8 | As in Y5, each after its own approval | per step |

## 5. Out of scope

Renaming the product; backend changes; the Skills Marketplace; the Learning catalogue content (M8); messaging outside
mentorship; dark mode; the Content-Security-Policy (M11).
