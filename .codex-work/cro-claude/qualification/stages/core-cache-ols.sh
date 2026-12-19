#!/bin/bash
# Estágio: invalidação de cache do Core em OpenLiteSpeed + LiteSpeed Cache 7.9.4 reais (MUNDO-234). Troca de release com CSS/JS agregados, expurgo perdido, falha permanente e contingência.
source "$(dirname "$0")/../lib.sh"; set -u
N=$QUALIFY_NS-ols; D=$(cd "$(dirname "$0")/../ols-lab" && pwd); WPHAR=${WPCLI_PHAR:-$QUALIFY_ROOT/helpers/wp-cli.phar}
export LAB_NAME=$N WPCLI_PHAR=$WPHAR CORE_TREE=$P/archgti-mundom-core
trap 'LAB_NAME=$N bash "$D/ols-lab.sh" down >/dev/null 2>&1' EXIT
[ -f "$WPHAR" ] || { echo "FAIL wp-cli.phar ausente: $WPHAR"; exit 1; }
sha256sum -c <(echo "$(cat "$D/litespeed-cache.7.9.4.sha256")  $D/litespeed-cache.7.9.4.zip") >/dev/null || { echo "FAIL zip do LiteSpeed Cache fora do hash fixado"; exit 1; }
bash "$D/ols-lab.sh" up >/dev/null 2>&1 || { echo "FAIL laboratório OpenLiteSpeed não subiu"; exit 1; }
python3 "$D/ols-e2e.py"
