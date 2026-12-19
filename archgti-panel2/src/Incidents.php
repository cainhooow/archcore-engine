<?php
/**
 * MUNDO-208: ocorrências logísticas estruturadas (categoria, responsável, prazo, resolução, histórico), comentários internos separados dos
 * visíveis ao cliente e reagendamento pelo cliente com capacidade diária da loja. Módulo `incidents` (padrão DESLIGADO na superfície do cliente).
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Incidents {
    public const META = '_ag_incidents';
    public const CATS = ['atraso' => 'Atraso', 'ausente' => 'Destinatário ausente', 'endereco' => 'Endereço divergente', 'avaria' => 'Avaria ou produto errado', 'extravio' => 'Extravio', 'recusa' => 'Recusa do recebimento', 'outro' => 'Outro'];
    public const STATUS = ['open' => 'Aberta', 'working' => 'Em tratamento', 'resolved' => 'Resolvida'];
    public const OPT_NOTIFY = 'ap2_incident_notify', OPT_DUE = 'ap2_incident_due_hours', OPT_DCAP = 'ap2_delivery_capacity', OPT_AHEAD = 'ap2_delivery_resched_days';

    public static function on(): bool { return Modules::enabled('incidents'); }
    public static function all(\WC_Order $o): array { $d = $o->get_meta(self::META, true, 'edit'); return is_array($d) ? $d : []; }
    private static function save(\WC_Order $o, array $list): void { $o->update_meta_data(self::META, array_values($list)); $o->save_meta_data(); $o->read_meta_data(true); }
    public static function overdue(array $i): bool { return $i['status'] !== 'resolved' && !empty($i['due']) && $i['due'] < time(); }

    public static function open(\WC_Order $o, string $cat, string $text, int $actor, int $assignee = 0, int $due = 0, string $source = ''): array|\WP_Error {
        if (!isset(self::CATS[$cat])) return \archpanel2_error('Escolha a categoria.', 422, ['cat' => 'Categoria inválida.']);
        $text = trim(wp_strip_all_tags($text)); if ($text === '' || mb_strlen($text) > 500) return \archpanel2_error('Descreva a ocorrência (até 500 caracteres).', 422, ['text' => 'Texto obrigatório.']);
        if ($assignee && !user_can($assignee, 'edit_shop_orders')) return \archpanel2_error('O responsável precisa ter acesso a pedidos.', 422, ['assignee' => 'Responsável inválido.']);
        $list = self::all($o);
        if ($source !== '') foreach ($list as $i) if (($i['source'] ?? '') === $source) return $i; // idempotente: um evento gera no máximo uma ocorrência
        $hours = max(1, (int) get_option(self::OPT_DUE, 24));
        $inc = ['id' => count($list) + 1, 'cat' => $cat, 'text' => $text, 'status' => 'open', 'assignee' => $assignee, 'due' => $due ?: time() + $hours * HOUR_IN_SECONDS, 'created' => time(), 'by' => $actor, 'source' => $source, 'resolution' => '', 'resolved_at' => 0,
            'history' => [['ts' => time(), 'by' => $actor, 'what' => 'Aberta: ' . self::CATS[$cat]]], 'comments' => []];
        $list[] = $inc; self::save($o, $list);
        do_action('archpanel2/incident_opened', $o, $inc);
        return $inc;
    }
    private static function mutate(\WC_Order $o, int $id, callable $f): array|\WP_Error {
        global $wpdb; $lock = 'ap2_inc_' . md5($wpdb->prefix . $o->get_id());
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) return \archpanel2_error('Outra alteração em andamento. Tente de novo.', 409);
        try {
            $o->read_meta_data(true); $list = self::all($o);
            foreach ($list as $k => $i) if ((int) $i['id'] === $id) { $r = $f($i); if (is_wp_error($r)) return $r; $list[$k] = $r; self::save($o, $list); return $r; }
            return \archpanel2_error('Ocorrência não encontrada.', 404);
        } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    public static function assign(\WC_Order $o, int $id, int $assignee, int $due, int $actor): array|\WP_Error {
        if ($assignee && !user_can($assignee, 'edit_shop_orders')) return \archpanel2_error('O responsável precisa ter acesso a pedidos.', 422, ['assignee' => 'Responsável inválido.']);
        return self::mutate($o, $id, static function (array $i) use ($assignee, $due, $actor) {
            if ($i['status'] === 'resolved') return \archpanel2_error('Ocorrência já resolvida.', 409);
            $i['assignee'] = $assignee; if ($due) $i['due'] = $due; $i['status'] = 'working';
            $i['history'][] = ['ts' => time(), 'by' => $actor, 'what' => 'Responsável: ' . ($assignee ? (get_userdata($assignee)->display_name ?? '#' . $assignee) : 'ninguém') . ($due ? ' · prazo ' . wp_date('d/m H:i', $due) : '')];
            return $i;
        });
    }
    /** Comentário interno nunca chega ao cliente; o visível vira nota ao cliente só com a configuração ligada, uma única vez por comentário. */
    public static function comment(\WC_Order $o, int $id, string $text, bool $customer, int $actor): array|\WP_Error {
        $text = trim(wp_strip_all_tags($text)); if ($text === '' || mb_strlen($text) > 500) return \archpanel2_error('Escreva o comentário (até 500 caracteres).', 422, ['text' => 'Texto obrigatório.']);
        $notify = $customer && (bool) get_option(self::OPT_NOTIFY, false); $cid = 0;
        $r = self::mutate($o, $id, static function (array $i) use ($text, $customer, $actor, &$cid) {
            $cid = count($i['comments']) + 1; $i['comments'][] = ['id' => $cid, 'ts' => time(), 'by' => $actor, 'vis' => $customer ? 'customer' : 'internal', 'text' => $text, 'sent' => false];
            $i['history'][] = ['ts' => time(), 'by' => $actor, 'what' => $customer ? 'Comentário ao cliente' : 'Comentário interno']; return $i;
        });
        if (is_wp_error($r) || !$notify) return $r;
        return self::mutate($o, $id, static function (array $i) use ($o, $cid, $text) {
            foreach ($i['comments'] as &$c) if ((int) $c['id'] === $cid && empty($c['sent'])) { $c['sent'] = true; $o->add_order_note('Sobre a sua entrega: ' . $text, true, false); }
            return $i;
        });
    }
    public static function resolve(\WC_Order $o, int $id, string $resolution, int $actor): array|\WP_Error {
        $resolution = trim(wp_strip_all_tags($resolution)); if ($resolution === '') return \archpanel2_error('Descreva como foi resolvida.', 422, ['resolution' => 'Resolução obrigatória.']);
        return self::mutate($o, $id, static function (array $i) use ($resolution, $actor) {
            if ($i['status'] === 'resolved') return \archpanel2_error('Ocorrência já resolvida.', 409);
            $i['status'] = 'resolved'; $i['resolution'] = $resolution; $i['resolved_at'] = time(); $i['history'][] = ['ts' => time(), 'by' => $actor, 'what' => 'Resolvida: ' . $resolution]; return $i;
        });
    }

    /* ---- Reagendamento pelo cliente com capacidade diária (entrega da loja) ---- */
    private const DATE = '_ag_deliv_date';
    /** Independe das funções dos módulos do painel: roda também na vitrine (Minha Conta). */
    private static function locked(\WC_Order $o): bool { return in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['delivered', 'cancelled', 'out_for_delivery'], true); }
    public static function dayUsed(string $day, int $ignore = 0): int {
        // O filtro por meta do wc_get_orders é ignorado no armazenamento CPT: busca por janela e confere o valor aqui, igual nos dois armazenamentos.
        $ids = wc_get_orders(['type' => 'shop_order', 'limit' => 500, 'return' => 'ids', 'status' => ['processing', 'on-hold', 'completed'], 'date_created' => '>' . (time() - 60 * DAY_IN_SECONDS)]);
        $n = 0; foreach ($ids as $id) { if ($id === $ignore) continue; $x = wc_get_order($id); if ($x && (string) $x->get_meta(self::DATE, true, 'edit') === $day && Tracking::mode($x) === 'own' && (Tracking::current(Tracking::events($x))['type'] ?? '') !== 'cancelled') $n++; }
        return $n;
    }
    public static function daysOpen(int $ignore = 0, ?int $now = null): array {
        $cap = (int) get_option(self::OPT_DCAP, 0); if ($cap < 1) return []; $now ??= time(); $out = [];
        $ahead = min(14, max(1, (int) get_option(self::OPT_AHEAD, 7)));
        for ($i = 1; $i <= $ahead; $i++) { $d = wp_date('Y-m-d', $now + $i * DAY_IN_SECONDS); if (Pickup::dayIntervals($d) && self::dayUsed($d, $ignore) < $cap) $out[] = $d; }
        return $out;
    }
    public static function customerMove(\WC_Order $o, string $day): bool|\WP_Error {
        if (!self::on() || Tracking::mode($o) !== 'own' || self::locked($o)) return \archpanel2_error('Esta entrega não pode ser reagendada.', 409);
        if (!in_array($day, self::daysOpen($o->get_id()), true)) return \archpanel2_error('Esse dia não está disponível.', 409);
        $o->update_meta_data(self::DATE, $day); $o->save_meta_data();
        $r = Tracking::add($o, 'rescheduled', 'customer', 0, 'Nova data: ' . wp_date('d/m/Y', Pickup::ts($day, '12:00')) . '. Pedido do cliente.');
        return is_wp_error($r) ? $r : true;
    }
    public static function accountForm($o): void {
        if (!$o instanceof \WC_Order || !self::on() || !is_user_logged_in() || (int) $o->get_user_id() !== get_current_user_id() || Tracking::mode($o) !== 'own' || self::locked($o)) return;
        $cap = (int) get_option(self::OPT_DCAP, 0); if ($cap < 1) return; // sem capacidade informada pela loja, nada é oferecido
        $days = self::daysOpen($o->get_id()); $cur = (string) $o->get_meta(self::DATE, true, 'edit');
        echo '<section class="ag-deliv-account"><h2>Dia da entrega</h2><p>' . ($cur ? 'Combinado: <strong>' . esc_html(wp_date('d/m/Y', Pickup::ts($cur, '12:00'))) . '</strong>.' : 'Ainda sem dia combinado.') . '</p>';
        if (!$days) { echo '<p>Não há outros dias disponíveis agora. Fale com a loja.</p></section>'; return; }
        echo '<form method="post">'; wp_nonce_field('ag_dmove_' . $o->get_id(), 'ag_dmove_nonce');
        echo '<input type="hidden" name="ag_dmove_order" value="' . (int) $o->get_id() . '"><p><label>Novo dia <select name="ag_dmove_day" required><option value="">Escolha</option>';
        foreach ($days as $d) echo '<option value="' . esc_attr($d) . '">' . esc_html(wp_date('d/m (D)', Pickup::ts($d, '12:00'))) . '</option>';
        echo '</select></label></p><button type="submit" class="button">Reagendar entrega</button></form></section>';
    }
    public static function accountPost(): void {
        if (empty($_POST['ag_dmove_order']) || !is_user_logged_in() || !isset($_POST['ag_dmove_nonce'], $_POST['ag_dmove_day'])) return;
        $id = (int) $_POST['ag_dmove_order'];
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_dmove_nonce'])), 'ag_dmove_' . $id)) return;
        $o = wc_get_order($id);
        if (!$o || (int) $o->get_user_id() !== get_current_user_id()) { wc_add_notice('Não foi possível reagendar este pedido.', 'error'); return; }
        $r = self::customerMove($o, sanitize_text_field(wp_unslash($_POST['ag_dmove_day'])));
        wc_add_notice(is_wp_error($r) ? 'Esse dia não está mais disponível. Escolha outro.' : 'Entrega reagendada.', is_wp_error($r) ? 'error' : 'success');
        wp_safe_redirect($o->get_view_order_url()); exit;
    }
    public static function boot(): void {
        add_action('woocommerce_order_details_after_order_table', [self::class, 'accountForm'], 25);
        add_action('template_redirect', [self::class, 'accountPost']);
        // Tentativa frustrada abre uma ocorrência (uma por evento), com categoria derivada do motivo.
        add_action('archpanel2/tracking_event', static function ($o, $ev) {
            if (!self::on() || !$o instanceof \WC_Order || ($ev['type'] ?? '') !== 'attempt_failed') return;
            $map = ['Destinatário ausente' => 'ausente', 'Endereço divergente' => 'endereco', 'Recusa do recebimento' => 'recusa']; $cat = 'outro';
            foreach ($map as $k => $v) if (str_starts_with((string) ($ev['note'] ?? ''), $k)) $cat = $v;
            self::open($o, $cat, 'Tentativa de entrega frustrada. ' . (string) ($ev['note'] ?? ''), (int) ($ev['actor'] ?? 0), 0, 0, 'ev:' . $ev['id']);
        }, 20, 2);
    }
}
