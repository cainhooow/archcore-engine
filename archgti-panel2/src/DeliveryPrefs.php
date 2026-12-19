<?php
/** LOG-PREF-01: preferências de entrega própria no checkout e Minha Conta. Módulo `delivery-prefs` (padrão DESLIGADO: superfície pública, janela comercial). Preferência não é promessa de horário. */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class DeliveryPrefs {
    const META = '_ag_deliv_pref';        // snapshot no pedido
    const USER = '_ag_deliv_prefs';       // por endereço, só conta logada com escolha explícita
    const DAYS = ['' => 'Sem preferência', 'seg' => 'Segunda', 'ter' => 'Terça', 'qua' => 'Quarta', 'qui' => 'Quinta', 'sex' => 'Sexta', 'sab' => 'Sábado'];
    const SLOTS = ['' => 'Qualquer horário', 'manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'];
    const WHEN = ['' => 'Sem preferência', 'avisar' => 'Avisar antes de chegar', 'portaria' => 'Posso receber na portaria', 'casa' => 'Só quando eu estiver em casa'];
    const ENDPOINT = 'preferencias-entrega';

    public static function on(): bool { return Modules::enabled('delivery-prefs') && Modules::enabled('own-delivery'); }

    public static function clean(array $in): array {
        $pick = static fn(string $k, array $set) => isset($in[$k]) && is_string($in[$k]) && isset($set[$in[$k]]) ? $in[$k] : '';
        $note = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags((string) ($in['note'] ?? '')))), 0, 200);
        return ['day' => $pick('day', self::DAYS), 'slot' => $pick('slot', self::SLOTS), 'when' => $pick('when', self::WHEN), 'note' => $note];
    }
    public static function empty(array $p): bool { return !array_filter($p); }
    /** Chave do endereço: CEP + número/rua; nunca expõe o endereço em claro na meta. */
    public static function addrKey(string $postcode, string $addr1): string {
        return substr(hash('sha256', preg_replace('/\D+/', '', $postcode) . '|' . mb_strtolower(trim($addr1))), 0, 16);
    }
    public static function saved(int $uid): array { $v = get_user_meta($uid, self::USER, true); return is_array($v) ? $v : []; }

    public static function label(array $p): string {
        $parts = array_filter([$p['day'] ? self::DAYS[$p['day']] : '', $p['slot'] ? self::SLOTS[$p['slot']] : '', $p['when'] ? self::WHEN[$p['when']] : '', $p['note'] ? '“' . $p['note'] . '”' : '']);
        return $parts ? implode(' · ', $parts) : 'Sem preferência informada';
    }

    private static function chosenIsOwn(): bool {
        $chosen = WC()->session ? (array) WC()->session->get('chosen_shipping_methods') : [];
        foreach ($chosen as $m) { $m = (string) $m; if (!str_contains($m, 'pickup') && (str_contains($m, 'motorista') || str_contains($m, 'delirevey'))) return true; }
        return false;
    }

    public static function boot(): void {
        add_filter('woocommerce_checkout_fields', [self::class, 'fields'], 30);
        add_filter('woocommerce_checkout_get_value', [self::class, 'prefill'], 10, 2);
        add_filter('fc_hide_optional_fields_skip_field', static fn($skip, $key) => $skip || $key === 'ag_pref_note', 10, 2); // Fluid esconderia o campo atrás de "Adicionar…" nas Notas adicionais
        add_action('woocommerce_checkout_create_order', [self::class, 'snapshot'], 30, 2);
        add_action('woocommerce_checkout_order_processed', [self::class, 'remember'], 30, 2);
        add_action('wp_footer', [self::class, 'script'], 50);
        add_action('init', static function () { if (self::on()) add_rewrite_endpoint(self::ENDPOINT, EP_ROOT | EP_PAGES); });
        add_filter('woocommerce_account_menu_items', static fn($i) => self::on() && is_user_logged_in() ? array_slice($i, 0, 3, true) + [self::ENDPOINT => 'Preferências de entrega'] + array_slice($i, 3, null, true) : $i);
        add_action('woocommerce_account_' . self::ENDPOINT . '_endpoint', [self::class, 'account']);
        add_action('template_redirect', [self::class, 'accountPost']);
        add_action('woocommerce_order_details_after_order_table', [self::class, 'orderForm'], 25);
        add_action('template_redirect', [self::class, 'orderPost']);
        add_action('init', static function () { if (self::on() && get_option('ap2_prefs_rw') !== '1') { flush_rewrite_rules(false); update_option('ap2_prefs_rw', '1', false); } }, 99);
    }

    public static function fields(array $f): array {
        if (!self::on() || is_admin() && !wp_doing_ajax()) return $f;
        $mk = static fn(string $label, array $opts) => ['type' => 'select', 'label' => $label, 'required' => false, 'options' => $opts, 'class' => ['form-row-wide', 'ag-pref'], 'priority' => 90];
        $f['order']['ag_pref_day'] = $mk('Melhor dia para receber', self::DAYS);
        $f['order']['ag_pref_slot'] = $mk('Faixa de horário', self::SLOTS);
        $f['order']['ag_pref_when'] = $mk('Como prefere ser avisado', self::WHEN);
        $f['order']['ag_pref_note'] = ['type' => 'text', 'label' => 'Instruções para o entregador', 'required' => false, 'custom_attributes' => ['maxlength' => 200], 'class' => ['form-row-wide', 'ag-pref'], 'priority' => 91];
        if (is_user_logged_in()) $f['order']['ag_pref_save'] = ['type' => 'checkbox', 'label' => 'Salvar estas preferências para este endereço', 'required' => false, 'class' => ['form-row-wide', 'ag-pref'], 'priority' => 92];
        return $f;
    }
    public static function prefill($v, $key) {
        if (!self::on() || !is_user_logged_in() || strpos((string) $key, 'ag_pref_') !== 0 || $key === 'ag_pref_save' || !WC()->customer) return $v;
        $p = self::saved(get_current_user_id())[self::addrKey((string) WC()->customer->get_shipping_postcode(), (string) WC()->customer->get_shipping_address_1())] ?? null;
        return is_array($p) ? ($p[substr((string) $key, 8)] ?? $v) : $v;
    }
    public static function snapshot(\WC_Order $o, array $data): void {
        if (!self::on() || Tracking::mode($o) !== 'own') return; // nunca para transportadora ou retirada
        $p = self::clean(['day' => $data['ag_pref_day'] ?? '', 'slot' => $data['ag_pref_slot'] ?? '', 'when' => $data['ag_pref_when'] ?? '', 'note' => $data['ag_pref_note'] ?? '']);
        if (self::empty($p)) return;
        $o->update_meta_data(self::META, $p + ['at' => time(), 'guarantee' => false]);
        $o->add_order_note('Preferência de entrega do cliente (não é garantia de horário): ' . self::label($p));
    }
    public static function remember($orderId, $posted): void {
        if (!self::on() || !is_user_logged_in() || empty($posted['ag_pref_save'])) return;
        $o = wc_get_order($orderId); if (!$o || Tracking::mode($o) !== 'own') return;
        $p = $o->get_meta(self::META, true, 'edit'); if (!is_array($p)) return;
        $all = self::saved(get_current_user_id());
        $all[self::addrKey($o->get_shipping_postcode(), $o->get_shipping_address_1())] = array_intersect_key($p, array_flip(['day', 'slot', 'when', 'note']));
        update_user_meta(get_current_user_id(), self::USER, array_slice($all, -20, null, true));
    }
    public static function script(): void {
        if (!self::on() || !function_exists('is_checkout') || !is_checkout() || is_order_received_page()) return;
        // Os campos nascem em "Notas adicionais" (o Fluid Checkout descarta a classe ag-pref). O script os agrupa logo abaixo das opções de entrega e só os mostra com entrega da loja.
        echo '<script>(function(){var own=/motorista|delirevey/,ids=["ag_pref_day","ag_pref_slot","ag_pref_when","ag_pref_note","ag_pref_save"];function ok(){var r=document.querySelector("input[name^=\'shipping_method\']:checked")||document.querySelector("input[type=hidden][name^=\'shipping_method\']");return !!r&&own.test(r.value)&&r.value.indexOf("pickup")<0}function run(){var f=ids.map(function(i){return document.getElementById(i+"_field")}).filter(Boolean);if(!f.length)return;var box=document.getElementById("ag-pref-box");if(!box){box=document.createElement("div");box.id="ag-pref-box";box.className="ag-pref-box";box.innerHTML="<h4>Como prefere receber</h4>"}var anchor=document.querySelector("#fc-substep__fields--shipping_method .fc-shipping-method__packages")||document.querySelector("#shipping_method");if(anchor&&anchor.parentNode&&box.previousElementSibling!==anchor&&!(box.parentNode===anchor.parentNode&&box.previousElementSibling&&box.previousElementSibling.id==="ag_pick_slot_field"))anchor.parentNode.insertBefore(box,anchor.nextSibling);f.forEach(function(e){if(e.parentNode!==box)box.appendChild(e)});box.style.display=ok()?"":"none"}var t=0;function q(){if(t)return;t=requestAnimationFrame(function(){t=0;run()})}document.addEventListener("change",q);if(window.MutationObserver)new MutationObserver(q).observe(document.body,{childList:true,subtree:true});if(window.jQuery)jQuery(document.body).on("updated_checkout",q);run()})();</script>';
    }

    /* Minha Conta */
    public static function account(): void {
        if (!self::on()) return;
        $uid = get_current_user_id(); $all = self::saved($uid);
        echo '<h3>Preferências de entrega</h3><p>Valem para entregas feitas pela loja. São pedidos, não garantia de horário: confirmamos a janela quando houver capacidade.</p>';
        if (!$all) { echo '<p>Você ainda não salvou preferências. Marque “Salvar estas preferências” ao finalizar um pedido com entrega da loja.</p>'; return; }
        echo '<form method="post">'; wp_nonce_field('ag_pref_rm', 'ag_pref_nonce'); echo '<ul>';
        foreach ($all as $k => $p) echo '<li>' . esc_html(self::label($p)) . ' <button type="submit" name="ag_pref_remove" value="' . esc_attr($k) . '" class="button">Remover</button></li>';
        echo '</ul></form>';
    }
    public static function accountPost(): void {
        if (!self::on() || !is_user_logged_in() || empty($_POST['ag_pref_remove']) || !isset($_POST['ag_pref_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_pref_nonce'])), 'ag_pref_rm')) return;
        $all = self::saved(get_current_user_id()); unset($all[sanitize_key(wp_unslash($_POST['ag_pref_remove']))]);
        update_user_meta(get_current_user_id(), self::USER, $all);
        wp_safe_redirect(wc_get_account_endpoint_url(self::ENDPOINT)); exit;
    }

    public static function panel(\WC_Order $o): array {
        $p = $o->get_meta(self::META, true, 'edit');
        return ['type' => 'text', 'title' => 'Preferência do cliente (não é garantia)', 'text' => is_array($p) ? self::label($p) : 'Nenhuma preferência informada.'];
    }

    /** Minha Conta, pedido de entrega da loja: o cliente dono ajusta a preferência deste pedido enquanto a entrega não sai. Histórico preservado. */
    private static function editable(\WC_Order $o): bool {
        return self::on() && Tracking::mode($o) === 'own' && in_array($o->get_status(), ['processing', 'on-hold'], true)
            && !in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['out_for_delivery', 'delivered', 'cancelled'], true);
    }
    public static function orderForm($o): void {
        if (!$o instanceof \WC_Order || !is_user_logged_in() || (int) $o->get_user_id() !== get_current_user_id() || !self::editable($o)) return;
        $p = $o->get_meta(self::META, true, 'edit'); $p = is_array($p) ? $p : ['day' => '', 'slot' => '', 'when' => '', 'note' => ''];
        $sel = static function (string $name, array $opts, string $cur): string { $h = '<select name="' . $name . '">'; foreach ($opts as $k => $l) $h .= '<option value="' . esc_attr((string) $k) . '"' . selected($cur, (string) $k, false) . '>' . esc_html($l) . '</option>'; return $h . '</select>'; };
        echo '<section class="ag-pref-account"><h2>Preferências de entrega</h2><p>É um pedido, não uma garantia de horário. A loja confirma a janela quando houver capacidade.</p><form method="post">';
        wp_nonce_field('ag_pref_order_' . $o->get_id(), 'ag_pref_o_nonce');
        echo '<input type="hidden" name="ag_pref_o_id" value="' . (int) $o->get_id() . '"><p><label>Melhor dia ' . $sel('day', self::DAYS, $p['day']) . '</label></p><p><label>Faixa de horário ' . $sel('slot', self::SLOTS, $p['slot']) . '</label></p>'
            . '<p><label>Como prefere ser avisado ' . $sel('when', self::WHEN, $p['when']) . '</label></p><p><label>Instruções <input type="text" name="note" maxlength="200" value="' . esc_attr($p['note']) . '"></label></p><button class="button" type="submit">Salvar preferências</button></form></section>';
    }
    public static function orderPost(): void {
        if (empty($_POST['ag_pref_o_id']) || !is_user_logged_in() || !isset($_POST['ag_pref_o_nonce'])) return;
        $id = (int) $_POST['ag_pref_o_id'];
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_pref_o_nonce'])), 'ag_pref_order_' . $id)) return;
        $o = wc_get_order($id);
        if (!$o || (int) $o->get_user_id() !== get_current_user_id() || !self::editable($o)) { wc_add_notice('Não foi possível alterar este pedido.', 'error'); return; }
        $new = self::clean(['day' => $_POST['day'] ?? '', 'slot' => $_POST['slot'] ?? '', 'when' => $_POST['when'] ?? '', 'note' => isset($_POST['note']) ? wp_unslash($_POST['note']) : '']);
        $old = $o->get_meta(self::META, true, 'edit');
        if (is_array($old)) { $h = $o->get_meta('_ag_deliv_pref_hist', true, 'edit'); $h = is_array($h) ? $h : []; $h[] = array_intersect_key($old, array_flip(['day', 'slot', 'when', 'note', 'at'])); $o->update_meta_data('_ag_deliv_pref_hist', array_slice($h, -10)); }
        if (self::empty($new)) $o->delete_meta_data(self::META); else $o->update_meta_data(self::META, $new + ['at' => time(), 'guarantee' => false]);
        $o->save();
        $o->add_order_note('Cliente atualizou a preferência de entrega (não é garantia): ' . self::label($new), 0, false);
        wc_add_notice('Preferências salvas.', 'success');
        wp_safe_redirect($o->get_view_order_url()); exit;
    }
}
