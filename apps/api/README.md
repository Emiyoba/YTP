# YTP API (Laravel) — pending

This directory will hold the Laravel REST API. It is created in the **Docker
phase of M0**, after WSL2 and Docker Desktop are installed, because PHP and
Composer run inside containers (see `documentation/DECISIONS_LOG.md`, D-003).

Planned for M0:

- Laravel (current stable release, verified at install time) with PostgreSQL and Redis
- Sanctum installed and configured for SPA cookie authentication (no auth endpoints until M1)
- Versioned API routes under `/api/v1`
- JSON exception rendering and structured logging
- `GET /api/v1/health` reporting app, database, cache and storage status
- Pest/PHPUnit test suite running against PostgreSQL

Nothing in this directory is implemented yet.
