#!/usr/bin/env bash
# Run the e2e suite against a fresh Municipio multisite (docker-compose.yml).
#
#   environment/test-clean.sh                 build, start, test, tear down
#   environment/test-clean.sh --keep          leave the environment running afterwards
#   environment/test-clean.sh --no-build      reuse the existing image
#   environment/test-clean.sh -- --filter=x   pass the rest to Pest
#
# Needs ACF_PRO_KEY to build the image. If it isn't set, the key is read from
# Composer's auth.json (http-basic for connect.advancedcustomfields.com).
set -euo pipefail

environment_dir="$(cd "$(dirname "$0")" && pwd)"
cd "$environment_dir/.."

compose() {
    docker compose -f "$environment_dir/docker-compose.yml" "$@"
}

# --- Options -----------------------------------------------------------------

keep=false
build=--build
while [ "$#" -gt 0 ]; do
    case "$1" in
        --keep) keep=true ;;
        --no-build) build= ;;
        --) shift; break ;;
        *) break ;;
    esac
    shift
done

if [ -n "$build" ] && [ -z "${ACF_PRO_KEY:-}" ]; then
    ACF_PRO_KEY="$(composer config --global --auth http-basic.connect.advancedcustomfields.com.username 2>/dev/null || true)"
    if [ -z "$ACF_PRO_KEY" ]; then
        echo "ACF_PRO_KEY is not set and no ACF key was found in Composer's auth.json." >&2
        exit 1
    fi
    export ACF_PRO_KEY
fi

port="${E2E_PORT:-9090}"

# --- Environment -------------------------------------------------------------

cleanup() {
    if [ "$keep" = true ]; then
        echo "Environment left running at http://localhost:${port} (stop with: composer env:down)"
    else
        compose down -v --remove-orphans
    fi
}
trap cleanup EXIT

# Start from scratch even if a previous run was kept.
compose down -v --remove-orphans >/dev/null 2>&1 || true
compose up -d $build --wait --wait-timeout 300

# Seed every site in the network.
for url in $(compose exec -T municipio wp site list --field=url --allow-root); do
    compose exec -T municipio wp eval-file - --url="$url" --allow-root < "$environment_dir/seed.php"
done

# --- Tests -------------------------------------------------------------------

E2E_BASE_URL="http://localhost:${port}" \
E2E_SUBSITE_PATH=/subsite/ \
E2E_FIXTURES_DIR=/e2e-fixtures \
E2E_MAIL_CATCHER=1 \
E2E_ADMIN_USER="${E2E_ADMIN_USER:-superadmin}" \
E2E_ADMIN_PASSWORD="${E2E_ADMIN_PASSWORD:-superadmin}" \
    vendor/bin/pest "$@"
