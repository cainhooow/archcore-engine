<?php
// Fixture SINTÉTICO do laboratório acs (idempotente): zona BR com frete comum, retirada e entrega da loja; horários e vagas.
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php";
update_option("woocommerce_default_country","BR:SP"); update_option("woocommerce_ship_to_countries","");  update_option("woocommerce_specific_ship_to_countries",[]); update_option("woocommerce_calc_shipping","yes"); update_option("woocommerce_enable_shipping_calc","yes");
foreach([118,119] as $id){ $p=wc_get_product($id); if($p){ $p->set_virtual(false); $p->set_weight("0.3"); $p->set_length("20"); $p->set_width("15"); $p->set_height("5"); $p->save(); } }
foreach(WC_Data_Store::load("shipping-zone")->get_zones() as $z) { $zz=new WC_Shipping_Zone($z->zone_id); $zz->delete(); }
$z=new WC_Shipping_Zone(); $z->set_zone_name("Brasil (lab)"); $z->add_location("BR","country"); $z->save();
$flat=$z->add_shipping_method("flat_rate"); $pick=$z->add_shipping_method("local_pickup"); $mot=$z->add_shipping_method("motorista");
$m=WC_Shipping_Zones::get_shipping_method($flat); $m->update_option("cost","15"); $m->update_option("title","Frete comum");
$m=WC_Shipping_Zones::get_shipping_method($pick); $m->update_option("title","Retirar na Loja");
// Pagamento offline sintético (sem cobrança real) e opções persistidas das instâncias de frete.
update_option("woocommerce_cod_settings",["enabled"=>"yes","title"=>"Pagamento na entrega (lab)","enable_for_methods"=>[],"enable_for_virtual"=>"yes"]);
foreach(["pagbank_credit_card"] as $g){ $o=get_option("woocommerce_{$g}_settings",[]); if(is_array($o)){ $o["enabled"]="no"; update_option("woocommerce_{$g}_settings",$o);} }
update_option("woocommerce_flat_rate_".$flat."_settings",["title"=>"Frete comum","tax_status"=>"none","cost"=>"15"]);
update_option("woocommerce_local_pickup_".$pick."_settings",["title"=>"Retirar na Loja","tax_status"=>"none","cost"=>"0"]);
if(!function_exists("delirevey_rules")){ require_once ABSPATH."wp-admin/includes/plugin.php"; foreach(get_plugins() as $f=>$x) if(dirname($f)==="delirevey") activate_plugin($f); }
foreach(get_posts(["post_type"=>"motorista_regra","numberposts"=>-1,"post_status"=>"any"]) as $r) wp_delete_post($r->ID,true);
$r=wp_insert_post(["post_type"=>"motorista_regra","post_status"=>"publish","post_title"=>"LAB zona 11900"]); update_post_meta($r,"_cep_inicial","11900000"); update_post_meta($r,"_cep_final","11999999"); update_post_meta($r,"_valor_frete","8"); update_post_meta($r,"_bairros_responsaveis",[]);
update_option("ap2_hours_weekly","seg 00:00-23:59\nter 00:00-23:59\nqua 00:00-23:59\nqui 00:00-23:59\nsex 00:00-23:59\nsab 00:00-23:59\ndom 00:00-23:59"); update_option("ap2_hours_exceptions",""); update_option("ap2_pickup_capacity",1); update_option("ap2_pickup_capacity_dates",""); update_option("ap2_pickup_slot_minutes",60); update_option("ap2_pickup_lead_hours",1); update_option("ap2_pickup_days_ahead",14);
$s=(array)get_option("archpanel2_modules",[]); foreach(["pickup-scheduling","delivery-prefs","tracking","own-delivery"] as $k) $s["state"][$k]=["on"=>true]; update_option("archpanel2_modules",$s);
$c=(array)get_option("agco_settings",[]); $c["enabled"]=""; update_option("agco_settings",$c); WC_Cache_Helper::get_transient_version("shipping",true);
echo "zone ".$z->get_id()." methods ".implode(",",array_map(fn($x)=>$x->id,$z->get_shipping_methods()))."\n";
