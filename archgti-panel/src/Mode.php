<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Mode {
    public static function value(): string {
        $mode=get_option('archpanel_mode','full');
        return in_array($mode,['full','pilot','native'],true)?$mode:'full';
    }
    public static function enabled(): bool {
        return self::value()==='full'||(self::value()==='pilot'&&Preferences::enabled());
    }
    public function boot(): void { add_action('admin_post_archpanel_mode',[$this,'save']); }
    public function save(): void {
        if(!current_user_can('manage_options'))wp_die('Acesso negado.','',['response'=>403]);
        check_admin_referer('archpanel_mode');
        $mode=isset($_POST['mode'])&&is_string($_POST['mode'])?sanitize_key(wp_unslash($_POST['mode'])):'';
        if(!in_array($mode,['full','pilot'],true))wp_die('Modo inválido.','',['response'=>422]);
        update_option('archpanel_mode',$mode,false);
        wp_safe_redirect(Registry::url('preferences'));exit;
    }
    public static function form(): void {
        if(!current_user_can('manage_options'))return;
        if(self::value()==='native'){
            echo '<p class="ap-muted">O modo de recuperação operacional está ativo. A reativação do ArchPanel deve ser realizada por WP-CLI ou pela configuração do servidor.</p>';
            return;
        }
        echo '<form class="ap-preferences" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="archpanel_mode">';
        wp_nonce_field('archpanel_mode');
        echo '<label>Implantação do ArchPanel<select name="mode">';
        foreach(['full'=>'ArchPanel para todos os operadores','pilot'=>'Piloto por conta']as$value=>$label)echo '<option value="'.esc_attr($value).'" '.selected(self::value(),$value,false).'>'.esc_html($label).'</option>';
        echo '</select></label><button class="ap-button ap-secondary" type="submit">Salvar implantação</button></form>';
    }
}
