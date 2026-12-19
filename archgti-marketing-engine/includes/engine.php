<?php
/**
 * Motor de automação compartilhado: a produção (runtime.php) e o simulador (simulate.php) executam este mesmo
 * código. O que muda é o ambiente, que fornece os dados, o relógio e os efeitos. Aqui não há acesso a banco,
 * envio ou relógio do sistema.
 */

defined('ABSPATH') || exit;

const AGME_EXEC_MAX_STEPS = 60;

interface AGME_Flow_Env
{
    public function now();
    /** Chamado ao chegar em cada bloco (o simulador usa para o rastro). */
    public function enter($node_id, array $node);
    /** Houve pedido desde o instante $since? */
    public function ordered_since($since);
    public function matches(array $rules, array $ctx);
    public function can_market();
    /** Preferência própria de pedido de avaliação. */
    public function can_review();
    /** @return string[] */
    public function suppressions();
    public function lead_active($lead);
    public function review_block(array $context);
    /** @return array|null ['available' => bool, 'price' => float] */
    public function product($id);
    /** Enfileira (ou simula) a mensagem do bloco; lança exceção se a fila falhar. */
    public function send($node_id, array $node, $event);
    public function group($type, $action, $name);
    public function log($node_id, $type, $result);
    /** Guarda a posição; false interrompe (a reserva foi perdida). */
    public function advance($node_id, $steps);
    /** @return bool false se a reserva foi perdida */
    public function wait($node_id, $steps, $seconds);
}

/** Base única de autorização promocional; terceiros ainda podem restringir em agme_can_market(). */
function agme_market_eligible($review_required, $consent, array $suppressions)
{
    return !$review_required && 'granted' === $consent && !$suppressions;
}

/** Verificação imediatamente anterior ao envio. @return string motivo do bloqueio, ou vazio */
function agme_dispatch_reason($purpose, array $reasons, $can_market, $can_review = false)
{
    // Preferência independente das promoções: o descadastro promocional não a altera; os bloqueios do endereço, sim.
    if ('review' === $purpose && (!$can_review || array_intersect($reasons, ['bounce', 'complaint', 'manual', 'erasure']))) return 'sem autorização para pedidos de avaliação';
    if ('marketing' === $purpose && !$can_market) return 'sem consentimento válido ou suprimido';
    // Confirmação de inscrição é pedida pelo titular; devolução, reclamação e bloqueio continuam valendo.
    if ('optin' === $purpose && array_intersect($reasons, ['bounce', 'complaint', 'manual'])) return 'endereço bloqueado: ' . implode(', ', $reasons);
    if ('test' === $purpose && $reasons) return 'endereço suprimido: ' . implode(', ', $reasons);
    // Aviso pedido pela pessoa sobre um produto: qualquer supressão encerra.
    if ('internal' === $purpose && array_intersect($reasons, ['bounce', 'complaint', 'manual'])) return 'endereço bloqueado: ' . implode(', ', $reasons);
    if ('alert' === $purpose && $reasons) return 'endereço suprimido: ' . implode(', ', $reasons);
    return '';
}

/** Motivo para o fluxo não enviar agora, ou vazio. Usado ao enfileirar e novamente no despacho. */
function agme_flow_block(AGME_Flow_Env $env, $event, array $context)
{
    $purpose = agme_trigger_components()[$event]['purpose'] ?? 'marketing';
    if ('marketing' === $purpose && !$env->can_market()) return 'sem consentimento válido ou suprimido';
    if ('alert' === $purpose) {
        if ($env->suppressions()) return 'endereço suprimido';
        if (!empty($context['lead']) && !$env->lead_active($context['lead'])) return 'o pedido de aviso foi cancelado';
        $p = $env->product(($context['variation_id'] ?? 0) ?: ($context['product_ids'][0] ?? 0));
        if (!$p || !$p['available']) return 'produto indisponível';
        if ('price_drop' === $event && !empty($context['price']) && $p['price'] > (float) $context['price'] + 0.009) return 'o preço voltou a subir';
    }
    if ('optin' === $purpose && array_intersect($env->suppressions(), ['bounce', 'complaint', 'manual'])) return 'endereço bloqueado';
    if (in_array($event, ['cart_abandoned', 'checkout_abandoned'], true) && $env->ordered_since($context['since'] ?? 0)) return 'compra detectada';
    if ('review' === $purpose && (!$env->can_review() || array_intersect($env->suppressions(), ['bounce', 'complaint', 'manual', 'erasure']))) return 'sem autorização para pedidos de avaliação';
    if ('order_delivered' === $event) return $env->review_block($context);
    return '';
}

/** Público de produto novo ou promoção: somente preferências declaradas. $terms: ['category' => ids, 'brand' => ids] */
function agme_audience_rules($event, array $terms)
{
    if ('flash_sale' === $event) return ['match' => 'all', 'rules' => [['field' => 'topic', 'op' => 'has', 'value' => 'relampago']]];
    $any = [];
    foreach (['category', 'brand'] as $field) {
        foreach ((array) ($terms[$field] ?? []) as $t) $any[] = ['field' => $field, 'op' => 'has', 'value' => (string) (int) $t];
    }
    return ['match' => 'any', 'rules' => array_slice($any, 0, AGME_RULE_MAX)];
}

/** @return int|null segundos até a próxima tentativa; null quando se esgotaram */
function agme_retry_delay($attempt)
{
    return AGME_RETRY_DELAYS[$attempt - 1] ?? null;
}

/**
 * Executa a partir de $node até esperar ou terminar. Exceções sobem para quem decide a nova tentativa;
 * $node e $steps ficam apontando para o bloco que falhou.
 * @param array $nodes índice id => bloco
 * @param int   $started instante da entrada no fluxo
 * @return array ['status' => waiting|done|stopped|failed|lost, 'detail' => string]
 */
function agme_flow_run(AGME_Flow_Env $env, array $nodes, array $context, $started, &$node, &$steps)
{
    $end = static function ($status, $detail = '') { return ['status' => $status, 'detail' => $detail]; };
    $event = '';
    foreach ($nodes as $n) if ('trigger' === $n['type']) $event = $n['props']['event'];
    while (true) {
        if (++$steps > AGME_EXEC_MAX_STEPS || !isset($nodes[$node])) return $end('failed', 'definição inválida ou laço');
        $n = $nodes[$node];
        $env->enter($node, $n);
        // Avaliação recebida (ou entrega/pagamento desfeitos) encerra antes de qualquer passo.
        if ('order_delivered' === $event && ($why = $env->review_block($context))) return $end('stopped', $why);
        $p = $n['props'] ?? [];
        $ctx = [];
        if (in_array($event, ['cart_abandoned', 'checkout_abandoned'], true)) {
            if ($env->ordered_since($context['since'] ?? 0)) return $end('stopped', 'compra detectada');
            if ('checkout_abandoned' === $event && ($why = agme_checkout_recheck($context))) return $end('stopped', $why);
            $ctx['ordered'] = false;
        } else $ctx['ordered'] = $env->ordered_since($started);
        $next = $n['next'] ?? '';
        switch ($n['type']) {
            case 'trigger':
                break;
            case 'end':
                $env->log($node, 'end', 'fim do fluxo');
                return $end('done', 'fim do fluxo');
            case 'condition':
                if (!$env->matches($p['rules'], $ctx)) return $end('stopped', 'condição não atendida');
                $env->log($node, 'condition', 'atendida');
                break;
            case 'stop':
                if ($env->matches($p['rules'], $ctx)) return $end('stopped', 'regra de parada atendida');
                $env->log($node, 'stop', 'não parou');
                break;
            case 'branch':
                $yes = $env->matches($p['rules'], $ctx);
                $next = $n[$yes ? 'yes' : 'no'] ?? '';
                $env->log($node, 'branch', $yes ? 'sim' : 'não');
                break;
            case 'delay':
                $seconds = $p['amount'] * AGME_WF_UNITS[$p['unit']];
                $env->log($node, 'delay', 'espera até ' . wp_date('d/m H:i', $env->now() + $seconds));
                // Quem não persiste o estado (simulador) continua do bloco seguinte.
                $node = $next;
                return $env->wait($next, $steps, $seconds) ? $end('waiting') : $end('lost');
            case 'send':
                if ($block = agme_flow_block($env, $event, $context)) return $end('stopped', $block);
                $env->send($node, $n, $event);
                $env->log($node, 'send', 'mensagem na fila');
                break;
            case 'tag':
            case 'segment':
                $env->group('tag' === $n['type'] ? 'tag' : 'list', $p['action'], $p['name']);
                $env->log($node, $n['type'], ('add' === $p['action'] ? 'adicionou ' : 'removeu ') . $p['name']);
                break;
            default:
                // Componente que o motor não conhece nunca é pulado em silêncio.
                return $end('failed', 'componente não suportado: ' . $n['type']);
        }
        $node = $next;
        if (!$env->advance($node, $steps)) return $end('lost');
    }
}

/** Conteúdo da mensagem de um bloco de envio (o mesmo na fila real e na prévia). */
function agme_flow_message(array $node, array $context, $workflow_id, $live)
{
    $content = $node['snapshot'];
    $content['vars'] = array_intersect_key($context, array_flip(['product_ids', 'produto', 'link_produto', 'link_carrinho', 'link_avaliacao', 'link_satisfacao']));
    $content['campaign'] = !empty($content['campaign']) ? $content['campaign'] : 'automacao-' . $workflow_id;
    if (!$live) $content['subject'] = apply_filters('agme_test_subject_prefix', '[ARCHGTI TEST]') . ' ' . $content['subject'];
    return $content;
}
