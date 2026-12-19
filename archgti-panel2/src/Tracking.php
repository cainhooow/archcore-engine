<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Rastreio unificado (LOG-TRACK-01): código interno opaco por pedido + linha do tempo de eventos reais.
 * Eventos ficam em meta do pedido (HPOS e CPT). Status logístico é independente do status financeiro.
 * Nada aqui envia e-mail sozinho: aviso ao cliente só por ação explícita da equipe. Backfill nunca notifica.
 */
final class Tracking {
    public const CODE = '_ag_track_code';
    public const EVENTS = '_ag_track_events';
    private const ALPHA = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // sem 0/O/1/I/L

    /** tipo => [rótulo, estágios, modalidades que aceitam, terminal] */
    public const TYPES = [
        'received'         => ['Pedido recebido', ['own', 'carrier', 'pickup'], false],
        'read'             => ['Pedido lido pela loja', ['own', 'carrier', 'pickup'], false],
        'preparing'        => ['Em preparação', ['own', 'carrier', 'pickup'], false],
        'awaiting_pickup'  => ['Aguardando coleta pela transportadora', ['carrier'], false],
        'shipped'          => ['Enviado à transportadora', ['carrier'], false],
        'in_transit'       => ['Em trânsito', ['carrier'], false],
        'out_for_delivery' => ['Saiu para entrega', ['own', 'carrier'], false],
        'delivered'        => ['Entregue', ['own', 'carrier'], true],
        'attempt_failed'   => ['Tentativa de entrega frustrada', ['own', 'carrier'], false],
        'pickup_scheduled' => ['Retirada agendada', ['pickup'], false],
        'pickup_ready'     => ['Pronto para retirada', ['pickup'], false],
        'picked_up'        => ['Retirado', ['pickup'], true],
        'pickup_no_show'   => ['Não compareceu à retirada', ['pickup'], true],
        'rescheduled'      => ['Reagendado', ['own', 'pickup'], false],
        'cancelled'        => ['Cancelado', ['own', 'carrier', 'pickup'], true],
    ];
    public const MODES = ['own' => 'Entrega pela loja', 'carrier' => 'Transportadora', 'pickup' => 'Retirada'];

    public static function on(): bool { return Modules::enabled('tracking'); }
    public static function publicOn(): bool { return Modules::enabled('tracking-public'); }

    /** Modalidade pela instância de frete persistida (id canônico), nunca pelo rótulo. */
    public static function mode(\WC_Order $o): string {
        foreach ($o->get_shipping_methods() as $m) {
            $id = (string) $m->get_method_id();
            if (str_contains($id, 'pickup')) return 'pickup';
            if ($id === 'motorista' || str_contains($id, 'motorista') || str_contains($id, 'delirevey')) return 'own';
        }
        return 'carrier';
    }

    private static function newCode(): string {
        for ($try = 0; $try < 8; $try++) {
            $raw = random_bytes(10); $s = '';
            for ($i = 0; $i < 10; $i++) $s .= self::ALPHA[ord($raw[$i]) % 31];
            $code = 'MM-' . substr($s, 0, 5) . '-' . substr($s, 5);
            if (!self::find($code)) return $code;
        }
        throw new \RuntimeException('tracking code collision');
    }
    /** Código do pedido; atribui na primeira leitura (migração idempotente: pedidos antigos ganham código sem nenhum envio). */
    public static function code(\WC_Order $o): string {
        $c = (string) $o->get_meta(self::CODE, true, 'edit');
        if ($c !== '') return $c;
        // O gancho de pedido novo pode ter gravado o código por outro objeto: reler antes de gerar evita um segundo código (e meta duplicada).
        $o->read_meta_data(true);
        $c = (string) $o->get_meta(self::CODE, true, 'edit');
        if ($c !== '') return $c;
        $c = self::newCode();
        $o->update_meta_data(self::CODE, $c);
        if (!$o->get_meta(self::EVENTS, true, 'edit')) {
            $ts = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : time();
            $o->update_meta_data(self::EVENTS, [self::make('received', 'system', 0, '', 'received', $ts)]);
        }
        $o->save_meta_data();
        $o->read_meta_data(true); // ids das linhas de meta: sem isto, a próxima gravação na mesma requisição duplica a chave e o evento novo se perde
        return $c;
    }
    public static function assign(int $orderId): void {
        $o = wc_get_order($orderId);
        if ($o instanceof \WC_Order && !$o instanceof \WC_Order_Refund) self::code($o);
    }
    public static function find(string $code): ?\WC_Order {
        $code = strtoupper(trim($code));
        if (!preg_match('/^MM-[2-9A-HJKMNP-Z]{5}-[2-9A-HJKMNP-Z]{5}$/D', $code)) return null;
        // wc_get_orders ignora meta_value em alguns armazenamentos e devolve outro pedido: busca exata direto na tabela de meta ativa.
        global $wpdb;
        $hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $id = $hpos
            ? $wpdb->get_var($wpdb->prepare("SELECT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s AND meta_value = %s LIMIT 1", self::CODE, $code))
            : $wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", self::CODE, $code));
        $o = $id ? wc_get_order((int) $id) : null;
        // CPT/HPOS differ on meta filters: never trust the query alone, confirm the stored code.
        return $o instanceof \WC_Order && hash_equals((string) $o->get_meta(self::CODE, true, 'edit'), $code) ? $o : null;
    }

    private static function make(string $type, string $source, int $actor, string $note, string $ref, int $ts): array {
        return ['id' => substr(hash('sha256', $type . '|' . $ref), 0, 16), 'type' => $type, 'ts' => $ts, 'source' => $source, 'actor' => $actor, 'note' => $note];
    }
    public static function events(\WC_Order $o): array {
        $e = $o->get_meta(self::EVENTS, true, 'edit');
        $e = is_array($e) ? $e : [];
        usort($e, static fn($a, $b) => [$a['ts'], $a['seq'] ?? 0, $a['id']] <=> [$b['ts'], $b['seq'] ?? 0, $b['id']]); // same-second events keep insertion order
        return $e;
    }
    /** Status atual: o último evento por horário; um evento terminal (entregue/retirado/cancelado) nunca é sobrescrito por evento posterior atrasado. */
    public static function current(array $events): ?array {
        foreach ($events as $e) if ((self::TYPES[$e['type']][2] ?? false)) return $e;
        return $events ? end($events) : null;
    }
    /** @return array|\WP_Error o evento gravado, ou ['duplicate'=>true] se o mesmo evento já existia (idempotente). */
    public static function add(\WC_Order $o, string $type, string $source, int $actor = 0, string $note = '', string $ref = '', ?int $ts = null, bool $notify = false): array|\WP_Error {
        if (!isset(self::TYPES[$type])) return \archpanel2_error('Tipo de evento desconhecido.', 422, ['type' => 'Evento inválido.']);
        $mode = self::mode($o);
        if (!in_array($mode, self::TYPES[$type][1], true)) return \archpanel2_error('Este evento não existe para ' . mb_strtolower(self::MODES[$mode]) . '.', 422, ['type' => 'Evento incompatível com a modalidade do pedido.']);
        // Entrega própria só vira "entregue" pelo comprovante (Proof::confirm); transportadora vem do rastreio oficial.
        if ((($type === 'delivered' && $mode === 'own') || ($type === 'picked_up' && $mode === 'pickup')) && $source !== 'proof') return \archpanel2_error('Registre o comprovante (quem recebeu e confirmação).', 409, ['type' => 'Exige comprovante.']);
        $gate = apply_filters('archpanel2/tracking_gate', null, $o, $type);
        if (is_wp_error($gate)) return $gate;
        $note = trim(wp_strip_all_tags($note));
        if (mb_strlen($note) > 500) return \archpanel2_error('A mensagem ao cliente pode ter até 500 caracteres.', 422, ['note' => 'Texto longo demais.']);
        $this_ts = $ts ?? time();
        if ($this_ts > time() + 300) return \archpanel2_error('A data do evento não pode estar no futuro.', 422);
        $code = self::code($o);
        $ev = self::make($type, $source, $actor, $note, $ref !== '' ? $ref : $type . '|' . $this_ts . '|' . $actor, $this_ts);
        $list = self::events($o);
        foreach ($list as $x) if ($x['id'] === $ev['id']) return ['duplicate' => true] + $x;
        $cur = self::current($list);
        if ($cur && (self::TYPES[$cur['type']][2] ?? false) && $type !== 'cancelled' && !in_array($type, ['rescheduled'], true) && $this_ts >= $cur['ts'])
            return \archpanel2_error('Este pedido já tem um evento final (' . mb_strtolower(self::TYPES[$cur['type']][0]) . ').', 409);
        $ev['seq'] = count($list);
        $list[] = $ev;
        $o->update_meta_data(self::EVENTS, $list);
        $o->save_meta_data();
        $o->read_meta_data(true);
        if ($notify && $note !== '') $o->add_order_note(self::TYPES[$type][0] . ': ' . $note . "\nCódigo de rastreio: " . $code . (self::publicOn() ? "\nAcompanhe: " . self::link($code) : ''), true, false);
        do_action('archpanel2/tracking_event', $o, $ev, $code);
        return $ev;
    }
    /** Melhor Envio: eventos só a partir de datas reais da API (generated/posted/delivered/canceled); nunca inventa etapas. Pedido sem modalidade transportadora é ignorado. */
    public static function carrierEvents(array $p): array {
        $map = ['generated_at' => 'awaiting_pickup', 'posted_at' => 'shipped', 'delivered_at' => 'delivered', 'canceled_at' => 'cancelled'];
        $out = [];
        foreach ($map as $field => $type) {
            $t = isset($p[$field]) ? strtotime((string) $p[$field]) : false;
            if ($t) $out[] = ['type' => $type, 'ts' => min($t, time()), 'ref' => 'me:' . $type];
        }
        return $out;
    }
    /** Aplica payload do transportador (idempotente). Código externo salvo como mensagem informativa do evento de coleta. */
    public static function reconcile(\WC_Order $o, array $payload): array {
        if (self::mode($o) !== 'carrier') return ['added' => 0, 'skipped' => 'not-carrier'];
        $added = 0;
        foreach (self::carrierEvents($payload) as $e) {
            $note = $e['type'] === 'shipped' && !empty($payload['tracking']) ? 'Código da transportadora: ' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $payload['tracking']) : '';
            $r = self::add($o, $e['type'], 'carrier', 0, $note, $e['ref'], $e['ts']);
            if (is_array($r) && empty($r['duplicate'])) $added++;
        }
        return ['added' => $added];
    }
    /** Consulta pontual (ação explícita) ao Melhor Envio via serviços do plugin; sem varredura em massa. */
    public static function pullCarrier(\WC_Order $o): array|\WP_Error {
        if (!class_exists('\\MelhorEnvio\\Services\\OrderQuotationService') || !class_exists('\\MelhorEnvio\\Services\\OrderService')) return \archpanel2_error('A integração com o Melhor Envio não está ativa.', 409);
        try {
            $q = (new \MelhorEnvio\Services\OrderQuotationService())->getData($o->get_id());
            if (empty($q['order_id'])) return \archpanel2_error('Este pedido não tem etiqueta no Melhor Envio.', 404);
            $info = (new \MelhorEnvio\Services\OrderService())->getInfoOrder($q['order_id']);
        } catch (\Throwable $e) { return \archpanel2_error('Não foi possível consultar o Melhor Envio agora.', 502); }
        $info = is_array($info) ? end($info) : $info;
        if (!$info) return \archpanel2_error('O Melhor Envio não retornou dados deste pedido.', 502);
        return self::reconcile($o, (array) (is_object($info) ? get_object_vars($info) : $info));
    }
    /** Link público do rastreio: a página /track/ da loja (fallback: início). */
    public static function link(string $code): string {
        $page = get_page_by_path('track');
        return add_query_arg('rastreio', rawurlencode($code), $page ? get_permalink($page) : home_url('/'));
    }

    /** Painel do detalhe do pedido (sempre visível: consulta preservada com o módulo desligado). */
    public static function panel(\WC_Order $o): array {
        $code = self::code($o);
        $rows = [];
        foreach (array_reverse(self::events($o)) as $e) {
            $who = $e['actor'] ? (get_userdata($e['actor'])->display_name ?? 'Equipe') : ($e['source'] === 'system' ? 'Sistema' : ucfirst($e['source']));
            $rows[] = ['cells' => [wp_date('d/m/Y H:i', $e['ts']), self::TYPES[$e['type']][0], $e['note'] ?: '—', $who]];
        }
        return ['type' => 'table', 'title' => 'Rastreio · ' . $code . ' · ' . self::MODES[self::mode($o)], 'columns' => ['Quando', 'Evento', 'Mensagem ao cliente', 'Origem'], 'rows' => $rows, 'empty' => 'Sem eventos.'];
    }
    public static function fieldsFor(string $mode): array {
        $opts = [];
        foreach (self::TYPES as $k => [$label, $modes]) if (in_array($mode, $modes, true) && !in_array($k, ['received', 'read'], true)) $opts[$k] = $label;
        return [['key' => 'type', 'label' => 'Evento', 'type' => 'select', 'required' => true, 'options' => \archpanel2_options($opts)],
            ['key' => 'note', 'label' => 'Mensagem ao cliente (opcional, aparece no rastreio)', 'type' => 'textarea', 'max' => 500],
            ['key' => 'notify', 'label' => 'Avisar o cliente por e-mail agora', 'type' => 'boolean']];
    }

    /* ---------- consulta pública (módulo tracking-public; desligado por padrão) ---------- */
    public static function boot(): void {
        add_action('woocommerce_new_order', [self::class, 'assign'], 20);
        add_action('rest_api_init', static function () {
            register_rest_route('archpanel2/v1', '/track', ['methods' => ['GET', 'POST'], 'callback' => [self::class, 'rest'], 'permission_callback' => '__return_true']);
        });
        add_action('woocommerce_order_details_after_order_table', [self::class, 'account']);
        add_action('woocommerce_email_after_order_table', [self::class, 'email'], 20, 4);
    }
    /** E-mails ao cliente: o código de rastreio (e o link) acompanha o resumo do pedido. Nunca vai para e-mails da loja. */
    public static function email($o, $sentToAdmin = false, $plain = false, $email = null): void {
        if ($sentToAdmin || !self::on() || !self::publicOn() || !$o instanceof \WC_Order || in_array($o->get_status(), ['failed', 'cancelled'], true)) return; // MUNDO-235: sem acompanhamento de um pedido sem pagamento
        $code = self::code($o); $url = self::link($code);
        if ($plain) { echo "\n" . 'Código de rastreio: ' . $code . "\n" . 'Acompanhe: ' . $url . "\n\n"; return; }
        echo '<div style="margin:0 0 24px;padding:16px;border:1px solid #e5e5e5;border-radius:8px"><p style="margin:0 0 4px;font-size:13px;color:#666">Seu código de rastreio</p><p style="margin:0 0 12px;font-size:22px;font-weight:700;letter-spacing:1px">' . esc_html($code) . '</p><a href="' . esc_url($url) . '" style="display:inline-block;padding:10px 18px;background:#1a56db;color:#fff;border-radius:6px;text-decoration:none;font-weight:600">Acompanhar meu pedido</a></div>';
    }
    /** Consulta pública única (REST e página /track/): limites por IP, e-mail opcional para liberar o destino. */
    public static function lookup(string $code, string $email = ''): array|\WP_Error {
        if (!self::publicOn()) return new \WP_Error('ap2_off', 'Consulta indisponível.', ['status' => 404]);
        if (self::limited('q', 30)) return new \WP_Error('ap2_rate', 'Muitas consultas. Tente novamente em alguns minutos.', ['status' => 429]);
        $o = self::find($code);
        if (!$o) { self::limited('miss', 10); return new \WP_Error('ap2_nf', 'Código não encontrado. Confira e tente de novo.', ['status' => 404]); }
        $verified = false; $email = strtolower(trim($email));
        if ($email !== '') {
            if (self::limited('v', 8)) return new \WP_Error('ap2_rate', 'Muitas tentativas. Tente novamente em alguns minutos.', ['status' => 429]);
            $verified = hash_equals(strtolower((string) $o->get_billing_email('edit')), $email);
        }
        return self::view($o, $verified);
    }
    private static function limited(string $bucket, int $max): bool {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $key = 'ap2_trk_' . $bucket . '_' . substr(hash('sha256', $ip . wp_salt()), 0, 20);
        $n = (int) get_transient($key);
        if ($n >= $max) return true;
        set_transient($key, $n + 1, 10 * MINUTE_IN_SECONDS);
        return false;
    }
    public static function rest(\WP_REST_Request $r): \WP_REST_Response|\WP_Error {
        nocache_headers();
        $p = $r->get_method() === 'POST' ? (array) $r->get_json_params() : [];
        $v = self::lookup((string) ($p['code'] ?? $r->get_param('code')), (string) ($p['email'] ?? ''));
        return is_wp_error($v) ? $v : new \WP_REST_Response($v, 200);
    }
    /** Visão pública: nunca CPF, telefone, e-mail, rua ou número. Verificado = primeiro nome e bairro/cidade. */
    public static function view(\WC_Order $o, bool $verified): array {
        $events = self::events($o);
        $cur = self::current($events);
        $status = $cur ? self::TYPES[$cur['type']][0] : 'Recebido';
        // MUNDO-235: sem pagamento elegível o histórico é preservado, mas o estado atual não promete retirada nem entrega.
        if (!in_array($cur['type'] ?? '', ['delivered', 'picked_up'], true)) $status = ['pending' => 'Aguardando pagamento', 'failed' => 'Pagamento não aprovado', 'cancelled' => 'Cancelado', 'refunded' => 'Reembolsado'][$o->get_status()] ?? $status;
        $out = ['code' => self::code($o), 'mode' => self::MODES[self::mode($o)], 'status' => $status, 'verified' => $verified,
            'events' => array_map(static fn($e) => ['label' => self::TYPES[$e['type']][0], 'at' => gmdate('c', $e['ts']), 'note' => $e['note']], array_reverse($events))];
        if ($verified) $out['destination'] = array_filter(['recipient' => $o->get_shipping_first_name() ?: $o->get_billing_first_name(), 'neighborhood' => $o->get_shipping_address_2() ?: '', 'city' => $o->get_shipping_city() ?: $o->get_billing_city(), 'state' => $o->get_shipping_state() ?: $o->get_billing_state()]);
        return $out;
    }
    /** Minha Conta: o WooCommerce já autoriza o dono do pedido; aqui só se desenha a linha do tempo. */
    public static function account($o): void {
        if (!self::publicOn() || !$o instanceof \WC_Order) return;
        $v = self::view($o, true);
        echo '<section class="woocommerce-order-details ag-track"><h2 class="woocommerce-order-details__title">Acompanhe seu pedido</h2><p>Código de rastreio: <strong>' . esc_html($v['code']) . '</strong> · ' . esc_html($v['mode']) . ' · ' . esc_html($v['status']) . '</p><ol class="ag-track__list">';
        foreach ($v['events'] as $e) echo '<li><strong>' . esc_html($e['label']) . '</strong> — ' . esc_html(wp_date('d/m/Y H:i', strtotime($e['at']))) . ($e['note'] ? '<br>' . esc_html($e['note']) : '') . '</li>';
        echo '</ol>';
        if (($pin = Proof::pinForCustomer($o)) !== '') echo '<p>PIN de ' . (self::mode($o) === 'pickup' ? 'retirada' : 'entrega') . ': <strong>' . esc_html($pin) . '</strong>. Informe-o somente a quem ' . (self::mode($o) === 'pickup' ? 'entregar seu pedido na loja' : 'entregar seu pedido') . '; ele vale uma vez.</p>';
        echo '</section>';
    }
}
