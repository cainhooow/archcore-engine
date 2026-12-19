#!/bin/bash
# Estágio: contratos e cache do Core em laboratório WordPress isolado (namespace da execução). Sem rede, sem dados reais.
source "$(dirname "$0")/../lib.sh"; set -u
N=$QUALIFY_NS-cc; W=$N-web; WPHAR=${WPCLI_PHAR:-$QUALIFY_ROOT/helpers/wp-cli.phar}; [ -f "$WPHAR" ] || { echo "FAIL wp-cli.phar ausente: $WPHAR"; exit 1; }
CORE=$P/archgti-mundom-core; fail=0
for t in layout collections seasonal; do ( cd "$CORE" && php tests/$t.php 2>&1 ) | tail -3; [ "${PIPESTATUS[0]}" = 0 ] || { echo "FAIL core-standalone $t"; fail=1; }; done
export LAB_NAME=$N LAB_OWNER=$LAB_OWNER LAB_ENV_FILE=/tmp/$N.env AP2_EXTRA_PLUGINS="modal-api account-manager archgti-product-catalog-ui archgti-cart-checkout-ui"
trap 'LAB_NAME=$N bash "$LAB" down >/dev/null 2>&1' EXIT
bash "$LAB" up >/dev/null 2>&1 || { echo "FAIL laboratório não subiu"; exit 1; }
docker cp "$WPHAR" $W:/tmp/wp-cli.phar; docker cp "$Q/fixtures/transition.php" $W:/tmp/transition.php
wp() { docker exec -u www-data $W php /tmp/wp-cli.phar "$@"; }
# os testes de contrato só rodam com o site em 127.0.0.1 (trava contra execução em ambiente real)
wp option update home http://127.0.0.1 >/dev/null; wp option update siteurl http://127.0.0.1 >/dev/null
addons=(modal-api account-manager archgti-product-catalog-ui archgti-cart-checkout-ui); panel=(archgti-reviews archgti-wishlist)
step() { local name=$1; shift; if out=$("$@" 2>&1); then echo "PASS $name"; else echo "FAIL $name"; echo "$out" | grep -m4 -E "Fatal|Uncaught|rror:" | cut -c1-300; fail=1; fi; }
contracts() { local label=${2:-$1}; out=$(wp eval-file wp-content/plugins/archgti-mundom-core/tests/contracts.php "$1" 2>&1); n=$(echo "$out" | sed -n 's/.*"passed": \([0-9]*\).*/\1/p' | tail -1); [ "${n:-0}" -ge 59 ] && echo "OK $n contratos ($label)" || { echo "FAIL contratos $label"; echo "$out" | grep -m4 -E "Fatal|Uncaught|rror:" | cut -c1-300; fail=1; }; }
wp plugin activate "${addons[@]}" >/dev/null 2>&1; contracts expanded
step "transição: semear" wp eval-file /tmp/transition.php seed; wp plugin deactivate "${addons[@]}" >/dev/null 2>&1; step "transição: reduzir" wp eval-file /tmp/transition.php shrink
contracts panel reduzido; wp plugin activate "${addons[@]}" >/dev/null 2>&1; step "transição: crescer" wp eval-file /tmp/transition.php grow; step "transição: verificar" wp eval-file /tmp/transition.php verify
wp plugin deactivate "${panel[@]}" >/dev/null 2>&1; contracts legacy; wp plugin activate "${panel[@]}" >/dev/null 2>&1; contracts expanded retorno
out=$(wp eval-file wp-content/plugins/archgti-mundom-core/tests/cache-release-noprovider.php 2>&1); n=$(echo "$out" | sed -n 's/.*"passed": \([0-9]*\).*/\1/p' | tail -1); [ "${n:-0}" -ge 2 ] && echo "OK $n cache sem provedor" || { echo "FAIL cache sem provedor"; echo "$out" | grep -m4 -E "Fatal|Uncaught|rror:" | cut -c1-300; fail=1; }
out=$(wp eval-file wp-content/plugins/archgti-mundom-core/tests/cache-scope.php 2>&1); n=$(echo "$out" | sed -n 's/.*"passed": \([0-9]*\).*/\1/p' | tail -1); [ "${n:-0}" -ge 33 ] && echo "OK $n cache-scope" || { echo "FAIL cache-scope"; echo "$out" | tail -6; fail=1; }
exit $fail
