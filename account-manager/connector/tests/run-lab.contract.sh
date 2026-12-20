#!/bin/bash
# Regressão (QA2): o run-lab precisa reprovar quando as suítes falham em silêncio. Não usa Docker real.
set -u; D=$(cd "$(dirname "$0")" && pwd); t=$(mktemp -d); trap 'rm -rf "$t"' EXIT; LAB=contract-$$; printf 'LAB_URL=http://localhost\n' >"/tmp/$LAB.env"
for c in docker python3 node; do printf '#!/bin/sh\nexit %s\n' "$([ $c = docker ] && echo 0 || echo 1)" >"$t/$c"; chmod +x "$t/$c"; done
PATH="$t:$PATH" LAB=$LAB bash "$D/run-lab.sh" >"$t/out" 2>&1; a=$?
for c in python3 node; do printf '#!/bin/sh\nexit 0\n' >"$t/$c"; done   # saída zero e nenhum resumo
PATH="$t:$PATH" LAB=$LAB bash "$D/run-lab.sh" >"$t/out2" 2>&1; b=$?; rm -f "/tmp/$LAB.env"
[ $a != 0 ] && [ $b != 0 ] && { echo "run-lab: 2/2 checks passed"; exit 0; }; echo "FAIL run-lab aceita suíte quebrada (rc=$a silenciosa=$b)"; exit 1
