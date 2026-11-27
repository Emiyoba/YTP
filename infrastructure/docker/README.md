# Docker infrastructure — pending

Created in the **Docker phase of M0** (requires WSL2 + Docker Desktop).

Planned contents:

| Path | Purpose |
|---|---|
| `php/Dockerfile` | PHP-FPM image with pdo_pgsql, redis, intl, zip, gd, bcmath, opcache, Composer |
| `nginx/default.conf` | Serves the Laravel API |
| `web/Dockerfile` | Node image for the Next.js app |
| `minio/` | Bucket bootstrap (private and public buckets) |

The root `docker-compose.yml` will define: `postgres`, `redis`, `minio`,
`mailpit`, `api` (php-fpm + nginx), `queue` and `web`, with named volumes,
health checks, an internal network, and only the necessary ports published
to `127.0.0.1`.

Nothing in this directory is implemented yet.
