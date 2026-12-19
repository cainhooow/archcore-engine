<?php
// MUNDO-222: retenção/limpeza e overhead da coleta de checkout (lab, sem pedidos reais).
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; global $wpdb; $fails=0; $t=$wpdb->prefix."agce_checkout";
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$c=(array)get_option("agco_settings",[]); $c["enabled"]="1"; $c["policy"]=1; update_option("agco_settings",$c);
add_filter("agce_checkout_enabled","__return_true"); agce_ck_install();
$cols=(array)$wpdb->get_col("SHOW COLUMNS FROM $t",0);
$ok("sem coluna de contato/PII (user_id só para contas autorizadas)",!array_intersect($cols,["email","phone","name","cpf","address","ip"]),implode(",",$cols));
$old=gmdate("Y-m-d H:i:s",time()-120*DAY_IN_SECONDS); $new=gmdate("Y-m-d H:i:s");
$wpdb->query("DELETE FROM $t");
foreach([["old",$old],["new",$new]] as [$h,$d]) $wpdb->query($wpdb->prepare("INSERT INTO $t (attempt,started_at,last_seen_at) VALUES (%s,%s,%s)",hash("sha256",$h),$d,$d));
do_action("agce_checkout_cleanup");
$ok("retenção: remove >90 dias, mantém recentes",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t")===1);
add_filter("agce_checkout_retention_days",fn()=>-1); do_action("agce_checkout_cleanup"); remove_all_filters("agce_checkout_retention_days");
$ok("retenção configurável apaga tudo",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t")===0);
// Overhead: 200 atualizações do pedido de revisão (mesmo hook do checkout) sem pedido real.
$_COOKIE["agco_consent"]="v1.1000.".time(); WC()->initialize_cart(); WC()->cart->empty_cart();
$p=(int)(wc_get_products(["status"=>"publish","limit"=>1,"return"=>"ids"])[0]??0); WC()->cart->add_to_cart($p);
$n=200; $t0=hrtime(true); for($i=0;$i<$n;$i++) do_action("woocommerce_checkout_update_order_review","");
$rows=(int)$wpdb->get_var("SELECT COUNT(*) FROM $t"); $with=(hrtime(true)-$t0)/1e6/$n; remove_all_filters("agce_checkout_enabled"); add_filter("agce_checkout_enabled","__return_false");
$t0=hrtime(true); for($i=0;$i<$n;$i++) do_action("woocommerce_checkout_update_order_review",""); $without=(hrtime(true)-$t0)/1e6/$n;
echo "linhas gravadas pela coleta: $rows\n"; printf("overhead por atualização: com=%.3f ms sem=%.3f ms delta=%.3f ms\n",$with,$without,$with-$without);
$ok("overhead < 15 ms por atualização",($with-$without)<15);
WC()->cart->empty_cart(); $wpdb->query("DELETE FROM $t"); echo $fails?"$fails falha(s)\n":"tudo ok\n";
