<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Native WooCommerce UI; the producer remains the only attestation writer. */
final class FinancialAttestation {
    private static bool $form = false;
    public function boot(): void {
        add_action('add_meta_boxes', [self::class,'register']);
        add_action('admin_footer', [self::class,'form']);
        add_action('admin_post_archpanel_financial_attestation', [self::class,'submit']);
    }
    public static function register(): void {
        if (!current_user_can('manage_woocommerce')) return;
        $screens = ['shop_order'];
        if (function_exists('wc_get_page_screen_id')) $screens[] = wc_get_page_screen_id('shop-order');
        foreach (array_unique($screens) as $screen) add_meta_box('archpanel-financial-attestation','Atestação de recebimento manual',[self::class,'render'],$screen,'side');
    }
    public static function revision(\WC_Order $order): string {
        $r = FinancialConfirmation::read($order);
        return hash('sha256', wp_json_encode([$order->get_id(), $order->get_total(), $order->get_currency(),
            $order->get_payment_method(), $order->get_total_refunded(), $r['checked_at'], $r['expires_at'], $r['evidence_state']]));
    }
    public static function render($object): void {
        $order = $object instanceof \WC_Order ? $object : wc_get_order($object->ID ?? 0);
        if (!$order || !current_user_can('manage_woocommerce') || !current_user_can('edit_shop_order',$order->get_id())) return;
        if (!function_exists('agce_financial_attest') || !function_exists('agce_financial_revoke')) {
            echo '<p>Produtor de atestação indisponível.</p>'; return;
        }
        $r = FinancialConfirmation::read($order);
        echo '<p>'.esc_html($r['label']).'</p><p>'.esc_html($r['freshness_label']).'</p>';
        if ((function_exists('agce_is_pagbank') && agce_is_pagbank($order)) || !$order->get_payment_method()) {
            echo '<p>Este meio exige evidência do provedor; atestação manual indisponível.</p>'; return;
        }
        self::$form = true;
        $fields = ['action'=>'archpanel_financial_attestation','order_id'=>$order->get_id(),
            'revision'=>self::revision($order),'request_token'=>wp_generate_uuid4(),'_wpnonce'=>wp_create_nonce('archpanel_financial_'.$order->get_id())];
        foreach ($fields as $key=>$value) echo '<input form="ap-financial-attestation" type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
        echo '<p>Valor do pedido: '.wp_kses_post(wc_price($order->get_total(),['currency'=>$order->get_currency()])).'. Reembolso registrado: '.wp_kses_post(wc_price($order->get_total_refunded(),['currency'=>$order->get_currency()])).'.</p>';
        echo '<p><label for="ap-attest-reference">Referência do comprovante</label><input form="ap-financial-attestation" class="widefat" id="ap-attest-reference" name="reference" minlength="4" maxlength="80" autocomplete="off"><small>Obrigatória para atestar. Não informe dados de cartão ou credenciais.</small></p>';
        echo '<p><label><input form="ap-financial-attestation" type="checkbox" name="confirmed" value="yes" required> Confirmo a operação escolhida após conferir os dados financeiros. Atestar registra o recebimento; revogar retira a atestação. A ação ficará no histórico.</label></p>';
        echo '<p><button form="ap-financial-attestation" class="button button-primary" name="operation" value="attest" type="submit">Atestar recebimento</button></p>';
        echo '<p><button form="ap-financial-attestation" class="button" name="operation" value="revoke" type="submit">Revogar atestação</button></p>';
    }
    public static function form(): void {
        if (self::$form) echo '<form id="ap-financial-attestation" method="post" action="'.esc_url(admin_url('admin-post.php')).'"></form>';
    }
    /** Shared validation used by the native POST handler; never called during rendering. */
    public static function apply(array $input): true|\WP_Error {
        $id = absint($input['order_id'] ?? 0);
        if (!current_user_can('manage_woocommerce') || !current_user_can('edit_shop_order',$id)) return new \WP_Error('forbidden','Sem permissão para atestar este pedido.');
        if (!wp_verify_nonce((string)($input['_wpnonce'] ?? ''),'archpanel_financial_'.$id)) return new \WP_Error('nonce','Sessão expirada. Recarregue o pedido.');
        if (($input['confirmed'] ?? '') !== 'yes') return new \WP_Error('confirmation','Confirme explicitamente a operação.');
        $request = new \WP_REST_Request('POST','/archpanel/financial-attestation');
        $request->set_header('X-ArchPanel-Request',(string)($input['request_token'] ?? ''));
        $request->set_body(wp_json_encode($input));
        $request->set_header('Content-Type','application/json');
        $result = Mutation::run($request,'financial-attestation-'.$id,static function() use ($input,$id) {
            $result = self::perform($input,$id);
            return is_wp_error($result) ? $result : ['completed'=>true];
        });
        return is_wp_error($result) ? $result : true;
    }
    private static function perform(array $input, int $id): true|\WP_Error {
        $order = wc_get_order($id);
        if (!$order || !$order instanceof \WC_Order || $order instanceof \WC_Order_Refund) return new \WP_Error('order','Pedido não encontrado.');
        if (!hash_equals(self::revision($order),(string)($input['revision'] ?? ''))) return new \WP_Error('revision','Os dados financeiros mudaram. Recarregue e confira novamente.');
        $operation = $input['operation'] ?? '';
        if (!in_array($operation,['attest','revoke'],true)) return new \WP_Error('operation','Operação inválida.');
        if (!function_exists('agce_financial_attest') || !function_exists('agce_financial_revoke')) return new \WP_Error('producer','Produtor de atestação indisponível.');
        $reference = sanitize_text_field((string)($input['reference'] ?? ''));
        if ($operation === 'attest' && (strlen($reference)<4 || strlen($reference)>80)) return new \WP_Error('reference','Informe uma referência de 4 a 80 caracteres.');
        $result = $operation === 'attest' ? agce_financial_attest($order,$reference) : agce_financial_revoke($order);
        if (is_wp_error($result)) return $result;
        if ($result !== true) return new \WP_Error('producer','O produtor não confirmou a operação.');
        $order->add_order_note(sprintf('ArchPanel: %s; operador #%d; pedido %s %s; reembolsado %s; revisão %s.',
            $operation === 'attest' ? 'atestação explícita' : 'revogação explícita', get_current_user_id(), $order->get_currency(),
            $order->get_total(), $order->get_total_refunded(), substr((string)$input['revision'],0,12)),0,true);
        return true;
    }
    public static function submit(): void {
        $result = self::apply(wp_unslash($_POST));
        if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()),'Atestação financeira',['response'=>400,'back_link'=>true]);
        $order = wc_get_order(absint($_POST['order_id'] ?? 0));
        wp_safe_redirect(add_query_arg(['archpanel_editor'=>'complete','section'=>'actions'],$order->get_edit_order_url()).'#archpanel-financial-attestation'); exit;
    }
}
