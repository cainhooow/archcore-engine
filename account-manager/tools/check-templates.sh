#!/bin/sh
# Uso: sh check-templates.sh <pasta wp-content/plugins>. Falha se o WooCommerce subiu a versão de um template copiado.
P=${1:?informe a pasta de plugins}; rc=0
ver() { grep -m1 -oE '@version +[0-9]+(\.[0-9]+)*' "$1" 2>/dev/null | awk '{print $2}'; }
for f in "$P"/account-manager/ui/woocommerce/*.php; do
  n=$(basename "$f"); a=$(ver "$f"); b=$(ver "$P/woocommerce/templates/myaccount/$n")
  if [ -n "$a" ] && [ "$a" = "$b" ]; then echo "PASS $n $a"; else echo "FAIL $n copia=${a:-?} woocommerce=${b:-ausente}"; rc=1; fi
done
exit $rc
