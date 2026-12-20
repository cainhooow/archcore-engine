#!/bin/bash
# Suíte do conector no laboratório (LAB=mm-id229 por padrão): prepara usuários sintéticos, migra/promove e roda HTTP (lab.py), Google, checkout e passkey.
# Pré-requisitos: contêiner ${LAB}-web com WooCommerce + modal-api + account-manager (com vendor/ e classmap atual), ops em /tmp/ops.php, fake-idp em 127.0.0.1:8099 (php -S), guard liberando só 127.0.0.1.
set -uo pipefail; LAB=${LAB:-mm-id229}; export LAB; D=$(cd "$(dirname "$0")" && pwd); o() { docker exec -u www-data "${LAB}-web" php /tmp/ops.php "$@" >/dev/null; }
rc=0
url() { sed -n 's/^LAB_URL=.*\/\///p' "/tmp/$LAB.env"; }
prep() { local a; for a in setup "google off" "home http://$(url)" "mode off" rmuser wipe "mode shadow" migrate promote "mode enforce" reset; do o $a || { echo "FAIL preparação: $a"; return 1; }; done; }
# Uma suíte só vale com código de saída zero E resumo sem falhas.
suite() { local name=$1 out r; shift; prep || { rc=1; return; }; out=$("$@" 2>&1); r=$?; echo "$out" | grep -a '^FAIL' ; echo "$out" | tail -n 2
  if [ $r != 0 ] || ! echo "$out" | grep -aqE '^OK [1-9][0-9]* verificações|^[1-9][0-9]* verificações, 0 falhas'; then echo "FAIL suíte $name (rc=$r) sem resumo aprovado"; rc=1; fi; }
suite http python3 "$D/lab.py"
suite google python3 "$D/lab-google.py"
suite checkout python3 "$D/lab-checkout.py"
suite passkey node "$D/lab-passkey.cjs"
exit $rc
