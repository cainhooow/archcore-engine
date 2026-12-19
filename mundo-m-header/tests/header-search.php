<?php
// mundo-m-header: busca AJAX (nonce, termo, limites) no laboratório. O IP é trocado por plugin_gate.php_suite.
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; $fails=0;
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$home="http://".$_SERVER["HTTP_HOST"]; $http=function($u,$b=null){ $c=curl_init($u); curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>20]); if($b!==null){curl_setopt($c,CURLOPT_POSTFIELDS,http_build_query($b));} $o=curl_exec($c); $code=curl_getinfo($c,CURLINFO_HTTP_CODE); return [$code,$o]; };
$html=$http($home."/lab-header/")[1];
$ok("cabeçalho renderiza o modal de busca",strpos($html,'id="search-input"')!==false && strpos($html,'id="open-search-btn"')!==false);
preg_match('/"nonce":"([a-z0-9]+)"/',$html,$m); $nonce=$m[1]??''; $ok("nonce localizado",$nonce!=='');
$p=get_posts(["post_type"=>"product","numberposts"=>1,"post_status"=>"publish"])[0]; $term=strtolower(explode(" ",$p->post_title)[0]);
$post=function($t,$n) use($home,$http){ [$c,$o]=$http($home."/wp-admin/admin-ajax.php",["action"=>"search_products","nonce"=>$n,"search_term"=>$t]); return [$c,json_decode($o,true)]; };
[$c,$j]=$post($term,$nonce); $ok("termo real retorna produto com URL do mesmo host",$c===200 && !empty($j["success"]) && !empty($j["data"][0]["url"]) && strpos($j["data"][0]["url"],$home)===0,json_encode($j));
[$c,$j]=$post($term,"deadbeef"); $ok("nonce inválido é recusado",$c>=400 || empty($j["success"]));
[$c,$j]=$post(str_repeat("a",200),$nonce); $ok("termo gigante é recusado (400)",$c===400 && empty($j["success"]));
echo $fails?"FALHOU\n":"tudo ok\n"; exit($fails?1:0);
