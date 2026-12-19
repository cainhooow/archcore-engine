<?php
// MUNDO-136/163: elegibilidade no servidor com regras SINTÉTICAS no laboratório (nada real é lido ou alterado). Rode no contêiner do lab.
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; $fails=0;
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
require_once ABSPATH."wp-admin/includes/plugin.php";
foreach(get_plugins() as $f=>$x) if(dirname($f)==='delirevey' && !is_plugin_active($f)) activate_plugin($f);
if(!function_exists('delirevey_resolve')){ echo "delirevey indisponível no lab\n"; exit(2); }
$ids=[]; $mk=function($a,$b,$price,$bairros) use(&$ids){ $id=wp_insert_post(['post_type'=>'motorista_regra','post_status'=>'publish','post_title'=>'LAB '.$a]); update_post_meta($id,'_cep_inicial',$a); update_post_meta($id,'_cep_final',$b); update_post_meta($id,'_valor_frete',$price); update_post_meta($id,'_bairros_responsaveis',$bairros); $ids[]=$id; return $id; };
$zonaPari=$mk('11930000','11939999',12,[]); $centro=$mk('11900000','11900999',6,['Centro']); $serrote=$mk('11900000','11900999',35,['Serrote']);
$r=delirevey_rules();
$ok('Pariquera-Açu: zona sem bairro resolve',delirevey_resolve($r,'11930-000','')['status']==='ok');
$ok('CEP ambíguo 11900-000 sem bairro exige bairro',delirevey_resolve($r,'11900-000','')['status']==='need_neighborhood');
$ok('CEP ambíguo com bairro Centro → regra Centro',delirevey_resolve($r,'11900-000','Centro')['rule']===$centro);
$ok('CEP ambíguo com bairro Serrote → regra Serrote',delirevey_resolve($r,'11900-000','Serrote')['rule']===$serrote);
$ok('bairro desconhecido é recusado',delirevey_resolve($r,'11900-000','Narnia')['status']==='unknown_neighborhood');
$ok('limite inferior da zona incluído',delirevey_resolve($r,'11930-000','')['status']==='ok'); $ok('limite superior incluído',delirevey_resolve($r,'11939-999','')['status']==='ok'); $ok('um CEP acima do limite está fora',delirevey_resolve($r,'11940-000','')['status']==='outside');
$ok('cidade distante (São Paulo) fora da entrega local',delirevey_resolve($r,'01310-100','')['status']==='outside');
$ok('retirada permitida em Registro',delirevey_pickup_allowed('11900-000','BR')); $ok('retirada negada em São Paulo',!delirevey_pickup_allowed('01310-100','BR')); $ok('retirada negada fora do Brasil',!delirevey_pickup_allowed('11900-000','US'));
// Cotação: o filtro remove retirada fora da cobertura e preserva transportadora nacional.
$mkRate=fn($id,$m)=>new WC_Shipping_Rate($id,$id,0,[],$m);
$rates=['pickup'=>$mkRate('local_pickup:1','local_pickup'),'sedex'=>$mkRate('melhorenvio_correios_sedex_7:7','melhorenvio_correios_sedex_7')];
$far=apply_filters('woocommerce_package_rates',$rates,['destination'=>['postcode'=>'01310-100','country'=>'BR']]);
$ok('SP: retirada removida, transportadora mantida',!isset($far['pickup'])&&isset($far['sedex']));
$near=apply_filters('woocommerce_package_rates',$rates,['destination'=>['postcode'=>'11900-000','country'=>'BR']]);
$ok('Registro: retirada e transportadora mantidas',isset($near['pickup'])&&isset($near['sedex']));
// Última barreira: método forjado nunca vira pedido.
$try=function($post,$country,$rule,$nb='') use($centro){ $o=wc_create_order(); $o->set_shipping_postcode($post); $o->set_shipping_country($country); $o->update_meta_data('_shipping_neighborhood',$nb);
  $it=new WC_Order_Item_Shipping(); $it->set_method_id('motorista'); $it->set_method_title('Entrega'); $it->add_meta_data('regra_id',$rule); $o->add_item($it);
  try{ do_action('woocommerce_checkout_create_order',$o,[]); $res='allowed'; }catch(Exception $e){ $res='denied'; } $o->delete(true); return $res; };
$ok('pedido válido (Centro) passa',$try('11900-000','BR',$centro,'Centro')==='allowed');
$ok('regra forjada (Serrote com bairro Centro) é recusada',$try('11900-000','BR',$serrote,'Centro')==='denied');
$ok('CEP fora da cobertura com método motorista é recusado',$try('01310-100','BR',$centro,'Centro')==='denied');
$ok('país estrangeiro recusado',$try('11900-000','US',$centro,'Centro')==='denied');
$o=wc_create_order(); $o->set_shipping_postcode('01310-100'); $o->set_shipping_country('BR'); $it=new WC_Order_Item_Shipping(); $it->set_method_id('local_pickup'); $it->set_method_title('Retirar'); $o->add_item($it);
try{ do_action('woocommerce_checkout_create_order',$o,[]); $pk='allowed'; }catch(Exception $e){ $pk='denied'; } $o->delete(true); $ok('retirada forjada fora da cobertura é recusada',$pk==='denied');
foreach($ids as $i) wp_delete_post($i,true);
echo $fails?"$fails falha(s)\n":"tudo ok\n"; exit($fails?1:0);
