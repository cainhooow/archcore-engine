<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Preferences {
    public static function theme(): string {
        $theme = get_user_meta(get_current_user_id(), '_archpanel_theme', true);
        return in_array($theme, ['dark','light','system'], true) ? $theme : 'system';
    }
    public static function enabled(): bool { return get_user_meta(get_current_user_id(), '_archpanel_enabled', true) === '1'; }
    public function boot(): void { add_action('admin_post_archpanel_preferences', [$this,'save']); }
    public function save(): void {
        if (!current_user_can('read')) wp_die('Acesso negado.', '', ['response'=>403]);
        check_admin_referer('archpanel_preferences');
        $theme = isset($_POST['theme']) && is_string($_POST['theme']) ? sanitize_key(wp_unslash($_POST['theme'])) : self::theme();
        if (!in_array($theme, ['dark','light','system'], true)) wp_die('Tema inválido.', '', ['response'=>422]);
        update_user_meta(get_current_user_id(), '_archpanel_theme', $theme);
        if (isset($_POST['shortcuts_present'])) {
            $input = $_POST['shortcuts'] ?? [];
            if (!is_array($input) || count($input)>24 || array_filter($input,static fn($id)=>!is_string($id))) wp_die('Atalhos inválidos.','',['response'=>422]);
            $allowed = array_keys(archpanel()->registry()->actions());
            update_user_meta(get_current_user_id(),'_archpanel_shortcuts',array_values(array_intersect($allowed,array_map('sanitize_key',wp_unslash($input)))));
        }
        if (isset($_POST['enabled']) && $_POST['enabled']==='1' && Mode::value()==='pilot') update_user_meta(get_current_user_id(), '_archpanel_enabled', '1');
        $return = isset($_POST['return']) && is_string($_POST['return']) ? wp_validate_redirect(wp_unslash($_POST['return']), Registry::url('preferences')) : Registry::url('preferences');
        wp_safe_redirect($return); exit;
    }
    public static function page(): void {
        echo '<div class="ap-page-heading"><div><h1>Preferências</h1><p>Aparência e atalhos valem só para a sua conta e não mudam a loja.</p></div></div><section class="ap-card ap-form-card"><h2>Aparência e navegação</h2>';
        self::form();
        Mode::form();
        echo '<details class="ap-disclosure"><summary>Ajuda para o suporte técnico</summary><p class="ap-muted">A recuperação de emergência é operacional: um administrador com acesso ao servidor pode usar WP-CLI ou definir <code>ARCHPANEL_DISABLED</code> no wp-config.php.</p></details></section>';
    }
    public static function form(bool $compact = false): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="ap-preferences"><input type="hidden" name="action" value="archpanel_preferences">';
        wp_nonce_field('archpanel_preferences');
        echo '<label>Tema<select name="theme">';
        foreach (['system'=>'Sistema','dark'=>'Escuro','light'=>'Claro'] as $value=>$label) echo '<option value="'.esc_attr($value).'" '.selected(self::theme(), $value, false).'>'.esc_html($label).'</option>';
        echo '</select></label>';
        if (!$compact) {
            if(Mode::value()==='pilot'&&!self::enabled())echo '<input type="hidden" name="enabled" value="1"><p class="ap-muted">Ao salvar, o ArchPanel será ativado para a sua conta no piloto. A recuperação operacional permanece restrita ao administrador do servidor.</p>';
            echo '<fieldset><legend>Atalhos do dashboard</legend><input type="hidden" name="shortcuts_present" value="1">';
            foreach (archpanel()->registry()->actions() as $id=>$action) echo '<label class="ap-checkbox"><input type="checkbox" name="shortcuts[]" value="'.esc_attr($id).'" '.checked(in_array($id,self::shortcuts(),true),true,false).'>'.esc_html($action['label']).'</label>';
            echo '</fieldset>';
        }
        echo '<button type="submit" class="ap-button">Salvar preferências</button></form>';
    }
    public static function shortcuts(): array {
        $saved = get_user_meta(get_current_user_id(),'_archpanel_shortcuts',true);
        return is_array($saved)?$saved:['product','order','coupon','media'];
    }
}
