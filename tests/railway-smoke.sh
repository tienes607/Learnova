#!/usr/bin/env bash
set -euo pipefail

image="${1:-learnova-railway:local}"
container="learnova-railway-smoke-$$"
APP_KEY="base64:$(openssl rand -base64 32)"
export APP_KEY
cleanup() {
    docker rm -f -v "$container" >/dev/null 2>&1 || true
}
trap cleanup EXIT

[[ "$(docker run --rm "$image" php -r 'echo ini_get("opcache.validate_timestamps");')" == 0 ]]

for scheduler in false true; do
    docker run -d --name "$container" \
        -p 127.0.0.1::8765 \
        --mount type=volume,destination=/var/www/storage \
        -e PORT=8765 -e APP_KEY -e APP_URL=http://localhost \
        -e SESSION_DRIVER=array -e CACHE_STORE=array \
        -e "ENABLE_SCHEDULER=$scheduler" "$image" >/dev/null
    port="$(docker port "$container" 8765/tcp)"
    base="http://$port"
    ready=false
    for ((attempt=0; attempt<30; attempt++)); do
        if curl -fsS "$base/up" >/dev/null 2>&1; then
            ready=true
            break
        fi
        sleep 1
    done
    if [[ "$ready" != true ]]; then
        docker logs "$container"
        exit 1
    fi
    [[ "$(curl -sS -o /dev/null -w '%{http_code}' "$base/up")" == 200 ]]
    [[ "$(curl -sS -o /dev/null -w '%{http_code}' "$base/login")" == 200 ]]
    asset="$(docker exec "$container" php -r '$manifest=json_decode(file_get_contents("public/build/manifest.json"),true); echo $manifest["resources/css/app.css"]["file"];')"
    curl -fsS "$base/build/$asset" >/dev/null
    docker exec --user www-data "$container" sh -c \
        'test -w storage/framework/views && test -w storage/app/private && test -w bootstrap/cache && test -L public/storage'
    docker exec "$container" sh -c \
        'test ! -e .env && test ! -d vendor/pestphp && test ! -e public/hot'
    sleep 2
    processes="$(docker top "$container" -eo pid,args)"
    if [[ "$scheduler" == true ]]; then
        [[ "$processes" == *'artisan schedule:work'* ]]
    else
        [[ "$processes" != *'artisan schedule:work'* ]]
    fi
    docker stop --time 20 "$container" >/dev/null
    [[ "$(docker inspect --format '{{.State.ExitCode}}' "$container")" == 0 ]]
    logs="$(docker logs "$container" 2>&1)"
    if [[ "$logs" == *'Permission denied'* || "$logs" == *'FATAL'* ]]; then
        echo "$logs"
        exit 1
    fi
    echo "PASS: scheduler=$scheduler; /up, /login, assets, storage, shutdown"
    cleanup
done
