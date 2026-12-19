<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** Componentes estruturais nativos. Classes `ac-*` vêm do CSS por tokens; nada de estilo livre. */
final class Components {
    private const SP=['0','4','8','12','16','24','32','48','64','72'];
    public static function register(Registry $r): void {
        $gap=['type'=>'enum','options'=>self::SP,'default'=>'16','responsive'=>true];
        $r->component('container',['label'=>'Container','category'=>'layout','container'=>true,
            'props'=>['tag'=>['type'=>'enum','options'=>['div','section','main','aside','nav'],'default'=>'div'],
                'gap'=>$gap,'pad'=>['type'=>'enum','options'=>self::SP,'default'=>'0','responsive'=>true],
                'surface'=>['type'=>'enum','options'=>['none','white','gray','cement-l','cement-d','ink','surface','surface2'],'default'=>'none'],
                'width'=>['type'=>'enum','options'=>['full','wrap','narrow'],'default'=>'full'],
                'radius'=>['type'=>'enum','options'=>['none','md','lg','xl'],'default'=>'none'],
                'label'=>['type'=>'string','max'=>80,'default'=>'']],
            'render'=>static fn($p,$c,$m)=>sprintf('<%1$s class="ac-container" data-ac="%2$s" data-gap="%3$s" data-pad="%4$s" data-surface="%5$s" data-radius="%6$s" data-width="%9$s"%7$s>%8$s</%1$s>',
                esc_attr($p['tag']),esc_attr($m['id']),esc_attr($p['gap']),esc_attr($p['pad']),esc_attr($p['surface']),esc_attr($p['radius']),
                $p['label']!==''&&$p['tag']!=='div'?' aria-label="'.esc_attr($p['label']).'"':'',$c,esc_attr($p['width']??'full')),'assets'=>['ac-layout']]);
        $r->component('grid',['label'=>'Grade','category'=>'layout','container'=>true,
            'props'=>['cols'=>['type'=>'int','min'=>1,'max_v'=>6,'default'=>3,'responsive'=>true],'gap'=>$gap],
            'render'=>static fn($p,$c,$m)=>'<div class="ac-grid" data-ac="'.esc_attr($m['id']).'" data-cols="'.(int)$p['cols'].'" data-gap="'.esc_attr($p['gap']).'"'
                .(isset($m['responsive']['mobile']['cols'])?' data-cols-m="'.(int)$m['responsive']['mobile']['cols'].'"':'')
                .(isset($m['responsive']['tablet']['cols'])?' data-cols-t="'.(int)$m['responsive']['tablet']['cols'].'"':'').'>'.$c.'</div>','assets'=>['ac-layout']]);
        $r->component('heading',['label'=>'Título','category'=>'content',
            'props'=>['text'=>['type'=>'string','max'=>160,'default'=>''],'level'=>['type'=>'int','min'=>1,'max_v'=>6,'default'=>2],'align'=>['type'=>'enum','options'=>['start','center','end'],'default'=>'start','responsive'=>true]],
            'render'=>static fn($p)=>$p['text']===''?'':sprintf('<h%1$d class="ac-heading" data-align="%2$s">%3$s</h%1$d>',(int)$p['level'],esc_attr($p['align']),esc_html($p['text'])),'assets'=>['ac-layout']]);
        $r->component('text',['label'=>'Texto','category'=>'content',
            'props'=>['html'=>['type'=>'rich','max'=>5000,'default'=>'']],
            'render'=>static fn($p)=>$p['html']===''?'':'<div class="ac-text">'.wp_kses($p['html'],Schema::rich()).'</div>','assets'=>['ac-layout']]);
        $r->component('image',['label'=>'Imagem','category'=>'content',
            'props'=>['media'=>['type'=>'media','default'=>0],'alt'=>['type'=>'string','max'=>200,'default'=>''],'size'=>['type'=>'enum','options'=>['medium','large','full'],'default'=>'large'],'eager'=>['type'=>'bool','default'=>false]],
            'render'=>static function($p){
                if(!$p['media'])return '';
                $a=['loading'=>$p['eager']?'eager':'lazy','decoding'=>'async','class'=>'ac-image'];
                if($p['alt']!=='')$a['alt']=$p['alt'];
                return wp_get_attachment_image((int)$p['media'],$p['size'],false,$a);
            },'assets'=>['ac-layout']]);
        $r->component('button',['label'=>'Botão','category'=>'content',
            'props'=>['text'=>['type'=>'string','max'=>60,'default'=>'Continuar'],'href'=>['type'=>'url','default'=>''],'variant'=>['type'=>'enum','options'=>['primary','secondary','ghost','accent'],'default'=>'primary']],
            'render'=>static fn($p)=>$p['href']===''?'':'<a class="ac-btn ac-btn--'.esc_attr($p['variant']).'" href="'.esc_url($p['href']).'">'.esc_html($p['text']).'</a>','assets'=>['ac-layout']]);
        $r->component('columns',['label'=>'Colunas','category'=>'layout','container'=>true,'allowed_children'=>['container'],
            'props'=>['cols'=>['type'=>'int','min'=>2,'max_v'=>4,'default'=>2,'responsive'=>true],'gap'=>$gap],
            'render'=>static fn($p,$c,$m)=>'<div class="ac-columns" data-ac="'.esc_attr($m['id']).'" data-cols="'.(int)$p['cols'].'" data-gap="'.esc_attr($p['gap']).'"'
                .(isset($m['responsive']['tablet']['cols'])?' data-cols-t="'.(int)$m['responsive']['tablet']['cols'].'"':'')
                .(isset($m['responsive']['mobile']['cols'])?' data-cols-m="'.(int)$m['responsive']['mobile']['cols'].'"':'').'>'.$c.'</div>','assets'=>['ac-layout']]);
        $r->component('divider',['label'=>'Divisor','category'=>'content',
            'props'=>['line'=>['type'=>'enum','options'=>['solid','dashed'],'default'=>'solid'],'weight'=>['type'=>'enum','options'=>['1','2','4'],'default'=>'1'],'length'=>['type'=>'enum','options'=>['full','short'],'default'=>'full']],
            'render'=>static fn($p)=>'<hr class="ac-divider" data-line="'.esc_attr($p['line']).'" data-weight="'.esc_attr($p['weight']).'" data-length="'.esc_attr($p['length']).'">','assets'=>['ac-layout']]);
        $r->component('list',['label'=>'Lista','category'=>'content',
            'props'=>['items'=>['type'=>'text','max'=>2000,'default'=>"Primeiro item\nSegundo item"],'marker'=>['type'=>'enum','options'=>['bullet','number','check','none'],'default'=>'bullet']],
            'render'=>static function($p){
                $items=array_filter(array_map('trim',explode("\n",(string)$p['items'])),'strlen');
                if(!$items)return '';
                $tag=$p['marker']==='number'?'ol':'ul';
                return '<'.$tag.' class="ac-list" data-marker="'.esc_attr($p['marker']).'">'.implode('',array_map(static fn($i)=>'<li>'.esc_html($i).'</li>',$items)).'</'.$tag.'>';
            },'assets'=>['ac-layout']]);
        $r->component('video',['label'=>'Vídeo','category'=>'content',
            'props'=>['href'=>['type'=>'url','default'=>''],'title'=>['type'=>'string','max'=>120,'default'=>'Vídeo'],'poster'=>['type'=>'media','default'=>0]],
            'render'=>static function($p){
                // Só origens conhecidas: o endereço vira iframe montado aqui, nunca o texto informado.
                $u=(string)$p['href'];$src='';
                if(preg_match('#^https://(?:www\.)?(?:youtube\.com/(?:watch\?(?:[^\#]*&)?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#',$u,$x))$src='https://www.youtube-nocookie.com/embed/'.$x[1];
                elseif(preg_match('#^https://(?:www\.)?vimeo\.com/(\d{5,12})#',$u,$x))$src='https://player.vimeo.com/video/'.$x[1].'?dnt=1';
                if($src!=='')return '<div class="ac-video"><iframe src="'.esc_url($src).'" title="'.esc_attr($p['title']).'" loading="lazy" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
                if(!preg_match('#^https?://[^?\#]+\.mp4(?:$|[?\#])#i',$u))return '';
                $poster=$p['poster']?(string)wp_get_attachment_image_url((int)$p['poster'],'large'):'';
                return '<div class="ac-video"><video src="'.esc_url($u).'" aria-label="'.esc_attr($p['title']).'" controls playsinline preload="metadata"'.($poster!==''?' poster="'.esc_url($poster).'"':'').'></video></div>';
            },'assets'=>['ac-layout']]);
        $r->component('gallery',['label'=>'Galeria','category'=>'content',
            'props'=>['images'=>['type'=>'string','max'=>260,'default'=>'','control'=>'gallery','label'=>'Imagens'],'cols'=>['type'=>'int','min'=>1,'max_v'=>6,'default'=>3,'responsive'=>true],'crop'=>['type'=>'enum','options'=>['square','natural'],'default'=>'square'],'gap'=>$gap],
            'render'=>static function($p,$c,$m){
                $out='';
                foreach(array_slice(array_filter(array_map('absint',explode(',',(string)$p['images']))),0,24) as $id)$out.=wp_get_attachment_image($id,'medium_large',false,['loading'=>'lazy','decoding'=>'async']);
                if($out==='')return '';
                return '<div class="ac-gallery" data-crop="'.esc_attr($p['crop']).'" data-cols="'.(int)$p['cols'].'" data-gap="'.esc_attr($p['gap']).'"'
                    .(isset($m['responsive']['tablet']['cols'])?' data-cols-t="'.(int)$m['responsive']['tablet']['cols'].'"':'')
                    .(isset($m['responsive']['mobile']['cols'])?' data-cols-m="'.(int)$m['responsive']['mobile']['cols'].'"':'').'>'.$out.'</div>';
            },'assets'=>['ac-layout']]);
        $r->component('spacer',['label'=>'Espaço','category'=>'layout',
            'props'=>['size'=>['type'=>'enum','options'=>self::SP,'default'=>'24','responsive'=>true]],
            'render'=>static fn($p,$c,$m)=>'<div class="ac-spacer" aria-hidden="true" data-size="'.esc_attr($p['size']).'"></div>','assets'=>['ac-layout']]);
    }
}
