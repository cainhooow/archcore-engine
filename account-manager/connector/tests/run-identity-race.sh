#!/bin/bash
# Laboratório do conector Google (MUNDO-30 · R8): corridas reais no MariaDB e rodadas por chave.
# Uso: LAB=mm-id-r8 bash run-identity-race.sh   (containers ${LAB}-web e ${LAB}-db, com WordPress + account-manager; nunca produção)
# Entradas: o WordPress do laboratório precisa de MM_IDENTITY_KEY no wp-config para as rodadas "key" e "otherkey".
set -u; LAB=${LAB:-mm-id-r8}; D=$(cd "$(dirname "$0")" && pwd); W=/var/www/html/mmr8-tests; rc=0
case "$LAB" in mm-id-r8*) ;; *) echo "recusado: laboratório deve começar por mm-id-r8"; exit 2;; esac
dbq() { docker exec "${LAB}-db" mariadb -uroot -prootpw wp -N -e "$1"; }
docker exec -u root "${LAB}-web" mkdir -p "$W" >/dev/null
for f in identity-wp.php race.php; do docker cp "$D/$f" "${LAB}-web:$W/$f"; done
docker exec -u root "${LAB}-web" chown -R www-data:www-data "$W" >/dev/null
run() { docker exec -u www-data "${LAB}-web" bash -c "$1"; }
# 1) Primeira gravação concorrente do segredo interno e do segredo do Google (chave K1 definida)
dbq "DELETE FROM wp_options WHERE option_name IN ('mm_identity_secret','mm_identity_google','mm_identity_google_check')"
T=$(( $(date +%s) + 5 ))
out=$(run "for i in 1 2 3 4 5 6 7 8; do php $W/race.php secret \$i $T & done; wait")
distinct=$(echo "$out" | sort -u | grep -c . ); lines=$(echo "$out" | grep -c .)
echo "corrida segredo interno: $lines leituras, $distinct valor(es) distinto(s)"; [ "$lines" = 8 ] && [ "$distinct" = 1 ] || { echo "FAIL segredo interno"; rc=1; }
T=$(( $(date +%s) + 5 ))
out=$(run "for i in 1 2 3 4 5 6 7 8; do php $W/race.php save \$i $T & done; wait")
echo "corrida de primeira gravação: $(echo "$out" | grep -c '^saved$') salvas, $(echo "$out" | grep -c ERR) erros"
v=$(run "php $W/race.php verify 0 0")
echo "selo final após corrida: $v"; [ "$v" = ok ] || { echo "FAIL selo ilegível após corrida"; rc=1; }
# 2) Consumo de estado de uso único: 8 concorrentes, exatamente 1 vence; repetição perde
st=$(run "php $W/race.php mkstate 0 0")
T=$(( $(date +%s) + 4 ))
out=$(run "for i in 1 2 3 4 5 6 7 8; do php $W/race.php consume \$i $T $st & done; wait")
won=$(echo "$out" | grep -c '^won$'); echo "consumo concorrente do mesmo estado: $won vencedor(es) de 8"; [ "$won" = 1 ] || { echo "FAIL consumo não é único"; rc=1; }
rep=$(run "php $W/race.php consume 0 0 $st"); [ "$rep" = lost ] || { echo "FAIL repetição aceita"; rc=1; }
# 3) Rodadas por chave (ordem: key -> nokey -> otherkey, com o wp-config trocado entre elas pelo operador do laboratório)
echo "rodada key  : $(run "MMR8_MODE=key php $W/identity-wp.php" | tail -1)"
exit $rc
