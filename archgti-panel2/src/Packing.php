<?php
/**
 * MUNDO-206: separação, conferência e embalagem. Módulo opcional `packing-checklist` (padrão DESLIGADO).
 * Quando ligado, despacho (enviado, saiu para entrega, pronto para retirada) exige conferência completa ou exceção auditada de gestor.
 * Não mexe em estoque nem em pagamento: só pedidos pagos (processing) são elegíveis; cancelamento invalida a conferência.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Packing {
    public const META = '_ag_pack';
    public const GATED = ['shipped', 'out_for_delivery', 'pickup_ready'];
    public const COND = ['ok' => 'Conferido', 'falta' => 'Faltando', 'avaria' => 'Com avaria'];

    public static function on(): bool { return Modules::enabled('packing-checklist'); }
    public static function eligible(\WC_Order $o): bool { return $o->get_status() === 'processing'; }
    public static function data(\WC_Order $o): array { $d = $o->get_meta(self::META, true, 'edit'); return is_array($d) ? $d : []; }
    /** pending | packed | divergence | exception */
    public static function state(\WC_Order $o): string {
        $d = self::data($o); if (!$d) return 'pending';
        return in_array($d['status'] ?? '', ['packed', 'divergence', 'exception'], true) ? $d['status'] : 'pending';
    }
    public static function cleared(\WC_Order $o): bool { return in_array(self::state($o), ['packed', 'exception'], true) && self::eligible($o); }

    public static function lines(\WC_Order $o): array {
        $out = [];
        foreach ($o->get_items() as $id => $it) {
            if (!$it instanceof \WC_Order_Item_Product) continue;
            $p = $it->get_product();
            $out[(string) $id] = ['name' => $it->get_name(), 'qty' => (int) $it->get_quantity(), 'sku' => $p ? (string) $p->get_sku() : ''];
        }
        return $out;
    }

    public static function boot(): void {
        // Trava de despacho: roda dentro de Tracking::add via filtro (retorna WP_Error para barrar).
        add_filter('archpanel2/tracking_gate', static function ($err, \WC_Order $o, string $type) {
            if ($err || !self::on() || !in_array($type, self::GATED, true) || self::cleared($o)) return $err;
            return \archpanel2_error('Conclua a conferência de separação deste pedido (ou registre exceção de gestor) antes de despachar.', 409, ['type' => 'Separação pendente.']);
        }, 10, 3);
        add_filter('user_has_cap', static function (array $all): array { if (!empty($all['edit_shop_orders'])) $all['ap2_pack'] = true; return $all; }, 21);
    }

    /** Grava a conferência sob trava por pedido; relê o pedido dentro da trava. */
    public static function check(\WC_Order $o, array $in, int $actor): true|\WP_Error {
        global $wpdb; $lock = 'ap2_pack_' . md5($wpdb->prefix . $o->get_id());
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $lock))) return \archpanel2_error('Outra conferência está em andamento. Tente de novo.', 409);
        try {
            wp_cache_flush(); $o = wc_get_order($o->get_id());
            if (!self::eligible($o)) return \archpanel2_error('Só pedidos pagos (em processamento) podem ser separados.', 409);
            $lines = self::lines($o); $items = []; $bad = 0;
            foreach ($lines as $id => $l) {
                $c = (string) ($in['i' . $id] ?? '');
                if (!isset(self::COND[$c])) return \archpanel2_error('Confira todos os itens.', 422, ['i' . $id => 'Escolha uma opção.']);
                $items[$id] = $c; if ($c !== 'ok') $bad++;
            }
            if ($lines === []) return \archpanel2_error('Pedido sem itens para separar.', 422);
            $scan = trim((string) ($in['scan'] ?? ''));
            if ($scan !== '' && !in_array($scan, array_column($lines, 'sku'), true)) return \archpanel2_error('Esse código não pertence a este pedido.', 422, ['scan' => 'Código desconhecido.']);
            $num = static fn($k) => ($v = str_replace(',', '.', trim((string) ($in[$k] ?? '')))) === '' ? '' : (is_numeric($v) && (float) $v > 0 && (float) $v < 1000 ? (string) (float) $v : null);
            $w = $num('weight'); if ($w === null) return \archpanel2_error('Peso inválido.', 422, ['weight' => 'Use um número em kg.']);
            $dims = []; foreach (['length', 'width', 'height'] as $k) { $v = $num($k); if ($v === null) return \archpanel2_error('Medida inválida.', 422, [$k => 'Use um número em cm.']); $dims[$k] = $v; }
            $prev = self::data($o); $hist = $prev['hist'] ?? [];
            if ($prev) $hist[] = ['status' => $prev['status'] ?? '', 'by' => $prev['by'] ?? 0, 'at' => $prev['at'] ?? 0];
            $o->update_meta_data(self::META, ['status' => $bad ? 'divergence' : 'packed', 'items' => $items, 'package' => mb_substr(trim(wp_strip_all_tags((string) ($in['package'] ?? ''))), 0, 60),
                'weight' => $w, 'dims' => $dims, 'note' => mb_substr(trim(wp_strip_all_tags((string) ($in['note'] ?? ''))), 0, 200), 'by' => $actor, 'at' => time(), 'hist' => array_slice($hist, -10)]);
            $o->save_meta_data();
            $o->add_order_note($bad ? 'Conferência de separação com divergência (' . $bad . ' item(ns)).' : 'Separação conferida e embalada.', 0, false);
            if (!$bad) Tracking::add($o, 'preparing', 'store', $actor, '');
            return true;
        } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    /** Exceção de gestor: libera o despacho mesmo com divergência, com motivo auditado. */
    public static function except(\WC_Order $o, string $why, int $actor): true|\WP_Error {
        $why = trim(wp_strip_all_tags($why));
        if (!self::eligible($o)) return \archpanel2_error('Só pedidos pagos podem ser liberados.', 409);
        if (mb_strlen($why) < 10) return \archpanel2_error('Descreva o motivo (mín. 10 caracteres).', 422, ['reason' => 'Motivo obrigatório.']);
        $d = self::data($o); $d['hist'][] = ['status' => $d['status'] ?? 'pending', 'by' => $d['by'] ?? 0, 'at' => $d['at'] ?? 0];
        $d['status'] = 'exception'; $d['exception'] = ['why' => mb_substr($why, 0, 300), 'by' => $actor, 'at' => time()];
        $o->update_meta_data(self::META, $d); $o->save_meta_data();
        $o->add_order_note('Despacho liberado por exceção de gestor: ' . mb_substr($why, 0, 300), 0, false);
        return true;
    }
    public static function reopen(\WC_Order $o, int $actor): true|\WP_Error {
        $d = self::data($o); if (!$d) return true;
        $d['hist'][] = ['status' => $d['status'] ?? '', 'by' => $d['by'] ?? 0, 'at' => $d['at'] ?? 0, 'reopened_by' => $actor];
        $o->update_meta_data(self::META, ['status' => 'pending', 'hist' => array_slice($d['hist'], -10)]); $o->save_meta_data();
        $o->add_order_note('Conferência de separação reaberta.', 0, false);
        return true;
    }
}
