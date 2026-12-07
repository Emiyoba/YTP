# Environment Variables

## Rules

1. Real values live only in untracked files: root `.env`, `apps/web/.env.local`,
   `apps/api/.env`. Only `*.env.example` templates are committed.
2. Templates contain **placeholders only** (`change-me-local-only`), never real credentials.
3. Service **secrets live only in the root `.env`**. `docker-compose.yml` injects
   them into the Laravel containers; they override `apps/api/.env` (D-016).
4. Anything prefixed `NEXT_PUBLIC_` is bundled into browser JavaScript:
   **never put secrets in it**.
5. Production secrets are injected by the hosting platform's secret manager,
   not by files in the repository.
6. Rotate any secret that is ever committed, even briefly.

Status: **In use** = read by code or config today · **Planned** = documented, not yet read.

## Root `.env` (Docker Compose): template `/.env.example`

| Variable | Example | Secret | Status | Purpose |
|---|---|---|---|---|
| `COMPOSE_PROJECT_NAME` | `ytp` | No | In use | Prefix for containers and volumes |
| `APP_ENV` | `local` | No | In use | Passed to Laravel |
| `WEB_PORT` | `3000` | No | In use | Host port for Next.js |
| `API_PORT` | `8000` | No | In use | Host port for the API (nginx) |
| `POSTGRES_PORT` | `5432` | No | In use | Host port for PostgreSQL |
| `REDIS_PORT` | `6379` | No | In use | Host port for Redis |
| `MINIO_API_PORT` | `9000` | No | In use | MinIO S3 API |
| `MINIO_CONSOLE_PORT` | `9001` | No | In use | MinIO web console |
| `MAILPIT_UI_PORT` | `8025` | No | In use | Mailpit web UI |
| `POSTGRES_DB` | `ytp` | No | In use | Database name (`<name>_test` is created for tests) |
| `POSTGRES_USER` | `ytp` | No | In use | Database user |
| `POSTGRES_PASSWORD` | placeholder | **Yes** | In use | Database password (fixed when the volume is first created) |
| `REDIS_PASSWORD` | placeholder | **Yes** | In use | Redis `requirepass` |
| `MINIO_ROOT_USER` | `ytp-minio` | **Yes** | In use | MinIO admin (console login, bootstrap only) |
| `MINIO_ROOT_PASSWORD` | placeholder (8+ chars) | **Yes** | In use | MinIO admin password |
| `MINIO_APP_USER` | `ytp-api` | **Yes** | In use | Least-privilege MinIO user Laravel uses |
| `MINIO_APP_PASSWORD` | placeholder (8+ chars) | **Yes** | In use | Its password |
| `MINIO_BUCKET_PRIVATE` | `ytp-private` | No | In use | Private documents bucket (no anonymous access) |
| `MINIO_BUCKET_PRIVATE_E2E` | `ytp-private-e2e` | No | In use | Private bucket used only by isolated end-to-end runs (`run-e2e-isolated.ps1`), so their documents and sweeps never touch real files (D-088) |
| `MINIO_BUCKET_PUBLIC` | `ytp-public` | No | In use | Public assets bucket (anonymous read only) |
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000/api/v1` | No | In use | API base URL for the browser (passed to `web`) |

## Web `apps/web/.env.local`: template `apps/web/.env.example`

When the web app runs in Docker, `docker-compose.yml` sets these instead.

| Variable | Example | Secret | Status | Purpose |
|---|---|---|---|---|
| `NEXT_PUBLIC_API_URL` | `http://localhost:8000/api/v1` | No | In use (`src/lib/api.ts`) | Browser API base URL; inlined at build time |
| `API_INTERNAL_URL` | `http://nginx/api/v1` (Docker) | No | In use (`src/lib/api.ts`) | Server-side API base URL; falls back to `NEXT_PUBLIC_API_URL` |
| `NEXT_PUBLIC_SITE_URL` | `http://localhost:3000` | Yes, in production | In use (`src/lib/job-alerts.ts`) | Public site address for the sitemap, robots file and Google job-listing data (M3.9.4); set to the live domain |
| `NEXT_TELEMETRY_DISABLED` | `1` | No | In use (Next.js CLI) | Opt out of Next.js telemetry |

## API `apps/api/.env`: template `apps/api/.env.example`

### Set in `apps/api/.env` (non-secret, except `APP_KEY`)

| Variable | Local value | Secret | Notes |
|---|---|---|---|
| `APP_NAME` | `"Youth Talent Portal"` | No | Shown in emails |
| `APP_KEY` | generated | **Yes** | `php artisan key:generate`; never shared or committed |
| `APP_DEBUG` | `true` | No | Local only. **Must be `false` in production** (M11 checklist H-2) |
| `APP_URL` | `http://localhost:8000` | No | |
| `APP_VERSION` | `0.1.0` | No | Reported by `/api/v1/health` |
| `FRONTEND_URL` | `http://localhost:3000` | No | Default CORS origin; links in verification and reset emails |
| `CORS_ALLOWED_ORIGINS` | unset | No | Optional comma-separated override of `FRONTEND_URL` |
| `LOG_CHANNEL`, `LOG_STDERR_FORMATTER`, `LOG_LEVEL` | `stderr`, JSON, `debug` | No | Structured logs to `docker compose logs` |
| `SESSION_DRIVER` | `redis` | No | |
| `SESSION_COOKIE` | `ytp_session` | No | Session cookie name (`apps/web/src/proxy.ts` checks for it) |
| `HASH_DRIVER` | `argon2id` | No | Password hashing (D-023) |
| `SESSION_ENCRYPT`, `SESSION_DOMAIN`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE` | `true`, `localhost`, `lax`, `false` | No | Secure cookie must be `true` in production (HTTPS) |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:3000,127.0.0.1:3000` | No | Web app hosts that get cookie sessions (D-022) |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `redis` | No | |
| `REDIS_CLIENT`, `REDIS_PREFIX`, `CACHE_PREFIX` | `phpredis`, `ytp-`, `ytp-cache-` | No | |
| `REDIS_TIMEOUT`, `REDIS_READ_TIMEOUT` | defaults 2 s / 5 s | No | Optional |
| `FILESYSTEM_DISK` | `local` | No | S3 disks are `s3-private` and `s3-public` |
| `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `smtp`, `no-reply@ytp.local`, … | No | |
| `PAYMENT_GATEWAY` | unset (defaults to `fake` when `APP_ENV` is `local` or `testing`) | No | M4 (D-115). `fake` is the test gateway; the API refuses to start with it in any other environment (F8). Empty elsewhere: payments unavailable. No live provider until approved (D-013) |
| `PAYMENT_FAKE_SECRET` | unset | **Yes** | Signs test-gateway callbacks (32+ characters); when unset, derived from `APP_KEY` |
| `PAYMENTS_USER_FEATURES` | unset (off; on in API tests) | No | F10 (D-115): the person's payment and wallet routes and screens. Off on the development database and in production until a live gateway exists; on in the isolated browser-test run |
| `PAYMENTS_TRUST_COUNTRY_HEADER` | unset (off) | No | F2 (D-120): use the request's country header only to suggest a billing country at checkout. Turn on only where the hosting sets the header and removes any copy sent by the browser. Nothing is stored |
| `PAYMENTS_COUNTRY_HEADER` | `CF-IPCountry` | No | F2 (D-120): the name of that header |

### Injected by `docker-compose.yml` (from the root `.env`; do not set in `apps/api/.env`)

| Variable | Value / source | Secret |
|---|---|---|
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `postgres`, `5432` | No |
| `DB_DATABASE`, `DB_USERNAME` | `POSTGRES_DB`, `POSTGRES_USER` | No |
| `DB_PASSWORD` | `POSTGRES_PASSWORD` | **Yes** |
| `PGCONNECT_TIMEOUT` | `3` (libpq connect timeout, seconds) | No |
| `REDIS_HOST`, `REDIS_PORT` | `redis`, `6379` | No |
| `REDIS_PASSWORD` | `REDIS_PASSWORD` | **Yes** |
| `AWS_ENDPOINT`, `AWS_URL`, `AWS_DEFAULT_REGION`, `AWS_USE_PATH_STYLE_ENDPOINT` | `http://minio:9000`, `http://localhost:9000`, `us-east-1`, `true` | No |
| `AWS_BUCKET_PRIVATE`, `AWS_BUCKET_PUBLIC` | `MINIO_BUCKET_PRIVATE`, `MINIO_BUCKET_PUBLIC` | No |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | `MINIO_APP_USER`, `MINIO_APP_PASSWORD` (not root) | **Yes** |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT` | `smtp`, `mailpit`, `1025` | No |
| `CLAMAV_HOST`, `CLAMAV_PORT` | `clamav`, `3310`: the connection to the malware scanner, which is required (D-088). `CLAMAV_CONNECT_TIMEOUT` (3 s) and `CLAMAV_READ_TIMEOUT` (30 s) need not be set: their defaults are in `config/documents.php`. Scanning cannot be disabled; if the scanner is unavailable, uploads fail closed (D-038) | No |

### Test overrides (`apps/api/phpunit.xml`)

Tests force `APP_ENV=testing`, `DB_DATABASE=ytp_test`, array cache/session/mail
and the sync queue, in both `$_ENV` and `$_SERVER` (D-017).

## Deferred (not to be added until approved)

| Area | Notes |
|---|---|
| AI provider (e.g. `ANTHROPIC_API_KEY`) | Server-side only; added in M9 after approval |
| Payment providers | Per-adapter credentials, added only with official docs and sandbox access |
| Commission rate | Stored in database platform settings, **not** in env |
