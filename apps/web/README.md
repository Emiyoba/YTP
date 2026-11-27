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
```

## Structure

```
src/
├── app/                    Routes (one folder per page)
│   ├── layout.tsx          Root layout: header, main, footer, metadata
│   ├── page.tsx            Home
│   ├── about/  opportunities/  marketplace/  mentorship/  learning/
│   ├── login/  register/   Placeholder forms (disabled until M1)
│   ├── not-found.tsx
│   ├── globals.css         Tailwind + shadcn tokens + YTP navy/blue brand tokens
│   └── pages.test.tsx      Page and layout tests
├── components/
│   ├── site/               YTP layout components (header, footer, hero, ...)
│   └── ui/                 shadcn/ui components (generated; edit with care)
└── lib/
    ├── site.ts             Brand constants and navigation
    └── utils.ts            `cn` class helper
```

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
