#!/bin/sh
# YTP API container entrypoint.
#
# vendor/ lives in a Docker named volume (fast Linux filesystem) instead of the
# Windows bind mount, which is far too slow for PHP's thousands of file reads.
# Dependencies are (re)installed here whenever composer.lock changes.
set -eu

cd /var/www/api

STAMP=vendor/.ytp-composer-lock.md5
WANT=$(md5sum composer.lock | cut -d' ' -f1)

if [ ! -f vendor/autoload.php ] || [ "$(cat "$STAMP" 2>/dev/null)" != "$WANT" ]; then
    echo "[entrypoint] Installing Composer dependencies into the vendor volume..."
    composer install --no-interaction --no-progress --prefer-dist
    echo "$WANT" > "$STAMP"
fi

exec docker-php-entrypoint "$@"
