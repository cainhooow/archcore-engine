#!/bin/bash
# Exporta (somente leitura, a partir de uma CÓPIA do volume do laboratório de referência) o bundle sanitizado da vitrine.
# Uso: export-bundle.sh <contêiner-mariadb-com-cópia> <volume-web-do-laboratório> <arquivo-com-senha-root>
# Exclui: usuários, pedidos, clientes, comentários, sessões, logs, filas, tabelas de marketing e qualquer opção com chave/segredo/senha/token/e-mail.
set -euo pipefail
DB=$1; WEBVOL=$2; RPF=$3; OUT=${BUNDLE_OUT:-$(cd "$(dirname "$0")" && pwd)/bundle}; RP=$(cat "$RPF")
SRC=$(docker exec -e MYSQL_PWD="$RP" "$DB" mariadb -uroot -N -B wp -e "select option_value from wp_options where option_name='siteurl'")
# Reparo (idempotente, só na CÓPIA): o laboratório de referência gravou os layouts do Core sem wp_slash e perdeu a barra de "\\u00e9" (texto "atu00e9").
# O Core grava corretamente (Layout/Store.php usa wp_slash); a produção renderiza certo. Sem este reparo a fixture reproduz o defeito do laboratório de referência.
docker exec -i -e MYSQL_PWD="$RP" "$DB" mariadb -uroot wp <<'SQL'
UPDATE wp_postmeta SET meta_value = REGEXP_REPLACE(meta_value, '(?<!\\\\)u00([0-9a-f]{2})', '\\\\u00\\1') WHERE meta_key IN ('_ac_published','_ac_draft','_elementor_data') AND meta_value REGEXP '[a-z]u00[0-9a-f]{2}';
SQL
BAD=$(docker exec -e MYSQL_PWD="$RP" "$DB" mariadb -uroot -N -B wp -e "SELECT COUNT(*) FROM wp_postmeta WHERE meta_key IN ('_ac_published','_ac_draft') AND (NOT JSON_VALID(meta_value) OR meta_value REGEXP '[a-z]u00[0-9a-f]{2}')")
[ "$BAD" = 0 ] || { echo "FAIL $BAD layouts do Core inválidos após o reparo"; exit 1; }
EXCL="'shop_order','shop_order_placehold','shop_order_refund','revision','auto-draft','oembed_cache','customize_changeset','user_request','scheduled-action','shop_subscription'"
OPT="option_name not regexp 'key|secret|token|passw|salt|licen|smtp|nonce|webhook|credential|connect|mailserver|_address\$|recipient|transient|^cron\$|^auth_|^logged_in|jetpack|^admin_email|action_scheduler|woocommerce_admin|^_site' "
d() { local w=$1; shift; docker exec -e MYSQL_PWD="$RP" "$DB" mariadb-dump -uroot --skip-lock-tables --skip-comments --single-transaction --complete-insert --hex-blob --no-tablespaces --where="$w" wp "$@"; }
{
  echo "-- bundle da vitrine: origem $SRC (placeholder {{HOST}} aplicado na importação)"; echo "SET FOREIGN_KEY_CHECKS=0;"
  d "post_type not in ($EXCL)" wp_posts
  d "post_id in (select ID from wp_posts where post_type not in ($EXCL)) and meta_key not regexp 'token|secret|passw|_customer|billing|shipping_(first|last|address|phone|email)' " wp_postmeta
  d "$OPT" wp_options
  d 1 wp_terms wp_term_taxonomy wp_term_relationships wp_termmeta wp_wc_category_lookup wp_wc_product_meta_lookup wp_woocommerce_shipping_zones wp_woocommerce_shipping_zone_locations wp_woocommerce_shipping_zone_methods wp_woocommerce_attribute_taxonomies wp_wc_tax_rate_classes wp_woocommerce_tax_rates wp_woocommerce_tax_rate_locations
} | sed "s#$SRC#{{HOST}}#g" | gzip -9n > "$OUT/storefront.sql.gz"
docker run --rm -v "$WEBVOL":/s:ro alpine sh -c 'cd /s/wp-content/uploads && tar --exclude=archgti-mundom-core --exclude=wc-logs --exclude=woocommerce_uploads --exclude=elementor -cf - .' | gzip -9n > "$OUT/uploads.tar.gz"
docker run --rm -v "$WEBVOL":/s:ro alpine sh -c 'cat /s/wp-content/mu-plugins/guard.php' > "$OUT/guard.php"
( cd "$OUT" && sha256sum storefront.sql.gz uploads.tar.gz guard.php > SHA256SUMS )
echo "origem=$SRC"; ls -l "$OUT"
