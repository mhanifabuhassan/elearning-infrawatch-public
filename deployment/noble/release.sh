#!/bin/bash
# Run in separate controlled build, signing and verification jobs.
set -euo pipefail
umask 077
case ${1:-} in
build)
    [[ $(uname -sm) == 'Linux x86_64' ]]
    [[ $EUID != 0 && $(git rev-parse HEAD) == "${2:?approved commit}" ]]
    git diff --exit-code HEAD --
    changes=$(git status --porcelain --untracked-files=all -- . ':!deployment/noble/guard.py' ':!deployment/noble/runtime.plan' ':!deployment/noble/release.sh')
    [[ -z $changes && ! -e .env && ! -e vendor && ! -e node_modules && ! -e public/build ]]
    [[ $(node -p 'process.versions.node.split(".")[0]') == 24 ]]
    php -r 'exit(PHP_MAJOR_VERSION===8 && PHP_MINOR_VERSION===3 ? 0 : 1);'
    composer --version
    node -v
    npm -v
    out=$(realpath -m "${3:?fresh output path}")
    [[ $out != "$PWD"/* ]]
    mkdir -m 0700 "$out"
    composer install --no-dev --prefer-dist --classmap-authoritative --no-interaction
    composer check-platform-reqs --no-dev
    npm ci
    npm run build
    git diff --exit-code HEAD -- composer.lock package-lock.json
    python3 -B deployment/package_app.py . "$out" "$2"
    python3 -B deployment/noble/package.py "$out/laravel-$2.tar.gz" "$out/noble.tar.gz"
    cd "$out"
    sha256sum noble.tar.gz > noble.sha256 ;;
sign|verify)
    [[ $2 =~ ^[0-9A-F]{40}$ ]]
    if [[ $1 == sign ]]; then
        [[ $EUID != 0 && ! -e noble.sha256.sig ]]
        [[ $(cat noble.sha256) == "$(sha256sum noble.tar.gz)" ]]
        gpg --local-user "$2!" --detach-sign --output noble.sha256.sig noble.sha256
    else
        [[ $3 == /* && -f $3 ]]
        gpgv --keyring "$3" --status-fd 1 noble.sha256.sig noble.sha256 |
            awk -v key="$2" '$1=="[GNUPG:]" && $2=="VALIDSIG" && $3==key {valid++} END{exit valid!=1}'
        [[ $(cat noble.sha256) == "$(sha256sum noble.tar.gz)" ]]
        echo 'Signer and bundle digest verified'
    fi ;;
*) exit 64 ;;
esac
