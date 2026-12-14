#!/usr/bin/env bash
set -euo pipefail

context=$(mktemp -d)
network="learnova-test-$$"
cleanup() {
    docker rm -f "$network-web" "$network-app" >/dev/null 2>&1 || true
    docker network rm "$network" >/dev/null 2>&1 || true
    rm -rf -- "$context"
}
trap cleanup EXIT
cp "$1" "$context/release.tar.gz"
cp docker/php/opcache.ini docker/php/opcache-production.ini docker/php/uploads.ini docker/nginx/conf.d/app.conf "$context/"
for component in app web; do
    docker build --file docker/Dockerfile.release --target "$component" --tag "learnova-$component:ci" "$context"
done

docker network create "$network" >/dev/null
docker run -d --name "$network-app" --network "$network" --network-alias app \
    -e "APP_KEY=base64:$(openssl rand -base64 32)" -e SESSION_DRIVER=array -e CACHE_STORE=array \
    learnova-app:ci >/dev/null
docker exec "$network-app" php -r '
    foreach (["upload_max_filesize" => "512M", "post_max_size" => "520M"] as $setting => $expected) {
        if (ini_get($setting) !== $expected) {
            fwrite(STDERR, "$setting must be $expected in the release image.\n");
            exit(1);
        }
    }
'
docker exec "$network-app" php -r 'if (ini_get("opcache.validate_timestamps") !== "0") { fwrite(STDERR, "opcache.validate_timestamps must be 0 in the release image.\n"); exit(1); }'
docker run -d --name "$network-web" --network "$network" --network-alias web \
    -p 127.0.0.1::80 learnova-web:ci >/dev/null
port=$(docker port "$network-web" 80/tcp | cut -d: -f2)
curl --fail --silent --show-error --retry 20 --retry-delay 2 --retry-all-errors "http://127.0.0.1:$port/up" --output /dev/null

asset=$(docker exec "$network-app" php -r 'echo json_decode(file_get_contents("public/build/manifest.json"), true, flags: JSON_THROW_ON_ERROR)["resources/css/app.css"]["file"];')
curl --fail "http://127.0.0.1:$port/build/$asset" --output /dev/null

test_dir="$PWD/tests/api"
if command -v cygpath >/dev/null; then test_dir=$(cygpath -m "$test_dir"); fi
docker run --rm --network "$network" --mount "type=bind,src=$test_dir,dst=/etc/newman,readonly" postman/newman:6-alpine \
    run Learnova.postman_collection.json --env-var baseUrl=http://web
docker run --rm --network "$network" --mount "type=bind,src=$test_dir,dst=/scripts,readonly" grafana/k6:0.54.0 \
    run -e BASE_URL=http://web /scripts/load.js
