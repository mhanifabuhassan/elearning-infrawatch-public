#!/usr/bin/env bash
# Trusted amd64 Linux CI only, with a clean Phase 2B production build.
set -euo pipefail
cd "$(dirname "$0")"
[[ $(uname -sm) == "Linux x86_64" && ! -e ../../.env && -f ../../public/build/manifest.json ]]
export COMPOSE_DISABLE_ENV_FILE=1
unset COMPOSE_PROFILES
dc() { docker compose -p infrawatch-mock -f compose.yaml "$@"; }
dc config -q
command -v trivy
trivy fs --scanners vuln --severity HIGH,CRITICAL --exit-code 1 ../../composer.lock
trivy fs --scanners vuln --severity HIGH,CRITICAL --exit-code 1 ../../package-lock.json
dc pull db nginx
dc build --pull app
for image in infrawatch-mock-app $(awk '/^  prometheus:/{exit} /^    image:/{print $2}' compose.yaml); do
    trivy image --image-src docker --scanners vuln --severity HIGH,CRITICAL --exit-code 1 "$image"
done
opts=(--pull never --rm --read-only --network none --cap-drop ALL --security-opt no-new-privileges)
docker run "${opts[@]}" -v "$PWD/../../vendor:/srv/app/vendor:ro" infrawatch-mock-app php -r 'require "vendor/autoload.php";'
nginx=$(awk '/^    image: nginx:/{print $2}' compose.yaml)
docker run "${opts[@]}" --tmpfs /tmp:mode=1777 --user 10001:33 --entrypoint nginx \
    -v "$PWD/nginx.conf:/etc/nginx/nginx.conf:ro" "$nginx" -t
docker image inspect -f '{{.Id}}' infrawatch-mock-app
