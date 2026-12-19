<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;
/** Read-only stock projection. No records, product status or order links are changed. */
final class Availability {
    public static function noRestock():bool {
        return function_exists('agce_sellable_only')?(bool)agce_sellable_only():'yes'===get_option('agce_sellable_only','no');
    }
    public static function stocked(\WC_Product $p):bool {
        if(!self::noRestock())return $p->is_in_stock();
        return $p->get_stock_status()==='instock'&&$p->is_in_stock()&&(!$p->managing_stock()||$p->get_stock_quantity()===null||$p->get_stock_quantity()>0);
    }
    public static function summary(\WC_Product $p,bool $detail=false):array {
        $available=0;$unavailable=0;$variations=[];
        if($p->is_type('variable')) {
            foreach($p->get_children() as $id){$v=wc_get_product($id);if(!$v)continue;$yes=$v->get_status()==='publish'&&self::stocked($v);$yes?$available++:$unavailable++;
                if($detail)$variations[]=['id'=>$id,'sku'=>$v->get_sku(),'name'=>wc_get_formatted_variation($v,true,false,true),'available'=>$yes,'quantity'=>$v->get_stock_quantity(),'stock_status'=>$v->get_stock_status(),'status'=>$v->get_status()];
            }
        }else{self::stocked($p)?$available++:$unavailable++;}
        $state=$available?($unavailable?'partial':'available'):'sold_out';
        $storefront=function_exists('agce_sellable_only')&&agce_sellable_only()&&function_exists('agce_unsellable_ids')?!in_array($p->get_id(),agce_unsellable_ids(),true):$available>0;
        return ['storefront_available'=>$storefront,'state'=>$state,'label'=>['available'=>'Disponível','partial'=>'Parcialmente disponível','sold_out'=>self::noRestock()?'Esgotado · sem reposição':'Sem estoque'][$state],'no_restock'=>self::noRestock(),'discontinued'=>self::noRestock()&&$state==='sold_out','available'=>$available,'unavailable'=>$unavailable,'variations'=>$variations];
    }
}
