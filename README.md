# Youth Talent Portal (YTP)

**Your Talent. Your Opportunities. Your Future.**
Owned and operated by the Interns Association of Zambia (IAZ).

YTP is a modular platform that connects young people in Zambia with jobs and
internships, paid skills work, mentorship, learning and career guidance.
Essential youth services are free; optional features are funded through
subscriptions and YTP Credits.

> **Current status: Milestone M0 (Project Foundation) — partially complete.**
> The Next.js frontend is built and tested. The Laravel API and Docker
> services are pending installation of WSL2 and Docker Desktop.
> See [documentation/DEVELOPMENT_ROADMAP.md](documentation/DEVELOPMENT_ROADMAP.md).

## Repository layout

```
iazportal/
├── apps/
│   ├── web/                 Next.js (App Router) + TypeScript + Tailwind CSS + shadcn/ui
│   └── api/                 Laravel REST API (pending — Docker phase of M0)
├── infrastructure/
│   ├── docker/              Dockerfiles and service config (pending)
│   └── scripts/             Developer helper scripts
├── documentation/           Architecture, setup, environment, roadmap, decisions
├── .env.example             Root environment template (no real secrets)
├── Makefile                 Task shortcuts (requires `make`; see below)
└── README.md
```

`docker-compose.yml` will be added at the repository root in the Docker phase of M0.

## Quick start (frontend only, available now)

Requirements: Node.js 24 or newer, npm.

```bash
cd apps/web
npm ci
npm run dev        # http://localhost:3000
```

Quality checks:

```bash
npm run lint       # ESLint
npm run typecheck  # Next.js route types + TypeScript
npm test           # Vitest + Testing Library
npm run build      # Production build
npm run check      # All of the above
```

On Windows without `make`, run `infrastructure/scripts/check-web.ps1` for the same checks.

## Documentation

| Document | Purpose |
|---|---|
| [PROJECT_CONTEXT.md](documentation/PROJECT_CONTEXT.md) | What YTP is, who it serves, principles and constraints |
| [ARCHITECTURE.md](documentation/ARCHITECTURE.md) | System architecture and module design |
| [DEVELOPMENT_SETUP.md](documentation/DEVELOPMENT_SETUP.md) | How to set up a development machine |
| [ENVIRONMENT_VARIABLES.md](documentation/ENVIRONMENT_VARIABLES.md) | Every environment variable and its status |
| [DEVELOPMENT_ROADMAP.md](documentation/DEVELOPMENT_ROADMAP.md) | Milestones and current progress |
| [DECISIONS_LOG.md](documentation/DECISIONS_LOG.md) | Architecture and technical decisions |

## Security

- Never commit `.env` files or credentials. Only `.env.example` templates are tracked.
- Report security issues privately to the IAZ technical team.
