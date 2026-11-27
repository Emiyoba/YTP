# Development Setup

## 1. Prerequisites

| Tool | Required version | Needed for | Status on the primary dev machine (2026-11-28) |
|---|---|---|---|
| Git | 2.40+ | Everything | 2.56.1 installed |
| Node.js | 24+ | apps/web | 26.13.1 installed |
| npm | 10+ | apps/web | 11.20.0 installed |
| WSL2 | — | Docker Desktop backend | **Not installed** |
| Docker Desktop (incl. Compose v2) | Current | API, database, Redis, MinIO, Mailpit | **Not installed** |
| GNU make | Optional | `Makefile` shortcuts | Not installed (use PowerShell script) |

PHP and Composer are **not** needed on the host; they run in containers
(DECISIONS_LOG D-003). The XAMPP PHP/MySQL/Apache on the machine are not used.

## 2. Frontend setup (works today)

```bash
git clone <repository-url> iazportal
cd iazportal/apps/web
npm ci
cp .env.example .env.local     # optional; no variables are read yet
npm run dev                    # http://localhost:3000
```

Checks before committing:

```bash
npm run check                  # lint + typecheck + tests + production build
```

Windows without make:

```powershell
powershell -ExecutionPolicy Bypass -File infrastructure\scripts\check-web.ps1
```

## 3. Installing WSL2 and Docker Desktop (Windows, administrator)

These require administrator rights and a reboot, and must be done by the
machine owner.

1. Open **PowerShell as Administrator** and run:
   ```powershell
   wsl --install --no-distribution
   ```
   Reboot when prompted.
2. Install Docker Desktop:
   ```powershell
   winget install -e --id Docker.DockerDesktop
   ```
3. Start Docker Desktop and accept the licence. Check whether IAZ's size
   requires a paid Docker subscription.
4. **Settings → General:** ensure *Use the WSL 2 based engine* is enabled.
5. **Settings → Resources → Advanced:** set *Disk image location* to a drive
   with plenty of space (e.g. `D:\DockerData`). The C: drive on the primary
   machine has limited free space.
6. **Settings → Resources:** limit memory to about 6–8 GB on a 16 GB machine.
7. Verify:
   ```powershell
   wsl -l -v
   docker version
   docker compose version
   docker run --rm hello-world
   ```

## 4. Full-stack setup (after Docker — pending)

To be completed in the Docker phase of M0. Expected flow:

```bash
cp .env.example .env           # then edit local passwords
docker compose up -d
docker compose ps              # all services healthy
curl http://localhost:8000/api/v1/health
```

## 5. Local URLs (planned)

| Service | URL |
|---|---|
| Web | http://localhost:3000 |
| API | http://localhost:8000/api/v1 |
| Mailpit UI | http://localhost:8025 |
| MinIO console | http://localhost:9001 |
| PostgreSQL | localhost:5432 |
| Redis | localhost:6379 |

Ports 80 and 3306 are avoided to prevent clashes with XAMPP.

## 6. Troubleshooting

- **`LayoutProps` not found in the editor:** run `npm run typecheck` (or
  `npx next typegen`) to generate Next.js route types.
- **`package.json` edited in PowerShell 5.1:** `Set-Content -Encoding utf8`
  adds a BOM; prefer editing in an editor or with npm commands.
- **Port already in use:** change the port in `.env` (Docker) or run
  `npm run dev -- -p 3001`.
