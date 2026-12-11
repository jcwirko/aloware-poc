#!/bin/ash

set -eu

composer install --no-interaction --prefer-dist

if ! grep -q '^APP_KEY=.' .env; then
    php artisan key:generate --no-interaction
fi

php artisan optimize:clear --except=cache
php artisan migrate --no-interaction
