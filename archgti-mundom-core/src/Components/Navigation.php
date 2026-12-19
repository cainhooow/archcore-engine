<?php
namespace ArchGTi\MundoM\Core\Components;
defined('ABSPATH') || exit;
/** Data-driven navigation and table components. Business queries stay with consumers. */
final class Navigation {
    public static function register(Library $library): void {
        $library->register('pagination',['label'=>'Paginação','render'=>static function($p){
            $total=max(1,min(10000,(int)($p['total']??3)));$current=max(1,min($total,(int)($p['current']??1)));
            $h='<nav class="ag-pagination" aria-label="'.esc_attr($p['label']??'Paginação').'" data-current="'.$current.'" data-total="'.$total.'"><button class="ag-button ag-button-secondary" type="button" data-ag-page="previous"'.($current===1?' disabled':'').'>Anterior</button><span data-ag-pages>';
            $pages=array_values(array_unique(array_merge([1],range(max(1,$current-2),min($total,$current+2)),[$total])));sort($pages);$previous=0;
            foreach($pages as $page){if($previous&&$page>$previous+1)$h.='<span aria-hidden="true">…</span>';$h.='<button class="ag-button'.($page!==$current?' ag-button-secondary':'').'" type="button" data-ag-page="'.$page.'"'.($page===$current?' aria-current="page"':'').'>'.$page.'</button>';$previous=$page;}
            return $h.'</span><button class="ag-button ag-button-secondary" type="button" data-ag-page="next"'.($current===$total?' disabled':'').'>Próxima</button><span data-ag-page-label role="status">Página '.$current.' de '.$total.'</span></nav>';
        }]);
        $library->register('table',['label'=>'Tabela','render'=>static function($p){
            $columns=$p['columns']??['product'=>'Produto','status'=>'Estado','value'=>'Valor'];
            $rows=$p['rows']??[['product'=>'Camisa essencial','status'=>'Disponível','value'=>'R$ 89,99']];
            $h='<div class="ag-table-wrap"><table class="ag-table"><caption>'.esc_html($p['caption']??'Resumo ilustrativo').'</caption><thead><tr>';
            foreach($columns as $label)$h.='<th scope="col">'.esc_html((string)$label).'</th>';
            $h.='</tr></thead><tbody>';foreach($rows as $row){$h.='<tr>';foreach($columns as $key=>$label)$h.='<td>'.esc_html((string)($row[$key]??'')).'</td>';$h.='</tr>';}
            return $h.'</tbody></table></div>';
        }]);
        $library->register('tabs',['label'=>'Abas','render'=>static function($p){
            $id=wp_unique_id('ag-tabs-');$items=array_values($p['items']??[['label'=>'Descrição','content'=>'Conteúdo da descrição.'],['label'=>'Informações','content'=>'Informações complementares.']]);$selected=max(0,min(count($items)-1,(int)($p['selected']??0)));
            $h='<section class="ag-tabs" data-ag-component="tabs"><div role="tablist" aria-label="'.esc_attr($p['label']??'Detalhes').'">';
            foreach($items as $i=>$item)$h.='<button type="button" id="'.$id.'-'.$i.'" role="tab" aria-selected="'.($i===$selected?'true':'false').'" aria-controls="'.$id.'-panel-'.$i.'" tabindex="'.($i===$selected?'0':'-1').'">'.esc_html($item['label']??'').'</button>';
            $h.='</div>';foreach($items as $i=>$item)$h.='<div id="'.$id.'-panel-'.$i.'" role="tabpanel" aria-labelledby="'.$id.'-'.$i.'"'.($i!==$selected?' hidden':'').'>'.wp_kses_post($item['content']??'').'</div>';
            return $h.'</section>';
        }]);
    }
}
