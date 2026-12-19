#!/bin/bash
# Estágio: vitrine do Core. Laboratório isolado e reprodutível (tema, catálogo, frete, páginas e carrinho sintéticos), fixture validada ANTES do gate visual.
source "$(dirname "$0")/../lib.sh"; LABEL=${STOREFRONT_LABEL:?}; FX=$Q/fixtures/storefront; VQA=$P/.codex-work/cro-claude/archcore-studio/visual-qa
N=$QUALIFY_NS-store; export LAB_NAME=$N LAB_OWNER=$LAB_OWNER LAB_ENV_FILE=/tmp/$N.env
CODE=$QUALIFY_ROOT/.cache-code; rm -rf "$CODE"; mkdir -p "$CODE/plugins" "$CODE/themes"
for p in modal-api delirevey fluid-checkout mundo-m-cart mundo-m-header parcelamento-pagbank-custom variation-swatches-woo woo-checkout-field-editor-pro shipping-simulator-for-woocommerce pagbank-for-woocommerce woocommerce-extra-checkout-fields-for-brazil; do src=$(resolve_plugin $p); [ -n "$src" ] || { echo "FAIL dependência ausente: $p"; exit 1; }; ln -sfn "$src" "$CODE/plugins/$p"; done
ln -sfn "$FX/theme-hello-biz" "$CODE/themes/hello-biz-lab"
cleanup() { LAB_NAME=$N bash "$LAB" down >/dev/null 2>&1; }; trap cleanup EXIT
SA=$P/.codex-work/cro-claude/archcore-studio/lab
export LAB_PROD_DIR=$CODE LAB_EXTRA_PLUGINS="modal-api delirevey fluid-checkout mundo-m-cart mundo-m-header parcelamento-pagbank-custom variation-swatches-woo woo-checkout-field-editor-pro shipping-simulator-for-woocommerce pagbank-for-woocommerce woocommerce-extra-checkout-fields-for-brazil"
sed "s/mm-acs/$N/g;s#\$E/lab/.env#\$E/lab/.env-$N#" "$SA/lab.sh" > "$SA/.lab-$N.sh"; bash "$SA/.lab-$N.sh" up >/dev/null 2>&1 || { echo "FAIL laboratório não subiu"; exit 1; }
trap 'bash "$SA/.lab-$N.sh" down >/dev/null 2>&1; rm -f "$SA/.lab-$N.sh" "$SA/.env-$N" "$QUALIFY_ROOT/.cart-$N.json"; rm -rf "$CODE"' EXIT
HOSTIP=$(sed -n 's/^LAB_URL=http:\/\///p' "$SA/.env-$N"); U=http://$HOSTIP; W=$N-web
# o candidato testado é o que está montado: versão do Core DENTRO do laboratório tem de ser a da árvore desta execução
CV=$(docker exec $W grep -m1 -oP 'Version:\s*\K\S+' /var/www/html/wp-content/plugins/archgti-mundom-core/archgti-mundom-core.php); WANT=$(grep -m1 -oP 'Version:\s*\K\S+' "$P/archgti-mundom-core/archgti-mundom-core.php")
echo "FIXTURE core-montado=$CV esperado=$WANT"; [ "$CV" = "$WANT" ] || { echo "FAIL Core montado difere da árvore do candidato"; exit 1; }
# Bundle sanitizado do laboratório de referência: tabelas de conteúdo/opções/termos/frete + uploads públicos. Substitui qualquer semeadura por tentativa.
B=$FX/bundle; ( cd "$B" && sha256sum -c SHA256SUMS >/dev/null ) || { echo "FAIL bundle adulterado"; exit 1; }
DBP=$(docker exec $W printenv WORDPRESS_DB_PASSWORD)
zcat "$B/storefront.sql.gz" | docker exec -i -e MYSQL_PWD="$DBP" $N-db mariadb -uroot wp || { echo "FAIL importação do bundle"; exit 1; }
docker cp "$FX/rehost.php" $W:/tmp/rehost.php; docker exec -u www-data -e AG_LAB=1 $W php /tmp/rehost.php "$U" || { echo "FAIL rehost"; exit 1; }
docker exec -i $W sh -c 'mkdir -p /var/www/html/wp-content/uploads && tar -xzf - -C /var/www/html/wp-content/uploads && chown -R www-data:www-data /var/www/html/wp-content/uploads' < "$B/uploads.tar.gz"
docker cp "$FX/requirements.json" $W:/tmp/requirements.json; docker cp "$FX/validate-storefront.php" $W:/tmp/validate-storefront.php
VAL=$(docker exec -u www-data -e LAB_HOST=$HOSTIP $W php /tmp/validate-storefront.php /tmp/fixture.json /tmp/requirements.json); echo "FIXTURE $VAL"
echo "$VAL" | grep -q '"failed":\[\]' || { echo "FAIL fixture incompleta"; exit 1; }
# estado do carrinho (variação comprável) e gate
PID=$(docker exec -u www-data $W php -r 'define("WP_USE_THEMES",false);require "/var/www/html/wp-load.php";foreach(wc_get_products(["limit"=>30,"status"=>"publish"]) as $p){if($p->is_type("variable")&&$p->is_in_stock()){$v=wc_get_product($p->get_children()[0]);$q=["add-to-cart"=>$p->get_id(),"variation_id"=>$v->get_id(),"quantity"=>1];foreach($v->get_attributes() as $k=>$val)$q["attribute_".$k]=$val;echo http_build_query($q,"","&");break;}}')
STATE=$QUALIFY_ROOT/.cart-$N.json; echo "FIXTURE add-to-cart=$PID"
node -e "const {chromium}=require('$P/archgti-panel2/web/node_modules/@playwright/test');(async()=>{const b=await chromium.launch();const c=await b.newContext({locale:'pt-BR'});const p=await c.newPage();await p.goto('$U/?$PID',{waitUntil:'load'});await p.goto('$U/cart/',{waitUntil:'load'});const n=await p.evaluate(()=>fetch('/wp-json/wc/store/v1/cart',{credentials:'same-origin'}).then(r=>r.json()).then(j=>j.items_count||0));console.log('FIXTURE carrinho com itens:',n);await c.storageState({path:'$STATE'});await b.close();process.exit(n?0:1)})()" || { echo "FAIL carrinho vazio"; exit 1; }
cd "$VQA" && rm -rf reports/$LABEL && CORE_TREE=$P/archgti-mundom-core node run.js $LABEL --config=routes.lab.json --base=$U --cartstate=$STATE >/dev/null 2>&1; node gate.js $LABEL > "$QUALIFY_ROOT/.gate-$LABEL.out" 2>&1; rc=$?; rm -f "$STATE"
python3 -c "import json;g=json.load(open('reports/$LABEL/gate.json'));print('ASSERT routes=%d files=%d failures=%d js=%d http=%d'%(g['routes'],g['files'],len(g['failures']),len(g['jsErrors']),len(g['httpErrors'])))"
exit $rc
