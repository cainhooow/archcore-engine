#!/bin/bash
# Laboratório do conector Google (MUNDO-30 · R8): corridas reais no MariaDB e rodadas por chave.
# Uso: LAB=mm-id-r8 bash run-identity-race.sh   (containers ${LAB}-web e ${LAB}-db, com WordPress + account-manager; nunca produção)
# Entradas: o WordPress do laboratório precisa de MM_IDENTITY_KEY no wp-config para as rodadas "key" e "otherkey".
set -u; LAB=${LAB:-mm-id-r8}; D=$(cd "$(dirname "$0")" && pwd); W=/var/www/html/mmr8-tests; rc=0
case "$LAB" in mm-id-r8*|mm-amg*) ;; *) echo "recusado: só laboratório (mm-id-r8* ou mm-amg*)"; exit 2;; esac
dbq() { docker exec "${LAB}-db" sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" wp -N -e "$0"' "$1"; }
docker exec -u root "${LAB}-web" mkdir -p "$W" >/dev/null
for f in identity-wp.php race.php; do docker cp "$D/$f" "${LAB}-web:$W/$f"; done
docker exec -u root "${LAB}-web" chown -R www-data:www-data "$W" >/dev/null
run() { docker exec -u www-data "${LAB}-web" bash -c "$1"; }
# Cada rodada reescreve a chave no wp-config do laboratório (argumento vazio = sem chave).
setkey() { docker exec -u root "${LAB}-web" sed -i "s/define('MM_IDENTITY_KEY','[^']*');//g" /var/www/html/wp-config.php; [ -z "$1" ] || docker exec -u root "${LAB}-web" sed -i "0,/<?php/s//<?php define('MM_IDENTITY_KEY','$1');/" /var/www/html/wp-config.php; }
K1=lab-key-0123456789abcdef0123456789abcdef; K2=lab-key-fedcba9876543210fedcba9876543210
setkey "$K1"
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
# 2b) Remoção concorrente dos dois únicos métodos de entrada: exatamente um sai, um fica (trava no MariaDB real)
for round in 1 2 3; do
  read -r acc row fid <<<"$(run "php $W/race.php mkacct 0 0")"
  T=$(( $(date +%s) + 4 ))
  out=$(run "for i in 1 2 3 4 5 6 7 8; do php $W/race.php drop \$i $T $acc $row $fid & done; wait")
  rem=$(echo "$out" | grep -c '^removed$'); left=$(run "php $W/race.php methods 0 0 $acc")
  echo "corrida de remoção $round: $rem removido(s), $left método(s) restante(s)"; [ "$rem" = 1 ] && [ "$left" = 1 ] || { echo "FAIL remoção concorrente: $(echo "$out" | head -3 | tr '\n' ' ')"; rc=1; }
done
# 3) Rodadas por chave: cada uma em processo novo e reprovando o conjunto se falhar
for m in key samekey nokey otherkey; do
  case $m in key|samekey) setkey "$K1";; nokey) setkey "";; otherkey) setkey "$K2";; esac
  out=$(run "MMR8_MODE=$m php $W/identity-wp.php"); r=$?; echo "$out" | grep '^FAIL'; echo "$out" | tail -1; [ $r = 0 ] || rc=1
done
setkey "$K1"
exit $rc
