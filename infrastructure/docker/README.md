# Docker infrastructure

Used by the root `docker-compose.yml`. See `documentation/DEVELOPMENT_SETUP.md`.

| Path | Purpose |
|---|---|
| `php/Dockerfile` | PHP 8.5 FPM (Alpine) with pdo_pgsql, pgsql, redis, intl, zip, gd, bcmath, pcntl, OPcache and Composer. Image `ytp-php:dev`, used by `api` and `queue` |
| `php/entrypoint.sh` | Runs `composer install` into the `vendor` volume when `composer.lock` changes (D-015) |
| `php/conf.d/ytp.ini` | PHP and OPcache settings (development) |
| `php/fpm/zz-ytp.conf` | FPM pool: `/fpm-ping` health probe, worker output to logs |
| `nginx/default.conf` | Serves `apps/api/public`; only `index.php` executes; dotfiles denied |
| `postgres/init/` | First-start scripts: creates the `<db>_test` database |
| `minio/bootstrap.sh` | Idempotent: private and public buckets, anonymous-read on public only, least-privilege `ytp-app` policy and app user |

The web service uses the stock `node:24-alpine` image; no Dockerfile is needed
for development. Production images are planned for M11.
