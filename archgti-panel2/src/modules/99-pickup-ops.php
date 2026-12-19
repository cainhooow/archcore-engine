<?php
/** MUNDO-174/203: fluxo operacional da retirada (agendada, pronta, retirada com comprovante/PIN, não comparecimento). Reusa Proof, Tracking e Pickup. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Pickup;
use ArchGTi\Panel2\Proof;
use ArchGTi\Panel2\Tracking;
use ArchGTi\Panel2\Modules;

const AP2_PK_STAGES = ['scheduled' => 'Aguardando preparo', 'ready' => 'Pronta para retirar', 'done' => '✓ Retirada (concluída)', 'noshow' => 'Não compareceu'];
function ap2_pk_stage(WC_Order $o): string {
    return match (Tracking::current(Tracking::events($o))['type'] ?? 'received') { 'pickup_ready' => 'ready', 'picked_up' => 'done', 'pickup_no_show' => 'noshow', default => 'scheduled' };
}
function ap2_pk_orders(): array {
    $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 400, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids', 'status' => ['processing', 'on-hold', 'completed'], 'date_created' => '>' . (time() - 45 * DAY_IN_SECONDS)]);
    $out = [];
    foreach ($ids as $id) { $o = wc_get_order($id); if ($o instanceof WC_Order && Tracking::mode($o) === 'pickup' && !in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['cancelled'], true)) $out[] = $o; }
    return $out;
}
function ap2_pk_get(string $id): WC_Order|WP_Error {
    $o = ap2_order($id);
    if (is_wp_error($o)) return $o;
    return Tracking::mode($o) === 'pickup' ? $o : archpanel2_error('Pedido não é uma retirada.', 404); // entrega da loja e transportadora nunca entram
}
function ap2_pk_when(WC_Order $o): string { $b = Pickup::booking($o); return $b ? wp_date('d/m/Y', Pickup::ts($b['day'], '12:00')) . ' ' . $b['slot'] : 'Sem horário'; }
archpanel2_resource(['id' => 'retiradas', 'label' => 'Retiradas na loja', 'singular' => 'Retirada', 'module' => 'Entrega', 'icon' => 'store', 'order' => 45,
    'caps' => ['list' => 'edit_shop_orders', 'update' => 'edit_shop_orders'],
    'help' => 'Pedidos para retirar na loja: marque como pronta, confirme a retirada (com PIN, se ativado) ou registre o não comparecimento. Pedido pago não significa pronto para retirada.',
    'columns' => [['key' => 'number', 'label' => 'Pedido'], ['key' => 'when', 'label' => 'Horário'], ['key' => 'stage', 'label' => 'Situação']],
    'filters' => static fn() => [['key' => 'stage', 'label' => 'Situação', 'options' => archpanel2_options(AP2_PK_STAGES)]],
    'summary' => static function (array $q): array {
        $c = array_fill_keys(array_keys(AP2_PK_STAGES), 0); foreach (ap2_pk_orders() as $o) $c[ap2_pk_stage($o)]++;
        return array_map(static fn($k, $l) => ['label' => $l, 'value' => (string) $c[$k], 'note' => '', 'set' => ['stage' => $k]], array_keys(AP2_PK_STAGES), AP2_PK_STAGES);
    },
    'list' => static function (array $q): array {
        $f = $q['filters']; $rows = [];
        foreach (ap2_pk_orders() as $o) {
            $st = ap2_pk_stage($o);
            if (isset($f['stage'])) { if ($st !== $f['stage']) continue; } 
            if ($q['search'] !== '' && stripos('#' . $o->get_order_number() . ' ' . $o->get_billing_first_name(), $q['search']) === false) continue;
            $rows[] = $o;
        }
        usort($rows, static fn($a, $b) => [(int) in_array(ap2_pk_stage($a), ['done', 'noshow'], true), (Pickup::booking($a)['day'] ?? '9999') . (Pickup::booking($a)['slot'] ?? ''), $a->get_id()] <=> [(int) in_array(ap2_pk_stage($b), ['done', 'noshow'], true), (Pickup::booking($b)['day'] ?? '9999') . (Pickup::booking($b)['slot'] ?? ''), $b->get_id()]);
        return ['total' => count($rows), 'items' => array_map(static fn($o) => ['id' => (string) $o->get_id(), 'number' => '#' . $o->get_order_number(), 'when' => ap2_pk_when($o), 'stage' => AP2_PK_STAGES[ap2_pk_stage($o)]], array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $o = ap2_pk_get($id); if (is_wp_error($o)) return $o;
        return ['_title' => 'Retirada · pedido #' . $o->get_order_number(), '_status' => ap2_pk_stage($o), '_track_mode' => 'pickup',
            '_links' => [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $o->get_id()]],
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => AP2_PK_STAGES[ap2_pk_stage($o)]], ['label' => 'Horário', 'value' => ap2_pk_when($o)], ['label' => 'Cliente', 'value' => trim($o->get_billing_first_name()) ?: '—']]],
                Proof::panel($o), Tracking::panel($o)]];
    },
    'actions' => [
        'pronto' => ['label' => 'Marcar como pronta', 'visible' => static fn($v) => $v['_status'] === 'scheduled',
            'fields' => static fn() => [['key' => 'notify', 'label' => 'Avisar o cliente por e-mail', 'type' => 'boolean']],
            'run' => static function (string $id, array $d) {
                $o = ap2_pk_get($id); if (is_wp_error($o)) return $o;
                Proof::snapshot($o); // congela a política de PIN da retirada (independente da entrega)
                $r = Tracking::add($o, 'pickup_ready', 'store', get_current_user_id(), !empty($d['notify']) ? 'Seu pedido está pronto para retirada.' : '', '', null, !empty($d['notify']));
                return is_wp_error($r) ? $r : true;
            }],
        'retirado' => ['label' => 'Confirmar retirada', 'visible' => static fn($v) => in_array($v['_status'], ['scheduled', 'ready'], true),
            'fields' => static fn() => [['key' => 'receiver', 'label' => 'Nome de quem retirou', 'type' => 'text', 'required' => true, 'max' => 80],
                ['key' => 'relation', 'label' => 'Quem retirou', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(Proof::RELATIONS)],
                ['key' => 'address_ok', 'label' => 'Confirmo que conferi a identidade de quem retirou', 'type' => 'boolean'],
                ['key' => 'pin', 'label' => 'PIN informado pelo cliente (quando o pedido exige)', 'type' => 'password', 'max' => 12],
                ['key' => 'exception', 'label' => 'Só gestor, sem PIN: motivo da exceção', 'type' => 'textarea', 'max' => 300]],
            'run' => static function (string $id, array $d) { $o = ap2_pk_get($id); return is_wp_error($o) ? $o : Proof::confirm($o, $d, current_user_can('manage_woocommerce')); }],
        'nao-compareceu' => ['label' => 'Registrar não comparecimento', 'confirm' => 'A vaga de horário é liberada e o pedido fica sem retirada. Confirmar?', 'visible' => static fn($v) => in_array($v['_status'], ['scheduled', 'ready'], true),
            'run' => static function (string $id, array $d) { $o = ap2_pk_get($id); if (is_wp_error($o)) return $o; $r = Tracking::add($o, 'pickup_no_show', 'store', get_current_user_id(), 'Cliente não compareceu à retirada.'); return is_wp_error($r) ? $r : true; }],
        'pin-novo' => ['label' => 'Gerar novo PIN', 'cap' => 'manage_woocommerce', 'confirm' => 'O PIN anterior deixa de valer. O cliente verá o novo em Minha Conta.', 'visible' => static fn($v) => in_array($v['_status'], ['scheduled', 'ready'], true),
            'run' => static function (string $id, array $d) { $o = ap2_pk_get($id); return is_wp_error($o) ? $o : Proof::reissue($o); }],
    ],
]);
