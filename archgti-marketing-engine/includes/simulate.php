<?php
/**
 * Simulador interno de automações. Executa o MESMO motor (engine.php) e o MESMO compilador de condições (rules.php)
 * da produção, com um ambiente que usa somente dados sintéticos, relógio virtual e efeitos registrados em memória.
 *
 * Isolamento (no servidor): durante a execução toda escrita no banco, todo wp_mail e toda chamada HTTP são
 * bloqueados e contados; fila, inscrição e execução reais recusam chamadas. Nada global é ligado ou desligado
 * fora desta requisição.
 */

defined('ABSPATH') || exit;

const AGME_SIM_MAX_VIRTUAL = 400 * DAY_IN_SECONDS;
const AGME_SIM_MAX_BODY = 30000;
const AGME_SIM_MAX_SCENARIOS = 100;

/* ---------- barreira ---------- */

function agme_sim_active()
{
    return !empty($GLOBALS['agme_sim']);
}

/** Um caminho real foi chamado durante a simulação: recusa e registra. @return int 0 */
function agme_sim_violation($what)
{
    $GLOBALS['agme_sim']['violations'][] = $what;
    return 0;
}

/** @return array [resultado de $fn, auditoria] */
function agme_sim_guard(callable $fn)
{
    if (agme_sim_active()) throw new RuntimeException('simulação já em andamento');
    $GLOBALS['agme_sim'] = ['reads' => 0, 'writes_blocked' => 0, 'cache_blocked' => 0, 'mail_blocked' => 0, 'http_blocked' => 0, 'violations' => []];
    $query = static function ($sql) {
        if (preg_match('/^\s*\(*\s*(SELECT|SHOW|DESCRIBE)\b/i', (string) $sql) && !preg_match('/\bINTO\s+(OUTFILE|DUMPFILE)\b/i', (string) $sql)) {
            $GLOBALS['agme_sim']['reads']++;
            return $sql;
        }
        // Cache temporário do WordPress/WooCommerce é bloqueado do mesmo modo, mas não é efeito comercial.
        $GLOBALS['agme_sim'][false !== strpos((string) $sql, '_transient_') ? 'cache_blocked' : 'writes_blocked']++;
        return '';
    };
    $mail = static function () { $GLOBALS['agme_sim']['mail_blocked']++; return false; };
    $http = static function () { $GLOBALS['agme_sim']['http_blocked']++; return new WP_Error('agme_sim', 'rede bloqueada na simulação'); };
    // Um plugin de envio ligado a este gancho rodaria antes de uma barreira comum: nesta requisição os demais saem.
    $saved = $GLOBALS['wp_filter']['pre_wp_mail'] ?? null;
    unset($GLOBALS['wp_filter']['pre_wp_mail']);
    add_filter('query', $query, PHP_INT_MAX);
    add_filter('pre_wp_mail', $mail, PHP_INT_MAX);
    add_filter('pre_http_request', $http, PHP_INT_MAX);
    try {
        $result = $fn();
        return [$result, $GLOBALS['agme_sim']];
    } finally {
        remove_filter('query', $query, PHP_INT_MAX);
        remove_filter('pre_wp_mail', $mail, PHP_INT_MAX);
        if ($saved) $GLOBALS['wp_filter']['pre_wp_mail'] = $saved;
        remove_filter('pre_http_request', $http, PHP_INT_MAX);
        unset($GLOBALS['agme_sim']);
    }
}

/* ---------- cenário ---------- */

/** chave => [rótulo, tipo, padrão, ajuda, opções] */
function agme_sim_inputs()
{
    $yes = [1 => 'Sim', 0 => 'Não'];
    return [
        'first_name' => ['Nome do contato', 'text', 'Cliente', 'Usado nas mensagens.'],
        'now' => ['Data e hora iniciais', 'datetime', '', 'Relógio virtual, no fuso da loja. Vazio: agora.'],
        'consent' => ['Consentimento para promoções', 'enum', 'granted', '', ['granted' => 'Concedido', 'revoked' => 'Revogado', 'unknown' => 'Sem registro']],
        'review' => ['Importado aguardando revisão', 'bool', 0, '', $yes],
        'suppression' => ['Supressão', 'enum', '', '', ['' => 'Nenhuma', 'unsubscribed' => 'Descadastrado', 'bounce' => 'Endereço devolveu', 'complaint' => 'Reclamação', 'manual' => 'Bloqueado pela loja']],
        'payment' => ['Pagamento do pedido', 'enum', 'confirmed', 'Status "Concluído" sem prova de pagamento conta como não confirmado.', ['confirmed' => 'Confirmado', 'unconfirmed' => 'Não confirmado', 'unknown' => 'Desconhecido (provedor sem resposta)']],
        'orders' => ['Compras confirmadas', 'int', 0, 'Quantidade, contando a atual quando houver (até 200).'],
        'revenue' => ['Valor pago confirmado (R$)', 'number', 0, 'Total das compras confirmadas.'],
        'last_purchase_days' => ['Dias desde a última compra', 'int', 0, ''],
        'bought_products' => ['Produtos comprados (códigos)', 'ids', [], 'Separe por vírgula.'],
        'bought_categories' => ['Categorias compradas (códigos)', 'ids', [], 'Separe por vírgula.'],
        'tags' => ['Etiquetas', 'list', [], 'Separe por vírgula.'],
        'lists' => ['Listas', 'list', [], 'Separe por vírgula.'],
        'topics' => ['Assuntos escolhidos', 'list', [], 'Separe por vírgula.'],
        'brands' => ['Marcas preferidas (códigos)', 'ids', [], ''],
        'categories' => ['Categorias preferidas (códigos)', 'ids', [], ''],
        'product_interest' => ['Avisos pedidos: produtos', 'ids', [], ''],
        'variation_interest' => ['Avisos pedidos: variações', 'ids', [], ''],
        'received' => ['Campanhas já aceitas pelo provedor', 'list', [], 'Identificadores de campanha.'],
        'product_id' => ['Produto do acontecimento (código)', 'int', 0, '0: um produto publicado da loja, apenas para leitura.'],
        'in_stock' => ['Produto disponível', 'bool', 1, '', $yes],
        'price' => ['Preço atual do produto (R$)', 'number', 80, ''],
        'requested_price' => ['Preço quando o aviso foi pedido (R$)', 'number', 100, ''],
        'on_sale' => ['Produto em promoção', 'bool', 1, '', $yes],
        'product_categories' => ['Categorias do produto (códigos)', 'ids', [], 'Vazio: as do produto escolhido.'],
        'lead_active' => ['Pedido de aviso continua ativo', 'bool', 1, '', $yes],
        'delivered' => ['Entrega do pedido registrada', 'bool', 1, '', $yes],
        'review_consent' => ['Autorizou pedidos de avaliação', 'bool', 1, 'Preferência própria, separada das promoções.', $yes],
        'review_after_hours' => ['Envia a avaliação depois de (horas)', 'number', '', 'Vazio: não avalia.'],
        'logged_in' => ['Cliente identificado (conta)', 'bool', 1, '', $yes],
        'cart_items' => ['Itens no carrinho', 'int', 1, ''],
        'ordered_after_hours' => ['Faz um pedido depois de (horas)', 'number', '', 'Vazio: não pede.'],
        'unsubscribe_after_hours' => ['Descadastra depois de (horas)', 'number', '', 'Vazio: não se descadastra.'],
        'queue_failures' => ['Falhas da fila antes de aceitar', 'int', 0, 'Simula integração indisponível. 5 ou mais esgota as tentativas.'],
    ];
}

/** Entrada não confiável: tipos, limites e nada além das chaves conhecidas. O e-mail é sempre fictício. */
function agme_sim_scenario_clean($input)
{
    $input = is_array($input) ? $input : [];
    $out = [];
    foreach (agme_sim_inputs() as $key => $def) {
        $type = $def[1];
        $v = $input[$key] ?? $def[2];
        if (!is_scalar($v) && !in_array($type, ['list', 'ids'], true)) $v = $def[2];
        switch ($type) {
            case 'bool': $v = (int) !empty($v) && 'false' !== $v ? 1 : 0; break;
            case 'enum': $v = isset($def[4][(string) $v]) ? (string) $v : $def[2]; break;
            case 'int': $v = max(0, min('product_id' === $key ? PHP_INT_MAX : 100000, (int) $v)); break;
            case 'number': $v = '' === $v && '' === $def[2] ? '' : max(0, min(10000000, (float) str_replace(',', '.', (string) $v))); break;
            case 'list':
            case 'ids':
                $v = is_array($v) ? $v : explode(',', (string) $v);
                $v = array_filter(array_map(static function ($x) use ($type) { return !is_scalar($x) ? '' : ('ids' === $type ? absint($x) : mb_substr(sanitize_text_field((string) $x), 0, 150)); }, array_slice($v, 0, 20)));
                $v = array_values(array_unique($v));
                break;
            case 'datetime': $v = date_create_immutable_from_format('Y-m-d\TH:i', (string) $v, wp_timezone()) ? (string) $v : ''; break;
            default: $v = mb_substr(sanitize_text_field((string) $v), 0, 100);
        }
        $out[$key] = $v;
    }
    $out['orders'] = min(200, $out['orders']);
    $out['queue_failures'] = min(6, $out['queue_failures']);
    foreach (['ordered_after_hours', 'unsubscribe_after_hours', 'review_after_hours'] as $k) if ('' !== $out[$k]) $out[$k] = min(2160, $out[$k]);
    return $out;
}

/** chave => [rótulo, gatilhos (vazio = todos), valores] */
function agme_sim_presets()
{
    return [
        'novo' => ['Novo inscrito com consentimento', ['subscribed', 'optin_requested'], []],
        'sem-consentimento' => ['Contato sem consentimento', [], ['consent' => 'unknown']],
        'primeira-compra' => ['Primeira compra confirmada', [], ['orders' => 1, 'revenue' => 120]],
        'recorrente' => ['Cliente recorrente', [], ['orders' => 4, 'revenue' => 600, 'last_purchase_days' => 20]],
        'alto-valor' => ['Cliente de alto valor', [], ['orders' => 12, 'revenue' => 4800, 'tags' => ['VIP']]],
        'carrinho' => ['Carrinho abandonado', ['cart_abandoned'], ['cart_items' => 2]],
        'reposicao' => ['Produto de volta ao estoque', ['restock', 'variation_restock'], ['in_stock' => 1]],
        'preco' => ['Preço do produto baixou', ['price_drop'], ['price' => 70, 'requested_price' => 100]],
        'descadastrado' => ['Contato descadastrado', [], ['consent' => 'revoked', 'suppression' => 'unsubscribed']],
        'suprimido' => ['Contato suprimido (devolução)', [], ['suppression' => 'bounce']],
        'pagamento-nao-confirmado' => ['Pagamento não confirmado', ['order_paid'], ['payment' => 'unconfirmed']],
        'falha' => ['Integração indisponível (fila falha)', [], ['queue_failures' => 6]],
    ];
}

/** Somente os campos que o gatilho e as condições deste fluxo realmente usam. */
function agme_sim_relevant($definition)
{
    $keys = ['first_name', 'now'];
    $add = static function (...$k) use (&$keys) { $keys = array_merge($keys, $k); };
    $event = agme_wf_trigger($definition)['props']['event'] ?? 'subscribed';
    $purpose = agme_trigger_components()[$event]['purpose'] ?? 'marketing';
    if ('marketing' === $purpose) $add('consent', 'review', 'suppression');
    if ('review' === $purpose) $add('suppression');
    else $add('suppression');
    if (agme_trigger_components()[$event]['product']) $add('product_id', 'in_stock', 'price');
    if ('alert' === $purpose) $add('lead_active');
    if ('price_drop' === $event) $add('requested_price');
    if ('flash_sale' === $event) $add('on_sale', 'topics');
    if ('new_product' === $event) $add('brands', 'categories', 'product_categories');
    if (in_array($event, ['cart_abandoned', 'checkout_abandoned'], true)) $add('logged_in', 'cart_items', 'ordered_after_hours');
    if ('order_paid' === $event) $add('payment', 'orders', 'revenue');
    if ('order_delivered' === $event) $add('payment', 'delivered', 'review_consent', 'review_after_hours');
    $map = ['subscription' => ['consent', 'review'], 'consent' => ['consent'], 'tag' => ['tags'], 'list' => ['lists'], 'topic' => ['topics'], 'brand' => ['brands'], 'category' => ['categories'],
        'product_interest' => ['product_interest'], 'variation_interest' => ['variation_interest'], 'bought_product' => ['bought_products'], 'bought_category' => ['bought_categories'],
        'orders' => ['orders'], 'revenue' => ['revenue', 'orders'], 'last_purchase' => ['orders', 'last_purchase_days'], 'received' => ['received'], 'ordered_since_start' => ['ordered_after_hours']];
    $walk = static function ($group, $depth = 0) use (&$walk, $map, $add) {
        if ($depth > 4) return;
        foreach ((array) ($group['rules'] ?? []) as $r) {
            if (isset($r['rules'])) $walk($r, $depth + 1);
            elseif ('segment' === $r['field']) { if ($s = agme_segment((int) $r['value'])) $walk($s['rules'], $depth + 1); }
            else $add(...($map[$r['field']] ?? []));
        }
    };
    foreach ((array) ($definition['nodes'] ?? []) as $n) {
        if (isset($n['props']['rules'])) $walk($n['props']['rules']);
        if ('send' === $n['type']) $add('queue_failures', 'suppression');
        if ('delay' === $n['type']) $add('unsubscribe_after_hours');
    }
    if ('scheduled' === $event && ($s = agme_segment((int) (agme_wf_trigger($definition)['props']['segment'] ?? 0)))) $walk($s['rules']);
    return array_values(array_intersect(array_keys(agme_sim_inputs()), $keys));
}

/* ---------- fontes sintéticas ---------- */

/** Literal SQL sem aspas nem "%": o texto segue em hexadecimal, na mesma collation das tabelas da loja. */
function agme_sim_literal($v)
{
    global $wpdb;
    static $collation = null;
    if (null === $v) return 'NULL';
    if (is_int($v) || is_float($v)) return str_replace(',', '.', (string) $v);
    if (null === $collation) {
        $collation = preg_replace('/[^a-z0-9_]/i', '', (string) ($wpdb->collate ?: $wpdb->get_var('SELECT @@collation_connection')));
        if (0 !== strpos($collation, 'utf8mb4_')) $collation = 'utf8mb4_general_ci';
    }
    return "CONVERT(X'" . bin2hex((string) $v) . "' USING utf8mb4) COLLATE $collation";
}

/** Linhas viram uma tabela derivada em um SELECT: nada é criado nem gravado. */
function agme_sim_table(array $columns, array $rows)
{
    if (!$rows) $rows = [array_fill(0, count($columns), null)];
    else $filled = true;
    $selects = [];
    foreach ($rows as $row) {
        $row = array_values($row);
        $cells = [];
        foreach ($columns as $i => $column) $cells[] = agme_sim_literal($row[$i]) . " AS $column";
        $selects[] = 'SELECT ' . implode(',', $cells);
    }
    return '(' . implode(' UNION ALL ', $selects) . (empty($filled) ? ' FROM DUAL WHERE 0' : '') . ')';
}

class AGME_Sim_Unsupported extends RuntimeException {}

/** Ambiente de simulação: dados do cenário, relógio virtual, efeitos apenas registrados. */
class AGME_Sim_Env implements AGME_Flow_Env
{
    public $s;
    public $clock;
    public $start;
    public $trace = [];
    public $messages = [];
    public $effects = [];
    public $groups = ['tag' => [], 'list' => [], 'topic' => []];
    public $consent;
    public $suppressed;
    public $pending_wait = 0;
    public $failures = 0;
    private $context;
    private $workflow;
    private $events = [];

    public function __construct(array $scenario, array $context, $workflow_id, $start)
    {
        $this->s = $scenario;
        $this->context = $context;
        $this->workflow = (int) $workflow_id;
        $this->clock = $this->start = (int) $start;
        $this->consent = $scenario['consent'];
        $this->suppressed = $scenario['suppression'] ? [$scenario['suppression']] : [];
        foreach (['tag' => 'tags', 'list' => 'lists', 'topic' => 'topics'] as $type => $key) $this->groups[$type] = $scenario[$key];
        foreach (['ordered_after_hours' => 'order', 'unsubscribe_after_hours' => 'unsubscribe'] as $key => $type) {
            if ('' !== $scenario[$key]) $this->events[] = ['type' => $type, 'at' => $this->start + (int) round($scenario[$key] * HOUR_IN_SECONDS), 'done' => false];
        }
    }

    public function email() { return 'cliente.simulado@exemplo.invalid'; }
    public function now() { return $this->clock; }
    private function when() { return wp_date('d/m/Y H:i', $this->clock); }

    /** Acontecimentos do cenário que o relógio já alcançou. */
    public function advance_clock($seconds)
    {
        $this->clock += (int) $seconds;
        foreach ($this->events as &$e) {
            if ($e['done'] || $e['at'] > $this->clock) continue;
            $e['done'] = true;
            if ('unsubscribe' === $e['type']) {
                $this->consent = 'revoked';
                $this->suppressed = array_values(array_unique(array_merge($this->suppressed, ['unsubscribed'])));
                $this->effects[] = ['at' => wp_date('d/m/Y H:i', $e['at']), 'text' => 'Cenário: o contato se descadastrou'];
            } else $this->effects[] = ['at' => wp_date('d/m/Y H:i', $e['at']), 'text' => 'Cenário: o contato fez um pedido'];
        }
        unset($e);
    }

    /** Estado visível no inspetor. Somente dados sintéticos. */
    public function state()
    {
        return ['Consentimento' => agme_rule_value_label('consent', $this->consent), 'Supressão' => $this->suppressed ? implode(', ', $this->suppressed) : 'nenhuma',
            'Etiquetas' => implode(', ', $this->groups['tag']) ?: 'nenhuma', 'Listas' => implode(', ', $this->groups['list']) ?: 'nenhuma',
            'Compras confirmadas' => (string) $this->s['orders'], 'Valor confirmado' => 'R$ ' . number_format($this->s['revenue'], 2, ',', '.'), 'Relógio virtual' => $this->when()];
    }

    public function tables()
    {
        $s = $this->s;
        $past = gmdate('Y-m-d H:i:s', $this->start - DAY_IN_SECONDS);
        $consents = 'unknown' === $this->consent ? [] : [[1, 1, 'marketing', $this->consent, $past]];
        $groups = [];
        foreach ($this->groups as $type => $names) foreach ($names as $name) $groups[] = [1, $type, $name];
        $leads = [[1, $this->email(), 'prefs', 'confirmed', wp_json_encode(['brands' => $s['brands'], 'categories' => $s['categories']]), 0, 0]];
        foreach ($s['product_interest'] as $id) $leads[] = [count($leads) + 1, $this->email(), 'restock', 'confirmed', '{}', $id, 0];
        foreach ($s['variation_interest'] as $id) $leads[] = [count($leads) + 1, $this->email(), 'restock', 'confirmed', '{}', 0, $id];
        $count = max((int) $s['orders'], ($s['bought_products'] || $s['bought_categories']) ? 1 : 0);
        $orders = [];
        $each = $count ? floor($s['revenue'] / $count * 100) / 100 : 0;
        for ($i = 0; $i < $count; $i++) $orders[] = [$i + 1, $this->email(), $i ? $each : round($s['revenue'] - $each * ($count - 1), 2), gmdate('Y-m-d H:i:s', $this->start - ($s['last_purchase_days'] + 30 * $i) * DAY_IN_SECONDS)];
        $items = $relations = $taxonomy = [];
        foreach ($s['bought_products'] as $id) $items[] = [1, $id, 0];
        foreach ($s['bought_categories'] as $i => $term) {
            $items[] = [1, 900000000 + $i, 0];
            $relations[] = [900000000 + $i, $i + 1];
            $taxonomy[] = [$i + 1, 'product_cat', $term];
        }
        $messages = [];
        foreach ($s['received'] as $campaign) $messages[] = [1, sanitize_title($campaign), 'accepted', $past];
        return [
            'contacts' => agme_sim_table(['id', 'email', 'review_required'], [[1, $this->email(), (int) $s['review']]]),
            'consents' => agme_sim_table(['id', 'contact_id', 'purpose', 'action', 'occurred_at'], $consents),
            'groups' => agme_sim_table(['contact_id', 'type', 'name'], $groups),
            'leads' => agme_sim_table(['id', 'email', 'type', 'status', 'data', 'product_id', 'variation_id'], $leads),
            'orders' => agme_sim_table(['order_id', 'email', 'total', 'paid_at'], $orders),
            'order_items' => agme_sim_table(['order_id', 'product_id', 'variation_id'], $items),
            'term_relationships' => agme_sim_table(['object_id', 'term_taxonomy_id'], $relations),
            'term_taxonomy' => agme_sim_table(['term_taxonomy_id', 'taxonomy', 'term_id'], $taxonomy),
            'messages' => agme_sim_table(['contact_id', 'campaign', 'status', 'updated_at'], $messages),
        ];
    }

    /** Mesmo compilador da produção, sobre as fontes sintéticas. */
    public function evaluate(array $rules, array $ctx)
    {
        global $wpdb;
        $wpdb->last_error = '';
        $suppress = $wpdb->suppress_errors(true);
        $result = agme_rules_match(1, $rules, $ctx + ['tables' => $this->tables(), 'now' => $this->clock]);
        $wpdb->suppress_errors($suppress);
        if ($wpdb->last_error) throw new AGME_Sim_Unsupported('Esta condição não pôde ser simulada neste servidor.');
        return $result;
    }

    private function actual($r, array $ctx)
    {
        $s = $this->s;
        $list = static function ($v) { return $v ? implode(', ', $v) : 'nenhum(a)'; };
        switch ($r['field']) {
            case 'consent': return 'o consentimento do contato é "' . agme_rule_value_label('consent', $this->consent) . '"';
            case 'subscription': return 'a situação é "' . agme_rule_value_label('subscription', 'granted' === $this->consent ? ($s['review'] ? 'review' : 'subscribed') : $this->consent) . '"';
            case 'tag': return 'o contato tem as etiquetas: ' . $list($this->groups['tag']);
            case 'list': return 'o contato está nas listas: ' . $list($this->groups['list']);
            case 'topic': return 'o contato escolheu os assuntos: ' . $list($this->groups['topic']);
            case 'orders': return 'o cliente possui ' . $s['orders'] . ' compra(s) confirmada(s)';
            case 'revenue': return 'o cliente pagou R$ ' . number_format($s['revenue'], 2, ',', '.') . ' em compras confirmadas';
            case 'last_purchase': return $s['orders'] ? 'a última compra foi há ' . ($s['last_purchase_days'] + (int) floor(($this->clock - $this->start) / DAY_IN_SECONDS)) . ' dia(s)' : 'não há compra confirmada';
            case 'ordered_since_start': return !empty($ctx['ordered']) ? 'houve pedido desde o início' : 'não houve pedido desde o início';
        }
        return 'dados do cenário';
    }

    /** Cada comparação isolada, com o valor encontrado, para o inspetor explicar a decisão. */
    private function explain(array $group, array $ctx, array &$out)
    {
        foreach ($group['rules'] as $r) {
            if (isset($r['rules'])) { $this->explain($r, $ctx, $out); continue; }
            $ok = $this->evaluate(['match' => 'all', 'rules' => [$r]], $ctx);
            $out[] = ['result' => $ok, 'text' => ($ok ? 'Atendida' : 'Não atendida') . ' porque ' . $this->actual($r, $ctx) . ', e o fluxo verifica se o cliente ' . agme_rule_phrase($r) . '.'];
        }
    }

    private function step($set)
    {
        $i = count($this->trace) - 1;
        $this->trace[$i] = array_merge($this->trace[$i], $set);
    }

    public function enter($node_id, array $node)
    {
        $this->trace[] = ['node' => $node_id, 'type' => $node['type'], 'label' => $node['title'] ?? agme_wf_label($node['type']), 'kind' => agme_wf_label($node['type']), 'summary' => agme_wf_summary($node),
            'at' => $this->when(), 'elapsed' => $this->clock - $this->start, 'status' => 'done', 'input' => $this->state(), 'evaluated' => [], 'output' => '', 'branch' => '', 'effect' => '', 'reason' => '', 'wait' => 0, 'attempt' => 0];
    }

    public function ordered_since($since)
    {
        foreach ($this->events as $e) if ('order' === $e['type'] && $e['at'] <= $this->clock && $e['at'] >= (int) $since) return true;
        return false;
    }

    public function matches(array $rules, array $ctx)
    {
        $result = $this->evaluate($rules, $ctx);
        $evaluated = [];
        $this->explain($rules, $ctx, $evaluated);
        $this->step(['evaluated' => $evaluated, 'output' => $result ? 'Verdadeiro' : 'Falso']);
        return $result;
    }

    public function can_review()
    {
        return !empty($this->s['review_consent']);
    }

    public function can_market()
    {
        $ok = agme_market_eligible((int) $this->s['review'], $this->consent, $this->suppressed);
        return $ok && (bool) apply_filters('agme_can_market', true, ['id' => 0, 'email' => $this->email(), 'review_required' => (int) $this->s['review']]);
    }

    public function suppressions() { return $this->suppressed; }
    public function lead_active($lead) { return (bool) $this->s['lead_active']; }
    public function review_block(array $context)
    {
        if (!$this->s['delivered']) return 'entrega não registrada';
        if ('confirmed' !== $this->s['payment']) return 'pagamento sem confirmação';
        return '' !== $this->s['review_after_hours'] && $this->now() >= $this->start + 3600 * $this->s['review_after_hours'] ? 'avaliação já enviada' : '';
    }
    public function product($id) { return ['available' => (bool) $this->s['in_stock'], 'price' => (float) $this->s['price']]; }

    public function send($node_id, array $node, $event)
    {
        if ($this->failures < $this->s['queue_failures']) {
            $this->failures++;
            throw new RuntimeException('falha simulada da fila');
        }
        $live = 'live' === agme_settings()['mode'];
        $purpose = agme_trigger_components()[$event]['purpose'];
        $content = agme_flow_message($node, $this->context, $this->workflow, $live);
        if ('order_delivered' === $event) $content['vars'] += ['link_avaliacao' => 'https://simulacao.invalid/avaliar', 'link_satisfacao' => 'https://simulacao.invalid/pedido'];
        if ('optin' === $purpose) $content['vars']['link_confirmacao'] = 'https://simulacao.invalid/confirmar';
        $decision = agme_dispatch_reason($purpose, $this->suppressed, $this->can_market(), $this->can_review()) ?: agme_flow_block($this, $event, $this->context);
        $preview = agme_sim_preview($content, $this->s['first_name'], $purpose);
        $this->messages[] = ['node' => $node_id, 'at' => $this->when(), 'purpose' => $purpose, 'decision' => $decision ?: ($preview['error'] ? 'conteúdo não pode ser cumprido: ' . $preview['error'] : ''),
            'recipient' => $this->email()] + $preview;
        $this->step(['effect' => 'Colocaria na fila: "' . $preview['subject'] . '"', 'output' => 'Mensagem simulada', 'reason' => 'Autorização conferida: o contato pode receber.']);
        if ($preview['error']) $this->step(['status' => 'blocked', 'reason' => 'O envio seria cancelado: ' . $preview['error']]);
    }

    public function group($type, $action, $name)
    {
        $names = array_values(array_diff($this->groups[$type], [$name]));
        if ('add' === $action) $names[] = $name;
        $this->groups[$type] = $names;
        $text = ('add' === $action ? 'Adicionaria ' : 'Removeria ') . ('tag' === $type ? 'a etiqueta' : 'da lista') . " \"$name\"";
        $this->effects[] = ['at' => $this->when(), 'text' => $text];
        $this->step(['effect' => $text]);
    }

    public function log($node_id, $type, $result)
    {
        if ('branch' === $type) $this->step(['branch' => 'sim' === $result ? 'yes' : 'no']);
        if ('delay' !== $type && '' === ($this->trace[count($this->trace) - 1]['output'] ?? '')) $this->step(['output' => ucfirst($result)]);
    }

    public function advance($node_id, $steps) { return true; }

    public function wait($node_id, $steps, $seconds)
    {
        $this->pending_wait = (int) $seconds;
        $this->step(['status' => 'waited', 'wait' => (int) $seconds, 'output' => 'Aguarda até ' . wp_date('d/m/Y H:i', $this->clock + $seconds)]);
        return true;
    }

    public function mark_last(array $set) { if ($this->trace) $this->step($set); }
}

/* ---------- prévia ---------- */

/** A mesma renderização do envio; links são removidos para que nada possa ser acionado. */
function agme_sim_preview(array $content, $first_name, $purpose)
{
    $s = agme_settings();
    $brand = agme_brand();
    $vars = ['nome' => $first_name, 'sobrenome' => '', 'loja' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8')];
    $optin = 'optin' === $purpose;
    $r = agme_render($content, $vars, $optin ? '' : 'https://simulacao.invalid/descadastrar', agme_reason_line($purpose), $optin ? '' : 'https://simulacao.invalid/preferencias');
    $from = ($s['from_name'] ?: $brand['name']) . ($s['from_email'] ? ' <' . $s['from_email'] . '>' : ' (remetente padrão do WordPress)');
    $base = ['from' => $from, 'reply_to' => $s['reply_to'], 'unsubscribe' => $optin ? 'Não se aplica ao pedido de confirmação.' : 'Link visível e cabeçalho de descadastro em um clique (simulados, sem efeito).'];
    if (is_wp_error($r)) return $base + ['subject' => (string) ($content['subject'] ?? ''), 'html' => '', 'text' => '', 'links' => [], 'unresolved' => [], 'variables' => [], 'error' => $r->get_error_message()];
    preg_match_all('/\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $r['html'], $m);
    $links = array_values(array_unique(array_filter(array_map(static function ($a, $b) { return html_entity_decode($a ?: $b, ENT_QUOTES, 'UTF-8'); }, $m[1], $m[2]))));
    $html = preg_replace('/\s(?:href|action)\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $r['html']);
    $all = $vars + (array) ($content['vars'] ?? []) + ['loja' => $brand['name'], 'ano' => wp_date('Y'), 'link_loja' => home_url('/')];
    preg_match_all('/\{\{\s*([a-z_]+)/', (string) wp_json_encode($content), $used);
    $variables = $unresolved = [];
    foreach (array_unique($used[1]) as $name) {
        if (isset($all[$name]) && '' !== $all[$name]) $variables[$name] = is_scalar($all[$name]) ? (string) $all[$name] : '';
        elseif (!in_array($name, ['link_descadastro', 'link_preferencias'], true)) $unresolved[] = $name;
    }
    preg_match_all('/\{\{\s*([a-z_]+)[^}]*\}\}/i', $r['subject'] . $html . $r['text'], $left);
    return $base + ['subject' => $r['subject'], 'html' => $html, 'text' => $r['text'], 'links' => array_slice($links, 0, 30), 'unresolved' => array_values(array_unique(array_merge($unresolved, $left[1]))), 'variables' => $variables, 'error' => ''];
}

/* ---------- gatilho ---------- */

/** @return array [aconteceu, motivo, contexto, segundos até a primeira etapa] */
function agme_sim_trigger(AGME_Sim_Env $env, array $trigger, array &$context)
{
    $s = $env->s;
    $p = $trigger['props'];
    $event = $p['event'];
    $no = static function ($why) { return [false, $why, 0]; };
    $yes = static function ($why, $wait = 0) { return [true, $why, $wait]; };
    $product_ok = (bool) $s['in_stock'];
    switch ($event) {
        case 'optin_requested':
            return $yes('Um pedido de inscrição foi feito.');
        case 'subscribed':
            return 'granted' === $s['consent'] ? $yes('A inscrição foi confirmada.') : $no('Sem consentimento concedido não há inscrição confirmada.');
        case 'restock':
        case 'variation_restock':
        case 'price_drop':
            if (!$s['lead_active']) return $no('Não há pedido de aviso ativo para este contato.');
            if (!$product_ok) return $no('O produto continua indisponível.');
            if ('price_drop' === $event && $s['price'] > $s['requested_price'] - 0.01) return $no('O preço não baixou em relação ao momento do pedido.');
            $context += ['lead' => 1, 'price' => 'price_drop' === $event ? $s['price'] : null];
            return $yes('price_drop' === $event ? 'O preço baixou.' : 'O produto voltou ao estoque.');
        case 'cart_abandoned':
        case 'checkout_abandoned':
            if (!$s['logged_in']) return $no('Carrinhos de visitantes não são acompanhados.');
            if (!$s['cart_items']) return $no('O carrinho está vazio.');
            $context['since'] = $env->start;
            return $yes('O cliente deixou o carrinho com itens.', 60 * (int) $p['minutes']);
        case 'order_paid':
            if ('confirmed' !== $s['payment']) return $no('unknown' === $s['payment'] ? 'O provedor não respondeu: o pagamento fica como desconhecido e nada começa.' : 'Pagamento não confirmado. O status do pedido não basta.');
            return $yes('A compra teve o pagamento confirmado.');
        case 'order_delivered':
            if (!$s['delivered']) return $no('Sem registro de entrega. Pagamento confirmado não significa entrega.');
            if ('confirmed' !== $s['payment']) return $no('Pagamento não confirmado.');
            return $yes('A entrega foi registrada.');
        case 'new_product':
        case 'flash_sale':
            if (!$product_ok) return $no('O produto está indisponível.');
            if ('flash_sale' === $event && !$s['on_sale']) return $no('O produto não está em promoção.');
            $terms = ['category' => $s['product_categories']];
            $rules = $s['product_categories'] || 'flash_sale' === $event || !$s['product_id'] ? agme_audience_rules($event, $terms) : agme_wf_product_audience($event, $s['product_id']);
            if (!$env->evaluate($rules, [])) return $no('O contato não escolheu este assunto, marca ou categoria.');
            return $env->can_market() ? $yes('O contato pertence ao público do produto.') : $no('O contato não pode receber promoções.');
        case 'scheduled':
            $start = date_create_immutable_from_format('Y-m-d\TH:i', (string) ($p['start'] ?? ''), wp_timezone());
            $end = date_create_immutable_from_format('Y-m-d\TH:i', (string) ($p['end'] ?? ''), wp_timezone());
            $segment = agme_segment((int) ($p['segment'] ?? 0));
            if (!$start || !$end) return $no('A campanha não tem datas válidas.');
            if (!$segment) return $no('O segmento escolhido não existe.');
            if ($env->now() >= $end->getTimestamp()) return $no('A campanha já terminou na data virtual.');
            $env->advance_clock(max(0, $start->getTimestamp() - $env->now()));
            if (!$env->evaluate($segment['rules'], [])) return $no('O contato não pertence ao segmento "' . $segment['name'] . '".');
            return $env->can_market() ? $yes('Chegou a data marcada e o contato pertence ao segmento.') : $no('O contato não pode receber promoções.');
    }
    return $no('Gatilho não suportado pelo simulador.');
}

/* ---------- execução ---------- */

/** Rascunho não tem cópia dos modelos: copia agora, só para esta simulação. */
function agme_sim_prepare(array $definition)
{
    foreach ($definition['nodes'] as &$n) {
        if ('send' !== $n['type'] || !empty($n['snapshot'])) continue;
        $t = agme_template((int) $n['props']['template']);
        $n['snapshot'] = $t && 'email' === $t['kind'] ? agme_campaign_snapshot($t, '', '') : null;
    }
    unset($n);
    return $definition;
}

/**
 * @param array $definition rascunho limpo ou revisão publicada
 * @return array relatório com o rastro completo
 */
function agme_simulate(array $definition, $scenario, $workflow_id = 0)
{
    $scenario = agme_sim_scenario_clean($scenario);
    [$report, $audit] = agme_sim_guard(static function () use ($definition, $scenario, $workflow_id) {
        return agme_sim_execute($definition, $scenario, $workflow_id);
    });
    $report['isolation'] = [
        'messages_sent' => 0, 'queue_entries' => 0, 'records_changed' => 0, 'external_calls' => 0,
        'guard' => $audit,
    ];
    // Zero é garantido pela barreira; qualquer tentativa barrada é mostrada, nunca escondida.
    if ($audit['writes_blocked'] || $audit['mail_blocked'] || $audit['http_blocked'] || $audit['violations']) {
        $report['warnings'][] = sprintf('A barreira de isolamento barrou tentativas de efeito real (gravações: %d, e-mails: %d, rede: %d). Nada foi executado.', $audit['writes_blocked'] + count($audit['violations']), $audit['mail_blocked'], $audit['http_blocked']);
    }
    return $report;
}

function agme_sim_execute(array $definition, array $scenario, $workflow_id)
{
    $definition = agme_sim_prepare($definition);
    $nodes = agme_wf_index($definition);
    $trigger = agme_wf_trigger($definition);
    $warnings = [];
    $failures = [];
    $final = ['status' => 'not_started', 'detail' => ''];
    $start = $scenario['now'] ? date_create_immutable_from_format('Y-m-d\TH:i', $scenario['now'], wp_timezone())->getTimestamp() : time();
    foreach (agme_wf_validate($definition) as $e) $warnings[] = 'Pendência para publicar: ' . $e['message'];
    if (!$trigger) return ['trigger' => ['fired' => false, 'reason' => 'O fluxo não tem gatilho.'], 'final' => $final, 'steps' => [], 'messages' => [], 'effects' => [], 'warnings' => $warnings, 'failures' => ['sem gatilho'], 'ignored' => array_keys($nodes), 'elapsed' => 0];

    $context = [];
    $event = $trigger['props']['event'];
    if (agme_trigger_components()[$event]['product']) {
        $id = $scenario['product_id'];
        if (!$id && function_exists('wc_get_products')) $id = (int) (wc_get_products(['limit' => 1, 'status' => 'publish', 'return' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'stock_status' => 'instock'])[0] ?? 0);
        $context = $id && function_exists('wc_get_product') ? agme_product_context($id) : [];
        if (!$context) {
            $context = ['product_ids' => [], 'variation_id' => 0, 'produto' => 'Produto simulado', 'link_produto' => 'https://simulacao.invalid/produto'];
            $warnings[] = 'Nenhum produto da loja encontrado: a prévia usa um produto fictício.';
        }
        if (in_array($event, ['cart_abandoned', 'checkout_abandoned'], true)) $context['link_carrinho'] = 'https://simulacao.invalid/carrinho';
    }
    $env = new AGME_Sim_Env($scenario, [], $workflow_id, $start);
    try {
        [$fired, $reason, $wait] = agme_sim_trigger($env, $trigger, $context);
        // O ambiente é recriado com o contexto completo do acontecimento, preservando o relógio já avançado.
        $at = $env->now();
        $env = new AGME_Sim_Env($scenario, $context, $workflow_id, $start);
        $env->advance_clock($at - $start);
        if (!$fired) {
            $env->enter($trigger['id'], $trigger);
            $env->mark_last(['status' => 'blocked', 'reason' => $reason, 'output' => 'O gatilho não acontece']);
        } else {
            $node = $trigger['id'];
            $steps = 0;
            $attempts = 0;
            if ($wait) {
                // A primeira etapa fica agendada (ex.: tempo do carrinho parado).
                $env->enter($trigger['id'], $trigger);
                $env->wait($node, 0, $wait);
                $env->mark_last(['reason' => $reason]);
                $env->advance_clock($wait);
            }
            $begin = $env->start;
            while (true) {
                $at_index = count($env->trace);
                try {
                    $r = agme_flow_run($env, $nodes, $context, $begin, $node, $steps);
                } catch (AGME_Sim_Unsupported $error) {
                    throw $error;
                } catch (\RuntimeException $error) {
                    $attempts++;
                    $delay = agme_retry_delay($attempts);
                    $env->mark_last(['status' => 'failed', 'attempt' => $attempts, 'reason' => 'Falha simulada da fila. ' . (null === $delay ? 'Tentativas esgotadas.' : 'Nova tentativa em ' . agme_sim_duration($delay) . '.'), 'wait' => (int) $delay]);
                    if (null === $delay) { $final = ['status' => 'failed', 'detail' => 'tentativas esgotadas']; $failures[] = 'A fila falhou em todas as tentativas.'; break; }
                    $env->advance_clock($delay);
                    $steps--;
                    continue;
                }
                if ($trigger['id'] === ($env->trace[$at_index]['node'] ?? '')) $env->trace[$at_index]['reason'] = $reason;
                if ('waiting' === $r['status']) {
                    $env->advance_clock($env->pending_wait);
                    if ($env->now() - $env->start > AGME_SIM_MAX_VIRTUAL) { $final = ['status' => 'failed', 'detail' => 'limite de tempo virtual']; $failures[] = 'O fluxo passa do limite de 400 dias de simulação.'; break; }
                    continue;
                }
                $final = ['status' => $r['status'], 'detail' => $r['detail']];
                if ('stopped' === $r['status']) {
                    $type = $env->trace ? $env->trace[count($env->trace) - 1]['type'] : '';
                    $env->mark_last(['status' => 'send' === $type || 'compra detectada' === $r['detail'] ? 'blocked' : 'stopped', 'reason' => 'send' === $type ? 'O envio foi bloqueado: ' . $r['detail'] . '.' : ucfirst($r['detail']) . '.']);
                }
                if ('failed' === $r['status']) { $env->mark_last(['status' => 'failed', 'reason' => ucfirst($r['detail']) . '.']); $failures[] = ucfirst($r['detail']) . '.'; }
                break;
            }
        }
    } catch (AGME_Sim_Unsupported $error) {
        $fired = $fired ?? false;
        $reason = $reason ?? $error->getMessage();
        $final = ['status' => 'unsupported', 'detail' => $error->getMessage()];
        $env->mark_last(['status' => 'failed', 'reason' => $error->getMessage()]);
        $failures[] = $error->getMessage();
    }

    if ('live' !== agme_settings()['mode']) $warnings[] = 'A loja está em modo de teste: hoje, somente endereços da lista de teste entrariam no fluxo e receberiam mensagens.';
    $blocks = [];
    foreach ($env->trace as $t) if ('blocked' === $t['status'] && 'send' === $t['type']) $blocks[] = $t['reason'];
    foreach ($env->messages as $m) {
        if ($m['decision']) $blocks[] = 'A mensagem "' . $m['subject'] . '" seria retida no envio: ' . $m['decision'] . '.';
        if ($m['unresolved']) $warnings[] = 'Variáveis sem valor em "' . $m['subject'] . '": ' . implode(', ', $m['unresolved']) . '.';
    }
    $visited = array_column($env->trace, 'node');
    $labels = ['done' => 'Concluída', 'stopped' => 'Encerrada por regra', 'failed' => 'Falhou', 'not_started' => 'Não começou', 'unsupported' => 'Não simulável'];
    $elapsed = $env->now() - $env->start;
    $requires = [];
    foreach ($definition['nodes'] as $n) $requires = array_merge($requires, agme_node_components()[$n['type']]['requires'] ?? []);
    return [
        'trigger' => ['fired' => $fired, 'reason' => $reason, 'label' => agme_trigger_components()[$event]['label']],
        'final' => $final + ['label' => $labels[$final['status']] ?? $final['status']],
        'steps' => $env->trace,
        'executed' => count($env->trace),
        'ignored' => array_values(array_diff(array_keys($nodes), $visited)),
        'elapsed' => $elapsed, 'elapsed_label' => agme_sim_duration($elapsed),
        'started' => wp_date('d/m/Y H:i', $env->start), 'ended' => wp_date('d/m/Y H:i', $env->now()), 'timezone' => wp_timezone_string(),
        'messages' => $env->messages,
        'effects' => $env->effects,
        'warnings' => array_values(array_unique($warnings)),
        'failures' => $failures,
        'blocks' => array_values(array_unique($blocks)),
        'requires' => array_values(array_unique(array_merge($requires, agme_trigger_components()[$event]['requires']))),
        'scenario' => $scenario,
    ];
}

function agme_sim_duration($seconds)
{
    $d = intdiv($seconds, DAY_IN_SECONDS);
    $h = intdiv($seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS);
    $m = intdiv($seconds % HOUR_IN_SECONDS, 60);
    $parts = array_filter([$d ? "$d dia(s)" : '', $h ? "$h h" : '', $m ? "$m min" : '']);
    return implode(' e ', $parts) ?: 'menos de 1 minuto';
}

/* ---------- revisões, comparação e cenários salvos ---------- */

/** @return array|WP_Error ['label' => texto, 'definition' => definição] para draft, published ou id de revisão publicada */
function agme_sim_revision($workflow_id, $ref)
{
    $wf = agme_wf((int) $workflow_id);
    if (!$wf) return new WP_Error('agme_missing', 'Automação não encontrada.', ['status' => 404]);
    if ('draft' === $ref || '' === $ref) return ['label' => 'Rascunho atual', 'definition' => $wf['draft'], 'wf' => $wf];
    $revision = agme_wf_revision('published' === $ref ? $wf['published_revision'] : (int) $ref);
    if (!$revision || (int) $revision['workflow_id'] !== $wf['id'] || 'published' !== $revision['type']) return new WP_Error('agme_missing', 'Não há versão publicada para simular.', ['status' => 404]);
    $label = (int) $revision['id'] === $wf['published_revision'] ? 'Versão publicada em uso' : 'Versão publicada de ' . get_date_from_gmt($revision['created_at'], 'd/m/Y H:i');
    return ['label' => $label, 'definition' => $revision['definition'], 'wf' => $wf];
}

function agme_sim_compare(array $a, array $b)
{
    $view = static function ($r) {
        $path = $conditions = [];
        foreach ($r['steps'] as $s) {
            $path[] = $s['kind'] . ': ' . $s['summary'];
            if ($s['evaluated']) $conditions[] = $s['summary'] . ' → ' . $s['output'];
        }
        return ['Resultado' => [$r['final']['label'] . ($r['final']['detail'] ? ' (' . $r['final']['detail'] . ')' : '')], 'Caminho' => $path, 'Condições' => $conditions,
            'Mensagens' => array_map(static function ($m) { return $m['subject'] . ($m['decision'] ? ' (retida: ' . $m['decision'] . ')' : ''); }, $r['messages']),
            'Efeitos' => array_column($r['effects'], 'text'), 'Duração virtual' => [$r['elapsed_label'] ?? ''], 'Autorização' => $r['blocks'] ?? [], 'Avisos' => $r['warnings']];
    };
    $x = $view($a);
    $y = $view($b);
    $out = [];
    foreach ($x as $key => $list) $out[] = ['title' => $key, 'a' => $list, 'b' => $y[$key], 'changed' => $list !== $y[$key]];
    return ['sections' => $out, 'new_warnings' => array_values(array_diff($y['Avisos'], $x['Avisos']))];
}

function agme_scenarios()
{
    global $wpdb;
    return array_map(static function ($r) { return ['id' => (int) $r['id'], 'name' => $r['name'], 'data' => (array) json_decode($r['data'], true)]; },
        (array) $wpdb->get_results('SELECT id,name,data FROM ' . agme_table('scenarios') . ' ORDER BY name,id LIMIT ' . AGME_SIM_MAX_SCENARIOS, ARRAY_A));
}

/** Cenários guardam somente dados sintéticos já limpos. @return int|WP_Error */
function agme_scenario_save($name, $data, $id = 0)
{
    global $wpdb;
    $name = mb_substr(sanitize_text_field((string) $name), 0, 100);
    if ('' === $name) return new WP_Error('agme_scenario', 'Dê um nome ao cenário.', ['status' => 400]);
    $row = ['name' => $name, 'data' => wp_json_encode(agme_sim_scenario_clean($data)), 'updated_at' => current_time('mysql', true)];
    $t = agme_table('scenarios');
    if ($id) {
        if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE id=%d", $id))) return new WP_Error('agme_scenario', 'Cenário não encontrado.', ['status' => 404]);
        $wpdb->update($t, $row, ['id' => (int) $id]);
        return (int) $id;
    }
    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM $t") >= AGME_SIM_MAX_SCENARIOS) return new WP_Error('agme_scenario', 'Limite de cenários salvos atingido.', ['status' => 400]);
    return $wpdb->insert($t, $row) ? (int) $wpdb->insert_id : new WP_Error('agme_scenario', 'Não foi possível salvar.', ['status' => 500]);
}

add_action('rest_api_init', static function () {
    // Mesma capacidade das demais rotas de automação; o REST exige o nonce para reconhecer o usuário.
    $can = static function () { return current_user_can(AGME_CAP); };
    $route = static function ($path, $methods, $callback) use ($can) { register_rest_route('agme/v1', $path, ['methods' => $methods, 'permission_callback' => $can, 'callback' => $callback]); };
    $body = static function (WP_REST_Request $r) {
        return strlen((string) $r->get_body()) > AGME_SIM_MAX_BODY ? new WP_Error('agme_size', 'Dados grandes demais.', ['status' => 413]) : (array) $r->get_json_params();
    };
    $id = '/(?P<id>\d+)';
    $ref = static function ($v) { return is_scalar($v) ? sanitize_key((string) $v) : 'draft'; };

    $route('/workflows' . $id . '/simulation', 'GET', static function ($r) use ($ref) {
        $rev = agme_sim_revision((int) $r['id'], $ref($r->get_param('revision') ?: 'draft'));
        if (is_wp_error($rev)) return $rev;
        $event = agme_wf_trigger($rev['definition'])['props']['event'] ?? '';
        $inputs = [];
        foreach (agme_sim_relevant($rev['definition']) as $key) {
            $d = agme_sim_inputs()[$key];
            $inputs[] = ['key' => $key, 'label' => $d[0], 'type' => $d[1], 'value' => $d[2], 'help' => $d[3], 'options' => isset($d[4]) ? array_map(static function ($k, $v) { return [(string) $k, $v]; }, array_keys($d[4]), $d[4]) : null];
        }
        $presets = [];
        foreach (agme_sim_presets() as $key => [$label, $events, $values]) if (!$events || in_array($event, $events, true)) $presets[] = ['key' => $key, 'label' => $label, 'values' => (object) $values];
        $defaults = array_map(static function ($d) { return $d[2]; }, agme_sim_inputs());
        $published = [];
        global $wpdb;
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id,created_at FROM ' . agme_table('workflow_revisions') . " WHERE workflow_id=%d AND type='published' ORDER BY id DESC LIMIT 10", (int) $r['id']), ARRAY_A) as $row) {
            $current = (int) $row['id'] === $rev['wf']['published_revision'];
            $published[] = [$current ? 'published' : (string) $row['id'], ($current ? 'Publicada em uso · ' : 'Publicada · ') . get_date_from_gmt($row['created_at'], 'd/m H:i')];
        }
        return ['inputs' => $inputs, 'presets' => $presets, 'defaults' => $defaults, 'revisions' => array_merge([['draft', 'Rascunho atual']], $published), 'scenarios' => agme_scenarios()];
    });
    $route('/workflows' . $id . '/simulation', 'POST', static function ($r) use ($body, $ref) {
        $b = $body($r);
        if (is_wp_error($b)) return $b;
        $rev = agme_sim_revision((int) $r['id'], $ref($b['revision'] ?? 'draft'));
        if (is_wp_error($rev)) return $rev;
        return ['revision' => $rev['label'], 'automation' => $rev['wf']['name']] + agme_simulate($rev['definition'], $b['scenario'] ?? [], $rev['wf']['id']);
    });
    $route('/workflows' . $id . '/compare', 'POST', static function ($r) use ($body, $ref) {
        $b = $body($r);
        if (is_wp_error($b)) return $b;
        $a = agme_sim_revision((int) $r['id'], $ref($b['a'] ?? 'published'));
        $c = agme_sim_revision((int) $r['id'], $ref($b['b'] ?? 'draft'));
        if (is_wp_error($a)) return $a;
        if (is_wp_error($c)) return $c;
        $scenario = $b['scenario'] ?? [];
        // Mesmo relógio nas duas execuções.
        if (empty($scenario['now'])) $scenario['now'] = wp_date('Y-m-d\TH:i');
        return ['a' => $a['label'], 'b' => $c['label']] + agme_sim_compare(agme_simulate($a['definition'], $scenario, (int) $r['id']), agme_simulate($c['definition'], $scenario, (int) $r['id']));
    });
    $route('/scenarios', 'GET', static function () { return agme_scenarios(); });
    $route('/scenarios', 'POST', static function ($r) use ($body) {
        $b = $body($r);
        if (is_wp_error($b)) return $b;
        $v = agme_scenario_save($b['name'] ?? '', $b['data'] ?? [], (int) ($b['id'] ?? 0));
        return is_wp_error($v) ? $v : ['id' => $v, 'scenarios' => agme_scenarios()];
    });
    $route('/scenarios' . $id, 'DELETE', static function ($r) {
        global $wpdb;
        $wpdb->delete(agme_table('scenarios'), ['id' => (int) $r['id']]);
        return ['scenarios' => agme_scenarios()];
    });
});
