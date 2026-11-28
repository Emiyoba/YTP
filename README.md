# Youth Talent Portal (YTP)

**Your Talent. Your Opportunities. Your Future.**
Owned and operated by the Interns Association of Zambia (IAZ).

YTP is a modular platform that connects young people in Zambia with jobs and
internships, paid skills work, mentorship, learning and career guidance.
Essential youth services are free; optional features are funded through
subscriptions and YTP Credits.

> **Current status: M0 complete; M1 (Identity, roles and user management) in review.**
> Users can register, confirm their email, sign in and work in role-based
> workspaces; IAZ staff manage accounts and roles with a full audit trail.
> See [documentation/DEVELOPMENT_ROADMAP.md](documentation/DEVELOPMENT_ROADMAP.md).

## Repository layout

```
iazportal/
├── apps/
│   ├── web/                 Next.js (App Router) + TypeScript + Tailwind CSS + shadcn/ui
│   └── api/                 Laravel 13 REST API (/api/v1)
├── infrastructure/
│   ├── docker/              Dockerfiles and service config
│   └── scripts/             Developer helper scripts
├── documentation/           Architecture, setup, environment, roadmap, decisions
├── docker-compose.yml       Local services (PostgreSQL, Redis, MinIO, Mailpit, API, web)
├── .env.example             Root environment template (no real secrets)
├── Makefile                 Task shortcuts (requires `make`; see below)
└── README.md
```

## Quick start (full stack)

Requirements: Docker Desktop (WSL2 backend).

```powershell
Copy-Item .env.example .env                  # first time; set local passwords
Copy-Item appsapi.env.example appsapi.env
docker compose run --rm --no-deps api php artisan key:generate
docker compose up -d --build                 # every time
docker compose exec api php artisan migrate --seed  # first time (and after updates)
docker compose exec api php artisan ytp:create-super-admin  # first time
```

Then open http://localhost:3000 (web), http://localhost:3000/status (web → API),
http://localhost:8000/api/v1/health (API) and http://localhost:8025 (Mailpit).
Full details: [DEVELOPMENT_SETUP.md](documentation/DEVELOPMENT_SETUP.md).

## Quick start (frontend only)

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

On Windows without `make`, run `infrastructure/scripts/check-web.ps1` for the same checks,
and `infrastructure/scripts/check-stack.ps1` for the Docker stack and API tests.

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
