#!/usr/bin/env bash
set -euo pipefail

release=$(mktemp -d)
trap 'rm -rf -- "$release"' EXIT
git archive HEAD -- app artisan bootstrap composer.json composer.lock config \
    database/factories database/migrations database/seeders public resources routes storage \
    | tar -x -C "$release"

cp -R public/build "$release/public/"
(
    cd "$release"
    composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
    composer check-platform-reqs --no-dev

    # Boot the packaged application using only production dependencies.
    php artisan route:list --no-interaction > /dev/null
    test -s public/build/manifest.json
)
tar -czf "$1" -C "$release" .
