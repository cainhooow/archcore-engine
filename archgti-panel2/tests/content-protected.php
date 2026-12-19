<?php
// MUNDO-139: conteúdo com senha, vínculos de menu e autosave separado das revisões.
$_SERVER["HTTP_HOST"]="localhost"; require "/var/www/html/wp-load.php"; $fails=0;
$ok=function($n,$c,$d='') use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$admin=get_users(["role"=>"administrator","number"=>1,"fields"=>"ID"])[0]; wp_set_current_user($admin);
$call=function($method,$path,$body=null){ $r=new WP_REST_Request($method,"/archpanel/v2".explode("?",$path)[0]); parse_str((string)(explode("?",$path)[1]??""),$q); $r->set_query_params($q); if($body!==null){ $r->set_header("content-type","application/json"); $r->set_body(wp_json_encode($body)); } $r->set_header("x-wp-nonce",wp_create_nonce("wp_rest")); $res=rest_do_request($r); return [$res->get_status(),$res->get_data()]; };
$id=wp_insert_post(["post_type"=>"page","post_status"=>"publish","post_title"=>"QA protegida","post_content"=>"<p>um</p>"]);
$put=function(array $v) use($call,$id){ [,$d]=$call("GET","/r/paginas/$id"); return $call("PUT","/r/paginas/$id",["values"=>$v,"revision"=>$d["revision"]??""]); };
[$s,$x]=$put(["password"=>"abre123"]); $ok("define senha",$s===200 && get_post($id)->post_password==="abre123","$s ".wp_json_encode($x));
[$s]=$put(["title"=>"QA protegida 2"]); $ok("editar outro campo mantém a senha",$s===200 && get_post($id)->post_password==="abre123");
[$s]=$put(["status"=>"private","password"=>"z"]); $ok("privado com senha é recusado",$s===422 && get_post($id)->post_status==="publish","$s");
$menu=wp_create_nav_menu("QA menu ".time()); wp_update_nav_menu_item($menu,0,["menu-item-object-id"=>$id,"menu-item-object"=>"page","menu-item-type"=>"post_type","menu-item-status"=>"publish"]);
[,$d]=$call("GET","/r/paginas/$id"); $ok("mostra o menu que aponta para a página",str_contains(wp_json_encode($d["values"]["_panels"]??[]),"QA menu"),wp_json_encode($d["values"]["_panels"]??null));
require_once ABSPATH."wp-admin/includes/post.php";
wp_create_post_autosave(["post_ID"=>$id,"post_type"=>"page","post_title"=>"QA autosave","content"=>"<p>rascunho automático</p>","post_content"=>"<p>rascunho automático</p>","excerpt"=>""]);
[,$h]=$call("GET","/r/paginas/$id/revisoes"); $auto=array_values(array_filter($h["items"]??[],fn($i)=>$i["autosave"]));
$ok("autosave aparece marcado e não altera a página",count($auto)===1 && get_post($id)->post_content==="<p>um</p>",wp_json_encode($h["items"]??null));
$c=wp_insert_user(["user_login"=>"qaauth".time(),"user_pass"=>wp_generate_password(),"role"=>"author"]); get_user_by("id",$c)->add_cap("archpanel_access");
$mine=wp_insert_post(["post_type"=>"post","post_status"=>"draft","post_author"=>$c,"post_title"=>"QA meu"]); get_user_by("id",$c)->remove_cap("publish_posts");
wp_set_current_user($c); [$s]=$call("GET","/r/paginas/$id"); $ok("autor não lê a senha de página alheia",$s===403,"$s");
require_once ABSPATH."wp-admin/includes/user.php"; wp_set_current_user($admin); wp_delete_user($c); wp_delete_nav_menu($menu); wp_delete_post($id,true); wp_delete_post($mine,true);
echo $fails?"$fails falha(s)\n":"tudo ok\n";
