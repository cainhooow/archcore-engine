<?php
defined('ABSPATH') || exit;
/** Offline authorized package: never fetch arbitrary remote URLs during migration. */
function agr_prepare_extras($raw) {
    $out=['replies'=>[],'photos'=>[]];
    if(isset($raw['replies']) && (!is_array($raw['replies']) || count($raw['replies'])>100))return agr_error('Respostas inválidas (até 100).');
    $seen=[];
    foreach($raw['replies']??[] as $reply){
        $id=$reply['id']??'';$d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($reply['created_at_gmt']??''),new DateTimeZone('UTC'));
        if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$id)||isset($seen[$id])||!$d||$d->format('Y-m-d H:i:s')!==$reply['created_at_gmt']||!is_string($reply['author']??null)||!is_string($reply['comment']??null)||!trim($reply['comment'])||strlen($reply['comment'])>10000||!in_array($reply['status']??'',['approved','pending','spam','trash'],true))return agr_error('Resposta incompleta; preserve ID, autor, data UTC e status explícitos.');
        $seen[$id]=true;$out['replies'][]=$reply;
    }
    // Legacy remote URL fields remain in provenance until an authorized local package is supplied.
    if(isset($raw['photo_package']) && (!is_array($raw['photo_package'])||count($raw['photo_package'])>3))return agr_error('Pacote de fotos inválido (até três).');
    foreach($raw['photo_package']??[] as $photo){
        $proof=$photo['consent_reference']??'';$d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($photo['consent_at_gmt']??''),new DateTimeZone('UTC'));
        if(($photo['authorized']??false)!==true || !is_string($proof)||!trim($proof)||!$d||$d->format('Y-m-d H:i:s')!==$photo['consent_at_gmt']||!is_string($photo['base64']??null)||strlen($photo['base64'])>1400000)return agr_error('Foto sem pacote autorizado ou prova de consentimento.');
        $bytes=base64_decode($photo['base64'],true);if(!$bytes||strlen($bytes)>1024*1024)return agr_error('Foto inválida ou acima de 1 MiB.');
        require_once ABSPATH.'wp-admin/includes/file.php';$tmp=wp_tempnam('agr-import');if(!$tmp)return agr_error('Armazenamento temporário indisponível.',503);
        try{file_put_contents($tmp,$bytes);$result=agr_process_photo($tmp);}finally{@unlink($tmp);}
        if(is_wp_error($result))return $result;$out['photos'][]=$result+['consent_at'=>$photo['consent_at_gmt']];
    }
    return $out;
}
