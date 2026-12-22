#!/bin/bash
# HTTP real contra o laboratório (mm-id-r8): rotas /?mm-google=start|callback. Sem código do Google: nada sai para a internet
# (o início só monta a URL; o retorno usa error=access_denied). Requer chave K1 no wp-config e WordPress com account-manager.
set -u; LAB=${LAB:-mm-id-r8}; case "$LAB" in mm-id-r8*|mm-amg*) ;; *) echo "recusado"; exit 2;; esac
PORT=${PORT:-18431}; U="${LAB_HTTP:-http://127.0.0.1:$PORT}"; rc=0; J=/tmp/mmr8-http; mkdir -p "$J"; W=/var/www/html/wp-content/plugins/account-manager/connector/tests
ck(){ if [ "$2" = 1 ]; then echo "ok   $1"; else echo "FAIL $1"; rc=1; fi; }
dbq(){ docker exec "${LAB}-db" sh -c 'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" wp -N -e "$0"' "$1"; }
rows(){ dbq "SELECT COUNT(*) FROM wp_options WHERE option_name LIKE 'mm\\_g\\_%'"; }
php_set(){ docker exec -u www-data "${LAB}-web" php -r 'define("WP_USE_THEMES",false); require "/var/www/html/wp-load.php"; update_option("mm_identity_mode","enforce"); require_once "/var/www/html/wp-content/plugins/account-manager/engine/vendor/autoload.php"; foreach (["Account","Mfa","External"] as $c) {} require_once "/var/www/html/wp-content/plugins/account-manager/connector/WpdbStore.php"; require_once "/var/www/html/wp-content/plugins/account-manager/connector/Account.php"; require_once "/var/www/html/wp-content/plugins/account-manager/connector/Mfa.php"; require_once "/var/www/html/wp-content/plugins/account-manager/connector/External.php"; require_once "/var/www/html/wp-content/plugins/account-manager/connector/Connector.php"; \MundoMasculino\Identity\Wp\External::save(true, "123456789-labr8.apps.googleusercontent.com", "GOCSPX-synthetic-r8-secret-0001", "http"); echo "config ", \MundoMasculino\Identity\Wp\External::secretState(), " enabled=", (\MundoMasculino\Identity\Wp\External::enabled() ? "yes" : "no"), "\n";' 2>&1 | tail -1; }
echo "== preparação: modo enforce + Google configurado (sintético)"; php_set
B0=$(rows)
# S2: prefetch/prerender negados antes de qualquer efeito
c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Sec-Purpose: prefetch;prerender' "$U/?mm-google=start"); ck "Sec-Purpose prefetch/prerender -> 403 ($c)" $([ "$c" = 403 ] && echo 1 || echo 0)
c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Purpose: prefetch' "$U/?mm-google=start"); ck "Purpose: prefetch -> 403 ($c)" $([ "$c" = 403 ] && echo 1 || echo 0)
ck "speculative negado não cria estado" $([ "$(rows)" = "$B0" ] && echo 1 || echo 0)
# início só por POST da própria loja: o link GET não redireciona nem cria estado
curl -s -D $J/get.h -o /dev/null "$U/?mm-google=start"; ck "GET não inicia o fluxo" $(grep -qi accounts.google.com $J/get.h && echo 0 || echo 1)
ck "GET recusado não cria estado" $([ "$(rows)" = "$B0" ] && echo 1 || echo 0)
start(){ curl -s -X POST -H "Origin: $U" -d purpose=login -o /dev/null "$@"; }
# início normal: 302, cookie por estado, no-store, sem referrer
start -D $J/start.h "$U/?mm-google=start&redirect_to=https://evil.example.test/x"
loc=$(grep -i '^location:' $J/start.h | tr -d '\r'); ck "início redireciona para o Google (host fixo)" $(echo "$loc" | grep -q 'accounts.google.com' && echo 1 || echo 0)
ck "início: Cache-Control no-store" $(grep -qi '^cache-control:.*no-store' $J/start.h && echo 1 || echo 0)
ck "início: Referrer-Policy no-referrer" $(grep -qi '^referrer-policy: no-referrer' $J/start.h && echo 1 || echo 0)
ST=$(echo "$loc" | sed -n 's/.*[?&]state=\([a-f0-9]*\).*/\1/p'); CK=$(grep -i '^set-cookie: mm_g_' $J/start.h | sed 's/^[^:]*: //; s/;.*//' | tr -d '\r')
ck "estado do Google tem 64 hex" $([ ${#ST} = 64 ] && echo 1 || echo 0)
ck "destino externo do redirect_to não entra no estado" $(dbq "SELECT option_value FROM wp_options WHERE option_name = 'mm_g_$(printf %s "$ST" | sha256sum | cut -d' ' -f1)'" | grep -q '"to":""' && echo 1 || echo 0)
# S3: estado mal formado não consome nem "corrige"
for bad in "$(echo $ST | tr a-f A-F)" "${ST:0:63}" "${ST}0" "${ST}%0A" "%20${ST}" "${ST}%0D%0A"; do
  c=$(curl -s -o /dev/null -w '%{http_code}' -b "${CK%%=*}=$bad" "$U/?mm-google=callback&state=$bad&error=access_denied"); ck "estado malformado recusado (${#bad} chars)" $([ "$c" = 302 ] && echo 1 || echo 0)
done
ck "estados malformados não removeram o estado válido" $(dbq "SELECT COUNT(*) FROM wp_options WHERE option_name = 'mm_g_$(printf %s "$ST" | sha256sum | cut -d' ' -f1)'" | grep -qx 1 && echo 1 || echo 0)
# S3: sem cookie do navegador ou com outro cookie: não consome
curl -s -o /dev/null -D $J/nock.h "$U/?mm-google=callback&state=$ST&error=access_denied"; loc=$(grep -i '^location:' $J/nock.h | tr -d '\r')
ck "sem cookie: falha e estado preservado" $(echo "$loc" | grep -q 'mm-g=fail' && dbq "SELECT COUNT(*) FROM wp_options WHERE option_name = 'mm_g_$(printf %s "$ST" | sha256sum | cut -d' ' -f1)'" | grep -qx 1 && echo 1 || echo 0)
OTHER=$(printf 'f%.0s' $(seq 64)); curl -s -o /dev/null -D $J/mis.h -b "${CK%%=*}=$OTHER" "$U/?mm-google=callback&state=$ST&error=access_denied"; loc=$(grep -i '^location:' $J/mis.h | tr -d '\r')
ck "cookie de outro estado: falha e estado preservado" $(echo "$loc" | grep -q 'mm-g=fail' && echo 1 || echo 0)
# uso único: com o cookie certo, cancelamento consome; repetição falha
curl -s -o /dev/null -D $J/ok.h -b "$CK" "$U/?mm-google=callback&state=$ST&error=access_denied"; loc=$(grep -i '^location:' $J/ok.h | tr -d '\r')
ck "retorno com cookie certo: cancelamento (sem vínculo)" $(echo "$loc" | grep -q 'mm-g=cancel' && echo 1 || echo 0)
curl -s -o /dev/null -D $J/rep.h -b "$CK" "$U/?mm-google=callback&state=$ST&error=access_denied"; loc=$(grep -i '^location:' $J/rep.h | tr -d '\r')
ck "repetição do mesmo retorno é recusada (uso único)" $(echo "$loc" | grep -q 'mm-g=fail' && echo 1 || echo 0)
ck "estado consumido não sobra no banco" $(dbq "SELECT COUNT(*) FROM wp_options WHERE option_name = 'mm_g_$(printf %s "$ST" | sha256sum | cut -d' ' -f1)'" | grep -qx 0 && echo 1 || echo 0)
# multi-aba: dois inícios geram cookies independentes; o segundo não quebra o primeiro
start -D $J/a.h "$U/?mm-google=start"; start -D $J/b.h "$U/?mm-google=start"
SA=$(grep -i 'location:' $J/a.h | sed -n 's/.*state=\([a-f0-9]*\).*/\1/p'); CA=$(grep -i '^set-cookie: mm_g_' $J/a.h | sed 's/^[^:]*: //; s/;.*//' | tr -d '\r')
SB=$(grep -i 'location:' $J/b.h | sed -n 's/.*state=\([a-f0-9]*\).*/\1/p'); CB=$(grep -i '^set-cookie: mm_g_' $J/b.h | sed 's/^[^:]*: //; s/;.*//' | tr -d '\r')
ck "duas abas: cookies diferentes" $([ "$CA" != "$CB" ] && echo 1 || echo 0)
curl -s -o /dev/null -D $J/ta.h -b "$CA" "$U/?mm-google=callback&state=$SA&error=access_denied"; ck "a primeira aba ainda conclui depois do segundo início" $(grep -i location: $J/ta.h | grep -q 'mm-g=cancel' && echo 1 || echo 0)
# retorno em paralelo com o mesmo cookie: uma só consome
start -D $J/c.h "$U/?mm-google=start"; SC=$(grep -i 'location:' $J/c.h | sed -n 's/.*state=\([a-f0-9]*\).*/\1/p'); CC=$(grep -i '^set-cookie: mm_g_' $J/c.h | sed 's/^[^:]*: //; s/;.*//' | tr -d '\r')
for i in 1 2 3 4 5 6; do curl -s -o /dev/null -w '%{redirect_url}\n' -b "$CC" "$U/?mm-google=callback&state=$SC&error=access_denied" >> $J/par.txt & done; wait
ck "retornos paralelos: exatamente um consome (cancel), os demais falham" $([ "$(grep -c 'mm-g=cancel' $J/par.txt)" = 1 ] && [ "$(grep -c 'mm-g=fail' $J/par.txt)" = 5 ] && echo 1 || echo 0); rm -f $J/par.txt
# S2 headers em falha também
ck "falha de identidade também sem cache" $(curl -s -D - -o /dev/null "$U/?mm-google=callback&state=bad" | grep -qi '^cache-control:.*no-store' && echo 1 || echo 0)
# modo desligado: as rotas nem são registradas (nenhum OAuth, nenhum estado, nenhum redirecionamento ao Google)
echo "== desligado"; docker exec -u www-data "${LAB}-web" php -r 'define("WP_USE_THEMES",false); require "/var/www/html/wp-load.php"; update_option("mm_identity_mode","off");' >/dev/null 2>&1
B1=$(rows); curl -s -X POST -H "Origin: $U" -d purpose=login -D $J/off.h -o /dev/null "$U/?mm-google=start"; ck "modo off: início não redireciona ao Google" $(grep -qi 'accounts.google.com' $J/off.h && echo 0 || echo 1)
ck "modo off: nenhum estado criado" $([ "$(rows)" = "$B1" ] && echo 1 || echo 0)
docker exec -u www-data "${LAB}-web" php -r 'define("WP_USE_THEMES",false); require "/var/www/html/wp-load.php"; update_option("mm_identity_mode","off");' >/dev/null 2>&1
exit $rc
