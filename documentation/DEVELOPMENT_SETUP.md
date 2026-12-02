# Development Setup

## 1. Prerequisites

| Tool | Required version | Needed for | Status on the primary dev machine (2026-11-28) |
|---|---|---|---|
| Git | 2.40+ | Everything | 2.56.1 installed |
| Node.js | 24+ | apps/web checks on the host | 26.13.1 installed |
| npm | 10+ | apps/web checks on the host | 11.20.0 installed |
| WSL2 | — | Docker Desktop backend | 3.0.5 installed |
| Docker Desktop (incl. Compose v2) | Current | Every service | 4.100.1 (Engine 29.9.3, Compose v5.7.1) |
| GNU make | Optional | `Makefile` shortcuts | Not installed (use the PowerShell scripts) |

PHP, Composer, PostgreSQL, Redis, MinIO and Mailpit are **not** needed on the
host; they run in containers (DECISIONS_LOG D-003). XAMPP is not used or modified.

## 2. Start YTP locally (full stack)

1. Start **Docker Desktop** and wait until it says *Engine running*.
2. In a terminal at the repository root:

   ```powershell
   # First time only: create local env files (git-ignored)
   Copy-Item .env.example .env                    # then replace every change-me-local-only value
   Copy-Item apps\api\.env.example apps\api\.env
   docker compose run --rm --no-deps api php artisan key:generate

   # Every time
   docker compose up -d --build
   docker compose ps                              # wait until all show (healthy)
   ```

   The first start takes a few minutes (image build, `composer install`,
   `npm ci`). Later starts take about 30 s.

3. First time only, create the database tables, load the roles and create
   the first IAZ super administrator (you choose the password; it is never echoed):

   ```powershell
   docker compose exec api php artisan migrate --seed
   docker compose exec api php artisan ytp:create-super-admin
   ```

   After later updates, run `docker compose exec api php artisan migrate --seed` again.
   The seeder only syncs roles and permissions, and never creates users.

4. Open http://localhost:3000 and log in, or register a new account. Confirmation
   and password-reset emails arrive in Mailpit (http://localhost:8025).

Stop with `docker compose down`. Data is kept in Docker volumes.
`docker compose down -v` **deletes all local data** (database, files, mail).

## 3. Services

| Service | Image | Role | Published on |
|---|---|---|---|
| `postgres` | `postgres:18-alpine` | Database (`ytp`, plus `ytp_test` for tests) | 127.0.0.1:5432 |
| `redis` | `redis:8-alpine` | Cache, sessions, queues (password protected, AOF on) | 127.0.0.1:6379 |
| `minio` | `cgr.dev/chainguard/minio@sha256:b288…485c` (pinned) | S3-compatible storage, local only (D-014) | 127.0.0.1:9000 (S3), 9001 (console) |
| `minio-init` | same | One-shot: buckets, anonymous policy, least-privilege app user | — (exits 0) |
| `mailpit` | `axllent/mailpit:v1.34` | Catches all outgoing mail | 127.0.0.1:8025 (UI); SMTP 1025 internal only |
| `clamav` | `clamav/clamav:1.5.5@sha256:64e3…9614` (pinned, D-042) | Malware scanner for uploaded documents (D-088); 2 GiB memory limit; signatures in the `clamav_db` volume. Healthy about 40 s after start; measured on the development host on 2026-11-30: 1,578 MiB peak while loading signatures and 952 MiB steady (see §8). Required: scanning cannot be disabled. While it is unavailable, uploads stay pending, then fail, and nothing becomes usable (fail closed, D-038) | internal only (3310) |
| `api` | `ytp-php:dev` (PHP 8.5 FPM) | Laravel 13 | internal only |
| `nginx` | `nginx:1.29-alpine` | Serves the API | 127.0.0.1:8000 |
| `queue` | `ytp-php:dev` | `php artisan queue:work redis` | internal only |
| `web` | `node:24-alpine` | Next.js dev server | 127.0.0.1:3000 |

Every service has a health check. All ports bind to `127.0.0.1`, so nothing is
reachable from the local network. Ports can be changed in `.env`.

> **Local development only.** This stack runs with `APP_DEBUG=true`, dev
> servers, dev dependencies and PHP-FPM `clear_env = no`. None of it is a
> production configuration; see the M11 hardening checklist in
> `DEVELOPMENT_ROADMAP.md`.

## 4. Local URLs

| What | URL | Login |
|---|---|---|
| Web app (entry page) | http://localhost:3000 | Your account |
| Your workspace | http://localhost:3000/app | Your account |
| IAZ administration | http://localhost:3000/app/admin | A staff, admin or super-admin account |
| System status (web → API) | http://localhost:3000/status | — |
| API health | http://localhost:8000/api/v1/health | — |
| Mailpit (caught emails) | http://localhost:8025 | — |
| MinIO console | http://localhost:9001 | `MINIO_ROOT_USER` / `MINIO_ROOT_PASSWORD` from `.env` |
| PostgreSQL | `localhost:5432`, database `ytp` | `POSTGRES_USER` / `POSTGRES_PASSWORD` from `.env` |

## 5. Checks before committing

```powershell
# Full stack (stack must be running): service health, API health,
# web -> API, API tests (Unit/Feature/Integration), Pint
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-stack.ps1

# Web app: lint, typecheck, tests, production build
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-web.ps1
```

Individual commands:

```powershell
docker compose exec api php artisan test         # API tests (ytp_test database)
docker compose exec api ./vendor/bin/pint --test # API code style
docker compose logs -f api queue                 # API logs (JSON)
docker compose exec api php artisan tinker       # Laravel REPL
```

End-to-end tests (real browser against the running stack; they create and then
delete their own `@e2e.ytp.test` accounts). Run them through the isolated
script, which points the API, queue and scheduler at the disposable database
`ytp_e2e` and the private bucket `ytp-private-e2e`, then switches back to `ytp`:

```powershell
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\run-e2e-isolated.ps1
# one suite only, for example the Stage 6 documents journeys:
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\run-e2e-isolated.ps1 -Grep "M2 Stage 6"
# Stage 7 CV journeys (build, preview, save, PDF download, upload):
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\run-e2e-isolated.ps1 -Grep "M2 Stage 7"
```

On a development host with little free memory, a single run of the whole suite may be stopped
part-way. Run it in groups with `-Grep` instead (for example `"M1 user journey|M2 Stage 1:"`);
if a run is interrupted, switch the API, queue and scheduler back with `docker compose up -d api
queue scheduler` and `docker compose restart nginx`.

The Stage 6 suite uses the real queue worker and ClamAV. One test stops the
`clamav` container to show that uploads fail closed, then starts it again and
waits until it is healthy (up to four minutes).

First time only, install the test browser into `node_modules` (on the project drive):
`$env:PLAYWRIGHT_BROWSERS_PATH = "0"; npx playwright install chromium`.

With GNU make (WSL2/Linux/macOS): `make up`, `make ps`, `make api-test`,
`make e2e`, `make check`. Run `make help` for the full list.

## 6. Frontend only (without Docker)

```powershell
cd apps\web
npm ci
Copy-Item .env.example .env.local    # optional
npm run dev                          # http://localhost:3000
```

Stop the `web` container first (`docker compose stop web`), because both use port 3000.
Without the API running, `/status` shows "API unreachable". That is expected.

## 7. Composer and npm packages

- **API:** `docker compose exec api composer require vendor/package`. The
  `vendor/` directory lives in a Docker volume (D-015); `composer.json` and
  `composer.lock` are on the host and committed.
- **Web:** run `npm install --save-exact <pkg>` on the host (D-006), then
  `docker compose restart web`. The container reinstalls when
  `package-lock.json` changes.

## 8. Troubleshooting

- **`docker` not found:** restart the terminal after installing Docker
  Desktop, or use `%LOCALAPPDATA%\Programs\DockerDesktop\resources\bin\docker.exe`.
- **A service is `unhealthy`:** `docker compose logs <service>`.
- **No confirmation or reset email in Mailpit:** emails are sent by the queue
  worker. After changing API code, restart it: `docker compose restart queue`.
- **Pages 404 after adding or moving route folders:** the dev server's file
  watcher can miss folder moves on the Windows mount; `docker compose restart web`.
- **"Too many login attempts":** 5 failed logins per email per minute; wait 60 seconds.
- **`api` restarts on first start with "Failed to download":** a temporary
  network failure during `composer install`. It retries on its own; check with
  `docker compose logs -f api`.
- **`/api/v1/health` returns 503:** the JSON shows which check failed; the
  reason is in `docker compose logs api`.
- **Malware scanner (`clamav`) not healthy, or `scanner (informational): unavailable`
  in `check-stack.ps1`:**
  - *Start-up:* the scanner loads its signatures before answering; it was healthy
    about 40 s after start on the development host (the health check allows a
    6-minute start period). Check with `docker compose ps clamav` and
    `docker compose logs clamav`.
  - *Health monitoring:* `GET /api/v1/health` reports the scanner under
    `informational.scanner`; a scanner problem never changes the API's own status.
    `check-stack.ps1` fails while the scanner is unavailable.
  - *Signatures:* shipped in the image and kept current by `freshclam` inside the
    container; the logs show each update (`daily.cld updated (version: …)`). They
    persist in the `clamav_db` volume. The first update needs internet access; until
    then the signatures shipped in the image are used.
  - *Memory:* the container is limited to 2 GiB (`mem_limit: 2g`). Measured on the
    development host on 2026-11-30: 1,578 MiB peak while loading signatures (about
    32 s after start) and 952 MiB steady afterwards. If Docker runs short of memory,
    give Docker more memory; scanning cannot be disabled.
- **Changed a password in `.env` after the first start:** PostgreSQL and
  MinIO keep the credentials they were initialised with. Either change them back,
  or reset that service's data (destructive):
  `docker compose down` then `docker volume rm ytp_pgdata` (or `ytp_miniodata`).
- **Port already in use:** change it in `.env` and run `docker compose up -d` again.
- **`LayoutProps` not found in the editor:** run `npm run typecheck` in `apps/web`.
- **`package.json` edited in PowerShell 5.1:** `Set-Content -Encoding utf8`
  adds a BOM; prefer an editor or npm commands.
- **No PHP autocompletion in the editor:** `vendor/` is inside Docker (D-015).
  Copy it out if needed:
  `docker compose cp api:/var/www/api/vendor apps/api/vendor`.

## 9. Installing WSL2 and Docker Desktop (Windows, administrator)

Done on the primary machine on 2026-11-28. For other machines:

1. PowerShell as Administrator: `wsl --install --no-distribution`, then reboot.
2. `winget install -e --id Docker.DockerDesktop`
3. Start Docker Desktop and accept the licence (check whether IAZ needs a paid
   Docker subscription for its organisation size).
4. Settings → General: *Use the WSL 2 based engine*.
5. Settings → Resources → Advanced: disk image on a roomy drive (e.g. `D:\DockerData`).
6. Settings → Resources: memory about 6–8 GB on a 16 GB machine.
7. Verify: `wsl -l -v`, `docker version`, `docker compose version`,
   `docker run --rm hello-world`.
