<?php
namespace ArchGTi\MundoM\Core\Components;
defined('ABSPATH') || exit;
/** Native, escaped form controls. Validation and processing belong to the caller. */
final class FormFields {
    public static function register(Library $library): void {
        $library->register('field',['label'=>'Campo','tokens'=>['field','field.radius','field.height'],'render'=>static function($p){
            $id=$p['id']??wp_unique_id('ag-field-');
            $type=in_array($p['type']??'text',['text','email','number','tel','search','password'],true)?($p['type']??'text'):'text';
            $attrs=($p['attributes']??[])+['id'=>$id,'type'=>$type,'name'=>$p['name']??$id,'value'=>$p['value']??'','placeholder'=>$p['placeholder']??'','disabled'=>!empty($p['disabled']),'required'=>!empty($p['required'])];
            $attrs['id']=$id;$attrs['type']=$type;$attrs['class']='ag-input';
            return '<label class="ag-field" for="'.esc_attr($id).'">'.esc_html($p['label']??'Nome').'<input'.Library::attrs($attrs).'></label>';
        }]);
        $library->register('select',['label'=>'Seletor','render'=>static function($p){
            $id=$p['id']??wp_unique_id('ag-select-');$attrs=['class'=>'ag-input','id'=>$id,'name'=>$p['name']??$id,'disabled'=>!empty($p['disabled']),'required'=>!empty($p['required'])];
            $h='<label class="ag-field" for="'.esc_attr($id).'">'.esc_html($p['label']??'Tamanho').'<select'.Library::attrs($attrs).'>';
            foreach(($p['choices']??[''=>'Selecione','p'=>'P','m'=>'M','g'=>'G']) as $value=>$label)$h.='<option value="'.esc_attr((string)$value).'"'.((string)($p['value']??'')===(string)$value?' selected':'').'>'.esc_html((string)$label).'</option>';
            return $h.'</select></label>';
        }]);
        $library->register('checkbox',['label'=>'Checkbox','render'=>static function($p){
            $attrs=['type'=>'checkbox','name'=>$p['name']??'ag-consent','value'=>$p['value']??'1','checked'=>!empty($p['checked']),'disabled'=>!empty($p['disabled']),'required'=>!empty($p['required'])];
            return '<label class="ag-check"><input'.Library::attrs($attrs).'>'.esc_html($p['text']??'Receber novidades').'</label>';
        }]);
        $library->register('textarea',['label'=>'Área de texto','render'=>static function($p){
            $id=$p['id']??wp_unique_id('ag-textarea-');$attrs=['id'=>$id,'name'=>$p['name']??$id,'class'=>'ag-input','rows'=>max(2,min(20,(int)($p['rows']??3))),'placeholder'=>$p['placeholder']??'','disabled'=>!empty($p['disabled']),'required'=>!empty($p['required'])];
            return '<label class="ag-field" for="'.esc_attr($id).'">'.esc_html($p['label']??'Mensagem').'<textarea'.Library::attrs($attrs).'>'.esc_textarea($p['value']??'').'</textarea></label>';
        }]);
    }
}
