<?php
/** MUNDO-212: qualidade comercial do catálogo, estendendo o diagnóstico existente (sem catálogo paralelo). Scanner incremental, regras transparentes, histórico diário. */
defined('ABSPATH') || exit;
const AP2_CQ_OPT = 'ap2_cq_state', AP2_CQ_HIST = 'ap2_cq_history', AP2_CQ_BATCH = 150;
/** regra => [rótulo, gravidade, por que importa] */
const AP2_CQ_RULES = [
    'sem_foto' => ['Sem foto', 'block', 'Sem imagem o produto quase não vende.'], 'sem_preco' => ['Sem preço', 'block', 'Produto publicado sem preço não pode ser comprado.'],
    'sem_peso' => ['Sem peso', 'block', 'Transportadoras não conseguem cotar.'], 'sem_medidas' => ['Sem medidas da embalagem', 'block', 'Transportadoras não conseguem cotar.'],
    'variacao_sem_preco' => ['Variação sem preço', 'block', 'A variação não pode ser comprada.'], 'estoque_incoerente' => ['Estoque incoerente', 'block', 'Controle de estoque ligado com quantidade negativa ou indefinida.'],
    'sem_descricao' => ['Sem descrição', 'advice', 'Ajuda o cliente e o Google.'], 'sem_categoria' => ['Sem categoria', 'advice', 'Dificulta a navegação.'], 'sem_alt' => ['Foto sem texto alternativo', 'advice', 'Acessibilidade e busca por imagem.'],
    'titulo_curto' => ['Título muito curto', 'advice', 'Títulos curtos rendem pouco na busca.'], 'sem_sku' => ['Sem SKU', 'advice', 'Só vira pendência se você exigir SKU nas configurações.'], 'peso_suspeito' => ['Peso suspeito', 'advice', 'Confira: valor fora do comum para a loja.'], 'medidas_suspeitas' => ['Medidas suspeitas', 'advice', 'Confira: fora da faixa habitual.'],
];
function ap2_cq_check(WC_Product $p): array {
    $i = [];
    if (!$p->get_image_id()) $i[] = 'sem_foto'; elseif (trim((string) get_post_meta($p->get_image_id(), '_wp_attachment_image_alt', true)) === '') $i[] = 'sem_alt';
    if ($p->is_type('variable')) { foreach ($p->get_children() as $cid) { $v = wc_get_product($cid); if ($v && $v->get_status() === 'publish' && $v->get_price() === '') { $i[] = 'variacao_sem_preco'; break; } } } elseif ($p->get_price() === '') $i[] = 'sem_preco';
    if (trim(wp_strip_all_tags($p->get_description() . $p->get_short_description())) === '') $i[] = 'sem_descricao';
    if (!array_diff($p->get_category_ids(), [(int) get_option('default_product_cat')])) $i[] = 'sem_categoria';
    if (mb_strlen(trim($p->get_name())) < 12) $i[] = 'titulo_curto';
    if (get_option('ap2_cq_sku_required') && trim((string) $p->get_sku()) === '') $i[] = 'sem_sku';
    if ($p->managing_stock() && ($p->get_stock_quantity() === null || (int) $p->get_stock_quantity() < 0)) $i[] = 'estoque_incoerente';
    foreach (ap2_ship_data_issues($p) as $x) $i[] = ['Sem peso' => 'sem_peso', 'Peso suspeito' => 'peso_suspeito', 'Sem medidas da embalagem' => 'sem_medidas', 'Medidas suspeitas' => 'medidas_suspeitas'][$x] ?? null;
    return array_values(array_filter(array_unique($i)));
}
/** Incremental: só produtos alterados desde a última rodada (ou todos com $full), em lotes e com limite de tempo; se não couber, guarda o ponto e continua na próxima rodada. Retorna quantos foram revalidados. */
function ap2_cq_scan(bool $full = false): int {
    $st = get_option(AP2_CQ_OPT, ['since' => '', 'items' => []]); $st = is_array($st) ? $st : ['since' => '', 'items' => []];
    if ($full) { $st['items'] = []; $st['cursor'] = 0; $st['partial'] = true; }
    $resume = !empty($st['partial']); $cursor = $resume ? (int) ($st['cursor'] ?? 0) : 0; $n = 0; $t0 = microtime(true); $since = (string) ($st['since'] ?? ''); $maxMod = $since; $done = true;
    while (true) {
        $args = ['post_type' => 'product', 'post_status' => ['publish', 'draft', 'pending', 'private'], 'posts_per_page' => AP2_CQ_BATCH, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
            'ap2_cq_after' => $cursor];
        if (!$resume && $since !== '') $args['date_query'] = [['column' => 'post_modified_gmt', 'after' => $since]];
        add_filter('posts_where', 'ap2_cq_where', 10, 2); $ids = get_posts($args + ['suppress_filters' => false]); remove_filter('posts_where', 'ap2_cq_where', 10);
        if (!$ids) break;
        foreach ($ids as $id) { $p = wc_get_product($id); $cursor = (int) $id; if (!$p) continue; $st['items'][$id] = ['s' => $p->get_status(), 'i' => ap2_cq_check($p), 'n' => $p->get_name()]; $m = (string) get_post_field('post_modified_gmt', $id); if ($m > $maxMod) $maxMod = $m; $n++; }
        if (count($ids) < AP2_CQ_BATCH) break;
        if (microtime(true) - $t0 > 20) { $done = false; break; }
    }
    $st['partial'] = !$done; $st['cursor'] = $done ? 0 : $cursor;
    if ($done) { if ($maxMod !== '') $st['since'] = $maxMod; elseif ($since === '') $st['since'] = gmdate('Y-m-d H:i:s'); }
    foreach (array_keys($st['items']) as $k) if (!get_post_status($k)) unset($st['items'][$k]);
    $st['at'] = time(); update_option(AP2_CQ_OPT, $st, false);
    $h = get_option(AP2_CQ_HIST, []); $h = is_array($h) ? $h : []; $today = wp_date('Y-m-d'); [$b, $a] = ap2_cq_counts($st);
    $h[$today] = ['block' => $b, 'advice' => $a, 'total' => count($st['items'])]; ksort($h); update_option(AP2_CQ_HIST, array_slice($h, -30, null, true), false);
    return $n;
}
function ap2_cq_where(string $where, \WP_Query $q): string { global $wpdb; $a = (int) $q->get('ap2_cq_after'); return $a > 0 ? $where . $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $a) : $where; }
function ap2_cq_counts(array $st): array { $b = 0; $a = 0; foreach ($st['items'] as $it) { if ($it['s'] !== 'publish') continue; foreach ($it['i'] as $r) { if ((AP2_CQ_RULES[$r][1] ?? '') === 'block') $b++; else $a++; } } return [$b, $a]; }
add_action('ap2_cq_cron', 'ap2_cq_scan');
/* O registro é carregado sob demanda, em geral depois do init: agenda na hora nesse caso. */
$ap2_cq_schedule = static function (): void { if (!wp_next_scheduled('ap2_cq_cron')) wp_schedule_event(time() + 600, 'hourly', 'ap2_cq_cron'); };
did_action('init') ? $ap2_cq_schedule() : add_action('init', $ap2_cq_schedule);

function ap2_cq_blocks(array $p): array {
    $st = get_option(AP2_CQ_OPT, null); if (!is_array($st) || empty($st['at'])) { ap2_cq_scan(true); $st = get_option(AP2_CQ_OPT, ['items' => []]); }
    $sev = (string) ($p['sev'] ?? ''); $rule = (string) ($p['rule'] ?? ''); $pub = 0; $excl = 0; $per = array_fill_keys(array_keys(AP2_CQ_RULES), 0); $rows = [];
    foreach ($st['items'] as $id => $it) {
        if ($it['s'] !== 'publish') { $excl++; continue; } $pub++;
        foreach ($it['i'] as $r) { $per[$r]++; if (($sev === '' || AP2_CQ_RULES[$r][1] === $sev) && ($rule === '' || $rule === $r)) $rows[] = ['cells' => [$it['n'], AP2_CQ_RULES[$r][0], AP2_CQ_RULES[$r][1] === 'block' ? 'Impeditivo' : 'Recomendação'], 'to' => 'produtos/' . $id]; }
    }
    [$b, $a] = ap2_cq_counts($st); $stats = [];
    foreach (AP2_CQ_RULES as $k => $r) $stats[] = ['label' => $r[0] . ($r[1] === 'block' ? ' (impeditivo)' : ''), 'value' => $per[$k] . ' de ' . $pub, 'note' => $r[2]];
    $hist = array_map(static fn($d, $v) => ['cells' => [wp_date('d/m', strtotime($d)), (string) $v['block'], (string) $v['advice'], (string) $v['total']]], array_keys((array) get_option(AP2_CQ_HIST, [])), array_values((array) get_option(AP2_CQ_HIST, [])));
    return [...ap2_mc_blocks($p, $st['items']), ['type' => 'stats', 'note' => 'Base: ' . $pub . ' produto(s) publicado(s); ' . $excl . ' fora da análise (rascunho/pendente/privado). Última revalidação: ' . (!empty($st['at']) ? wp_date('d/m H:i', $st['at']) : 'nunca') . (!empty($st['partial']) ? '. Rodada parcial: o restante entra nas próximas horas.' : '') . '. Regras de cotação ignoram produtos virtuais.', 'items' => array_merge([['label' => 'Impeditivos', 'value' => (string) $b], ['label' => 'Recomendações', 'value' => (string) $a]], $stats)],
        ['type' => 'table', 'title' => 'Para corrigir (até 200)', 'columns' => ['Produto', 'Regra', 'Gravidade'], 'rows' => array_slice($rows, 0, 200), 'empty' => 'Nenhuma pendência com este filtro.'],
        ['type' => 'table', 'title' => 'Histórico (últimos 30 dias)', 'columns' => ['Dia', 'Impeditivos', 'Recomendações', 'Produtos'], 'rows' => array_reverse($hist), 'empty' => 'Sem histórico ainda.']];
}
