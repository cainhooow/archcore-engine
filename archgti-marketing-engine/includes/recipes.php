<?php
/** Automações prontas. Sempre criadas como rascunho desativado; publicar e ativar são escolhas da loja. */

defined('ABSPATH') || exit;

/** chave => [nome, gatilho, passos]. Cada passo: [tipo, propriedades]. O fim é acrescentado automaticamente. */
function agme_wf_recipes()
{
    $send = static function ($slug) { return ['send', ['slug' => $slug]]; };
    $wait = static function ($n, $u) { return ['delay', ['amount' => $n, 'unit' => $u]]; };
    $rule = static function ($field, $op, $value = '') { return ['match' => 'all', 'rules' => [['field' => $field, 'op' => $op, 'value' => $value]]]; };
    return [
        'confirmacao' => ['Confirmação de inscrição', ['event' => 'optin_requested'], [$send('confirmacao')]],
        'boas-vindas' => ['Boas-vindas', ['event' => 'subscribed'], [$send('boas-vindas')]],
        'reposicao' => ['Reposição de produto', ['event' => 'restock'], [$send('reposicao')]],
        'reposicao-variacao' => ['Reposição de tamanho/variação', ['event' => 'variation_restock'], [$send('reposicao')]],
        'reducao-preco' => ['Redução de preço', ['event' => 'price_drop'], [$send('reducao-preco')]],
        'checkout' => ['Checkout abandonado', ['event' => 'checkout_abandoned', 'minutes' => 60], [['stop', ['rules' => $rule('ordered_since_start', 'is')]], $send('checkout')]],
        'carrinho' => ['Carrinho abandonado', ['event' => 'cart_abandoned', 'minutes' => 60], [['stop', ['rules' => $rule('ordered_since_start', 'is')]], $send('carrinho')]],
        'lancamentos' => ['Produtos novos', ['event' => 'new_product'], [$send('lancamentos')]],
        'oferta-relampago' => ['Oferta relâmpago', ['event' => 'flash_sale'], [$send('oferta-relampago')]],
        'pos-compra' => ['Relacionamento após a compra', ['event' => 'order_paid'], [$wait(7, 'd'), $send('vitrine'), ['tag', ['action' => 'add', 'name' => 'Cliente']]]],
        'fidelidade' => ['Fidelidade', ['event' => 'order_paid'], [['condition', ['rules' => $rule('orders', 'gte', '3')]], $wait(2, 'd'), $send('fidelidade'), ['tag', ['action' => 'add', 'name' => 'Cliente fiel']]]],
        'avaliacao' => ['Avaliação após a entrega', ['event' => 'order_delivered'], [$wait(3, 'd'), $send('avaliacao'), $wait(7, 'd'), $send('avaliacao-lembrete')]],
        'satisfacao' => ['Satisfação com o pedido', ['event' => 'order_delivered'], [$wait(1, 'd'), $send('satisfacao')]],
        'recompra' => ['Fidelidade: convite para voltar', ['event' => 'order_paid'], [$wait(45, 'd'), ['stop', ['rules' => $rule('ordered_since_start', 'is')]], $send('fidelidade')]],
        'sazonal' => ['Campanha sazonal', ['event' => 'scheduled', 'start' => '', 'end' => '', 'segment' => 0], [$send('sazonal')]],
    ];
}

function agme_wf_from_recipe($key)
{
    global $wpdb;
    agme_seed_templates();
    $recipe = agme_wf_recipes()[$key] ?? null;
    if (!$recipe) return agme_wf_create('Nova automação', ['nodes' => [['id' => 'n1', 'type' => 'trigger', 'x' => 60, 'y' => 160, 'props' => ['event' => 'subscribed'], 'next' => 'n2'], ['id' => 'n2', 'type' => 'end', 'x' => 350, 'y' => 160]]]);
    [$name, $trigger, $steps] = $recipe;
    $nodes = [['id' => 'n1', 'type' => 'trigger', 'props' => $trigger]];
    foreach ($steps as [$type, $props]) {
        if ('send' === $type) {
            $slug = $props['slug'];
            $props = ['template' => (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . agme_table('templates') . " WHERE slug=%s AND deleted=0 AND kind='email' ORDER BY id LIMIT 1", $props['slug']))];
            // Lojas que já tinham os modelos iniciais ainda não têm os mais novos.
            if (!$props['template'] && ($s = agme_starters()[$slug] ?? null)) $props['template'] = agme_create_template($s['name'], $s['doc'], 'email', $slug);
        }
        $nodes[] = ['id' => 'n' . (count($nodes) + 1), 'type' => $type, 'props' => $props];
    }
    $nodes[] = ['id' => 'n' . (count($nodes) + 1), 'type' => 'end', 'props' => []];
    foreach ($nodes as $i => &$n) {
        $n += ['x' => 60 + $i * 290, 'y' => 160];
        if (isset($nodes[$i + 1])) $n['next'] = $nodes[$i + 1]['id'];
    }
    unset($n);
    return agme_wf_create($name, ['nodes' => $nodes], $key);
}
