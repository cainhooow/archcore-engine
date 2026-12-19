#!/bin/bash
# Suíte do conector no laboratório (LAB=mm-id229 por padrão): prepara usuários sintéticos, migra/promove e roda HTTP (lab.py), Google, checkout e passkey.
# Pré-requisitos: contêiner ${LAB}-web com WooCommerce + modal-api + account-manager (com vendor/ e classmap atual), ops em /tmp/ops.php, fake-idp em 127.0.0.1:8099 (php -S), guard liberando só 127.0.0.1.
set -u; LAB=${LAB:-mm-id229}; export LAB; D=$(cd "$(dirname "$0")" && pwd); o() { docker exec -u www-data "${LAB}-web" php /tmp/ops.php "$@" >/dev/null; }
rc=0
prep() { o setup; o google off; o home "http://$(grep LAB_URL= /tmp/$LAB.env | sed 's#.*//##')"; o mode off; o rmuser; o wipe; o mode shadow; o migrate; o promote; o mode enforce; o reset; }
prep; python3 "$D/lab.py" | tail -2 || rc=1
prep; python3 "$D/lab-google.py" | tail -1 || rc=1
prep; python3 "$D/lab-checkout.py" | tail -1 || rc=1
prep; node "$D/lab-passkey.cjs" | tail -1 || rc=1
exit $rc
