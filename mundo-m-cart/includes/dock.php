<?php
/**
 * Botões flutuantes: conversa pelo WhatsApp própria (substitui o widget do Elementor) e comportamento comum com o
 * botão do carrinho. Nada é carregado de terceiros; o WhatsApp só é aberto quando a pessoa toca em enviar.
 */

if (!defined('ABSPATH')) exit;

const MM_DOCK_OPTION = 'mm_whatsapp_chat';

function mm_dock_settings()
{
    return wp_parse_args((array) get_option(MM_DOCK_OPTION, []), [
        'enabled' => 1, 'phone' => '5513997024932', 'name' => 'Mundo Masculino',
        'greeting' => 'Opa time, tudo bem? Não encontrou o que precisa? Me chama aqui 🔥',
    ]);
}

function mm_dock_chat_on()
{
    $s = mm_dock_settings();
    return !empty($s['enabled']) && preg_match('/^[0-9]{12,13}$/', $s['phone']);
}

/** No pagamento nada flutua por cima do formulário. */
function mm_dock_visible()
{
    return !is_admin() && !isset($_GET['elementor-preview']) && !(function_exists('is_checkout') && is_checkout() && !is_order_received_page());
}

/* Com o chat próprio ligado, o botão flutuante do Elementor não é montado. */
add_filter('elementor/theme/get_location_templates/template_id', static function ($id, $location = '') {
    return 'floating_buttons' === $location && !is_admin() && !isset($_GET['elementor-preview']) && mm_dock_chat_on() ? 0 : $id;
}, 50, 2);

add_action('wp_enqueue_scripts', static function () {
    if (!mm_dock_visible()) return;
    $url = plugin_dir_url(dirname(__DIR__) . '/plugin.php') . 'assets/';
    wp_enqueue_style('mm-dock', $url . 'css/dock.css', [], M_SIDECART_PLUGIN_VERSION);
    wp_enqueue_script('mm-dock', $url . 'js/dock.js', [], M_SIDECART_PLUGIN_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
}, 30);

add_action('wp_footer', static function () {
    if (!mm_dock_visible() || !mm_dock_chat_on()) return;
    $s = mm_dock_settings();
    $message = function_exists('is_product') && is_product()
        ? 'Olá! Tenho interesse neste produto: ' . html_entity_decode(wp_strip_all_tags(get_the_title()), ENT_QUOTES, 'UTF-8') . ' ' . get_permalink()
        : 'Olá! Vim pelo site e quero uma ajuda.';
    $icon = '<svg aria-hidden="true" viewBox="0 0 448 512" width="28" height="28" fill="currentColor"><path d="M380.9 97.1C339 55.1 283.2 32 223.9 32c-122.4 0-222 99.6-222 222 0 39.1 10.2 77.3 29.6 111L0 480l117.7-30.9c32.4 17.7 68.9 27 106.1 27h.1c122.3 0 224.1-99.6 224.1-222 0-59.3-25.2-115-67.1-157zm-157 341.6c-33.2 0-65.7-8.9-94-25.7l-6.7-4-69.8 18.3L72 359.2l-4.4-7c-18.5-29.4-28.2-63.3-28.2-98.2 0-101.7 82.8-184.5 184.6-184.5 49.3 0 95.6 19.2 130.4 54.1 34.8 34.9 56.2 81.2 56.1 130.5 0 101.8-84.9 184.6-186.6 184.6zm101.2-138.2c-5.5-2.8-32.8-16.2-37.9-18-5.1-1.9-8.8-2.8-12.5 2.8-3.7 5.6-14.3 18-17.6 21.8-3.2 3.7-6.5 4.2-12 1.4-32.6-16.3-54-29.1-75.5-66-5.7-9.8 5.7-9.1 16.3-30.3 1.8-3.7.9-6.9-.5-9.7-1.4-2.8-12.5-30.1-17.1-41.2-4.5-10.8-9.1-9.3-12.5-9.5-3.2-.2-6.9-.2-10.6-.2-3.7 0-9.7 1.4-14.8 6.9-5.1 5.6-19.4 19-19.4 46.3 0 27.3 19.9 53.7 22.6 57.4 2.8 3.7 39.1 59.7 94.8 83.8 35.2 15.2 49 16.5 66.6 13.9 10.7-1.6 32.8-13.4 37.4-26.4 4.6-13 4.6-24.1 3.2-26.4-1.3-2.5-5-3.9-10.5-6.6z"/></svg>';
        $messages = function_exists('agce_business') ? agce_business()['messages'] : [];
    $when = static fn($key) => isset($messages[$key]) ? ' data-agce-when="registro" data-agce-closed-text="' . esc_attr($messages[$key]) . '"' : '';
    ?>
    <div id="mm-chat" class="mm-chat">
        <section id="mm-chat-panel" class="mm-chat-panel" role="dialog" aria-labelledby="mm-chat-title" hidden>
            <header><span class="mm-chat-avatar"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><div class="mm-chat-title"><strong id="mm-chat-title"><?php echo esc_html($s['name']); ?></strong><span class="mm-chat-status" data-agce-service="registro"></span></div><button type="button" class="mm-chat-close" aria-label="Fechar conversa">&times;</button></header>
            <div class="mm-chat-body"><p class="mm-chat-bubble"<?php echo $when('greeting_closed'); ?>><?php echo esc_html($s['greeting']); ?></p></div>
            <form action="https://wa.me/<?php echo esc_attr($s['phone']); ?>" method="get" target="_blank" rel="noopener">
                <label for="mm-chat-text">Sua mensagem</label>
                <textarea id="mm-chat-text" name="text" rows="3" maxlength="600" required><?php echo esc_textarea($message); ?></textarea>
                <button type="submit"<?php echo $when('cta_closed'); ?>><?php echo esc_html($messages['cta_open'] ?? 'Chamar no WhatsApp'); ?></button>
            </form>
            <?php if (function_exists('agce_provider_on') && agce_provider_on('chat') && ($tech = agce_provider()) && $tech['whatsapp']) : ?>
            <p class="mm-chat-tech">Erro no site ou problema de acesso? <a href="<?php echo esc_url(add_query_arg('text', rawurlencode('Olá! Estou com um problema técnico no site ' . home_url('/')), $tech['whatsapp'])); ?>" target="_blank" rel="noopener">Suporte técnico <?php echo esc_html($tech['brand']); ?></a></p>
            <?php endif; ?>
        </section>
        <button type="button" class="mm-chat-toggle" aria-expanded="false" aria-controls="mm-chat-panel" aria-label="Conversar pelo WhatsApp"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
    </div>
    <?php
}, 30);

function mm_dock_admin()
{
    if (!current_user_can('manage_woocommerce')) return;
    $s = mm_dock_settings();
    if (isset($_GET['mm_saved'])) echo '<p role="status"><strong>Salvo.</strong></p>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="mm_dock">';
    wp_nonce_field('mm_dock');
    echo '<p><label><input type="checkbox" name="enabled" value="1"' . checked(!empty($s['enabled']), true, false) . '> Mostrar o chat do WhatsApp da loja (no lugar do botão do Elementor)</label></p>';
    foreach (['phone' => 'Número com 55 e DDD (somente dígitos)', 'name' => 'Nome exibido', 'greeting' => 'Mensagem de boas-vindas'] as $key => $label) {
        echo '<p><label>' . esc_html($label) . '<br><input class="regular-text" name="' . esc_attr($key) . '" value="' . esc_attr($s[$key]) . '"></label></p>';
    }
    echo '<p><button class="button button-primary">Salvar</button></p></form>';
}

add_action('admin_post_mm_dock', static function () {
    if (!current_user_can('manage_woocommerce')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('mm_dock');
    $in = wp_unslash($_POST);
    update_option(MM_DOCK_OPTION, ['enabled' => empty($in['enabled']) ? 0 : 1, 'phone' => preg_replace('/\D/', '', (string) ($in['phone'] ?? '')),
        'name' => mb_substr(sanitize_text_field($in['name'] ?? ''), 0, 60), 'greeting' => mb_substr(sanitize_text_field($in['greeting'] ?? ''), 0, 240)]);
    do_action('litespeed_purge_all');
    wp_safe_redirect(add_query_arg('mm_saved', 1, wp_get_referer() ?: admin_url()));
    exit;
});
add_action('archpanel/register', static function ($registry) {
    $registry->route('whatsapp-chat', ['label' => 'Chat WhatsApp', 'capability' => 'manage_woocommerce', 'icon' => 'settings', 'render' => 'mm_dock_admin']);
});
add_action('admin_menu', static function () {
    add_options_page('Chat WhatsApp', 'Chat WhatsApp', 'manage_woocommerce', 'mm-dock', static function () {
        echo '<div class="wrap"><h1>Chat WhatsApp</h1>';
        mm_dock_admin();
        echo '</div>';
    });
});
