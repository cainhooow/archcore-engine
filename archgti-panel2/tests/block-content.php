<?php
// MUNDO-139: padrões sincronizados e menus de blocos. Cria e remove os próprios dados.
$_SERVER["HTTP_HOST"]="localhost"; require "/var/www/html/wp-load.php"; global $wpdb; $fails=0;
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$admin=get_users(["role"=>"administrator","number"=>1,"fields"=>"ID"])[0]; wp_set_current_user($admin);
$call=function($method,$path,$body=null){ $r=new WP_REST_Request($method,"/archpanel/v2".explode("?",$path)[0]); parse_str((string)(explode("?",$path)[1]??""),$q); $r->set_query_params($q); if($body!==null){ $r->set_header("content-type","application/json"); $r->set_body(wp_json_encode($body)); } $r->set_header("x-wp-nonce",wp_create_nonce("wp_rest")); $res=rest_do_request($r); return [$res->get_status(),$res->get_data()]; };
$raw='<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Frete <strong>grátis</strong></p><!-- /wp:paragraph --></div><!-- /wp:group -->';
$id=wp_insert_post(wp_slash(["post_type"=>"wp_block","post_status"=>"publish","post_title"=>"QA padrão","post_content"=>$raw]));
$content=fn()=>get_post($id)->post_content; $stored=$content();
$user=wp_insert_post(wp_slash(["post_type"=>"page","post_status"=>"publish","post_title"=>"QA usa","post_content"=>'<!-- wp:block {"ref":'.$id.'} /-->']));
[$s,$d]=$call("GET","/r/padroes-sincronizados/$id"); $v=$d["values"]??[];
$ok("estrutura navegável e uso",$s===200 && str_contains($v["structure"],"— ") && str_contains($v["structure"],"Frete grátis") && $v["uses"]==="1 conteúdo",wp_json_encode($d));
[$s,$u]=$call("PUT","/r/padroes-sincronizados/$id",["values"=>["title"=>"QA renomeado"],"revision"=>$d["revision"]??""]);
$ok("renomear não altera os blocos",$s===200 && get_post($id)->post_title==="QA renomeado" && $content()===$stored,"$s ".wp_json_encode($u));
wp_update_post(wp_slash(["ID"=>$id,"post_content"=>$raw])); wp_update_post(wp_slash(["ID"=>$id,"post_content"=>str_replace("grátis","pago",$raw)]));
[$s,$h]=$call("GET","/r/padroes-sincronizados/$id/revisoes"); $rev=0;
foreach($h["items"]??[] as $i){ if(str_contains(wp_get_post_revision($i["id"])->post_content,"grátis")){ $rev=$i["id"]; break; } }
[,$sel]=$call("GET","/r/padroes-sincronizados/$id/revisoes?revision=$rev");
[$s,$x]=$call("POST","/r/padroes-sincronizados/$id/revisoes",["revision"=>$rev,"version"=>$sel["version"]??"","selectedVersion"=>$sel["selectedVersion"]??"","confirm"=>true]);
clean_post_cache($id); $ok("restaura revisão preservando blocos",$s===200 && $content()===$stored,"$s ".wp_json_encode($x));
$ok("revisão não vale em outra tela",$call("GET","/r/paginas/$id/revisoes")[0]===404 && $call("GET","/r/menus-de-blocos/$id")[0]===404);
$nav=wp_insert_post(wp_slash(["post_type"=>"wp_navigation","post_status"=>"publish","post_title"=>"QA menu","post_content"=>'<!-- wp:navigation-link {"label":"Camisetas","url":"/camisetas"} /-->']));
[$s,$d]=$call("GET","/r/menus-de-blocos/$nav"); $ok("menu de blocos lista rótulo e destino",$s===200 && str_contains($d["values"]["structure"],"Camisetas → /camisetas"),wp_json_encode($d));
[,$d]=$call("GET","/r/padroes-sincronizados/$id"); $token=$d["revision"];
$call("PUT","/r/padroes-sincronizados/$id",["values"=>["title"=>"QA <script>x()</script>limpo"],"revision"=>$token]);
$ok("título é higienizado",get_post($id)->post_title==="QA limpo",get_post($id)->post_title);
$other=wp_insert_user(["user_login"=>"qalock".time(),"user_pass"=>wp_generate_password(),"role"=>"administrator"]);
update_post_meta($id,"_edit_lock",time().":".$other); [,$d]=$call("GET","/r/padroes-sincronizados/$id"); $token=$d["revision"];
[$s]=$call("PUT","/r/padroes-sincronizados/$id",["values"=>["title"=>"QA conflito"],"revision"=>$token]);
$ok("em edição por outra pessoa: recusa",$s===409 && get_post($id)->post_title==="QA limpo","$s"); delete_post_meta($id,"_edit_lock");
[,$d]=$call("GET","/r/padroes-sincronizados/$id"); $token=$d["revision"]; $menu=$call("GET","/r/menus-de-blocos/$nav")[1]["revision"];
$editor=wp_insert_user(["user_login"=>"qa139".time(),"user_pass"=>wp_generate_password(),"role"=>"contributor"]); get_user_by("id",$editor)->add_cap("archpanel_access"); wp_set_current_user($editor);
$codes=[$call("GET","/r/menus-de-blocos/$nav")[0],$call("PUT","/r/menus-de-blocos/$nav",["values"=>["title"=>"x"],"revision"=>$menu])[0],$call("PUT","/r/padroes-sincronizados/$id",["values"=>["title"=>"x"],"revision"=>$token])[0],$call("GET","/r/padroes-sincronizados/$id/revisoes")[0]];
$ok("com acesso ao painel e sem permissão no objeto: 403 e nada muda",$codes===[403,403,403,403] && get_post($id)->post_title==="QA limpo" && get_post($nav)->post_title==="QA menu",wp_json_encode($codes));
require_once ABSPATH."wp-admin/includes/user.php"; wp_set_current_user($admin); wp_delete_user($editor); wp_delete_user($other); foreach([$id,$user,$nav] as $p) wp_delete_post($p,true);
echo $fails?"$fails falha(s)\n":"tudo ok\n";
