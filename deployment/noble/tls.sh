#!/bin/bash
# Use a separately authenticated copy. Private keys stay on the approved host.
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
name=$2
[[ $name =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$ && $name != *.invalid ]]
verify_chain() {
    local leaf=$1 intermediates=$2 key=$3
    openssl x509 -in "$leaf" -noout -checkend 86400
    openssl x509 -in "$leaf" -noout -ext subjectAltName |
        tr ',' '\n' | sed 's/^[[:space:]]*//' | grep -Fx "DNS:$name" >/dev/null
    openssl verify -purpose sslserver -verify_hostname "$name" -untrusted "$intermediates" "$leaf"
    local actual expected
    actual=$(openssl x509 -in "$leaf" -noout -pubkey)
    expected=$(openssl pkey -in "$key" -pubout)
    [[ $actual == "$expected" ]]
}
case $1 in
check) verify_chain "$3" "$4" "$5"; exit ;;
request|install) ;;
*) exit 64 ;;
esac
[[ $EUID == 0 && $(timedatectl show -p NTPSynchronized --value) == yes ]]
# Configure the approved endpoint protection unit before signing.
agent='REPLACE_WITH_APPROVED_UNIT'
[[ $agent =~ ^[a-zA-Z0-9_@.-]+\.service$ ]] || exit 78
systemctl is-active --quiet -- "$agent"
cd /etc/example-monitor
[[ $(pwd -P) == /etc/example-monitor && $(stat -c '%u:%g:%a' .) == 0:0:700 ]]
if [[ $1 == request ]]; then
    mkdir -m 0700 tls
    openssl req -new -newkey rsa:3072 -nodes -keyout tls/key.pem -out tls/request.csr \
        -subj "/CN=$name" -addext "subjectAltName=DNS:$name"
    openssl req -in tls/request.csr -noout -verify
else
    [[ ! -L tls && ! -L tls/key.pem && $(stat -c '%u:%g:%a' tls/key.pem) == 0:0:600 ]]
    cd tls
    [[ ! -e fullchain.pem && ! -L fullchain.pem ]]
    for part in leaf.pem intermediates.pem; do
        [[ -f $part && ! -L $part && $(stat -c '%u:%g:%a' "$part") == 0:0:600 ]]
        if grep -q 'PRIVATE KEY' "$part"; then exit 1; fi
    done
    verify_chain leaf.pem intermediates.pem key.pem
    set -C
    { openssl x509 -in leaf.pem; cat intermediates.pem; } > fullchain.pem
fi
