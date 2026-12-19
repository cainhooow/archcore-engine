#!/usr/bin/env bash
# Coexistência: ativa no laboratório os plugins da loja (fontes locais, somente leitura no host) antes do teste do estúdio e das telas.
cd "$(dirname "$0")/../.." || exit 1
for p in archgti-panel archgti-cart-checkout-ui archgti-performance archgti-video-optimizer code-snippets fluent-smtp fluid-checkout google-listings-and-ads google-site-kit litespeed-cache loco-translate melhor-envio-cotacao official-facebook-pixel pagbank-for-woocommerce variation-swatches-woo woo-checkout-field-editor-pro woocommerce-extra-checkout-fields-for-brazil pro-elements relevanssi wp-dark-mode; do
  [ -d "$p" ] && docker cp "$p" ${LAB_NAME:-mm-ap2}-web:/var/www/html/wp-content/plugins/ >/dev/null 2>&1
done
docker exec ${LAB_NAME:-mm-ap2}-web chown -R www-data:www-data wp-content/plugins 2>/dev/null
for p in $(docker exec ${LAB_NAME:-mm-ap2}-web ls wp-content/plugins); do
  docker exec -u www-data ${LAB_NAME:-mm-ap2}-web timeout 60 php -r 'require "/var/www/html/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; foreach(get_plugins() as $f=>$d) if(dirname($f)===$argv[1] && !is_plugin_active($f)) activate_plugin($f);' "$p" >/dev/null 2>&1
done
# A primeira visita de alguns plugins desvia para o assistente deles; consome esse desvio.
for i in 1 2 3; do docker exec ${LAB_NAME:-mm-ap2}-web curl -s -o /dev/null http://localhost/wp-login.php; done
