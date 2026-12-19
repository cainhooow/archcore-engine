<?php
namespace ArchGTi\MundoM\Core\Theme;
use ArchGTi\MundoM\Core\Config\Registry;
defined('ABSPATH') || exit;
/**
 * Temporary WP Dark Mode adapter, verified with 5.3.21.
 * Protects only the Core's own semantic variables. Does not recolor the DOM,
 * change WP Dark Mode settings, or affect unrelated CSS variables.
 */
final class Compatibility {
    public static function boot(): void {
        add_filter('wp_dark_mode_excluded_elements',static function($selectors){
            $own='.ag-admin, .ag-admin *';
            return is_string($selectors)&&trim($selectors)!==''?$selectors.', '.$own:$own;
        });
    }
    public static function css(Registry $registry): string {
        $tokens=[];
        foreach($registry->fields() as $field)if($field['type']==='color'&&!empty($field['public'])&&!empty($field['css']))$tokens[$field['css']]=true;
        $tokens['--ag-surface']=true;
        $rules=[];
        foreach(array_keys($tokens) as $token)foreach(['bg','text','border'] as $role)$rules[]='--wp-dark-mode-'.$role.$token.':var('.$token.')';
        $rules[]='--wp-dark-mode-bgimg--ag-surface:var(--ag-surface)';
        // More specific than WP Dark Mode's :root proxy declarations, regardless
        // of whether its stylesheet processing finishes before or after DOM load.
        return 'html:root{'.implode(';',$rules).'}';
    }
}
