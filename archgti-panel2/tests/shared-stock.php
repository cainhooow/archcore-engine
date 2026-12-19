<?php
// MUNDO-181: estoque herdado do produto pai conta uma vez; variações com estoque próprio somam.
require "/var/www/html/wp-load.php"; do_action('archpanel2/register'); $fails=0; $made=[];
$build=function(array $own,int $parentQty=5) use(&$made){ $p=new WC_Product_Variable(); $p->set_name('qa-stock'); $p->set_status('publish'); $p->set_manage_stock(true); $p->set_stock_quantity($parentQty); $p->save(); $made[]=$p->get_id();
  foreach($own as $q){ $v=new WC_Product_Variation(); $v->set_parent_id($p->get_id()); $v->set_regular_price('10'); $v->set_status('publish'); if($q===null){ $v->set_manage_stock(false); }else{ $v->set_manage_stock(true); $v->set_stock_quantity($q); } $v->save(); $made[]=$v->get_id(); }
  WC_Product_Variable::sync($p->get_id()); wc_delete_product_transients($p->get_id()); return wc_get_product($p->get_id()); };
foreach([['herdado',[null,null],5],['misto pai primeiro',[null,3],8],['misto próprio primeiro',[3,null],8],['independentes',[3,4],7]] as [$n,$own,$expected]){
  $got=ap2_search_stock_of($build($own)); $ok=$got===[$expected,0]; if(!$ok)$fails++; echo ($ok?'ok   ':'FAIL ').$n.($ok?'':' '.json_encode($got))."\n"; }
foreach(array_reverse($made) as $id) wp_delete_post($id,true);
exit($fails?1:0);
