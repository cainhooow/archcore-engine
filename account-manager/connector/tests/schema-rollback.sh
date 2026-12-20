#!/bin/bash
# Persistent-schema rollback of Account Manager (P3): production copy (any prior version) -> release-contract tree (new version); versions are read from CAS_VERSION of each tree (shadow, migrate, promote) -> Migration::rollback -> back to 2.4.2.
# usage: schema-rollback.sh <prod-base account-manager dir (2.4.2)> <release-contract tree dir (2.5.0)>   [needs docker; nothing leaves the host]
set -uo pipefail
OLD=$(cd "$1" && pwd); NEW=$(cd "$2" && pwd); D=$(cd "$(dirname "$0")" && pwd); BASEV=$(grep -m1 -oP "define\('CAS_VERSION', '\K[^']+" "$OLD/custom-account-shortcodes.php"); NEWV=$(grep -m1 -oP "define\('CAS_VERSION', '\K[^']+" "$NEW/custom-account-shortcodes.php"); [ -n "$BASEV" ] && [ -n "$NEWV" ] || { echo 'FAIL versões não encontradas'; exit 2; }; W=$(cd "$D/../../.." && pwd)
work=$(mktemp -d); chmod 755 $work; PW=$(openssl rand -hex 16); fails=0
cleanup() { docker rm -f -v mm-amrb-db mm-amrb-web >/dev/null 2>&1; docker network rm mm-amrb >/dev/null 2>&1; docker run --rm -v "$work":/w mariadb:11.4 rm -rf /w/plugins >/dev/null 2>&1; rm -rf "$work"; }
trap cleanup EXIT
check() { if eval "$2" >/dev/null 2>&1; then echo "PASS $1"; else echo "FAIL $1"; fails=$((fails+1)); fi; }
swap() { docker run --rm -v "$work/plugins":/p -v "$1":/src:ro mariadb:11.4 sh -c 'rm -rf /p/account-manager && mkdir /p/account-manager && cp -a /src/. /p/account-manager/'; docker exec mm-amrb-web chown -R www-data:www-data /var/www/html/wp-content/plugins/account-manager; }
mkdir -p $work/plugins; cp -r $W/modal-api $work/plugins/modal-api
docker network create --internal mm-amrb >/dev/null
docker run -d --name mm-amrb-db --network mm-amrb -e MARIADB_ROOT_PASSWORD=$PW -e MARIADB_DATABASE=wp mariadb:11.4 >/dev/null
docker run -d --name mm-amrb-web --network mm-amrb -e WORDPRESS_DB_HOST=mm-amrb-db -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=$PW -e WORDPRESS_DB_NAME=wp -e WORDPRESS_DEBUG=1 \
  -v $work/plugins:/var/www/html/wp-content/plugins -v $W/woocommerce:/var/www/html/wp-content/plugins/woocommerce:ro wordpress:php8.3-apache >/dev/null
until docker exec mm-amrb-db mariadb -uroot -p$PW -e 'select 1' wp >/dev/null 2>&1 && docker exec mm-amrb-web test -f /var/www/html/wp-config.php; do read -t 2 <> <(:) || true; done
docker run --rm -v "$work/plugins":/p mariadb:11.4 sh -c 'mkdir -p /p/account-manager' ; swap "$OLD"
php_() { docker exec -u www-data mm-amrb-web php -r '$_SERVER["HTTP_HOST"]=$_SERVER["SERVER_NAME"]="localhost"; '"$1"; }
php_ 'define("WP_INSTALLING",true); require "/var/www/html/wp-load.php"; require ABSPATH."wp-admin/includes/upgrade.php"; wp_install("lab","admin","lab@example.invalid",false,"","lab-pass-only"); require_once ABSPATH."wp-admin/includes/plugin.php"; activate_plugin("woocommerce/woocommerce.php"); WC_Install::install();' >/dev/null 2>&1
docker cp $D/lab-ops.php mm-amrb-web:/tmp/ops.php; docker exec mm-amrb-web chmod 644 /tmp/ops.php
op() { docker exec -u www-data mm-amrb-web php -d display_errors=1 /tmp/ops.php "$@" 2>&1; }
sql() { docker exec -i -e MYSQL_PWD=$PW mm-amrb-db mariadb -uroot -N -e "$1" "${2:-wp}"; }
op setup | grep -q "account-manager/custom-account-shortcodes.php ok" ; check "2.4.2 (produção) ativo com usuários sintéticos" '[ "$(php_ "require \"/var/www/html/wp-load.php\"; echo CAS_VERSION;" | tail -1)" = "$BASEV" ]'
fp() { sql "SELECT MD5(GROUP_CONCAT(CONCAT_WS('|',ID,user_login,user_pass,user_email) ORDER BY ID)) FROM wp_users; " ; }
tabs() { sql "SHOW TABLES" | sort; }
login() { php_ "require \"/var/www/html/wp-load.php\"; \$u=wp_authenticate('$1','$2'); echo is_wp_error(\$u)?'ERR':'OK';" | tail -1; }
sql "SELECT 1" >/dev/null; docker exec -e MYSQL_PWD=$PW mm-amrb-db mariadb-dump -uroot --single-transaction wp > $work/snap.sql
T0=$(tabs); U0=$(fp); O0=$(sql "SELECT COUNT(*) FROM wp_options WHERE option_name LIKE 'mm_identity%'")
check "snapshot do banco antes da troca de código" '[ -s $work/snap.sql ] && [ -n "$T0" ] && [ "$O0" = 0 ]'
swap "$NEW"
check "2.5.0 (contrato de release) carrega sem fatal, modo off, Google desligado" '[ "$(php_ "require \"/var/www/html/wp-load.php\"; echo CAS_VERSION,\":\",get_option(\"mm_identity_mode\",\"off\");" | tail -1)" = "$NEWV:off" ]'
check "login WordPress intacto em 2.5.0 modo off" '[ "$(login cli1 "Senha-Cli-1!x")" = OK ]'
op mode shadow >/dev/null; M=$(op migrate); check "migração shadow ok" 'echo "$M" | grep -q "{"'
P=$(op promote); check "promoção" 'echo "$P" | tail -1 | grep -qv -i "fatal\|error"'
op mode enforce >/dev/null; echo "enforce: $(op state | tail -1 | cut -c1-200)"
R=$(op rollback); echo "rollback: $(echo "$R" | tail -1 | cut -c1-200)"; check "Migration::rollback sem erro" 'echo "$R" | tail -1 | grep -q "{" && ! echo "$R" | grep -qi "fatal"'
op mode off >/dev/null
check "usuários WordPress idênticos após migrar e reverter" '[ "$(fp)" = "$U0" ]'
check "login WordPress funciona após rollback (2.5.0, modo off)" '[ "$(login cli1 "Senha-Cli-1!x")" = OK ] && [ "$(login dono "Senha-Adm-1!x")" = OK ]'
swap "$OLD"
check "2.4.2 restaurado carrega e CAS_VERSION=2.4.2" '[ "$(php_ "require \"/var/www/html/wp-load.php\"; echo CAS_VERSION;" | tail -1)" = "$BASEV" ]'
check "login WordPress funciona com o código 2.4.2 sobre o banco já migrado" '[ "$(login cli1 "Senha-Cli-1!x")" = OK ] && [ "$(login gerente "Senha-Ger-1!x")" = OK ]'
check "sem fatal no log de erros do PHP" '! docker exec mm-amrb-web sh -c "grep -ril \"fatal\" /var/www/html/wp-content/debug.log 2>/dev/null"'
echo "tabelas novas deixadas por 2.5.0 (aditivas, inertes em 2.4.2): $(comm -13 <(echo "$T0") <(tabs) | tr '\n' ' ')"
sql "CREATE DATABASE restored" mysql; docker exec -i -e MYSQL_PWD=$PW mm-amrb-db mariadb -uroot restored < $work/snap.sql
check "restauração do snapshot devolve exatamente as tabelas originais" '[ "$(sql "SHOW TABLES" restored | sort)" = "$T0" ]'
# Retorno de versão DEPOIS de gravar credencial: selo novo (v2) sob o código antigo e de volta ao novo (MUNDO-30, B9).
KEY=lab-key-0123456789abcdef0123456789abcdef
docker exec mm-amrb-web sed -i "0,/<?php/s//<?php define('MM_IDENTITY_KEY','$KEY');/" /var/www/html/wp-config.php
EXT='require "/var/www/html/wp-load.php"; $d=WP_PLUGIN_DIR."/account-manager"; require_once $d."/engine/vendor/autoload.php"; require_once $d."/connector/WpdbStore.php"; require_once $d."/connector/Account.php"; require_once $d."/connector/Connector.php"; require_once $d."/connector/External.php"; $x="MundoMasculino\\Identity\\Wp\\External"; '
swap "$NEW"
php_ "$EXT"'$x::save(false,"123456789-rb.apps.googleusercontent.com","rb-synthetic-secret-0001","lab"); echo "ok";' >"$work/seal.log" 2>&1
check "credencial gravada no código novo (selo v2)" '[ "$(php_ "$EXT"'"'"'echo substr($x::config()["sec"],0,3), ":", $x::secretState();'"'"' | tail -1)" = "v2::ok" ]'
swap "$OLD"
# O código anterior pode ser anterior ao selo v2 (só não consegue ler: "ilegivel") ou já conhecê-lo (2.5.3 em diante: "legivel"). Nos dois casos: sem fatal e Google desligado.
check "código anterior carrega com o selo novo: sem fatal, Google desligado (segredo legível ou apenas ilegível)" '[[ "$(php_ "$EXT"'"'"'echo $x::secretReadable()?"legivel":"ilegivel", ":", $x::enabled()?"ativo":"desligado";'"'"' | tail -1)" =~ ^i?legivel:desligado$ ]]'
check "login WordPress funciona no código anterior com o selo novo no banco" '[ "$(login cli1 "Senha-Cli-1!x")" = OK ]'
swap "$NEW"
check "voltando ao código novo, o mesmo selo abre" '[ "$(php_ "$EXT"'"'"'echo $x::secretState();'"'"' | tail -1)" = ok ]'
echo "falhas: $fails"; exit $((fails > 0))
