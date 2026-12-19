<?php
/**
 * MUNDO-172/173/174: horários da loja (informados pelo operador), agendamento de retirada e integridade de reserva.
 * Nenhum horário ou feriado é inventado: sem configuração, não há vagas. Precedência por data: fechamento > dia especial > feriado > jornada semanal.
 * Reservas ficam numa tabela própria (HPOS e CPT iguais); a vaga é tomada sob trava nomeada por dia.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Pickup {
    const DOW = ['dom' => 0, 'seg' => 1, 'ter' => 2, 'qua' => 3, 'qui' => 4, 'sex' => 5, 'sab' => 6];
    const META = '_ag_pick';              // snapshot no pedido: ['day','slot']
    const OPT_WEEK = 'ap2_hours_weekly', OPT_EXC = 'ap2_hours_exceptions', OPT_CAP = 'ap2_pickup_capacity', OPT_CAPD = 'ap2_pickup_capacity_dates', OPT_MIN = 'ap2_pickup_slot_minutes', OPT_LEAD = 'ap2_pickup_lead_hours', OPT_AHEAD = 'ap2_pickup_days_ahead';

    /** Instante de uma data/hora no fuso da loja. */
    public static function ts(string $date, string $time): int { return (new \DateTimeImmutable("$date $time", wp_timezone()))->getTimestamp(); }
    public static function on(): bool { return Modules::enabled('pickup-scheduling'); }
    /** Só agenda quando o lojista informou vagas (padrão ou por data). Sem vagas configuradas nada é inventado e a retirada segue como antes, sem exigir horário. */
    public static function configured(): bool { return (int) get_option(self::OPT_CAP, 0) > 0 || trim((string) get_option(self::OPT_CAPD, '')) !== ''; }
    /** Estado efetivo do agendamento: distingue módulo desligado, horários ausentes, vagas não definidas, lotado e disponível. */
    public static function status(?int $now = null): array {
        $now ??= time(); $hasHours = false;
        for ($i = 0; $i <= 7 && !$hasHours; $i++) $hasHours = self::slotsOf(wp_date('Y-m-d', $now + $i * DAY_IN_SECONDS)) !== [];
        $cap = (int) get_option(self::OPT_CAP, 0); $capd = trim((string) get_option(self::OPT_CAPD, '')) !== '';
        if (!self::on()) return ['code' => 'module_off', 'ok' => false, 'text' => 'Módulo desligado: o cliente não vê horários de retirada.'];
        if (!$hasHours) return ['code' => 'no_hours', 'ok' => false, 'text' => 'Falta cadastrar os dias e horários de funcionamento. Enquanto isso a retirada segue sem agendamento.'];
        if ($cap < 1 && !$capd) return ['code' => 'no_capacity', 'ok' => false, 'text' => 'Horários cadastrados, mas faltam as vagas: informe "Retiradas por faixa" (maior que 0). Enquanto estiver 0, a retirada segue sem agendamento no checkout.'];
        $av = self::available($now); $n = 0; foreach ($av as $l) $n += count($l);
        if (!$n) return ['code' => 'full', 'ok' => true, 'text' => 'Agendamento ativo, mas todas as faixas dos próximos dias estão lotadas, fechadas ou dentro da antecedência mínima. O cliente não consegue escolher horário.'];
        return ['code' => 'ready', 'ok' => true, 'text' => 'Agendamento ativo: ' . $n . ' faixa(s) livre(s) em ' . count($av) . ' dia(s).'];
    }
    /** Prévia legível das próximas faixas com vagas livres/capacidade. */
    public static function preview(int $days = 3, ?int $now = null): string {
        $now ??= time(); $out = [];
        foreach (self::available($now) as $d => $slots) {
            if (count($out) >= $days) break; $cap = self::capacity($d);
            $out[] = wp_date('D d/m', self::ts($d, '12:00')) . ': ' . implode(', ', array_map(static fn($s) => $s . ' (' . ($cap - self::used($d, $s)) . '/' . $cap . ')', array_slice($slots, 0, 4))) . (count($slots) > 4 ? '…' : '');
        }
        return $out ? implode(' · ', $out) : '—';
    }
    public static function table(): string { global $wpdb; return $wpdb->prefix . 'ap2_pickup_slots'; }

    /** @return array<int,array{0:string,1:string}>|\WP_Error intervalos "HH:MM-HH:MM" separados por vírgula */
    public static function intervals(string $s): array|\WP_Error {
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', $s))) as $part) {
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)-([01]\d|2[0-3]):([0-5]\d)$/', $part, $m)) return new \WP_Error('i', 'Horário inválido: "' . $part . '". Use HH:MM-HH:MM.');
            $a = "$m[1]:$m[2]"; $b = "$m[3]:$m[4]";
            if ($a >= $b) return new \WP_Error('i', 'O fim deve ser depois do início em "' . $part . '".');
            foreach ($out as $o) if ($a < $o[1] && $b > $o[0]) return new \WP_Error('i', 'Intervalos sobrepostos em "' . $s . '".');
            $out[] = [$a, $b];
        }
        usort($out, static fn($x, $y) => strcmp($x[0], $y[0]));
        return $out;
    }
    /** Jornada: uma linha por dia, "seg 09:00-12:00,14:00-18:00". A pausa é a lacuna entre os intervalos. Dia ausente = fechado. */
    public static function parseWeekly(string $text): array|\WP_Error {
        $w = [];
        foreach (preg_split('/\R/', trim($text)) as $n => $line) {
            $line = trim($line); if ($line === '') continue;
            if (!preg_match('/^(dom|seg|ter|qua|qui|sex|sab)\s+(.+)$/iu', $line, $m)) return new \WP_Error('w', 'Linha ' . ($n + 1) . ': use "seg 09:00-12:00,14:00-18:00".');
            $d = self::DOW[mb_strtolower($m[1])]; if (isset($w[$d])) return new \WP_Error('w', 'Linha ' . ($n + 1) . ': dia repetido.');
            $iv = self::intervals($m[2]); if (is_wp_error($iv)) return new \WP_Error('w', 'Linha ' . ($n + 1) . ': ' . $iv->get_error_message());
            $w[$d] = $iv;
        }
        return $w;
    }
    /** Exceções: "2026-12-25 fechado Natal" | "2026-12-24 especial 09:00-13:00 Véspera" | "2026-12-08 feriado" (feriado = fechado, salvo intervalos). */
    public static function parseExceptions(string $text): array|\WP_Error {
        $e = [];
        foreach (preg_split('/\R/', trim($text)) as $n => $line) {
            $line = trim($line); if ($line === '') continue;
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})\s+(fechado|feriado|especial)\s*(.*)$/iu', $line, $m) || !checkdate((int) substr($m[1], 5, 2), (int) substr($m[1], 8, 2), (int) substr($m[1], 0, 4))) return new \WP_Error('e', 'Linha ' . ($n + 1) . ': use "AAAA-MM-DD fechado|feriado|especial [horários] [nota]".');
            $type = mb_strtolower($m[2]); $rest = trim($m[3]); $iv = []; $note = $rest;
            if (preg_match('/^((?:\d{2}:\d{2}-\d{2}:\d{2},?)+)\s*(.*)$/', $rest, $mm)) { $iv = self::intervals($mm[1]); $note = $mm[2]; if (is_wp_error($iv)) return new \WP_Error('e', 'Linha ' . ($n + 1) . ': ' . $iv->get_error_message()); }
            if ($type === 'especial' && !$iv) return new \WP_Error('e', 'Linha ' . ($n + 1) . ': dia especial precisa de horários.');
            if ($type === 'fechado' && $iv) return new \WP_Error('e', 'Linha ' . ($n + 1) . ': fechado não leva horários.');
            if (isset($e[$m[1]]) && ($e[$m[1]]['type'] === 'fechado' || $type === 'fechado')) { $e[$m[1]] = ['type' => 'fechado', 'iv' => [], 'note' => $note]; continue; } // fechamento vence
            $e[$m[1]] = ['type' => $type, 'iv' => $iv, 'note' => $note];
        }
        return $e;
    }
    /** Intervalos do dia pela precedência explícita. */
    public static function dayIntervals(string $date): array {
        static $cache = [];
        $w = $cache['w'] ??= (self::parseWeekly((string) get_option(self::OPT_WEEK, '')) ?: []);
        $e = $cache['e'] ??= (self::parseExceptions((string) get_option(self::OPT_EXC, '')) ?: []);
        if (is_wp_error($w)) $w = []; if (is_wp_error($e)) $e = [];
        if (isset($e[$date])) return $e[$date]['type'] === 'fechado' ? [] : $e[$date]['iv'];
        return $w[(int) (new \DateTimeImmutable($date . ' 12:00:00', wp_timezone()))->format('w')] ?? [];
    }
    public static function resetCache(): void { /* cache estático vive por requisição */ }

    public static function capacity(string $date): int {
        foreach (preg_split('/\R/', (string) get_option(self::OPT_CAPD, '')) as $l) if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d+)$/', trim($l), $m) && $m[1] === $date) return (int) $m[2];
        return max(0, (int) get_option(self::OPT_CAP, 0));
    }
    /** Faixas do dia (início "HH:MM"), cortadas pelo tamanho da faixa. */
    public static function slotsOf(string $date): array {
        $min = max(15, (int) get_option(self::OPT_MIN, 60)); $out = [];
        foreach (self::dayIntervals($date) as [$a, $b]) {
            for ($t = self::ts($date, $a); $t + $min * 60 <= self::ts($date, $b); $t += $min * 60) $out[] = wp_date('H:i', $t);
        }
        return $out;
    }
    /** Reserva viva: confirmada (sem prazo) ou provisória ainda dentro do prazo. */
    private const LIVE = '(expires_at IS NULL OR expires_at > %s)';
    private static function nowUtc(): string { return gmdate('Y-m-d H:i:s'); }
    public static function used(string $date, string $slot): int {
        global $wpdb; self::install(); return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::table() . ' WHERE day=%s AND slot=%s AND ' . self::LIVE, $date, $slot, self::nowUtc()));
    }
    /** Reservas por dia e faixa numa única consulta agrupada (relatórios; a reserva em si continua usando used()). @return array<string,int> "dia|faixa" => total */
    public static function usedMap(string $from, string $to): array {
        global $wpdb; self::install(); $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT day, slot, COUNT(*) n FROM ' . self::table() . ' WHERE day BETWEEN %s AND %s AND ' . self::LIVE . ' GROUP BY day, slot', $from, $to, self::nowUtc()), ARRAY_A) as $r) $out[$r['day'] . '|' . $r['slot']] = (int) $r['n'];
        return $out;
    }
    /** Vagas abertas nos próximos dias, respeitando antecedência mínima e capacidade. Vazio se o operador não configurou nada. */
    public static function available(?int $now = null): array {
        $now ??= time(); $lead = max(0, (int) get_option(self::OPT_LEAD, 2)) * 3600; $ahead = min(30, max(1, (int) get_option(self::OPT_AHEAD, 14))); $out = [];
        $um = self::usedMap(wp_date('Y-m-d', $now), wp_date('Y-m-d', $now + $ahead * DAY_IN_SECONDS)); // uma consulta agrupada, lida a cada chamada (sem memória entre requisições)
        for ($i = 0; $i <= $ahead; $i++) {
            $d = wp_date('Y-m-d', $now + $i * DAY_IN_SECONDS); $cap = self::capacity($d); if ($cap < 1) continue;
            foreach (self::slotsOf($d) as $s) if (self::ts($d, $s) >= $now + $lead && ($um[$d . '|' . $s] ?? 0) < $cap) $out[$d][] = $s;
        }
        return $out;
    }
    public static function valid(string $date, string $slot, ?int $now = null, ?int $ignoreOrder = null): bool {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $slot)) return false;
        $now ??= time(); $cap = self::capacity($date);
        if ($cap < 1 || !in_array($slot, self::slotsOf($date), true) || self::ts($date, $slot) < $now + max(0, (int) get_option(self::OPT_LEAD, 2)) * 3600) return false;
        return self::used($date, $slot) - ($ignoreOrder && self::held($ignoreOrder, $date, $slot) ? 1 : 0) < $cap;
    }
    public static function held(int $order, string $date, string $slot): bool {
        global $wpdb; self::install(); return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . self::table() . ' WHERE order_id=%d AND day=%s AND slot=%s AND ' . self::LIVE, $order, $date, $slot, self::nowUtc()));
    }

    /** Cria ou atualiza o ledger. Atualização por ALTER explícito (o dbDelta não lê colunas de uma definição em linha única); a marca só avança com a coluna presente. */
    public static function install(): void {
        if (get_option('ap2_pick_db') === '2') return;
        global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (\n  order_id BIGINT UNSIGNED NOT NULL,\n  day DATE NOT NULL,\n  slot CHAR(5) NOT NULL,\n  created_at DATETIME NOT NULL,\n  expires_at DATETIME DEFAULT NULL,\n  PRIMARY KEY  (order_id),\n  KEY day_slot (day, slot)\n) " . $wpdb->get_charset_collate() . ';');
        $has = static fn() => (bool) $wpdb->get_var('SHOW COLUMNS FROM ' . self::table() . " LIKE 'expires_at'");
        if (!$has()) $wpdb->query('ALTER TABLE ' . self::table() . ' ADD COLUMN expires_at DATETIME NULL DEFAULT NULL');
        if ($has()) update_option('ap2_pick_db', '2', true);
    }
    /**
     * MUNDO-235 · elegibilidade financeira: processing/completed/on-hold (pagamento na retirada ou em análise) seguram a vaga sem prazo;
     * pending/failed (nova tentativa em andamento) só provisoriamente; cancelled/refunded/trash não seguram.
     */
    public static function ttl(string $status): ?int {
        if (in_array($status, ['processing', 'completed', 'on-hold'], true)) return null;
        $hold = (int) get_option('woocommerce_hold_stock_minutes', 60);
        return (int) apply_filters('archpanel2/pickup_hold_seconds', ($status === 'failed' ? 15 : max(15, $hold ?: 60)) * 60, $status);
    }
    /** Toma ou move a vaga do pedido sob trava por dia; confere a capacidade dentro da trava. $ttl null = confirmada. true | WP_Error */
    public static function reserve(int $order, string $date, string $slot, ?int $ttl = null): bool|\WP_Error {
        global $wpdb; self::install(); $lock = 'ap2pick_' . $date;
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) return new \WP_Error('lock', 'Agenda ocupada, tente novamente.');
        try {
            $cap = self::capacity($date);
            if ($cap < 1 || !in_array($slot, self::slotsOf($date), true)) return new \WP_Error('slot', 'Horário indisponível.');
            if (!self::held($order, $date, $slot) && self::used($date, $slot) >= $cap) return new \WP_Error('full', 'Este horário acabou de ser preenchido.');
            $ok = $wpdb->replace(self::table(), ['order_id' => $order, 'day' => $date, 'slot' => $slot, 'created_at' => self::nowUtc(), 'expires_at' => $ttl === null ? null : gmdate('Y-m-d H:i:s', time() + $ttl)]);
            return $ok === false ? new \WP_Error('store', 'Não foi possível gravar o horário. Tente novamente.') : true;
        } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    public static function release(int $order): void { global $wpdb; self::install(); $wpdb->delete(self::table(), ['order_id' => $order]); }
    /** Agendamento vigente. Um agendamento liberado (pagamento recusado/cancelado) fica no histórico, mas não conta. */
    public static function booking(\WC_Order $o): ?array { $p = self::raw($o); return $p && empty($p['released']) ? $p : null; }
    private static function raw(\WC_Order $o): ?array { $p = $o->get_meta(self::META, true, 'edit'); return is_array($p) && !empty($p['day']) ? $p : null; }
    /** Libera vaga e invalida o agendamento (idempotente; chamadas repetidas de webhook não acumulam nada). */
    public static function invalidate(int $orderId, string $reason): void {
        self::release($orderId);
        $o = wc_get_order($orderId); if (!$o || !($b = self::raw($o)) || !empty($b['released'])) return;
        if (in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['picked_up'], true)) return; // reembolso depois da retirada não apaga o histórico
        $o->update_meta_data(self::META, ['released' => $reason, 'releases' => (int) ($b['releases'] ?? 0) + 1] + $b); $o->save_meta_data();
    }
    /** Pagamento aprovado (inclusive tardio) ou na retirada: confirma a vaga; se ela já foi tomada, avisa a equipe sem vender além da capacidade. */
    public static function confirm(int $orderId): void {
        $o = wc_get_order($orderId); if (!$o || !($b = self::raw($o))) return;
        if (in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['picked_up', 'pickup_no_show'], true)) return;
        global $wpdb;
        if (self::held($orderId, $b['day'], $b['slot'])) $wpdb->update(self::table(), ['expires_at' => null], ['order_id' => $orderId]); // já é dela: só perde o prazo, mesmo se a jornada mudou depois
        else {
            $r = self::reserve($orderId, $b['day'], $b['slot']);
            if (is_wp_error($r)) { if (in_array($r->get_error_code(), ['full', 'slot'], true)) self::lost($o, $b); else $o->add_order_note('Horário de retirada não confirmado agora (' . $r->get_error_message() . '). Conferir a agenda.', 0, false); return; }
        }
        if (!empty($b['released'])) { unset($b['released']); $o->update_meta_data(self::META, $b); $o->save_meta_data(); self::scheduled($o, $b); }
    }
    private static function lost(\WC_Order $o, array $b): void {
        if (($b['released'] ?? '') === 'lost') return;
        self::release($o->get_id());
        $o->update_meta_data(self::META, ['released' => 'lost', 'releases' => (int) ($b['releases'] ?? 0) + 1] + $b); $o->save_meta_data();
        $o->add_order_note('Horário de retirada não confirmado (vaga ocupada). Remarcar com o cliente.', 0, false);
        if (function_exists('archpanel2_notify')) archpanel2_notify('pickup.slot_lost.' . $o->get_id(), ['category' => 'orders', 'title' => 'Retirada sem horário confirmado: pedido #' . $o->get_order_number(), 'priority' => 2]);
    }
    /** Evento de agendamento único por dia/faixa e por ciclo de liberação: nova tentativa de pagamento não duplica a linha do tempo. */
    private static function scheduled(\WC_Order $o, array $b): void {
        Tracking::add($o, 'pickup_scheduled', 'system', 0, wp_date('d/m/Y', self::ts($b['day'], '12:00')) . ' ' . $b['slot'], 'pick|' . $b['day'] . '|' . $b['slot'] . '|' . (int) ($b['releases'] ?? 0));
    }

    /** Reagendamento explícito pela equipe: valida, move a vaga, grava histórico e evento. Sem e-mail ao cliente a menos que `notify`. */
    public static function move(\WC_Order $o, string $date, string $slot, int $actor, string $note = '', bool $notify = false): bool|\WP_Error {
        if (Tracking::mode($o) !== 'pickup') return \archpanel2_error('Só retiradas têm vaga de horário.', 409);
        if (in_array($o->get_status(), ['failed', 'cancelled', 'refunded'], true)) return \archpanel2_error('O pagamento deste pedido não foi aprovado: não há vaga para reservar.', 409);
        if (in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['picked_up', 'cancelled'], true)) return \archpanel2_error('Esta retirada já foi encerrada.', 409);
        $old = self::booking($o); $prev = self::raw($o);
        if (!self::valid($date, $slot, null, $o->get_id())) return \archpanel2_error('Horário indisponível (fechado, sem capacidade ou dentro da antecedência mínima).', 422, ['slot' => 'Escolha outro horário.']);
        $r = self::reserve($o->get_id(), $date, $slot, self::ttl($o->get_status())); if (is_wp_error($r)) return \archpanel2_error($r->get_error_message(), 409);
        $o->update_meta_data(self::META, ['day' => $date, 'slot' => $slot, 'at' => time(), 'releases' => (int) ($prev['releases'] ?? 0)]); $o->save_meta_data();
        $txt = ($old ? 'De ' . wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($old['day'], "12:00")) . ' ' . $old['slot'] . ' para ' : 'Para ') . wp_date('d/m/Y', \ArchGTi\Panel2\Pickup::ts($date, "12:00")) . ' ' . $slot . ($note ? '. ' . $note : '');
        $o->add_order_note('Retirada reagendada: ' . $txt, 0, true);
        $e = Tracking::add($o, $old ? 'rescheduled' : 'pickup_scheduled', 'store', $actor, $txt, '', null, $notify);
        return is_wp_error($e) ? $e : true;
    }

    /** MUNDO-163: rótulos públicos ("Entrega local" → "Entregue pela loja"; "Retirar na Loja" → "Agendar retirada" só com agenda real). IDs, instâncias, regras e tarifas não mudam. */
    public static function labels(array $rates): array {
        if (!Modules::enabled('public-shipping-labels')) return $rates;
        foreach ($rates as $r) {
            $m = $r->get_method_id(); $l = (string) $r->get_label();
            if ($m === 'motorista' && preg_match('/^Entrega local( grátis)?/u', $l)) $r->set_label(preg_replace('/^Entrega local( grátis)?/u', 'Entregue pela loja$1', $l));
            elseif ($m === 'local_pickup' && self::on() && self::configured() && preg_match('/^retirad[ao]|^retirar/iu', $l)) $r->set_label('Agendar retirada');
        }
        return $rates;
    }
    public static function boot(): void {
        add_filter('woocommerce_checkout_fields', [self::class, 'fields'], 31);
        add_action('woocommerce_after_checkout_validation', [self::class, 'validate'], 10, 2);
        add_action('woocommerce_checkout_create_order', [self::class, 'snapshot'], 31, 2);
        add_action('woocommerce_checkout_order_processed', [self::class, 'take'], 31, 1);
        foreach (['cancelled', 'failed', 'refunded'] as $s) add_action('woocommerce_order_status_' . $s, static fn($id) => self::invalidate((int) $id, $s));
        foreach (['processing', 'on-hold', 'completed'] as $s) add_action('woocommerce_order_status_' . $s, static fn($id) => self::confirm((int) $id), 20);
        add_action('archpanel2/tracking_event', static function ($o, $ev) { if (($ev['type'] ?? '') === 'pickup_no_show' && $o instanceof \WC_Order) self::release($o->get_id()); }, 10, 2);
        // Pedido apagado ou na lixeira não pode segurar vaga (causa das reservas órfãs que escondiam faixas livres).
        foreach (['woocommerce_before_delete_order', 'woocommerce_before_trash_order'] as $h) add_action($h, static fn($id) => self::release((int) $id));
        foreach (['before_delete_post', 'wp_trash_post'] as $h) add_action($h, static function ($id) { if (get_post_type((int) $id) === 'shop_order') self::release((int) $id); });
        add_filter('woocommerce_package_rates', [self::class, 'labels'], 100);
        add_action('woocommerce_order_details_after_order_table', [self::class, 'accountForm'], 20);
        add_action('template_redirect', [self::class, 'accountPost']);
        add_action('wp_footer', [self::class, 'script'], 51);
    }
    private static function chosenIsPickup(?array $posted = null): bool {
        $m = $posted['shipping_method'] ?? (WC()->session ? WC()->session->get('chosen_shipping_methods') : []);
        foreach ((array) $m as $x) if (str_contains((string) $x, 'pickup')) return true;
        return false;
    }
    public static function fields(array $f): array {
        if (!self::on() || !self::configured() || (is_admin() && !wp_doing_ajax())) return $f;
        $opts = ['' => 'Escolha um horário'];
        foreach (self::available() as $d => $slots) foreach ($slots as $s) $opts[$d . '|' . $s] = wp_date('d/m (D)', \ArchGTi\Panel2\Pickup::ts($d, "12:00")) . ' às ' . $s;
        $f['order']['ag_pick_slot'] = ['type' => 'select', 'label' => count($opts) > 1 ? 'Horário da retirada' : 'Horário da retirada (sem horários disponíveis no momento)', 'required' => false, 'options' => $opts, 'class' => ['form-row-wide', 'ag-pick'], 'priority' => 93];
        return $f;
    }
    public static function validate(array $data, \WP_Error $errors): void {
        if (!self::on() || !self::configured() || !self::chosenIsPickup($data)) return;
        [$d, $s] = array_pad(explode('|', (string) ($_POST['ag_pick_slot'] ?? ''), 2), 2, '');
        if (!self::valid($d, $s)) $errors->add('ag_pick', 'Escolha um horário disponível para a retirada.');
    }
    public static function snapshot(\WC_Order $o, array $data): void {
        if (!self::on() || !self::configured() || Tracking::mode($o) !== 'pickup') return;
        [$d, $s] = array_pad(explode('|', (string) ($data['ag_pick_slot'] ?? ''), 2), 2, '');
        if (self::valid($d, $s, null, $o->get_id())) $o->update_meta_data(self::META, ['day' => $d, 'slot' => $s, 'at' => time(), 'releases' => (int) (self::raw($o)['releases'] ?? 0)]);
    }
    public static function take($orderId): void {
        $o = wc_get_order($orderId); if (!$o || !($b = self::raw($o))) return;
        $r = self::reserve((int) $orderId, $b['day'], $b['slot'], self::ttl($o->get_status()));
        if (is_wp_error($r)) { // corrida (vaga ocupada) perde o horário; falha de gravação/trava mantém o pedido para nova tentativa e avisa
            if (in_array($r->get_error_code(), ['full', 'slot'], true)) self::lost($o, $b); else $o->add_order_note('Horário de retirada não gravado (' . $r->get_error_message() . '). Conferir a agenda.', 0, false);
            return;
        }
        if (!empty($b['released'])) { unset($b['released']); $o->update_meta_data(self::META, $b); $o->save_meta_data(); }
        self::scheduled($o, $b);
    }
    public static function script(): void {
        if (!self::on() || !function_exists('is_checkout') || !is_checkout() || is_order_received_page()) return;
        // O campo nasce em "Notas adicionais" (grupo order). Aqui ele sobe para logo abaixo das opções de entrega, só aparece com retirada escolhida e deixa de dizer "(opcional)".
        echo '<script>(function(){function pk(){var r=document.querySelector("input[name^=\'shipping_method\']:checked")||document.querySelector("input[type=hidden][name^=\'shipping_method\']");return !!r&&r.value.indexOf("pickup")>=0}function run(){var e=document.getElementById("ag_pick_slot_field");if(!e)return;var box=document.querySelector("#fc-substep__fields--shipping_method .fc-shipping-method__packages")||document.querySelector("#shipping_method");if(box&&box.parentNode&&e.previousElementSibling!==box&&e.parentNode!==box.parentNode)box.parentNode.insertBefore(e,box.nextSibling);var l=e.querySelector("label");if(l&&!l.dataset.agDone){l.dataset.agDone="1";var o=l.querySelector(".optional");if(o)o.remove();if(l.textContent.indexOf("*")<0)l.appendChild(document.createTextNode(" *"))}e.style.display=pk()?"":"none"}var t=0;function q(){if(t)return;t=requestAnimationFrame(function(){t=0;run()})}document.addEventListener("change",q);if(window.MutationObserver)new MutationObserver(q).observe(document.body,{childList:true,subtree:true});if(window.jQuery)jQuery(document.body).on("updated_checkout",q);run()})();</script>';
    }

    /** Minha Conta: o cliente dono troca o horário da retirada (mesmas regras de vaga) enquanto não encerrada. */
    private static function canCustomerMove(\WC_Order $o): bool {
        return self::on() && Tracking::mode($o) === 'pickup' && !in_array(Tracking::current(Tracking::events($o))['type'] ?? '', ['picked_up', 'cancelled', 'pickup_no_show', 'pickup_ready'], true) && in_array($o->get_status(), ['processing', 'on-hold'], true);
    }
    public static function accountForm($o): void {
        if (!$o instanceof \WC_Order || !is_user_logged_in() || (int) $o->get_user_id() !== get_current_user_id() || !self::canCustomerMove($o)) return;
        $opts = '';
        foreach (self::available() as $d => $slots) foreach ($slots as $s) $opts .= '<option value="' . esc_attr($d . '|' . $s) . '">' . esc_html(wp_date('d/m (D)', self::ts($d, '12:00')) . ' às ' . $s) . '</option>';
        $b = self::booking($o);
        echo '<section class="ag-pick-account"><h2>Horário da retirada</h2><p>' . ($b ? 'Atual: <strong>' . esc_html(wp_date('d/m/Y', self::ts($b['day'], '12:00')) . ' às ' . $b['slot']) . '</strong>.' : 'Sem horário marcado.') . '</p>';
        if ($opts === '') { echo '<p>Não há outros horários disponíveis agora. Fale com a loja.</p></section>'; return; }
        echo '<form method="post">'; wp_nonce_field('ag_pick_move_' . $o->get_id(), 'ag_pick_nonce');
        echo '<input type="hidden" name="ag_pick_order" value="' . (int) $o->get_id() . '"><p><label>Novo horário <select name="ag_pick_new" required><option value="">Escolha</option>' . $opts . '</select></label></p><button type="submit" class="button">Reagendar retirada</button></form></section>';
    }
    public static function accountPost(): void {
        if (empty($_POST['ag_pick_order']) || !is_user_logged_in() || !isset($_POST['ag_pick_nonce'], $_POST['ag_pick_new'])) return;
        $id = (int) $_POST['ag_pick_order'];
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_pick_nonce'])), 'ag_pick_move_' . $id)) return;
        $o = wc_get_order($id);
        if (!$o || (int) $o->get_user_id() !== get_current_user_id() || !self::canCustomerMove($o)) { wc_add_notice('Não foi possível reagendar este pedido.', 'error'); return; }
        [$d, $s] = array_pad(explode('|', sanitize_text_field(wp_unslash($_POST['ag_pick_new'])), 2), 2, '');
        $r = self::move($o, $d, $s, 0, 'Pedido do cliente');
        wc_add_notice(is_wp_error($r) ? 'Esse horário não está mais disponível. Escolha outro.' : 'Retirada reagendada.', is_wp_error($r) ? 'error' : 'success');
        wp_safe_redirect($o->get_view_order_url()); exit;
    }
}
