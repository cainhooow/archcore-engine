<?php
// MUNDO-191: structured identity, image validation, icon sizes, /favicon.ico ownership and restore. Lab only.
$_SERVER["HTTP_HOST"]="172.25.0.3"; require "/var/www/html/wp-load.php"; require_once ABSPATH."wp-admin/includes/image.php";
wp_set_current_user((int)get_users(["role"=>"administrator","number"=>1,"fields"=>"ID"])[0]);
$fails=0; $ok=function($n,$c,$d="") use(&$fails){ echo ($c?"ok   ":"FAIL ").$n.($c?"":" ".$d)."\n"; if(!$c)$fails++; };
$before=["blogname"=>get_option("blogname"),"site_icon"=>get_option("site_icon"),"agce_identity_logo"=>get_option("agce_identity_logo"),"agce_identity_previous"=>get_option("agce_identity_previous"),"agce_favicon_hash"=>get_option("agce_favicon_hash"),"agce_favicon_state"=>get_option("agce_favicon_state")];
delete_option("agce_identity_previous"); delete_option("agce_favicon_hash");
$dir=sys_get_temp_dir()."/agce-fav-".getmypid(); mkdir($dir); $ico=$dir."/favicon.ico"; add_filter("agce_favicon_path",static fn()=>$ico);
$made=[]; $image=function($w,$h) use(&$made){ $im=imagecreatetruecolor($w,$h); imagefill($im,0,0,imagecolorallocate($im,20,20,20)); $u=wp_upload_dir(); $f=$u["path"]."/agce-test-{$w}x{$h}-".count($made).".png"; imagepng($im,$f); $id=wp_insert_attachment(["post_mime_type"=>"image/png","post_title"=>"agce test","post_status"=>"inherit"],$f); wp_update_attachment_metadata($id,["width"=>$w,"height"=>$h,"file"=>_wp_relative_upload_path($f),"sizes"=>[]]); return $made[]=$id; };

$good=$image(600,600); $second=$image(512,512); $wide=$image(600,300); $small=$image(200,200); $tiny=$image(80,80);
$ok("ícone válido aceito",agce_identity_problem($good,"icon")==="");
$ok("ícone retangular recusado",strpos(agce_identity_problem($wide,"icon"),"quadrado")!==false);
$ok("ícone pequeno recusado",strpos(agce_identity_problem($small,"icon"),"512")!==false);
$ok("anexo inexistente recusado",agce_identity_problem(999999,"icon")!=="" && agce_identity_image(999999)===null);
$ok("logo retangular aceito",agce_identity_problem($wide,"logo")==="");
$ok("logo minúsculo recusado",agce_identity_problem($tiny,"logo")!=="");

$r=agce_identity_save(["name"=>"Loja Teste","logo"=>$wide,"icon"=>$good]);
$ok("configuração válida salva",$r===true && (int)get_option("site_icon")===$good && get_option("blogname")==="Loja Teste",is_wp_error($r)?$r->get_error_message():"");
$sizes=wp_get_attachment_metadata($good)["sizes"];
$ok("tamanhos do ícone gerados",!array_diff(["site_icon-32","site_icon-180","site_icon-192","site_icon-270"],array_keys($sizes)));
$ok("link de 32px usa a versão de 32px",strpos(get_site_icon_url(32),"32x32")!==false,get_site_icon_url(32));
$bytes=file_exists($ico)?file_get_contents($ico):""; $head=$bytes?unpack("vzero/vtype/vcount",$bytes):[];
$ok("favicon.ico escrito e válido",($head["type"]??0)===1 && ($head["count"]??0)===2 && substr($bytes,6+32,8)==="\x89PNG\r\n\x1a\n");

$r=agce_identity_save(["name"=>"Loja Teste","logo"=>$wide,"icon"=>$wide]);
$ok("troca inválida não altera nada",is_wp_error($r) && isset(((array)$r->get_error_data()["fields"])["icon"]) && (int)get_option("site_icon")===$good);
$r=agce_identity_save(["name"=>"Loja Teste","logo"=>$wide,"icon"=>0]); $ok("remover o ícone é recusado",is_wp_error($r) && (int)get_option("site_icon")===$good);
$old=hash_file("sha256",$ico);
agce_identity_save(["name"=>"Loja Dois","logo"=>0,"icon"=>$second]);
$ok("troca regrava o favicon.ico próprio",(int)get_option("site_icon")===$second && hash_file("sha256",$ico)===get_option("agce_favicon_hash"));
agce_identity_save(["restore"=>true]);
$ok("restaurar volta nome, logo e ícone",get_option("blogname")==="Loja Teste" && (int)get_option("site_icon")===$good && (int)get_option("agce_identity_logo")===$wide);

file_put_contents($ico,"arquivo de outra origem");
$ok("arquivo alheio nunca é substituído",agce_identity_sync_favicon()==="foreign" && file_get_contents($ico)==="arquivo de outra origem");
$ok("falha fica registrada e o lojista é avisado em português",get_option("agce_favicon_state")==="foreign" && str_contains(agce_identity_favicon_notice(),"Peça ajuda"));
$ok("favicon.ico com cache curto",str_contains((string)@file_get_contents($dir."/.htaccess"),"max-age=3600"));

$g=agce_business_schema()["@graph"]; $of=static fn($t)=>array_values(array_filter($g,static fn($n)=>$n["@type"]===$t));
$org=$of("Organization")[0]??[];
$ok("uma Organization com logo oficial",count($of("Organization"))===1 && ($org["@id"]??"")===home_url("/#organization") && ($org["logo"]["url"]??"")===wp_get_attachment_url($wide));
$ok("lojas apontam para a Organization",count($of("ClothingStore"))>0 && !array_filter($of("ClothingStore"),static fn($n)=>($n["parentOrganization"]["@id"]??"")!==home_url("/#organization")));
$front=agce_identity_graph([],true); $ok("WebSite na inicial com publisher",count($front)===2 && $front[1]["@type"]==="WebSite" && $front[1]["publisher"]["@id"]===home_url("/#organization"));
update_option("agce_identity_logo",0); update_option("site_icon",999999);
$ok("sem imagem válida o logo é omitido",!isset(agce_identity_graph([],false)[0]["logo"]));

$screen=\ArchGTi\Panel2\Registry::get("config-identidade","settings"); $ok("tela registrada no ArchPanel",$screen && $screen["cap"]==="manage_options");

foreach($made as $id) wp_delete_attachment($id,true); @unlink($ico); @unlink($dir."/.htaccess"); @rmdir($dir);
foreach($before as $k=>$v) false===$v?delete_option($k):update_option($k,$v);
echo $fails?"$fails falha(s)\n":"tudo ok\n"; exit($fails?1:0);
