<?php
/**
 * Diagnóstico antes de publicar e "Entenda esta automação". Tudo é derivado do registro de componentes e do grafo
 * validado, sem serviço externo. Textos em linguagem de operador; nada técnico.
 */

defined('ABSPATH') || exit;

/**
 * errors impedem publicar (agme_wf_validate); warnings e info descrevem a prontidão para operar e nunca bloqueiam.
 * @return array ['errors' => [], 'warnings' => [], 'info' => []], cada item ['node','message']
 */
function agme_wf_diagnose($definition, $wf_id = 0)
{
    global $wpdb;
    $definition = agme_wf_clean($definition);
    $nodes = agme_wf_index($definition);
    $trigger = agme_wf_trigger($definition);
    $out = ['errors' => agme_wf_validate($definition), 'warnings' => [], 'info' => []];
    $add = static function ($level, $node, $message) use (&$out) { $out[$level][] = ['node' => $node, 'message' => $message]; };
    if (!$trigger) return $out;
    $event = $trigger['props']['event'];
    $purpose = agme_trigger_components()[$event]['purpose'];
    $sends = array_filter($nodes, static function ($n) { return 'send' === $n['type']; });

    // Mensagens em sequência sem espera entre elas.
    foreach ($sends as $id => $send) {
        $stack = [$send['next'] ?? ''];
        $seen = [];
        while ($stack) {
            $to = array_pop($stack);
            if ('' === $to || isset($seen[$to]) || !isset($nodes[$to])) continue;
            $seen[$to] = true;
            if ('delay' === $nodes[$to]['type']) continue;
            if ('send' === $nodes[$to]['type']) { $add('warnings', $to, 'O contato pode receber duas mensagens ao mesmo tempo: coloque uma espera entre elas.'); continue; }
            foreach (agme_wf_ports($nodes[$to]['type']) as $port) $stack[] = $nodes[$to][$port];
        }
    }
    $groups = [];
    foreach ($nodes as $id => $n) {
        if ('branch' === $n['type'] && '' !== $n['yes'] && $n['yes'] === $n['no']) $add('warnings', $id, 'Os dois caminhos do desvio levam ao mesmo bloco: a condição não muda nada.');
        if ('delay' === $n['type'] && $n['props']['amount'] * AGME_WF_UNITS[$n['props']['unit']] > 30 * DAY_IN_SECONDS) $add('info', $id, 'Espera longa: o contato pode não lembrar por que está recebendo.');
        if (isset($n['props']['rules'])) $groups[] = [$id, $n['props']['rules']];
    }
    // Valores citados que hoje não existem. É um alerta, não um erro: podem surgir depois.
    while ($groups) {
        [$id, $group] = array_pop($groups);
        foreach ($group['rules'] as $r) {
            if (isset($r['rules'])) { $groups[] = [$id, $r]; continue; }
            if ('segment' === $r['field'] && !agme_segment((int) $r['value'])) $add('warnings', $id, 'O segmento usado na condição não existe mais: ela será sempre falsa.');
            if (in_array($r['field'], ['tag', 'list'], true) && '' !== $r['value'] && !$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('groups') . ' WHERE type=%s AND name=%s LIMIT 1', $r['field'], $r['value']))) $add('info', $id, 'Nenhum contato tem hoje "' . $r['value'] . '".');
        }
    }
    if ($sends) {
        if ('order_paid' === $event) $add('info', $trigger['id'], 'A cada nova compra confirmada o mesmo cliente entra outra vez.');
        if ('scheduled' === $event) $add('warnings', $trigger['id'], 'Publicar uma nova versão e ativar de novo envia outra vez para o mesmo segmento.');
        if ('review' === $purpose) $add('info', $trigger['id'], 'A autorização para pedidos de avaliação é conferida automaticamente antes de cada envio.');
        if ('marketing' === $purpose) $add('info', $trigger['id'], 'A autorização para promoções é conferida automaticamente antes de cada envio.');
        $other = $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . agme_table('workflows') . " WHERE status<>'inactive' AND deleted=0 AND event=%s AND id<>%d LIMIT 1", $event, $wf_id));
        if ($other) $add('warnings', $trigger['id'], "A automação \"$other\" já usa este gatilho: o contato pode receber mensagens em duplicidade.");
    }
    if ('alert' === $purpose && function_exists('agce_lead_settings') && empty(agce_lead_settings()['alerts'])) $add('warnings', $trigger['id'], 'Os avisos de produto do motor de conversão estão desligados: este gatilho não acontece hoje.');
    if ('alert' === $purpose && !function_exists('agce_lead_settings')) $add('warnings', $trigger['id'], 'O motor de conversão não está ativo: este gatilho não acontece.');
    if ('order_delivered' === $event && !has_filter('agme_review_links')) $add('warnings', $trigger['id'], 'Nenhum serviço de avaliações está conectado: nada será enviado.');
    if ('order_paid' === $event && !function_exists('agce_ga4_confirmed')) $add('warnings', $trigger['id'], 'A verificação de pagamento não está disponível: nenhuma compra será confirmada.');
    if (!function_exists('as_schedule_single_action')) $add('warnings', $trigger['id'], 'O agendador do WooCommerce não está disponível.');
    if ('live' !== agme_settings()['mode']) $add('info', '', 'A loja está em modo de teste: só endereços de teste entram no fluxo.');
    if ($sends) $add('warnings', '', 'O envio comercial continua bloqueado até as pendências de entrega serem resolvidas.');
    return $out;
}

/** Passos em ordem de leitura, com os caminhos de cada desvio; um bloco repetido é apenas referenciado. */
function agme_wf_explain($definition)
{
    $definition = agme_wf_clean($definition) + ['meta' => []];
    $nodes = agme_wf_index($definition);
    $trigger = agme_wf_trigger($definition);
    if (!$trigger) return ['summary' => 'Esta automação ainda não tem gatilho.', 'steps' => [], 'sections' => []];
    $event = $trigger['props']['event'];
    $meta = agme_trigger_components()[$event];
    $numbers = [];
    $count = 0;
    $branches = 0;
    $sentence = static function ($n) {
        switch ($n['type']) {
            case 'delay': return 'Aguarda ' . lcfirst(substr(agme_wf_summary($n), strlen('Aguardar '))) . ' e continua sozinha.';
            case 'condition': return 'Verifica se o cliente ' . agme_rules_phrase($n['props']['rules']) . '. Caso contrário, encerra.';
            case 'stop': return 'Se o cliente ' . agme_rules_phrase($n['props']['rules']) . ', encerra.';
            case 'branch': return 'Verifica se o cliente ' . agme_rules_phrase($n['props']['rules']) . '.';
            case 'send': return agme_wf_summary($n) . ', se o contato puder receber.';
            case 'tag':
            case 'segment': return agme_wf_summary($n) . '.';
            case 'end': return 'Encerra.';
        }
        return 'Componente desconhecido: sem explicação.';
    };
    $walk = static function ($id, $depth = 0) use (&$walk, &$numbers, &$count, &$branches, $nodes, $sentence) {
        $steps = [];
        while ('' !== $id && isset($nodes[$id]) && $depth < 40) {
            if (isset($numbers[$id])) {
                $steps[] = ['node' => $id, 'text' => 'Continua no passo ' . $numbers[$id] . '.'];
                break;
            }
            $n = $nodes[$id];
            $numbers[$id] = ++$count;
            $step = ['node' => $id, 'number' => $count, 'text' => $sentence($n), 'title' => $n['title'] ?? '', 'description' => $n['description'] ?? ''];
            if ('branch' === $n['type']) {
                $branches++;
                $step['yes'] = $walk($n['yes'], $depth + 1);
                $step['no'] = $walk($n['no'], $depth + 1);
                $steps[] = $step;
                break;
            }
            $steps[] = $step;
            $id = $n['next'] ?? '';
        }
        if ('' === $id && $steps && !isset($steps[count($steps) - 1]['yes']) && 'Encerra.' !== $steps[count($steps) - 1]['text']) $steps[] = ['node' => '', 'text' => 'Caminho incompleto: falta ligar o próximo bloco.'];
        return $steps;
    };
    $steps = $walk($trigger['next']);
    $linear = !$branches;
    $summary = $meta['phrase'] . ', esta automação ';
    if ($linear) {
        $parts = array_map(static function ($s) { return lcfirst(rtrim($s['text'], '.')); }, $steps);
        $summary .= $parts ? implode('; depois ', $parts) . '.' : 'ainda não faz nada.';
    } else {
        $summary .= 'segue caminhos diferentes conforme ' . $branches . (1 === $branches ? ' verificação' : ' verificações') . '. Veja o passo a passo abaixo.';
    }

    $sends = $effects = $data = $requires = [];
    $groups = [];
    foreach ($nodes as $n) {
        if ('send' === $n['type']) $sends[] = agme_wf_summary($n);
        if (in_array($n['type'], ['tag', 'segment'], true)) $effects[] = agme_wf_summary($n);
        if (isset($n['props']['rules'])) $groups[] = $n['props']['rules'];
        $requires = array_merge($requires, agme_node_components()[$n['type']]['requires']);
    }
    while ($groups) {
        foreach (array_pop($groups)['rules'] as $r) {
            if (isset($r['rules'])) $groups[] = $r;
            else $data[] = agme_field_components()[$r['field']][0];
        }
    }
    $consent = ['marketing' => 'Só recebe quem tem consentimento válido para promoções e não está suprimido. A conferência é repetida antes de cada envio.',
        'review' => 'Só recebe quem autorizou pedidos de avaliação (preferência própria, separada das promoções). A conferência é repetida antes de cada envio.',
        'alert' => 'Mensagens são avisos pedidos pela própria pessoa. Endereços suprimidos não recebem.',
        'optin' => 'Envia apenas o pedido de confirmação. Nenhum consentimento é registrado antes de a pessoa confirmar.'][$meta['purpose']];
    $limits = ['Mensagem "enviada" significa aceita pelo provedor; entrega, abertura e clique não são medidos.', 'Esperas dependem do agendador da loja e podem atrasar.'];
    if ('cart_abandoned' === $event) $limits[] = 'Carrinhos de visitantes não são recuperados.';
    if ('checkout_abandoned' === $event) $limits[] = 'Só clientes com conta e permissão de promoções. Não há desconto automático nem cobrança; o e-mail leva ao carrinho. Não reenvia o histórico.';
    if ('flash_sale' === $event) $limits[] = 'Promoções sem data agendada não disparam este fluxo.';
    if ('live' !== agme_settings()['mode']) $limits[] = 'Modo de teste: clientes reais não entram no fluxo.';
    $sections = [
        ['Entrada', array_merge([$meta['phrase'] . '.', $meta['detail']], in_array($event, ['cart_abandoned', 'checkout_abandoned'], true) ? ['Conta ' . (int) $trigger['props']['minutes'] . ' minutos ' . ('cart_abandoned' === $event ? 'sem mudança no carrinho.' : 'sem atividade no checkout.')] : [])],
        ['Mensagens possíveis', array_values(array_unique($sends)) ?: ['Nenhuma mensagem.']],
        ['Alterações no contato', array_values(array_unique($effects)) ?: ['Nenhuma.']],
        ['Dados consultados', array_values(array_unique($data)) ?: ['Somente o acontecimento do gatilho.']],
        ['Dependências', array_values(array_unique(array_merge($requires, $meta['requires'])))],
        ['Consentimento', [$consent]],
        ['Limitações', $limits],
    ];
    foreach (['objective' => 'Objetivo (anotado pela loja)', 'instructions' => 'Instruções de operação', 'outcome' => 'Resultado esperado'] as $key => $title) {
        if (!empty($definition['meta'][$key])) array_unshift($sections, [$title, [$definition['meta'][$key]]]);
    }
    return ['summary' => $summary, 'steps' => $steps, 'sections' => $sections];
}

add_action('rest_api_init', static function () {
    $can = static function () { return current_user_can(AGME_CAP); };
    foreach (['diagnostics', 'explain'] as $what) {
        register_rest_route('agme/v1', '/workflows/(?P<id>\d+)/' . $what, ['methods' => 'GET', 'permission_callback' => $can, 'callback' => static function (WP_REST_Request $r) use ($what) {
            $rev = agme_sim_revision((int) $r['id'], sanitize_key($r->get_param('revision') ?: 'draft'));
            if (is_wp_error($rev)) return $rev;
            if ('diagnostics' === $what) return agme_wf_diagnose($rev['definition'], $rev['wf']['id']) + ['summaries' => (object) agme_wf_summaries($rev['definition'])];
            return ['revision' => $rev['label']] + agme_wf_explain($rev['definition']);
        }]);
    }
});
