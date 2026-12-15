#!/usr/bin/env bash
# Learnova production deploy.
# Usage: sudo /opt/learnova/deploy.sh <40-char git commit SHA>
# Runs on the EC2 host only (manually or via the Learnova-Deploy SSM document).
set -euo pipefail

APP_DIR=/opt/learnova
RELEASE_ENV="$APP_DIR/release.env"
COMPOSE=(docker compose --project-name learnova --project-directory "$APP_DIR"
         --env-file "$RELEASE_ENV" --file "$APP_DIR/docker-compose.prod.yml")
if [[ -f "$APP_DIR/docker-compose.https.yml" ]]; then
    COMPOSE+=(--file "$APP_DIR/docker-compose.https.yml")
fi

new_tag="${1:?Usage: deploy.sh <image-tag>}"
if [[ ! "$new_tag" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Image tag must be a 40-character commit SHA." >&2
    exit 2
fi

exec 9>"$APP_DIR/deploy.lock"
if ! flock -n 9; then
    echo "Another deployment is already running." >&2
    exit 3
fi

# shellcheck source=/dev/null
source "$RELEASE_ENV"
export COMPOSE_PROFILES="${COMPOSE_PROFILES:-}"
previous_tag="${IMAGE_TAG:-}"
health_url="${HEALTH_URL:-http://127.0.0.1/up}"

log() { echo "$(date -u +%FT%TZ) $*" | tee -a "$APP_DIR/releases.log"; }
set_tag() { sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$1/" "$RELEASE_ENV"; }
healthy() {
    for _ in $(seq 1 30); do
        if curl --silent --fail --max-time 5 --output /dev/null "$health_url"; then
            return 0
        fi
        sleep 4
    done
    return 1
}

log "START $new_tag (current: ${previous_tag:-none})"

aws ecr get-login-password --region "$AWS_REGION" \
    | docker login --username AWS --password-stdin "$ECR_REGISTRY"

export IMAGE_TAG="$new_tag"
"${COMPOSE[@]}" pull app web

if [[ "$COMPOSE_PROFILES" == *local-db* ]]; then
    "${COMPOSE[@]}" up -d --wait db
fi

"${COMPOSE[@]}" run --rm --no-deps app bash -c \
    'mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public storage/app/private \
     && chown -R www-data:www-data storage'

if [[ -n "$previous_tag" && -x "$APP_DIR/backup-db.sh" ]]; then
    "$APP_DIR/backup-db.sh" "pre-${new_tag:0:12}"
fi

if ! "${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force --no-interaction; then
    log "FAILED migrate $new_tag — running containers untouched (${previous_tag:-none})"
    exit 1
fi

set_tag "$new_tag"
"${COMPOSE[@]}" up -d app web
"${COMPOSE[@]}" exec -T -u www-data app php artisan optimize || log "WARN optimize failed for $new_tag"

if healthy; then
    log "OK $new_tag (previous: ${previous_tag:-none})"
    docker image prune --all --force --filter "until=168h" > /dev/null || true
    exit 0
fi

log "UNHEALTHY $new_tag"
if [[ -n "$previous_tag" ]]; then
    set_tag "$previous_tag"
    export IMAGE_TAG="$previous_tag"
    "${COMPOSE[@]}" up -d app web
    "${COMPOSE[@]}" exec -T -u www-data app php artisan optimize || true
    if healthy; then
        log "ROLLED BACK to $previous_tag"
    else
        log "ROLLBACK UNHEALTHY — manual intervention required"
    fi
fi
exit 1
