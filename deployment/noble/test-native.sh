#!/bin/bash
# Execute only the gate and smoke functions with local fixtures, never the installer.
set -euo pipefail
script=$(dirname "$0")/native.sh
gate=$(sed -n '/^mode=/,/^phase2b()/p' "$script")
smoke=$(sed -n '/^verify() {/,/^}/p' "$script")
fixture() {
    set -euo pipefail
    action=configure id=test deploy=. ticket=T123
    systemctl() { [[ $1 == is-active ]]; }
    timedatectl() { echo "$sync"; }
    stat() { if [[ $3 == */infrawatch ]]; then echo 0:0:700; else echo 0:0:600; fi; }
    sha256sum() { echo manifest; }
    date() { echo 1800000000; }
    eval "$gate"
}
# Use an existing fixture as a read-only stand-in for the approval record.
gate=${gate//\/etc\/infrawatch\/upgraded-\$id.approval/\$record}
gate=${gate//< \"\$approval\"/<<< \"\$fields\"}
record=$script
sync=yes fields='T123 1900000000 hash manifest'
fixture a b cleared-upgraded-noble T123
reject() {
    set +e
    (fixture a b cleared-upgraded-noble T123)
    result=$?
    set -e
    [[ $result != 0 ]]
}
sync=no reject
fields='T123 1700000000 hash manifest' reject
fields='T124 1900000000 hash manifest' reject
fields='T123 1900000000 hash mismatch' reject
record=missing reject
eval "$smoke"
release=/test base=/test units=() host=private.test
readlink() { echo /test; }
nginx() { :; }
php-fpm8.3() { :; }
configs() { :; }
stat() { echo www-data:www-data:660; }
schema_ready() { :; }
ss() { echo 'LISTEN 0 511 127.0.0.1:443'; }
curl() {
    case "${!#}" in
        */build/assets/app-xyz.css|*/build/assets/app-xyz.js) return 0 ;;
        */infrawatch/) echo '302 https://private.test/infrawatch/login' ;;
        *) if [[ $* == *http_code* ]]; then echo 200
           else echo 'Administrator sign in name="_token" /infrawatch/build/assets/app-xyz.css" /infrawatch/build/assets/app-xyz.js"'; fi ;;
    esac
}
verify
echo 'Upgrade gate and smoke fixtures passed'
