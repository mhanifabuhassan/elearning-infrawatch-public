#!/bin/bash
# Isolated disposable certificate fixture. No changes to system trust.
set -euo pipefail
umask 077
script=$(cd "$(dirname "$0")" && pwd)/tls.sh
cd "$(mktemp -d)"
export MSYS2_ARG_CONV_EXCL='*'
openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -days 3 \
    -subj /CN=Fixture -addext basicConstraints=critical,CA:TRUE -keyout ca.key -out ca.pem
openssl req -new -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes \
    -subj /CN=demo.test -keyout test.key -out test.csr
printf 'subjectAltName=DNS:demo.test\nextendedKeyUsage=serverAuth\n' > extensions
openssl x509 -req -in test.csr -CA ca.pem -CAkey ca.key -set_serial 2 -days 2 -extfile extensions -out leaf.pem
export SSL_CERT_FILE=$PWD/ca.pem
bash "$script" check demo.test leaf.pem ca.pem test.key
if bash "$script" check other.test leaf.pem ca.pem test.key; then exit 1; fi
if bash "$script" check demo.test leaf.pem ca.pem ca.key; then exit 1; fi
echo 'TLS checks passed'
