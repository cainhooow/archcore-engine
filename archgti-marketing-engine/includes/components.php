<?php
/**
 * Registro canônico dos componentes de automação. Blocos, gatilhos e campos de condição são declarados uma vez:
 * o executor, a validação, o catálogo do editor, o diagnóstico, a explicação e o simulador leem daqui.
 * Como acrescentar um componente: docs/COMPONENTS.md.
 */

defined('ABSPATH') || exit;

const AGME_COMPONENTS_VERSION = 1;
const AGME_CATEGORIES = ['condition' => 'Condições', 'send' => 'Comunicação', 'flow' => 'Controle de fluxo', 'data' => 'Dados e segmentação', 'end' => 'Encerramento'];
const AGME_WF_UNITS = ['m' => 60, 'h' => 3600, 'd' => 86400];

/**
 * ports: saídas; params: configuração aceita; handler: caso no motor compartilhado (engine.php);
 * simulation: como o simulador trata o bloco ("pure" não tem efeito; "adapter" tem efeito substituído).
 */
function agme_node_components()
{
    static $c = null;
    if (null !== $c) return $c;
    $rules = [['name' => 'rules', 'label' => 'Condições', 'type' => 'rules', 'required' => true, 'help' => 'Uma ou mais comparações sobre o contato, combinadas com E ou OU. Até 20 condições em 3 níveis.']];
    $group = static function ($what) {
        return [['name' => 'action', 'label' => 'Ação', 'type' => 'enum', 'required' => true, 'default' => 'add', 'help' => 'Adicionar ou remover do contato.', 'values' => ['add' => 'Adicionar', 'remove' => 'Remover']],
            ['name' => 'name', 'label' => $what, 'type' => 'text', 'required' => true, 'default' => '', 'help' => 'Nome com até 150 caracteres. É criado se ainda não existir.']];
    };
    $base = ['retry' => 'Se houver erro interno, o bloco é repetido após 5 min, 30 min, 2 h e 12 h; depois a execução falha.', 'permission' => 'manage_woocommerce', 'deprecated' => false, 'version' => AGME_COMPONENTS_VERSION, 'requires' => ['Action Scheduler (WooCommerce)']];
    $c = [
        'trigger' => ['label' => 'Gatilho', 'category' => 'trigger', 'ports' => ['next'], 'simulation' => 'adapter',
            'short' => 'Define o acontecimento que coloca um contato no fluxo.', 'detail' => 'Todo fluxo tem exatamente um gatilho. O mesmo acontecimento nunca inscreve o mesmo contato duas vezes.',
            'when' => 'É sempre o primeiro bloco.', 'example' => 'Quando uma compra tiver pagamento confirmado.', 'params' => [], 'output' => 'Contato inscrito, com os dados do acontecimento.',
            'effects' => 'Cria uma execução para o contato.', 'failure' => 'Sem contato conhecido ou fora da lista de teste (modo de teste), nada acontece.', 'aliases' => 'inicio entrada evento quando'],
        'condition' => ['label' => 'Condição', 'category' => 'condition', 'ports' => ['next'], 'simulation' => 'pure',
            'short' => 'Continua somente se o contato atender às condições.', 'detail' => 'Se for falsa, o fluxo termina ali, sem erro. Para seguir caminhos diferentes, use o desvio.',
            'when' => 'Para filtrar quem segue adiante.', 'example' => 'Continuar só para quem tem 3 ou mais compras confirmadas.', 'params' => $rules, 'output' => 'Verdadeiro: segue. Falso: encerra.',
            'effects' => 'Nenhum.', 'failure' => 'Dado ausente conta como falso: o público nunca é ampliado.', 'aliases' => 'filtro se verificar consentimento historico'],
        'branch' => ['label' => 'Desvio sim/não', 'category' => 'flow', 'ports' => ['yes', 'no'], 'simulation' => 'pure',
            'short' => 'Escolhe entre dois caminhos conforme as condições.', 'detail' => 'Avalia as condições no momento em que o contato chega ao bloco e segue por "Sim" ou "Não". As duas saídas precisam de destino.',
            'when' => 'Quando os dois resultados merecem um tratamento.', 'example' => 'Cliente tem etiqueta VIP? Sim: oferta exclusiva. Não: vitrine geral.', 'params' => $rules, 'output' => 'Caminho "Sim" ou "Não".',
            'effects' => 'Nenhum.', 'failure' => 'Dado ausente conta como falso e segue por "Não" nas comparações "tem/é".', 'aliases' => 'bifurcacao se senao decidir caminho consentimento'],
        'delay' => ['label' => 'Espera', 'category' => 'flow', 'ports' => ['next'], 'simulation' => 'adapter',
            'short' => 'Pausa e continua sozinho depois do período.', 'detail' => 'A execução fica guardada e volta quando o prazo vence. Depende do agendador da loja: com pouco tráfego e sem tarefa agendada no servidor, pode atrasar.',
            'when' => 'Para dar tempo ao cliente antes da próxima ação.', 'example' => 'Aguardar 3 dias após a compra.',
            'params' => [['name' => 'amount', 'label' => 'Quantidade', 'type' => 'int', 'required' => true, 'default' => 1, 'help' => 'Número inteiro a partir de 1. O total não passa de 90 dias.'],
                ['name' => 'unit', 'label' => 'Unidade', 'type' => 'enum', 'required' => true, 'default' => 'h', 'help' => 'Minutos, horas ou dias.', 'values' => ['m' => 'minutos', 'h' => 'horas', 'd' => 'dias']]],
            'output' => 'Segue após o prazo.', 'effects' => 'Agenda a continuação.', 'failure' => 'Se o agendador parar, a execução espera até ele voltar.', 'aliases' => 'aguardar pausa tempo dias horas atraso'],
        'send' => ['label' => 'Enviar e-mail', 'category' => 'send', 'ports' => ['next'], 'simulation' => 'adapter',
            'short' => 'Coloca uma mensagem na fila de envio.', 'detail' => 'A autorização é conferida ao entrar na fila e de novo antes do envio. Preço e estoque são os do momento do envio. "Enviada" significa aceita pelo provedor, não entregue.',
            'when' => 'Para comunicar o contato.', 'example' => 'Enviar o e-mail de boas-vindas.',
            'params' => [['name' => 'template', 'label' => 'Modelo de e-mail', 'type' => 'template', 'required' => true, 'default' => 0, 'help' => 'O conteúdo é copiado ao publicar; mudanças posteriores no modelo não afetam a versão publicada.']],
            'output' => 'Mensagem na fila; o fluxo segue sem esperar o envio.', 'effects' => 'Pode resultar em um e-mail para o contato.', 'consent' => 'Promoções exigem consentimento válido e endereço sem supressão. Sem isso a execução é encerrada.',
            'failure' => 'Sem autorização encerra. Fila indisponível: novas tentativas.', 'aliases' => 'mensagem email cupom oferta comunicar', 'requires' => ['Fila de envio', 'Modelo de e-mail']],
        'tag' => ['label' => 'Etiqueta', 'category' => 'data', 'ports' => ['next'], 'simulation' => 'adapter',
            'short' => 'Marca ou desmarca o contato com uma etiqueta.', 'detail' => 'Etiquetas podem ser usadas em condições e segmentos.', 'when' => 'Para lembrar algo sobre o contato.', 'example' => 'Adicionar a etiqueta Cliente fiel.',
            'params' => $group('Etiqueta'), 'output' => 'Contato atualizado.', 'effects' => 'Altera as etiquetas do contato.', 'failure' => 'Repetir não duplica.', 'aliases' => 'marcar tag rotulo'],
        'segment' => ['label' => 'Lista (segmento fixo)', 'category' => 'data', 'ports' => ['next'], 'simulation' => 'adapter',
            'short' => 'Inclui ou retira o contato de uma lista fixa.', 'detail' => 'Listas são fixas; segmentos salvos são calculados na hora e não são alterados por este bloco.', 'when' => 'Para montar um grupo de contatos.', 'example' => 'Adicionar à lista Compradores de inverno.',
            'params' => $group('Nome da lista'), 'output' => 'Contato atualizado.', 'effects' => 'Altera as listas do contato.', 'failure' => 'Repetir não duplica.', 'aliases' => 'grupo lista audiencia'],
        'stop' => ['label' => 'Parar se', 'category' => 'end', 'ports' => ['next'], 'simulation' => 'pure',
            'short' => 'Encerra o fluxo se as condições forem verdadeiras.', 'detail' => 'É o contrário da condição: verdadeiro encerra, falso continua.', 'when' => 'Para interromper quando o objetivo já foi atingido.', 'example' => 'Parar se o cliente já fez um pedido desde o início.',
            'params' => $rules, 'output' => 'Falso: segue. Verdadeiro: encerra.', 'effects' => 'Nenhum.', 'failure' => 'Dado ausente conta como falso.', 'aliases' => 'interromper cancelar sair'],
        'end' => ['label' => 'Fim', 'category' => 'end', 'ports' => [], 'simulation' => 'pure',
            'short' => 'Conclui a execução.', 'detail' => 'Marca o fim de um caminho.', 'when' => 'Ao final de cada caminho.', 'example' => 'Encerrar sem enviar nada.',
            'params' => [], 'output' => 'Execução concluída.', 'effects' => 'Nenhum.', 'failure' => 'Não falha.', 'aliases' => 'terminar concluir encerrar'],
    ];
    foreach ($c as $type => $def) $c[$type] = $def + $base + ['consent' => '', 'input' => 'trigger' === $type ? 'Acontecimento da loja.' : 'Contato inscrito no fluxo.'];
    return $c;
}

/** Atalhos do catálogo: blocos reais já preenchidos para perguntas comuns. */
function agme_node_shortcuts()
{
    $rule = static function ($field, $op, $value) { return ['rules' => ['match' => 'all', 'rules' => [['field' => $field, 'op' => $op, 'value' => $value]]]]; };
    return [
        ['type' => 'branch', 'label' => 'Verificar consentimento', 'category' => 'condition', 'short' => 'O contato autorizou promoções?', 'aliases' => 'autorizacao permissao optin lgpd', 'props' => $rule('consent', 'is', 'granted')],
        ['type' => 'branch', 'label' => 'Verificar histórico de compras', 'category' => 'condition', 'short' => 'Tem compras com pagamento confirmado?', 'aliases' => 'pedido recorrente fidelidade', 'props' => $rule('orders', 'gte', '2')],
        ['type' => 'stop', 'label' => 'Parar se já pediu', 'category' => 'end', 'short' => 'Encerra quando houve pedido desde o início.', 'aliases' => 'carrinho comprou', 'props' => $rule('ordered_since_start', 'is', '')],
    ];
}

/** evento => metadados. purpose: base de autorização do envio; product: há dados de produto. */
function agme_trigger_components()
{
    $t = static function ($label, $purpose, $product, $phrase, $detail, $key, $source, $requires = []) {
        return compact('label', 'purpose', 'product', 'phrase', 'detail', 'key', 'source', 'requires') + ['version' => AGME_COMPONENTS_VERSION];
    };
    $ce = 'Motor de conversão com avisos de produto ligados';
    return [
        'optin_requested' => $t('Pedido de inscrição', 'optin', false, 'Quando alguém pedir para se inscrever', 'Envia o pedido de confirmação. Nenhuma promoção antes de a pessoa confirmar.', 'um pedido por contato por dia', 'agme_request_subscription'),
        'subscribed' => $t('Inscrição confirmada', 'marketing', false, 'Quando alguém confirmar a inscrição', 'Acontece uma vez quando o contato passa a poder receber promoções.', 'sub:{data}', 'ação agme_subscribed'),
        'restock' => $t('Produto voltou ao estoque', 'alert', true, 'Quando um produto pedido voltar ao estoque', 'Somente para quem pediu o aviso daquele produto.', 'lead:{pedido}:{data}', 'filtro agce_alert_handled', [$ce]),
        'variation_restock' => $t('Tamanho/variação voltou ao estoque', 'alert', true, 'Quando um tamanho ou variação pedida voltar ao estoque', 'Somente para quem pediu o aviso daquela variação.', 'lead:{pedido}:{data}', 'filtro agce_alert_handled', [$ce]),
        'price_drop' => $t('Preço do produto baixou', 'alert', true, 'Quando o preço de um produto acompanhado baixar', 'Somente para quem pediu o aviso de preço.', 'lead:{pedido}:{preço}', 'filtro agce_alert_handled', [$ce]),
        'cart_abandoned' => $t('Carrinho parado', 'marketing', true, 'Quando o carrinho de um cliente ficar parado', 'Somente clientes com conta que já são contatos. Visitantes não são acompanhados. No máximo uma vez por dia.', 'cart:{momento}', 'ganchos do carrinho do WooCommerce'),
        'checkout_abandoned' => $t('Checkout parado', 'marketing', false, 'Quando um cliente com conta sair do checkout sem comprar', 'Somente clientes com conta que já são contatos e autorizaram promoções. Visitantes nunca entram. Vem do Conversion Engine (checkout com consentimento de análises). Para quando a compra acontece. No máximo uma vez por dia.', 'checkout:{tentativa}', 'tentativas do motor de conversão', ['Abandono e atrito do checkout (motor de conversão)']),
        'new_product' => $t('Produto novo na loja', 'marketing', true, 'Quando um produto novo for publicado', 'Para quem escolheu a marca ou a categoria do produto.', 'new:{produto}', 'primeira publicação do produto'),
        'flash_sale' => $t('Promoção agendada começou', 'marketing', true, 'Quando uma promoção agendada começar', 'Somente promoções com data agendada no WooCommerce, para quem escolheu o assunto "relâmpago".', 'sale:{produto}:{data}', 'wc_after_products_starting_sales'),
        'order_paid' => $t('Compra com pagamento confirmado', 'marketing', true, 'Quando um cliente tiver uma compra com pagamento confirmado', 'Exige prova do pagamento: no PagBank, a cobrança precisa constar como paga. O status "Concluído" do WooCommerce, sozinho, não é confirmação de pagamento.', 'order:{pedido}', 'ação agme_order_paid', ['Verificação de pagamento (motor de conversão)']),
        'order_delivered' => $t('Entrega confirmada', 'review', true, 'Quando a entrega de um pedido for registrada', 'Exige registro explícito de entrega e pagamento confirmado; "Concluído" não é entrega. Para de enviar quando a avaliação chega. Só quem autorizou pedidos de avaliação (preferência própria, separada das promoções).', 'delivery:{pedido}', 'ação agme_shipment_delivered', ['Serviço de avaliações', 'Verificação de pagamento (motor de conversão)']),
        'scheduled' => $t('Data marcada (campanha sazonal)', 'marketing', false, 'Quando chegar a data marcada', 'Inscreve de uma vez quem está no segmento escolhido. Publicar e ativar de novo envia outra vez.', 'season:{revisão}', 'agendamento na ativação', ['Segmento salvo']),
    ];
}

/** campo => [rótulo, operadores, tipo do valor, ajuda] */
function agme_field_components()
{
    $has = ['has' => 'tem', 'not' => 'não tem'];
    $num = ['gte' => 'pelo menos', 'lte' => 'no máximo'];
    $yes = ['has' => 'sim', 'not' => 'não'];
    return [
        'subscription' => ['Inscrição', ['is' => 'é', 'isnot' => 'não é'], 'subscription', 'Situação da inscrição: inscrito, em revisão (importado), cancelada ou sem registro.'],
        'consent' => ['Consentimento', ['is' => 'é', 'isnot' => 'não é'], 'consent', 'Último registro de consentimento para promoções.'],
        'tag' => ['Etiqueta', $has, 'tag', 'Etiqueta aplicada ao contato.'],
        'list' => ['Lista', $has, 'list', 'Lista fixa à qual o contato pertence.'],
        'topic' => ['Assunto escolhido', $has, 'topic', 'Assunto que a pessoa marcou nas preferências.'],
        'brand' => ['Marca preferida', $has, 'brand', 'Marca marcada nas preferências confirmadas.'],
        'category' => ['Categoria preferida', $has, 'category', 'Categoria marcada nas preferências confirmadas.'],
        'product_interest' => ['Interesse no produto (código)', $has, 'number', 'Pediu aviso sobre o produto.'],
        'variation_interest' => ['Interesse na variação (código)', $has, 'number', 'Pediu aviso sobre a variação.'],
        'bought_product' => ['Comprou o produto (código)', $has, 'number', 'Há compra com pagamento confirmado contendo o produto.'],
        'bought_category' => ['Comprou da categoria', $has, 'category', 'Há compra confirmada com produto da categoria.'],
        'orders' => ['Pedidos com pagamento confirmado', $num, 'number', 'Quantidade de compras com pagamento confirmado.'],
        'revenue' => ['Valor pago confirmado (R$)', $num, 'number', 'Soma das compras confirmadas, já sem reembolsos.'],
        'last_purchase' => ['Última compra confirmada (dias)', ['within' => 'há no máximo', 'older' => 'há mais de'], 'number', 'Dias desde a última compra confirmada. Sem compra, é falso nos dois sentidos.'],
        'received' => ['Campanha aceita pelo provedor', $yes, 'campaign', 'O provedor aceitou uma mensagem dessa campanha no período. Não indica entrega, abertura ou clique.'],
        'segment' => ['Pertence ao segmento', $yes, 'segment', 'Atende às regras de um segmento salvo.'],
        'ordered_since_start' => ['Fez pedido desde o início do fluxo', ['is' => 'sim', 'isnot' => 'não'], 'none', 'Qualquer pedido aguardando, em processamento ou concluído desde a entrada no fluxo. Não exige pagamento.'],
    ];
}

function agme_wf_ports($type)
{
    return agme_node_components()[$type]['ports'] ?? [];
}

function agme_wf_label($type)
{
    return agme_node_components()[$type]['label'] ?? 'Componente desconhecido';
}

/** Nome legível do valor de uma condição. Somente leitura. */
function agme_rule_value_label($field, $value)
{
    $maps = [
        'subscription' => ['subscribed' => 'inscrito', 'review' => 'em revisão', 'revoked' => 'cancelada', 'unknown' => 'sem registro'],
        'consent' => ['granted' => 'concedido', 'revoked' => 'revogado', 'unknown' => 'desconhecido'],
    ];
    if (isset($maps[$field])) return $maps[$field][$value] ?? $value;
    if (in_array($field, ['brand', 'category', 'bought_category'], true)) {
        $term = get_term((int) $value);
        return $term && !is_wp_error($term) ? html_entity_decode($term->name, ENT_QUOTES, 'UTF-8') : "código $value";
    }
    if ('segment' === $field) return agme_segment((int) $value)['name'] ?? 'segmento apagado';
    if ('topic' === $field && defined('AGCE_PREFERENCES') && isset(AGCE_PREFERENCES[$value])) return AGCE_PREFERENCES[$value];
    return $value;
}

/** A condição escrita como uma frase sobre o cliente. */
function agme_rule_phrase($r)
{
    if (isset($r['rules'])) {
        $parts = array_map('agme_rule_phrase', $r['rules']);
        return $parts ? '(' . implode('any' === ($r['match'] ?? '') ? ' ou ' : ' e ', $parts) . ')' : '(condição incompleta)';
    }
    $field = $r['field'] ?? '';
    $def = agme_field_components()[$field] ?? null;
    if (!$def) return 'condição desconhecida';
    if ('none' !== $def[2] && '' === (string) ($r['value'] ?? '')) return mb_strtolower($def[0]) . ': valor não informado';
    $op = $r['op'] ?? '';
    $no = in_array($op, ['not', 'isnot'], true) ? 'não ' : '';
    $v = 'none' === $def[2] ? '' : agme_rule_value_label($field, (string) $r['value']);
    $money = static function ($n) { return 'R$ ' . number_format((float) str_replace(',', '.', $n), 2, ',', '.'); };
    $limit = $def[1][$op] ?? '';
    switch ($field) {
        case 'subscription': return "{$no}está com a inscrição \"$v\"";
        case 'consent': return "{$no}tem consentimento \"$v\"";
        case 'tag': return "{$no}tem a etiqueta \"$v\"";
        case 'list': return "{$no}está na lista \"$v\"";
        case 'topic': return "{$no}escolheu o assunto \"$v\"";
        case 'brand': return "{$no}prefere a marca \"$v\"";
        case 'category': return "{$no}prefere a categoria \"$v\"";
        case 'product_interest': return "{$no}pediu aviso do produto $v";
        case 'variation_interest': return "{$no}pediu aviso da variação $v";
        case 'bought_product': return "{$no}comprou o produto $v";
        case 'bought_category': return "{$no}comprou da categoria \"$v\"";
        case 'orders': return "tem $limit $v compra(s) confirmada(s)";
        case 'revenue': return "pagou $limit " . $money($v) . ' em compras confirmadas';
        case 'last_purchase': return "fez a última compra confirmada $limit $v dia(s)";
        case 'received': return "{$no}teve a campanha \"$v\" aceita pelo provedor em " . (int) ($r['days'] ?? 90) . ' dias';
        case 'segment': return "{$no}pertence ao segmento \"$v\"";
        case 'ordered_since_start': return "{$no}fez pedido desde o início do fluxo";
    }
    return 'condição desconhecida';
}

function agme_rules_phrase($group)
{
    $parts = array_map('agme_rule_phrase', (array) ($group['rules'] ?? []));
    return $parts ? implode('any' === ($group['match'] ?? '') ? ' ou ' : ' e ', $parts) : '';
}

/** Texto do cartão, gerado da configuração já validada: a mesma frase serve à explicação e ao simulador. */
function agme_wf_summary($n)
{
    $p = (array) ($n['props'] ?? []);
    switch ($n['type']) {
        case 'trigger':
            $e = agme_trigger_components()[$p['event'] ?? ''] ?? null;
            if (!$e) return 'Escolha o gatilho';
            return $e['phrase'] . (in_array($p['event'], ['cart_abandoned', 'checkout_abandoned'], true) ? ' (' . (int) ($p['minutes'] ?? 60) . ' min)' : '');
        case 'delay':
            $a = (int) ($p['amount'] ?? 1);
            $u = ['m' => ['minuto', 'minutos'], 'h' => ['hora', 'horas'], 'd' => ['dia', 'dias']][$p['unit'] ?? 'h'];
            return "Aguardar $a " . $u[$a > 1 ? 1 : 0];
        case 'send':
            $t = !empty($n['snapshot']) ? null : (!empty($p['template']) ? agme_template((int) $p['template']) : null);
            $name = $t['name'] ?? ($n['snapshot']['subject'] ?? '');
            return $name ? "Enviar \"$name\"" : 'Escolha o modelo de e-mail';
        case 'tag':
        case 'segment':
            $what = 'tag' === $n['type'] ? 'etiqueta' : 'lista';
            return '' === ($p['name'] ?? '') ? "Informe o nome da $what" : ('remove' === ($p['action'] ?? '') ? 'Remover' : 'Adicionar') . " $what \"{$p['name']}\"";
        case 'condition':
        case 'branch':
        case 'stop':
            $phrase = agme_rules_phrase($p['rules'] ?? []);
            if ('' === $phrase) return 'Defina a condição';
            return ('stop' === $n['type'] ? 'Parar se o cliente ' : 'Cliente ') . $phrase . ('stop' === $n['type'] ? '' : '?');
        case 'end':
            return 'Encerrar';
    }
    return 'Componente desconhecido';
}

/** @return array id do bloco => resumo */
function agme_wf_summaries($definition)
{
    $out = [];
    foreach ((array) ($definition['nodes'] ?? []) as $n) $out[$n['id']] = agme_wf_summary($n);
    return $out;
}
