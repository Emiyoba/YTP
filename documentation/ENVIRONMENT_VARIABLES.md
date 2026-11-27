# Environment Variables

## Rules

1. Real values live only in untracked files: root `.env`, `apps/web/.env.local`,
   `apps/api/.env`. Only `*.env.example` templates are committed.
2. Templates contain **placeholders only** (`change-me-local-only`), never real credentials.
3. Anything prefixed `NEXT_PUBLIC_` is bundled into browser JavaScript —
   **never put secrets in it**.
4. Production secrets are injected by the hosting platform's secret manager,
   not by files in the repository.
5. Rotate any secret that is ever committed, even briefly.

Status: **In use** = read by code today · **Planned** = documented, not yet read.

## Root `.env` (Docker Compose) — template: `/.env.example`

| Variable | Example | Secret | Status | Purpose |
|---|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | `ytp` | No | Planned | Prefix for containers/volumes |
| `APP_ENV` | `local` | No | Planned | Environment name |
| `WEB_PORT` | `3000` | No | Planned | Host port for Next.js |
| `API_PORT` | `8000` | No | Planned | Host port for the API |
| `POSTGRES_PORT` | `5432` | No | Planned | Host port for PostgreSQL |
| `REDIS_PORT` | `6379` | No | Planned | Host port for Redis |
| `MINIO_API_PORT` | `9000` | No | Planned | MinIO S3 API |
| `MINIO_CONSOLE_PORT` | `9001` | No | Planned | MinIO web console |
| `MAILPIT_SMTP_PORT` | `1025` | No | Planned | Mailpit SMTP |
| `MAILPIT_UI_PORT` | `8025` | No | Planned | Mailpit web UI |
| `POSTGRES_DB` | `ytp` | No | Planned | Database name |
| `POSTGRES_USER` | `ytp` | No | Planned | Database user |
| `POSTGRES_PASSWORD` | placeholder | **Yes** | Planned | Database password |
| `REDIS_PASSWORD` | placeholder | **Yes** | Planned | Redis `requirepass` |
| `MINIO_ROOT_USER` | `ytp-minio` | **Yes** | Planned | MinIO admin user |
| `MINIO_ROOT_PASSWORD` | placeholder (8+ chars) | **Yes** | Planned | MinIO admin password |
| `MINIO_BUCKET_PRIVATE` | `ytp-private` | No | Planned | Private documents bucket |
| `MINIO_BUCKET_PUBLIC` | `ytp-public` | No | Planned | Public assets bucket |
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000/api/v1` | No | Planned | API base URL for the browser |

## Web `apps/web/.env.local` — template: `apps/web/.env.example`

| Variable | Example | Secret | Status | Purpose |
|---|---|---|---|---|
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000/api/v1` | No | Planned (M1) | API base URL |
| `NEXT_TELEMETRY_DISABLED` | `1` | No | In use (by Next.js CLI) | Opt out of Next.js telemetry |

## API `apps/api/.env` — Planned (M0 Docker phase)

Laravel's standard variables will be documented here when the API is created.
Indicative list:

| Variable | Secret | Notes |
|---|---|---|
| `APP_KEY` | **Yes** | Generated with `php artisan key:generate`; never shared |
| `APP_URL`, `FRONTEND_URL` | No | Used for CORS and Sanctum |
| `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` | No | SPA cookie auth |
| `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` | No | Database connection |
| `DB_PASSWORD` | **Yes** | |
| `REDIS_HOST`, `REDIS_PORT` | No | |
| `REDIS_PASSWORD` | **Yes** | |
| `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` | No | Redis-backed |
| `FILESYSTEM_DISK`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | No | S3/MinIO |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | **Yes** | Least-privilege MinIO user, not the root user |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM_ADDRESS` | No | Mailpit locally |
| `LOG_CHANNEL`, `LOG_LEVEL` | No | Structured logging |

## Deferred (not to be added until approved)

| Area | Notes |
|---|---|
| AI provider (e.g. `ANTHROPIC_API_KEY`) | Server-side only; added in M9 after approval |
| Payment providers | Per-adapter credentials, added only with official docs and sandbox access |
| Commission rate | Stored in database platform settings, **not** in env |
