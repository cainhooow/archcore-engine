<?php
/**
 * MUNDO-213 (parte logística): avisos transacionais opcionais de entrega e retirada, configuráveis por evento, sem tocar nos e-mails obrigatórios do WooCommerce.
 * Módulo `post-sale-notices` (padrão DESLIGADO) + chave Teste/Real (padrão Teste: só registra). Idempotente por evento, sem reenvio de histórico, log sem dados pessoais.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Notices {
    public const OPT = 'ap2_notices', LIVE = 'ap2_notices_live', SINCE = 'ap2_notices_since', LOG = 'ap2_notices_log', SENT = '_ag_notices_sent', SCAN = 'ap2_notice_scan';
    /** evento => [rótulo, texto padrão, tipo de evento do rastreio] */
    public const EVENTS = [
        'out_for_delivery' => ['Saiu para entrega', 'Olá, {nome}! Seu pedido {pedido} saiu para entrega. {link}', 'out_for_delivery'],
        'attempt_failed' => ['Tentativa de entrega', 'Olá, {nome}. Tentamos entregar o pedido {pedido}, mas não foi possível. Vamos combinar uma nova data. {link}', 'attempt_failed'],
        'delivered' => ['Entrega concluída', 'Olá, {nome}! Seu pedido {pedido} foi entregue. Qualquer problema, é só nos chamar. {link}', 'delivered'],
        'pickup_ready' => ['Retirada pronta', 'Olá, {nome}! Seu pedido {pedido} já está pronto para retirada na loja. {link}', 'pickup_ready'],
        'rescheduled' => ['Reagendamento', 'Olá, {nome}. O pedido {pedido} foi reagendado. {link}', 'rescheduled'],
        'delivery_late' => ['Entrega atrasada', 'Olá, {nome}. A entrega do pedido {pedido} passou do dia combinado. Pedimos desculpas e vamos confirmar a nova data. {link}', ''],
    ];
    public const REQUIRED = 'Pedido recebido, pagamento confirmado e demais e-mails obrigatórios continuam sendo enviados pelo WooCommerce e não podem ser desligados aqui.';

    public static function on(): bool { return Modules::enabled('post-sale-notices'); }
    public static function live(): bool { return (bool) get_option(self::LIVE, false); }
    public static function config(): array {
        $c = get_option(self::OPT, []); $c = is_array($c) ? $c : []; $out = [];
        foreach (self::EVENTS as $k => $e) $out[$k] = ['on' => !empty($c[$k]['on']), 'text' => isset($c[$k]['text']) && trim($c[$k]['text']) !== '' ? (string) $c[$k]['text'] : $e[1]];
        return $out;
    }
    /** Marco para nunca reenviar histórico: só vale o que acontece depois que o módulo foi ligado pela primeira vez. */
    public static function since(): int { $s = (int) get_option(self::SINCE, 0); if (!$s && self::on()) { $s = time(); update_option(self::SINCE, $s, false); } return $s; }
    public static function render(string $tpl, \WC_Order $o): string {
        $code = Tracking::code($o); $link = Tracking::publicOn() ? 'Acompanhe: ' . Tracking::link($code) : '';
        return trim(preg_replace('/\s+/', ' ', strtr($tpl, ['{nome}' => $o->get_billing_first_name() ?: 'cliente', '{pedido}' => '#' . $o->get_order_number(), '{codigo}' => $code, '{link}' => $link])));
    }
    private static function log(\WC_Order $o, string $event, string $status): void {
        $l = get_option(self::LOG, []); $l = is_array($l) ? $l : []; array_unshift($l, ['ts' => time(), 'order' => $o->get_id(), 'event' => $event, 'status' => $status, 'live' => self::live()]); update_option(self::LOG, array_slice($l, 0, 100), false);
    }
    /** @return string sent|test|duplicate|off|stale */
    public static function fire(\WC_Order $o, string $event, string $ref, int $at): string {
        if (!self::on() || !isset(self::EVENTS[$event])) return 'off'; $c = self::config(); if (empty($c[$event]['on'])) return 'off';
        if ($at < self::since()) return 'stale';
        global $wpdb; $lock = 'ap2_notice_' . md5($wpdb->prefix . $o->get_id());
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) return 'duplicate';
        try {
            $o->read_meta_data(true); $sent = $o->get_meta(self::SENT, true, 'edit'); $sent = is_array($sent) ? $sent : []; $key = $event . '|' . $ref;
            if (isset($sent[$key])) return 'duplicate';
            $sent[$key] = time(); $o->update_meta_data(self::SENT, $sent); $o->save_meta_data();
            if (!self::live()) { self::log($o, $event, 'test'); return 'test'; }
            try { $o->add_order_note(self::render($c[$event]['text'], $o), true, false); self::log($o, $event, 'sent'); return 'sent'; }
            catch (\Throwable $e) { unset($sent[$key]); $o->update_meta_data(self::SENT, $sent); $o->save_meta_data(); self::log($o, $event, 'failed'); return 'failed'; } // sem marca: a próxima rodada tenta de novo
        } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    public static function onTracking($o, $ev): void {
        if (!$o instanceof \WC_Order || !is_array($ev)) return;
        foreach (self::EVENTS as $k => $e) if ($e[2] !== '' && $e[2] === ($ev['type'] ?? '')) self::fire($o, $k, (string) $ev['id'], (int) ($ev['ts'] ?? time()));
    }
    /** Entrega da loja com dia combado vencido e ainda aberta: um aviso por dia combinado. */
    public static function scan(): void {
        if (!self::on()) return; $c = self::config(); if (empty($c['delivery_late']['on'])) return; $since = self::since(); $today = wp_date('Y-m-d');
        $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 300, 'return' => 'ids', 'status' => ['processing', 'on-hold'], 'date_created' => '>' . (time() - 60 * DAY_IN_SECONDS)]);
        foreach ($ids as $id) {
            $o = wc_get_order($id); if (!$o || Tracking::mode($o) !== 'own') continue; $d = (string) $o->get_meta('_ag_deliv_date', true, 'edit');
            if ($d === '' || $d >= $today || Pickup::ts($d, '23:59') < $since) continue;
            if (in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['delivered', 'cancelled'], true)) continue;
            self::fire($o, 'delivery_late', $d, time());
        }
    }
    public static function boot(): void {
        add_action('archpanel2/tracking_event', [self::class, 'onTracking'], 30, 2);
        add_action(self::SCAN, [self::class, 'scan']);
        add_action('init', static function () { if (self::on() && !wp_next_scheduled(self::SCAN)) wp_schedule_event(time() + 300, 'hourly', self::SCAN); });
    }
}
