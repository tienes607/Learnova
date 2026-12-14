#!/bin/sh
set -eu

if [ "${1:-serve}" != "serve" ]; then
    exec "$@"
fi

cd /var/www
: "${PORT:=8080}"
: "${ENABLE_SCHEDULER:=false}"
export PORT ENABLE_SCHEDULER

case "$PORT" in
    ''|*[!0-9]*) echo 'PORT must be a number' >&2; exit 1 ;;
esac
if [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
    echo 'PORT must be between 1 and 65535' >&2
    exit 1
fi
case "$ENABLE_SCHEDULER" in
    true|false) ;;
    *) echo 'ENABLE_SCHEDULER must be true or false' >&2; exit 1 ;;
esac

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    storage/logs storage/app/public storage/app/private bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
if [ ! -L public/storage ]; then
    ln -s /var/www/storage/app/public public/storage
fi

envsubst "\${PORT}" < /etc/nginx/templates/learnova.conf.template > /etc/nginx/sites-enabled/default
nginx -t
su -s /bin/sh www-data -c 'php artisan optimize --no-interaction'
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/learnova.conf
