<?php
// MUNDO-179/180/181 no lab acs: busca→carrinho→pedido→pago, sem consentimento nada é gravado, termos com PII descartados.
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; global $wpdb; $fails=0; $t=$wpdb->prefix."agce_journey";
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$c=(array)get_option("agco_settings",[]); $c["enabled"]="1"; $c["policy"]=1; update_option("agco_settings",$c);
agce_journey_install(); delete_option("agce_journey_attr_db"); do_action("init"); $ok("colunas de atribuição criadas",agce_ja_ready());
$wpdb->query("DELETE FROM $t");
$P=(int)(wc_get_products(["status"=>"publish","limit"=>1,"return"=>"ids"])[0]??0); $_COOKIE["agco_consent"]="v1.1000.".time(); $_COOKIE[AGCE_JOURNEY_COOKIE]=str_repeat("a",32); $_SERVER["HTTP_USER_AGENT"]="Mozilla/5.0";
$ok("busca registrada",agce_journey_record_search("camiseta preta",3)); $ok("busca sem resultado registrada",agce_journey_record_search("moletom",0));
$ok("PII descartada",!agce_journey_record_search("joao@example.com",1) && !agce_journey_record_search("cpf 52998224725",1));
do_action("woocommerce_add_to_cart","k",$P,1,119,[],[]);
$ok("carrinho atribuído à última busca",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='cart' AND attributed_query='moletom' AND product_id=$P")===1);
$o=wc_create_order(); $o->add_product(wc_get_product($P),1); $o->calculate_totals(); $o->save(); agce_ja_order($o);
$ok("pedido atribuído (pendente)",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='order' AND order_id=".$o->get_id())===1);
$ok("pedido duplicado não duplica",(function() use($o,$wpdb,$t){ agce_ja_order($o); return (int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE order_id=".$o->get_id())===1; })());
$o->set_status("processing"); $o->save(); $ok("processando sem prova de pagamento não confirma",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='paid'")===0);
do_action("agme_order_paid",$o->get_id()); $ok("pagamento confirmado atualiza",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='paid' AND order_id=".$o->get_id())===1);
// Normalização protegida pelo vocabulário do catálogo.
$v=array_flip(["tenis","vans","havaianas","camiseta","bone","calca","shorts","jeans"]);
$ok("tênis/vans/shorts/jeans preservados",agce_journey_normalize("tenis vans shorts jeans",$v)==="tenis vans shorts jeans");
$ok("plural vira singular só se o singular existe",agce_journey_normalize("camisetas bones calcas",$v)==="camiseta bone calca");
$ok("termo fora do vocabulário não é cortado",agce_journey_normalize("pumas",$v)==="pumas");
// Clique em resultado.
$_COOKIE["agco_consent"]="v1.1000.".time(); agce_journey_record_search("moletom",1);
$click=function($q,$url,$src){ $rq=new WP_REST_Request("POST","/agce/v1/journey/click"); $rq->set_param("q",$q); $rq->set_param("url",$url); $rq->set_param("src",$src); return rest_do_request($rq)->get_data(); };
$u=get_permalink($P); $click("moletom",$u,"results"); $click("moletom",$u,"results");
$ok("clique registrado e deduplicado",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='click' AND product_id=$P")===1);
$click("outra coisa",$u,"results"); $ok("clique sem busca correspondente é ignorado",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='click' AND attributed_query='outra coisa'")===0);
$click("moletom","https://evil.example/produto/x/","results"); $ok("URL externa ignorada",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='click'")===1);
$click("blusa leve",$u,"suggest"); $ok("clique de sugestão registra busca e clique",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE query_text='blusa leve' AND event_type IN ('search','click')")===2);
$ok("dispositivo gravado",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='click' AND device='d'")>=1);
$_COOKIE["agco_consent"]="v1.0000.".time(); $click("moletom",$u,"suggest"); $ok("clique sem consentimento ignorado",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE event_type='click'")===2);
$_COOKIE["agco_consent"]="v1.1000.".time();
$rr=agce_ja_report(30); $m=array_values(array_filter($rr["queries"],fn($x)=>$x["query_text"]==="moletom"))[0]; $ok("relatório traz cliques",(int)$m["clicks"]===1,json_encode($m));
$ok("filtro por dispositivo",agce_ja_report(30,100,"m")["total_searches"]===0 && agce_ja_report(30,100,"d")["total_searches"]>=1);
$r=agce_ja_report(30); $row=array_values(array_filter($r["queries"],fn($x)=>$x["query_text"]==="moletom"))[0]??null;
$ok("relatório liga busca→carrinho→pago",$row && (int)$row["carts"]===1 && (int)$row["paid"]===1 && (int)$row["zero"]===1,json_encode($row));
$ok("relatório sem e-mail",!preg_match("/@/",json_encode($r)));
$_COOKIE["agco_consent"]="v1.0000.".time(); $ok("sem consentimento: nada registrado",!agce_journey_record_search("bermuda",2));
do_action("archpanel2/register");
// MUNDO-185/188: registro de eventos, fila limitada por sessão, purga ao revogar consentimento.
$ok("registro conhece os tipos e rejeita desconhecidos",agce_event_known("search") && agce_event_known("paid") && !agce_event_known("keystroke"));
$_COOKIE["agco_consent"]="v1.1000.".time(); $_COOKIE[AGCE_JOURNEY_COOKIE]=str_repeat("b",32); $sh=hash_hmac("sha256",str_repeat("b",32),wp_salt("auth"));
add_filter("agce_journey_session_hourly_cap",fn()=>3);
for($i=0;$i<6;$i++) agce_journey_record_search("capterm".$i,1);
$ok("fila limitada: no máximo 3 eventos/hora por sessão",(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE session_hash=%s",$sh))===3);
remove_all_filters("agce_journey_session_hourly_cap");
$_COOKIE["agco_consent"]="v1.0000.".time(); do_action("init");
$ok("revogação apaga os dados da sessão e o cookie",(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE session_hash=%s",$sh))===0 && empty($_COOKIE[AGCE_JOURNEY_COOKIE]));
$_COOKIE["agco_consent"]="v1.1000.".time();
// Controle negativo: busca da equipe (manage_woocommerce) não é registrada; a de visitante com consentimento é.
$adm=get_users(["role"=>"administrator","number"=>1,"fields"=>"ID"])[0]??0; $_COOKIE["agco_consent"]="v1.1000.".time();
$srch=function($u){ wp_set_current_user($u); $GLOBALS["wp_query"]=new WP_Query(["s"=>"zzstaffterm","post_type"=>"product"]); $GLOBALS["wp_query"]->is_main_query=true; do_action("wp"); };
if($adm){ $srch($adm); $ok("busca da equipe não é registrada",(int)$wpdb->get_var("SELECT COUNT(*) FROM $t WHERE query_text='zzstaffterm'")===0); }
wp_set_current_user(0); $wpdb->query("DELETE FROM $t WHERE query_text='zzstaffterm'");
// MUNDO-181: limites configuráveis; produtos disponíveis ≠ unidades em estoque ≠ estoque desconhecido.
foreach(get_posts(["post_type"=>"product","s"=>"zzlow","numberposts"=>-1,"post_status"=>"any"]) as $zz) wp_delete_post($zz->ID,true);
$mk=function($n,$manage,$qty){ $x=new WC_Product_Simple(); $x->set_name($n); $x->set_status("publish"); $x->set_regular_price("10"); $x->set_manage_stock($manage); if($manage)$x->set_stock_quantity($qty); $x->set_stock_status("instock"); $x->save(); return $x; };
$p1=$mk("Zzlow controlado",true,4); $p2=$mk("Zzlow livre",false,0); $row=[["query_text"=>"zzlow","searches"=>5,"zero"=>0]];
$l=ap2_search_low_stock($row,3,2)[0]??null; $ok("pouco estoque separa produtos, unidades e desconhecido",$l && $l["products"]===2 && $l["units"]===4 && $l["unknown"]===1,json_encode($l));
$ok("limite de buscas configurável",ap2_search_low_stock($row,6,2)===[]);
$ok("limite de produtos configurável",ap2_search_low_stock($row,3,1)===[] && count(ap2_search_low_stock($row,3,5))===1);
$ok("limites lidos dos filtros (e padrão 3/2)",ap2_search_thresholds([])===[3,2] && ap2_search_thresholds(["min_buscas"=>"5","max_produtos"=>"0"])===[5,0]);
$p1->delete(true); $p2->delete(true); foreach(get_posts(["post_type"=>"product","s"=>"zzlow","numberposts"=>-1,"post_status"=>"any"]) as $zz) wp_delete_post($zz->ID,true);
// R3 (MUNDO-180): janelas consecutivas semiabertas em datas locais; cada dia pertence a um único período.
$wpdb->query("DELETE FROM $t"); $n=0;
$add=function($age,$q,$count,$dev="m",$type="search",$session="s1",$order=0) use($wpdb,$t,&$n){ $wpdb->insert($t,["day"=>(new DateTimeImmutable("today",wp_timezone()))->modify("-$age days")->format("Y-m-d"),"created_at"=>gmdate("Y-m-d H:i:s"),"event_type"=>$type,"event_key"=>"r3".(++$n),"session_hash"=>$session,"query_text"=>$q,"result_count"=>$count,"device"=>$dev,"order_id"=>$order]); };
foreach([6,7,13,14] as $age) $add($age,"d$age",1);
$names=function($offset){ $x=array_column(agce_ja_report(7,100,"",$offset)["queries"],"query_text"); sort($x); return $x; };
$ok("período atual vai de hoje a D-6",$names(0)===["d6"],json_encode($names(0)));
$ok("período anterior vai de D-7 a D-13",$names(7)===["d13","d7"],json_encode($names(7)));
$ok("intervalo e fuso informados",agce_ja_range(7)["since"]===agce_ja_range(7,7)["until_exclusive"] && agce_ja_range(7)["timezone"]===wp_timezone_string());
// R3 (MUNDO-181): totais independentes do limite das listas.
foreach([0,25,26,101] as $qty){ $wpdb->query("DELETE FROM $t"); $add(0,"misto",0); $add(0,"misto",1); for($i=0;$i<$qty;$i++) $add(0,"zero$i",0);
  $a=agce_ja_report(7,100,"m"); $d=agce_ja_report(7,100,"d")["totals"];
  $ok("totais com $qty termos sem resultado",$a["totals"]["unmet_terms"]===$qty && $a["totals"]["terms"]===$qty+1 && $a["totals"]["searches"]===$qty+2 && count($a["unmet"])===min(25,$qty) && $d["unmet_terms"]===0 && $d["searches"]===0, json_encode($a["totals"])); }
$wpdb->query("DELETE FROM $t"); $add(0,"a",1); $add(0,"b",1); $add(0,"a",0,"m","cart"); $add(0,"a",0,"m","paid","s1",999999999); $add(0,"b",0,"m","paid","s1",999999999); $add(0,"c",1,"m","search","s2");
$x=agce_ja_report(7,1)["totals"];
$ok("pedido ligado a dois termos conta uma vez; conversão por visitante",$x["orders"]===1 && $x["paid"]===1 && $x["terms"]===3 && $x["searched"]===2 && $x["carted"]===1 && $x["bought"]===1 && $x["carts"]===1, json_encode($x));
ob_start(); $blocks=ap2_search_blocks(["periodo"=>7]); ob_end_clean();
$ok("tela mostra — quando não há período anterior registrado",$blocks[0]["items"][1]["value"]==="—",json_encode($blocks[0]["items"][1]));
// MUNDO-180: receita vem de pedidos pagos reais (sintéticos), menos reembolso; CSV respeita o aparelho e não corta termos.
$wpdb->query("DELETE FROM $t");
$ro=wc_create_order(); $ro->set_total(200); $ro->set_status("processing"); $ro->save();
$add(0,"receita",1,"m","search","s9"); $add(0,"receita",0,"m","paid","s9",$ro->get_id()); $add(0,"receita",0,"m","paid","s9",$ro->get_id()); $add(0,"mesa",1,"d","search","s8");
$rep=agce_ja_report(7,100)["totals"]; $ok("receita do pedido pago conta uma vez",$rep["revenue"]==200.0,json_encode($rep));
wc_create_refund(["order_id"=>$ro->get_id(),"amount"=>50]); $ok("reembolso é descontado",agce_ja_report(7,100)["totals"]["revenue"]==150.0);
for($i=0;$i<1100;$i++) $add(0,"massa$i",1,"m");
wp_set_current_user($adm); ArchGTi\Panel2\Registry::load(); $run=ArchGTi\Panel2\Registry::get("buscas-clientes")["actions"]; $run=(is_callable($run)?$run():$run)["exportar"]["run"];
$csv=fn($dev)=>base64_decode($run(["periodo"=>7,"dispositivo"=>$dev])["download"]["base64"]);
$m=$csv("m"); $d=$csv("d"); $ok("CSV filtra por aparelho",str_contains($d,'"mesa"') && !str_contains($d,'"receita"') && !str_contains($m,'"mesa"'));
$ok("CSV não corta em 1000 termos",substr_count($m,"\n")===1102,(string)substr_count($m,"\n"));
wp_set_current_user(0); $ro->delete(true);
$o->delete(true); $wpdb->query("DELETE FROM $t"); echo $fails?"$fails falha(s)\n":"tudo ok\n";
