# YTP Web (Next.js)

Public website and (from M1) the application frontend for the Youth Talent Portal.

**Stack:** Next.js 16 (App Router, Turbopack, Cache Components), React 19,
TypeScript (strict), Tailwind CSS 4, shadcn/ui (`base-nova` style on Base UI),
lucide-react icons, Vitest + Testing Library.

## Commands

```bash
npm ci              # install from lockfile
npm run dev         # dev server, http://localhost:3000
npm run lint
npm run typecheck   # generates Next route types, then runs tsc
npm test
npm run build
npm run check       # lint + typecheck + test + build
npm run e2e         # Playwright end-to-end (Docker stack must be running)
```

## Structure

```
src/
├── proxy.ts                Optimistic redirect to /login for /app without a session cookie
├── app/
│   ├── layout.tsx          Document shell and metadata
│   ├── (public)/           Public header + footer
│   │   ├── page.tsx        Entry page (Log in / Register)
│   │   ├── login/ register/ forgot-password/ reset-password/ verify-email/
│   │   └── about/ opportunities/ marketplace/ mentorship/ learning/ status/   (unlinked, D-024)
│   └── (app)/app/          Signed-in area: header with workspace switcher
│       ├── page.tsx        Routes to the user's workspace
│       ├── talent/ employer/ client/ mentor/   Workspace dashboard shells
│       ├── admin/          IAZ administration: users, users/[id], audit
│       └── account/        Name, email, password
├── components/
│   ├── auth/               Login, registration, password and verification forms
│   ├── app/                App header, workspace switcher, admin actions, shells
│   ├── forms/              Field and message primitives
│   ├── site/               Public layout components
│   └── ui/                 shadcn/ui components (generated; edit with care)
├── lib/
│   ├── api.ts              API base URLs (browser vs server)
│   ├── api-client.ts       Browser client: cookies + CSRF (Sanctum)
│   ├── auth/session.ts     Server-side session (forwards cookies to GET /me)
│   ├── auth/routing.ts     Workspace routing, safe ?next= handling
│   └── site.ts             Brand constants
e2e/                        Playwright end-to-end tests (npm run e2e; stack must be running)
```

Security note: hiding links or buttons is never the protection. The API checks
every request; the web app mirrors those rules for a clear interface.

## Content rules

- No invented statistics, testimonials or partner logos.
- Features that do not exist yet must be labelled as planned / coming soon.
- Brand: "Youth Talent Portal", "Powered by IAZ",
  tagline "Your Talent. Your Opportunities. Your Future."

## Notes for contributors

- Next.js 16 differs from older versions. Read `node_modules/next/dist/docs/`
  before using unfamiliar APIs (see `AGENTS.md`).
- shadcn/ui here uses Base UI: compose with the `render` prop, not `asChild`.
- Brand colours are available as Tailwind utilities: `brand-navy`,
  `brand-navy-700`, `brand-blue`, `brand-sky`.
