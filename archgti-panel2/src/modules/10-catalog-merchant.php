<?php
/** MUNDO-192. Read only, BR free listings. Keep the previous snapshot on error. */
defined('ABSPATH') || exit;
use Automattic\WooCommerce\GoogleListingsAndAds\API\Google\Mapi\MerchantApiClient;

function ap2_mc_access(): bool {
    return current_user_can('manage_woocommerce') && current_user_can('edit_products')
        && function_exists('woogle_get_container') && (int)get_option('gla_merchant_id') > 0;
}

function ap2_mc_pages($client, string $path, ?string $query = null): Generator {
    $token = '';
    for ($page = 0; $page < 50; $page++) {
        $data = $query === null
            ? $client->get($path . '?pageSize=250' . ($token ? '&pageToken=' . rawurlencode($token) : ''))
            : $client->post($path, array_filter(['query'=>$query, 'pageToken'=>$token, 'pageSize'=>1000]));
        foreach ($data[$query === null ? 'products' : 'results'] ?? [] as $row) yield $row;
        $token = $data['nextPageToken'] ?? '';
        if (!$token) return;
    }
    throw new RuntimeException('Incomplete report');
}

function ap2_mc_refresh() {
    if (!ap2_mc_access()) return archpanel2_error('Conecte o Google para WooCommerce ou verifique sua permissão.', 403);
    $account = (int)get_option('gla_merchant_id');
    $report = "reports/v1/accounts/$account/reports:search";
    $end = current_datetime()->modify('-1 day');
    $from = $end->modify('-27 days')->format('Y-m-d');
    $until = $end->format('Y-m-d');
    $items = [];
    try {
        $client = woogle_get_container()->get(MerchantApiClient::class);
        foreach (ap2_mc_pages($client, "products/v1/accounts/$account/products") as $r) {
            if (($r['feedLabel'] ?? '') !== 'BR' || ($r['contentLanguage'] ?? '') !== 'pt'
                || !preg_match('/^gla_([0-9]+)$/D', $r['offerId'] ?? '', $m)) continue;
            $a = $r['productAttributes'] ?? [];
            $status = 'unknown';
            foreach ($r['productStatus']['destinationStatuses'] ?? [] as $s) {
                if (($s['reportingContext'] ?? '') !== 'FREE_LISTINGS') continue;
                foreach (['approved','disapproved','pending'] as $key)
                    if (in_array('BR', $s[$key.'Countries'] ?? [], true)) $status = $key;
            }
            $issues = [];
            foreach ($r['productStatus']['itemLevelIssues'] ?? [] as $issue) {
                if (($issue['reportingContext'] ?? '') !== 'FREE_LISTINGS') continue;
                $issues[] = ['shipping_weight_too_high'=>'Confira o peso e a unidade', 'landing_page_error'=>'Confira o link da página',
                    'low_image_quality'=>'Revise a foto', 'attribute_violating_content_quality_policy'=>'Revise o conteúdo da imagem'][$issue['code']] ?? sanitize_text_field($issue['code']);
            }
            $missing = [];
            foreach (['color'=>'cor','size'=>'tamanho','gender'=>'gênero','ageGroup'=>'faixa etária'] as $key=>$label)
                if (empty($a[$key])) $missing[] = $label;
            $items[(int)$m[1]] = ['status'=>$status,'types'=>implode(' ',$a['productTypes']??[]),'missing'=>$missing,'issues'=>$issues,'name'=>sanitize_text_field($a['title'] ?? '')];
        }
        if (!$items) return archpanel2_error('Nenhuma oferta em português para o Brasil. Confira a fonte no Google.');
        $queries = ['productView'=>'SELECT id, offer_id, click_potential FROM product_view',
            'productPerformanceView'=>"SELECT offer_id, clicks, impressions FROM product_performance_view WHERE date BETWEEN '$from' AND '$until' AND marketing_method = 'ORGANIC'"];
        foreach ($queries as $type=>$query) {
            $values = [];
            try {
                foreach (ap2_mc_pages($client, $report, $query) as $row) {
                    $v = $row[$type] ?? [];
                    if (!preg_match('/^gla_([0-9]+)$/D', $v['offerId'] ?? '', $m)) continue;
                    $values[(int)$m[1]] = $type==='productView' ? ($v['clickPotential'] ?? '') : [(int)($v['clicks'] ?? 0),(int)($v['impressions'] ?? 0)];
                }
            } catch (Throwable $e) { continue; }
            foreach ($values as $id=>$value) if (isset($items[$id])) $items[$id][$type]=$value;
        }
        update_option('ap2_cq_merchant', compact('items','account','from','until') + ['at'=>time()], false);
        return ['message'=>'Consulta concluída. Ofertas recebidas do Google: '.count($items).'.'];
    } catch (Throwable $e) {
        return archpanel2_error('Não foi possível consultar o Google. Verifique a conexão e tente novamente.');
    }
}

const AP2_MC_LABELS = ['approved'=>'Aprovadas','disapproved'=>'Reprovadas','pending'=>'Em análise','unknown'=>'Sem classificação',
    'missing'=>'Dados de vestuário a conferir','failed'=>'Falha de sincronização','low'=>'Potencial baixo','private'=>'Variação desativada'];
function ap2_mc_filters(): array {
    return ap2_mc_access() ? [['key'=>'merchant','label'=>'Google','options'=>archpanel2_options(AP2_MC_LABELS)],
        ['key'=>'oferta','type'=>'text','label'=>'Nome ou código da oferta']] : [];
}
function ap2_mc_blocks(array $params, array $catalog): array {
    global $wpdb;
    if (!ap2_mc_access()) return [];
    $snapshot = get_option('ap2_cq_merchant', []);
    if (($snapshot['account'] ?? 0) !== (int)get_option('gla_merchant_id'))
        return [['type'=>'text','text'=>'Use “Consultar Google” para conferir as listagens gratuitas no Brasil.']];
    $items = $snapshot['items'];
    $local = $wpdb->get_results("SELECT p.ID,p.post_parent,p.post_status,p.post_title,m.meta_value AS sync
        FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON p.ID=m.post_id AND m.meta_key='_wc_gla_sync_status'
        WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ('publish','private')", OBJECT_K);
    if (!is_array($local)) return [['type'=>'text','text'=>'A consulta ao catálogo falhou. Tente novamente.']];
    foreach ($local as $id=>$row) {
        if ($row->sync==='has-errors' && !isset($items[$id])) $items[$id]=['status'=>'failed','name'=>$row->post_title,'issues'=>[],'missing'=>[]];
    }
    $counts = array_fill_keys(array_keys(AP2_MC_LABELS),0);
    $rows=[]; $filter=$params['merchant']??''; $term=trim($params['oferta']??'');
    foreach ($items as $id=>$it) {
        $product=$local[$id]??null;
        $parent=(int)($product->post_parent??0) ?: $id;
        $name=$catalog[$parent]['n']??$it['name'];
        $flags=[$it['status']];
        $actions=$it['issues'];
        if (($product->sync??'')==='has-errors') { $flags[]='failed'; $actions[]='Confira o erro no Google para WooCommerce'; }
        if (($product->post_status??'')==='private') { $flags[]='private'; $actions[]='Confira a variação desativada'; }
        if ($it['missing'] && preg_match('/calça|camis|bermuda|tênis|chinelo|cueca|meia|boné|calçado|chuteira|conjunto|polo|moletom|jogger|oversized|slide/iu',$name.' '.($it['types']??''))) {
            $flags[]='missing'; $actions[]='Confirme no cadastro: '.implode(', ',$it['missing']);
        }
        if (($it['productView']??'')==='LOW') $flags[]='low';
        foreach (array_unique($flags) as $flag) $counts[$flag]++;
        if ($filter!=='' && !in_array($filter,$flags,true)) continue;
        if ($term!=='' && mb_stripos("$name gla_$id $parent",$term)===false) continue;
        $estimate=['LOW'=>'Baixo','MEDIUM'=>'Médio','HIGH'=>'Alto'][$it['productView']??'']??'—';
        [$clicks,$views]=$it['productPerformanceView']??[null,null];
        $actual=$views===null?'—':"$views / $clicks / ".($views?number_format_i18n(100*$clicks/$views,2).'%':'—');
        $row=['cells'=>["$name · gla_$id",AP2_MC_LABELS[$it['status']],implode(' · ',$actions)?:'—',$estimate,$actual]];
        if ($product && current_user_can('edit_post',$parent)) $row['to']='produtos/'.$parent;
        $rows[]=$row;
    }
    $stats=[['label'=>'Ofertas recebidas pelo Google','value'=>(string)count($snapshot['items'])]];
    foreach (AP2_MC_LABELS as $key=>$label) $stats[]=['label'=>$label,'value'=>(string)$counts[$key]];
    return [['type'=>'stats','items'=>$stats,'note'=>'Listagens gratuitas no Brasil em '.wp_date('d/m H:i',$snapshot['at']).'. Falhas locais podem incluir produtos sem oferta. Confira os dados de vestuário conforme a categoria.'],
        ['type'=>'table','title'=>'Google · '.count($rows).' resultados · métricas orgânicas de '.$snapshot['from'].' a '.$snapshot['until'].' (— indica dado indisponível)',
        'columns'=>['Abrir produto','Situação','Como corrigir','Potencial estimado','Impressões / cliques / CTR'],'rows'=>$rows,'empty'=>'Nenhuma oferta encontrada.']];
}
