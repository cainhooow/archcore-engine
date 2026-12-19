#!/bin/bash
# Ensaio completo do archdeploy com WordPress, WooCommerce e MariaDB reais, em containers sem rede externa.
# Publica o Marketing Engine local sobre a base (BASE, padrão ../w7/baseline), reverte, provoca falha e restaura o dump.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd); P=$(cd "$here/../../.." && pwd); name=archgti-marketing-engine
BASE=${BASE:-$here/../w7/baseline}/$name
V=$(sed -n "s/.*'AGME_VERSION', '\([0-9.]*\)'.*/\1/p" "$P/$name/$name.php")
work=$(mktemp -d); export ARCHDEPLOY_HOME=$work; site=$work/site; PW=$(openssl rand -hex 16); fails=0
cleanup() { docker rm -f -v mm-reh-db mm-reh-web >/dev/null 2>&1; docker network rm mm-reh >/dev/null 2>&1; docker run --rm -v "$work":/w mariadb:11.4 rm -rf /w/rel /w/rel2 /w/site >/dev/null 2>&1; rm -rf "$work"; }
trap cleanup EXIT
check() { if eval "$2" >/dev/null 2>&1; then echo "PASS $1"; else echo "FAIL $1"; fails=$((fails+1)); fi; }

mkdir -p "$site/wp-content/plugins"; cp -r "$BASE" "$site/wp-content/plugins/$name"
cat > "$work/shim.php" <<'PHP'
<?php // substitui o WP-CLI no laboratório: eval CODIGO | option get NOME
$_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'localhost';
require '/var/www/html/wp-load.php';
if ('eval' === $argv[1]) eval($argv[2]); elseif ('option' === $argv[1]) echo get_option($argv[3]); else exit(2);
PHP
docker network create --internal mm-reh >/dev/null
docker run -d --name mm-reh-db --network mm-reh -e MARIADB_ROOT_PASSWORD=$PW -e MARIADB_DATABASE=wp mariadb:11.4 >/dev/null
mkdir -p "$site/wp-content/plugins/woocommerce" "$site/wp-content/plugins/archgti-conversion-engine"
docker run -d --name mm-reh-web --network mm-reh -e WORDPRESS_DB_HOST=mm-reh-db -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=$PW -e WORDPRESS_DB_NAME=wp \
  -v "$site/wp-content/plugins":/var/www/html/wp-content/plugins \
  -v "$P/woocommerce":/var/www/html/wp-content/plugins/woocommerce:ro -v "$P/archgti-conversion-engine":/var/www/html/wp-content/plugins/archgti-conversion-engine:ro \
  -v "$work/shim.php":/lab/shim.php:ro wordpress:php8.3-apache >/dev/null
until docker exec mm-reh-db mariadb -uroot -p$PW -e 'select 1' wp >/dev/null 2>&1 && docker exec mm-reh-web test -f /var/www/html/wp-config.php; do read -t 2 <> <(:) || true; done
# O container se apodera da pasta; na hospedagem ela pertence ao usuario que publica.
docker exec mm-reh-web chown "$(id -u):$(id -g)" /var/www/html/wp-content/plugins
php_() { docker exec mm-reh-web php -r '$_SERVER["HTTP_HOST"]=$_SERVER["SERVER_NAME"]="localhost"; '"$1"; }
wpe() { docker exec mm-reh-web php /lab/shim.php eval "$1"; }
php_ 'define("WP_INSTALLING",true); require "/var/www/html/wp-load.php"; require ABSPATH."wp-admin/includes/upgrade.php"; wp_install("lab","admin","lab@example.invalid",false,"","lab-pass-only"); require_once ABSPATH."wp-admin/includes/plugin.php"; activate_plugin("woocommerce/woocommerce.php");' >/dev/null
wpe 'WC_Install::install(); require_once ABSPATH."wp-admin/includes/plugin.php"; foreach (["archgti-conversion-engine/archgti-conversion-engine.php","archgti-marketing-engine/archgti-marketing-engine.php"] as $p) { $r = activate_plugin($p); if (is_wp_error($r)) { echo $r->get_error_message(); exit(1); } }'
wpe 'agme_install(); agme_upsert_contact("preservado@example.invalid", ["first_name" => "Preservado"]);'

export ARCHDEPLOY_WP="docker exec mm-reh-web php /lab/shim.php"
export ARCHDEPLOY_DB_DUMP="docker exec -e MYSQL_PWD=$PW mm-reh-db mariadb-dump -uroot"
export ARCHDEPLOY_DB_CLIENT="docker exec -i -e MYSQL_PWD=$PW mm-reh-db mariadb -uroot"
sql() { $ARCHDEPLOY_DB_CLIENT -N -e "$1" "${2:-wp}"; }
hashes() { (cd "$site/wp-content/plugins/$name" && find . -type f -print0 | sort -z | xargs -0 sha256sum); }
state() { wpe 'echo AGME_VERSION, " db=", get_option("agme_db"), " mode=", agme_settings()["mode"], " contatos=", $GLOBALS["wpdb"]->get_var("SELECT COUNT(*) FROM ".agme_table("contacts"));'; }
# SEED/VERIFY: PHP opcional que prepara um estado antes do deploy e o confere depois (ver ../w8/).
step() { [ -n "$1" ] || return 0; docker cp "$1" mm-reh-web:/tmp/step.php >/dev/null; [ -z "${DATA:-}" ] || docker cp "$DATA" mm-reh-web:/tmp/state.json >/dev/null; docker exec mm-reh-web chmod 644 /tmp/step.php /tmp/state.json 2>/dev/null; local out; out=$(wpe 'require "/tmp/step.php";' 2>&1); echo "$out"; fails=$((fails + $(grep -cE "^FAIL|Fatal|Warning" <<<"$out"))); }
step "${SEED:-}"
original=$(hashes); before=$(state); echo "antes:    $before"

cat > "$work/spec.json" <<'JSON'
{"migration": {"type": "additive", "option": "agme_db", "from": "6", "to": "7", "tables": ["agme_scenarios"]},
 "required_tables": ["wc_orders", "agme_contacts"], "min_free_bytes": 100000000,
 "smoke": [{"wp_eval": "echo AGME_VERSION, ':', agme_settings()['mode'];", "expect": "@V@:test"}]}
JSON
sed -i "s/@V@/$V/" "$work/spec.json"
release() { python3 -B "$here/mkrelease.py" "$work/$1" --plugin "$P/$name" --base "$BASE" --extra "$work/spec.json"; python3 - "$work/$1/manifest.json" "$1" <<'PY'
import json, sys
m = json.load(open(sys.argv[1])); m['release'] += '-' + sys.argv[2]; json.dump(m, open(sys.argv[1], 'w'))
PY
}
deploy() { python3 -B "$here/archdeploy.py" "$1" "$work/$2" --site "$site"; }

release rel
check "preflight aprovado" "deploy preflight rel"
deploy backup-check rel; check "backup completo validado sem publicar" '[ -f "$work/rel/backup-check.json" ] && [ ! -d "$work/rel/backup-check" ] && [ "$(hashes)" = "$original" ]'
check "preflight não altera arquivos" '[ "$(hashes)" = "$original" ]'
deploy deploy rel; check "deploy concluído" 'grep -q "\"state\": \"deployed\"" "$work/rel/journal.json"'
echo "depois:   $(state)"
check "versão e esquema novos, modo teste, contato preservado" '[ "$(state)" = "$V db=7 mode=test contatos=1" ]'
check "tabela da migração criada" 'sql "SHOW TABLES" | grep -q agme_scenarios'
step "${VERIFY:-}"
deploy rollback rel; check "rollback devolve os arquivos originais" '[ "$(hashes)" = "$original" ]'
echo "revertido: $(state)"
check "código antigo carrega, em teste e com os dados" 'state | grep -q "^0.7.0 .*mode=test contatos=1$"'

release rel2
ARCHDEPLOY_FAULT=smoke deploy deploy rel2
check "falha no smoke reverte sozinho" '[ "$(hashes)" = "$original" ] && grep -q rolled-back "$work/rel2/journal.json"'
check "sem pastas de apoio sobrando" '[ -z "$(ls -A "$site/wp-content/plugins" | grep archdeploy)" ]'
check "nenhum deploy fica aberto" '[ ! -e "$work/.archdeploy-open" ]'

sql "CREATE DATABASE restored" mysql
gunzip -c "$work/rel/backup/database.sql.gz" | $ARCHDEPLOY_DB_CLIENT restored
check "dump restaurável: mesmas tabelas de antes do deploy" '[ -n "$(sql "SHOW TABLES" restored)" ] && ! sql "SHOW TABLES" restored | grep -q agme_scenarios'
check "dump restaurado contém o contato" '[ "$(sql "SELECT first_name FROM wp_agme_contacts" restored)" = Preservado ]'
check "esquema no dump é o anterior" '[ "$(sql "SELECT option_value FROM wp_options WHERE option_name=\"agme_db\"" restored)" = 6 ]'
echo "falhas: $fails"; exit $((fails > 0))
