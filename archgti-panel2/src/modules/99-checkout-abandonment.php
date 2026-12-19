<?php
/** MUNDO-222: análise de abandono e atrito do checkout. Dados vêm do Conversion Engine; sem texto livre nem contatos. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Modules;


const AP2_CK_FRICTION_LABELS = ['validation_required' => 'Campo obrigatório não preenchido', 'validation_invalid' => 'Erro de validação não classificado como obrigatório', 'coupon_rejected' => 'Mensagem de erro de cupom gerada', 'no_shipping_method' => 'Aviso de frete gerado (histórico)', 'shipping_validation' => 'Validação de entrega recusada', 'shipping_cost_changed' => 'Aumento entre cálculos de frete', 'payment_error' => 'Pedido marcado como falho', 'stock_changed' => 'Remoção ou alerta de estoque (histórico)', 'slow_response' => 'Lentidão indicada pelo cliente web', 'repeated_submit' => 'Contagem de erros (histórico)', 'stock_check_failed' => 'Falha na verificação de estoque', 'validation_failed' => 'Validação recusada', 'repeated_validation' => 'Três ou mais validações recusadas'];
const AP2_CK_REASON_LABELS = ['shipping_cost' => 'Frete', 'delivery_time' => 'Prazo', 'payment_option' => 'Forma de pagamento', 'just_looking' => 'Só estava olhando', 'price' => 'Preço', 'technical_problem' => 'Problema técnico', 'other' => 'Outro'];
const AP2_CK_STEP_LABELS = ['contact' => 'Contato', 'shipping' => 'Entrega', 'billing' => 'Cobrança', 'payment' => 'Pagamento'];

function ap2_ck_fmt_s(?int $s): string { return $s === null ? 'sem dados' : ($s >= 120 ? round($s / 60, 1) . ' min' : $s . ' s'); }
function ap2_ck_brl(int $cents): string { return 'R$ ' . number_format($cents / 100, 2, ',', '.'); }

function ap2_ck_filters(array $p): array {
    return ['device' => in_array($p['dispositivo'] ?? '', ['mobile', 'desktop'], true) ? $p['dispositivo'] : '', 'step' => isset(AP2_CK_STEP_LABELS[$p['etapa'] ?? '']) ? $p['etapa'] : '',
        'band' => in_array($p['faixa'] ?? '', ['lt100', '100-250', '250-500', 'gt500'], true) ? $p['faixa'] : '', 'friction' => isset(AP2_CK_FRICTION_LABELS[$p['atrito'] ?? '']) ? $p['atrito'] : ''];
}
function ap2_ck_blocks(array $p): array {
    if (!Modules::enabled('checkout-abandonment')) {
        return [['type' => 'text', 'title' => 'Módulo desligado', 'text' => 'Ligue "Abandono e atrito do checkout" em Configurações > Módulos. Enquanto estiver desligado nada é coletado.']];
    }
    if (!function_exists('agce_ck_summary')) return [['type' => 'text', 'title' => 'Conversion Engine ausente', 'text' => 'Ative o plugin Conversion Engine 0.12 ou superior.']];
    $days = max(1, min(90, (int) ($p['periodo'] ?? 7)));
    $f = ap2_ck_filters($p);
    $s = agce_ck_summary($days, $f); $c = $s['counts'];
    $pct = static fn($v) => $v === null ? 'sem dados' : str_replace('.', ',', (string) $v) . '%';
    $decided = $s['sample'] - $c['in_progress'];
    $blocks = [['type' => 'stats', 'items' => [
        ['label' => 'Tentativas de checkout', 'value' => (string) $s['sample'], 'note' => 'Somente visitantes que aceitaram análises; equipe e robôs excluídos.'],
        ['label' => 'Saídas e abandonos', 'value' => $pct($s['rates']['abandonment']), 'note' => $decided . ' tentativa(s) fora de andamento, incluindo saídas provisórias'],
        ['label' => 'Pagamento confirmado', 'value' => $pct($s['rates']['confirmed_payment'])],
        ['label' => 'Pedido criado, aguardando pagamento', 'value' => (string) $c['pending_payment'], 'note' => 'Não conta como abandono.'],
        ['label' => 'Pedidos marcados como falhos', 'value' => $pct($s['rates']['payment_failure'])],
        ['label' => 'Em andamento', 'value' => (string) $c['in_progress']],
        ['label' => 'Tempo total (mediana / p90)', 'value' => ap2_ck_fmt_s($s['time']['elapsed_median_s']) . ' / ' . ap2_ck_fmt_s($s['time']['elapsed_p90_s'])],
        ['label' => 'Tempo ativo (mediana / p90)', 'value' => ap2_ck_fmt_s($s['time']['active_median_s']) . ' / ' . ap2_ck_fmt_s($s['time']['active_p90_s']), 'note' => 'Só com a aba visível.'],
        ['label' => 'Valor em saídas e abandonos', 'value' => ap2_ck_brl($s['potential_abandoned_value_cents']), 'note' => 'Não é receita perdida.'],
        ['label' => 'Retomados e confirmados', 'value' => $s['recovered_confirmed']['count'] . ' · ' . ap2_ck_brl($s['recovered_confirmed']['value_cents']), 'note' => 'Voltou depois da inatividade e pagou. Não prova ganho incremental.'],
    ]]];
    if ($s['truncated']) $blocks[] = ['type' => 'alerts', 'title' => 'Amostra limitada', 'items' => [['text' => 'Mais de 5.000 tentativas no período; mostrando as mais recentes.']]];
    $blocks[] = ['type' => 'table', 'title' => 'Etapas do checkout', 'columns' => ['Etapa', 'Tentativas que chegaram', 'Tempo ativo mediano', 'Tempo ativo p90'],
        'rows' => array_map(static fn($r) => ['cells' => [AP2_CK_STEP_LABELS[$r['step']] ?? $r['step'], (string) $r['reached'], ap2_ck_fmt_s($r['median_s']), ap2_ck_fmt_s($r['p90_s'])]], $s['steps']), 'empty' => 'Sem dados.'];
    $fr = $s['observed_friction']; arsort($fr);
    $blocks[] = ['type' => 'table', 'title' => 'Sinais acumulados em saídas e abandonos', 'columns' => ['O que o sistema registrou', 'Tentativas'],
        'rows' => array_map(static fn($k, $n) => ['cells' => [AP2_CK_FRICTION_LABELS[$k] ?? $k, (string) $n]], array_keys($fr), array_values($fr)),
        'empty' => 'Nenhum atrito registrado. Isso não diz o motivo do abandono: sem registro, a causa é desconhecida.'];
    $rs = $s['declared_reasons']; arsort($rs);
    $blocks[] = ['type' => 'table', 'title' => 'Motivos informados pelo cliente (opcional)', 'columns' => ['Motivo', 'Respostas'],
        'rows' => array_map(static fn($k, $n) => ['cells' => [AP2_CK_REASON_LABELS[$k] ?? $k, (string) $n]], array_keys($rs), array_values($rs)),
        'empty' => 'Ainda não há respostas. O cliente nunca é obrigado a responder.'];
    if (function_exists('agme_checkout_audience')) {
        $a = agme_checkout_audience(500);
        $blocks[] = ['type' => 'stats', 'title' => 'Público para recuperação (prévia, nada é enviado)', 'items' => [
            ['label' => 'Tentativas de clientes com conta, paradas', 'value' => (string) $a['candidates']],
            ['label' => 'Podem receber agora', 'value' => (string) $a['eligible'], 'note' => 'Contato existente, permissão de promoções válida, sem compra depois, sem envio nas últimas 24 h.'],
            ['label' => 'Sem contato no Marketing', 'value' => (string) $a['no_contact']],
            ['label' => 'Sem permissão ou suprimidos', 'value' => (string) $a['not_permitted']],
            ['label' => 'Já compraram', 'value' => (string) $a['already_ordered']],
            ['label' => 'Limite de frequência', 'value' => (string) $a['capped']],
        ], 'note' => 'Visitantes sem conta nunca entram. O fluxo "Checkout parado" só envia com a campanha ativada por você e, enquanto estiver em teste, somente aos destinatários de teste.'];
    }
    $st = ['in_progress' => 'Em andamento', 'exited' => 'Saiu', 'abandoned' => 'Abandonou', 'pending_payment' => 'Aguardando pagamento', 'failed_payment' => 'Pedido marcado como falho', 'confirmed' => 'Pagamento confirmado', 'cancelled' => 'Cancelado'];
    $blocks[] = ['type' => 'table', 'title' => 'Tentativas recentes (pseudônimo, sem dados de contato)', 'columns' => ['Ref.', 'Início', 'Situação', 'Etapa', 'Dispositivo', 'Valor', 'Tempo ativo', 'Retomadas', 'Sinais acumulados'],
        'rows' => array_map(static fn($r) => ['cells' => [$r['ref'], wp_date('d/m H:i', strtotime($r['started'] . ' UTC')), $st[$r['status']] ?? $r['status'], AP2_CK_STEP_LABELS[$r['step']] ?? '—', $r['device'] === 'mobile' ? 'Celular' : 'Computador', ap2_ck_brl($r['value_cents']), ap2_ck_fmt_s($r['active_s']), (string) $r['resumes'], $r['friction'] ? implode(', ', array_map(static fn($k) => AP2_CK_FRICTION_LABELS[$k] ?? $k, array_keys($r['friction']))) : '—']], agce_ck_rows($days, $f, 50)), 'empty' => 'Nenhuma tentativa no filtro.'];
    $blocks[] = ['type' => 'text', 'title' => 'Como ler', 'text' => 'Abandono = sem pedido por mais de ' . $s['defaults']['attribution_hours'] . ' h; sem atividade por ' . $s['defaults']['inactive_minutes'] . ' min é "saiu". Uma tentativa pode ter vários sinais, inclusive erros já corrigidos e avisos que não apareceram na tela. Os registros não comprovam a causa da saída.'];
    return $blocks;
}
archpanel2_view(['id' => 'abandono-checkout', 'label' => 'Abandono do checkout', 'module' => 'Marketing', 'icon' => 'chart', 'order' => 48, 'cap' => 'manage_woocommerce',
    'help' => 'Onde, quando e com qual atrito os clientes saem do checkout. Sem dados de formulário, sem mensagens enviadas.',
    'filters' => static fn() => [['key' => 'periodo', 'label' => 'Período (dias)', 'options' => archpanel2_options(['7' => '7', '30' => '30', '90' => '90'])],
        ['key' => 'dispositivo', 'label' => 'Dispositivo', 'options' => archpanel2_options(['mobile' => 'Celular', 'desktop' => 'Computador'])],
        ['key' => 'etapa', 'label' => 'Etapa onde parou', 'options' => archpanel2_options(AP2_CK_STEP_LABELS)],
        ['key' => 'faixa', 'label' => 'Valor do carrinho', 'options' => archpanel2_options(['lt100' => 'Até R$ 100', '100-250' => 'R$ 100 a 250', '250-500' => 'R$ 250 a 500', 'gt500' => 'Acima de R$ 500'])],
        ['key' => 'atrito', 'label' => 'Sinais acumulados', 'options' => archpanel2_options(AP2_CK_FRICTION_LABELS)]],
    'actions' => static fn() => ['exportar' => ['label' => 'Exportar CSV (sem dados de contato)', 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'periodo', 'label' => 'Período (dias)', 'type' => 'select', 'options' => archpanel2_options(['7' => '7', '30' => '30', '90' => '90'])]],
        'run' => static function ($d) {
            if (!function_exists('agce_ck_rows') || !\ArchGTi\Panel2\Modules::enabled('checkout-abandonment')) return archpanel2_error('Módulo desligado.', 422);
            $esc = static fn($v) => '"' . str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v) . '"';
            $out = "ref,inicio_utc,situacao,etapa,dispositivo,canal,valor_centavos,tempo_ativo_s,retomadas,atrito,motivo_informado\n";
            foreach (agce_ck_rows(max(1, min(90, (int) ($d['periodo'] ?? 7))), [], 5000) as $r) $out .= implode(',', [$esc($r['ref']), $esc($r['started']), $esc($r['status']), $esc($r['step']), $esc($r['device']), $esc($r['channel']), $r['value_cents'], $r['active_s'], $r['resumes'], $esc(implode('|', array_keys($r['friction']))), $esc($r['declared'])]) . "\n";
            return ['message' => 'Exportação gerada.', 'download' => ['name' => 'checkout-' . gmdate('Ymd') . '.csv', 'mime' => 'text/csv', 'base64' => base64_encode("\xEF\xBB\xBF" . $out)]];
        }]],
    'blocks' => 'ap2_ck_blocks']);
