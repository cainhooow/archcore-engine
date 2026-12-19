<?php
/**
 * Diagnóstico técnico, somente por WP-CLI: nada disto é exibido em telas ou mensagens da loja.
 * Evidência de entregabilidade a partir do cabeçalho de uma mensagem realmente recebida.
 * Registro no DNS, assinatura verificada, alinhamento, política, aceite, entrega e classificação são coisas distintas.
 * O cabeçalho colado não é guardado: só os resultados, sem endereços nem tokens.
 */

defined('ABSPATH') || exit;

/** Alinhamento relaxado aproximado: mesmo domínio ou subdomínio. */
function agme_aligned($a, $b)
{
    $a = strtolower((string) $a);
    $b = strtolower((string) $b);
    return $a && $b && ($a === $b || str_ends_with($a, ".$b") || str_ends_with($b, ".$a"));
}

/** @return array|null null quando não há Authentication-Results nem DKIM-Signature */
function agme_parse_headers($raw)
{
    // Somente o bloco de cabeçalhos, com as linhas dobradas reunidas.
    $head = preg_split("/\r?\n[ \t]*\r?\n/", ltrim(substr((string) $raw, 0, 60000)), 2)[0];
    $head = preg_replace("/\r?\n[ \t]+/", ' ', $head);
    $first = static function ($pattern) use ($head) { return preg_match($pattern, $head, $m) ? $m[1] : ''; };
    // O primeiro Authentication-Results é o do servidor que recebeu.
    $auth = $first('/^Authentication-Results:(.*)$/mi');
    $signature = $first('/^DKIM-Signature:(.*)$/mi');
    if (!$auth && !$signature) return null;
    $in = static function ($pattern, $text) { return preg_match($pattern, $text, $m) ? strtolower($m[1]) : ''; };
    $from = $in('/header\.from=([a-z0-9.-]+)/i', $auth) ?: $in('/^From:.*@([a-z0-9.-]+)/mi', $head);
    $spf = $spf_domain = '';
    foreach (explode(';', $auth) as $part) {
        // O resultado de SPF do HELO não vale para o alinhamento: interessa o remetente do envelope.
        if (preg_match('/\bspf=(\w+).*smtp\.mailfrom=(?:[^\s@]+@)?([a-z0-9.-]+)/i', $part, $m)) [, $spf, $spf_domain] = array_map('strtolower', $m);
    }
    $dkim_domain = $in('/header\.d=([a-z0-9.-]+)/i', $auth) ?: $in('/\bd=([a-z0-9.-]+)/i', $signature);
    $score = $first('/^X-Spam-(?:Score|Result):.*?score=(-?[\d.]+)/mi');
    $status = strtolower($first('/^X-Spam-Status:\s*(\w+)/mi'));
    preg_match_all('/\b([A-Z][A-Z0-9_]+) \(([\d.]+)\)/', $first('/^X-Spam-Result:(.*)$/mi'), $rules, PREG_SET_ORDER);
    $penalties = [];
    foreach ($rules as $r) if ((float) $r[2] > 0) $penalties[$r[1]] = (float) $r[2];
    arsort($penalties);
    return [
        'from_domain' => $from,
        'spf' => $spf, 'spf_aligned' => 'pass' === $spf && agme_aligned($spf_domain, $from),
        'dkim' => $in('/\bdkim=(\w+)/i', $auth), 'dkim_domain' => $dkim_domain, 'selector' => $in('/header\.s=([a-z0-9._-]+)/i', $auth) ?: $in('/\bs=([a-z0-9._-]+)/i', $signature),
        'dkim_aligned' => 'pass' === $in('/\bdkim=(\w+)/i', $auth) && agme_aligned($dkim_domain, $from),
        'dmarc' => $in('/\bdmarc=(\w+)/i', $auth), 'dmarc_policy' => $in('/policy\.dmarc=(\w+)/i', $auth),
        'spam' => '' === $status ? 'unknown' : (0 === strpos($status, 'yes') || 0 === strpos($status, 'spam') ? 'spam' : 'ham'),
        'score' => '' === $score ? null : (float) $score, 'penalties' => array_slice($penalties, 0, 8, true),
        'message_id' => (int) $first('/^Message-ID:\s*<agme\.(\d+)\./mi'),
    ];
}

/** Guarda a evidência e, quando a mensagem é desta fila, marca a entrega como confirmada pelo destinatário. */
function agme_record_evidence($raw)
{
    $e = agme_parse_headers($raw);
    if (!$e) return null;
    $e['recorded_at'] = time();
    $message = $e['message_id'] ? agme_get_message($e['message_id']) : null;
    // Só confirma se o identificador completo bate com a mensagem enviada.
    $e['confirmed'] = $message && $message['provider_id'] && false !== strpos((string) $raw, $message['provider_id']);
    $list = (array) get_option('agme_evidence', []);
    array_unshift($list, $e);
    update_option('agme_evidence', array_slice($list, 0, 20), false);
    // O seletor a conferir no DNS é o que aparece na assinatura de uma mensagem do próprio domínio.
    $s = agme_settings();
    $domain = substr((string) strrchr($s['from_email'], '@'), 1);
    if ($e['selector'] && agme_aligned($e['dkim_domain'], $domain)) update_option('agme_settings', ['dkim_selector' => $e['selector']] + $s, false);
    return $e;
}

/** @return string[] linhas do diagnóstico, cada uma sobre uma garantia diferente */
function agme_deliverability_report($dns, $accepted)
{
    $s = agme_settings();
    $list = (array) get_option('agme_evidence', []);
    $e = $list[0] ?? null;
    $none = 'sem evidência';
    $yes = static function ($v) { return $v ? 'sim' : 'não'; };
    $confirmed = count(array_filter($list, static function ($x) { return !empty($x['confirmed']); }));
    return [
        'Registro DKIM no DNS' => ['ok' => 'existe no seletor ' . $s['dkim_selector'], 'missing' => 'NÃO existe no seletor ' . $s['dkim_selector'] . ', usado para assinar', 'unknown' => 'seletor ainda desconhecido'][$dns['dkim']],
        'Assinatura DKIM verificada pelo destinatário' => $e ? ($e['dkim'] ?: 'não informada') . ($e['selector'] ? ' (seletor ' . $e['selector'] . ')' : '') : $none,
        'SPF alinhado ao remetente' => $e ? $yes($e['spf_aligned']) . ' (resultado: ' . ($e['spf'] ?: 'não informado') . ')' : $none,
        'DKIM alinhado ao remetente' => $e ? $yes($e['dkim_aligned']) : $none,
        'DMARC' => ($e && $e['dmarc'] ? 'resultado ' . $e['dmarc'] . '; ' : '') . 'registro: ' . ($dns['dmarc'] ?: 'não encontrado'),
        'Aceitas pelo provedor' => (string) (int) $accepted,
        'Entregas confirmadas por cabeçalho recebido' => (string) $confirmed,
        'Classificação de spam' => $e && 'unknown' !== $e['spam'] ? ('spam' === $e['spam'] ? 'marcada como spam' : 'não marcada') . (null !== $e['score'] ? ', pontuação ' . $e['score'] : '') . ($e['penalties'] ? '; maiores pesos: ' . implode(', ', array_map(static function ($k, $v) { return "$k $v"; }, array_keys(array_slice($e['penalties'], 0, 3, true)), array_slice($e['penalties'], 0, 3, true))) : '') : $none,
    ];
}

/**
 * Estados simples para a tela "Saúde de entrega". Registro no DNS, aceite, recebimento, assinatura verificada,
 * alinhamento e classificação são itens separados: um nunca é deduzido do outro. Os detalhes técnicos continuam
 * somente no comando `wp agme deliverability`.
 *
 * @return array<int,array{0:string,1:string,2:string}> item, estado (ok|problem|unknown), explicação
 */
function agme_health_items($dns, $accepted, $evidence, $smtp_auth)
{
    // Só vale cabeçalho de mensagem do próprio domínio do remetente.
    $own = array_values(array_filter($evidence, static function ($e) use ($dns) { return agme_aligned($e['from_domain'] ?? '', $dns['domain']); }));
    $e = $own[0] ?? null;
    $item = static function ($label, $known, $good, $yes, $no, $none = 'Ainda sem evidência.') {
        return [$label, !$known ? 'unknown' : ($good ? 'ok' : 'problem'), !$known ? $none : ($good ? $yes : $no)];
    };
    return [
        $item('Registros no domínio', true, $dns['spf'] && $dns['dmarc'], 'SPF e DMARC publicados. Isso sozinho não comprova autenticação.', 'Falta SPF ou DMARC no domínio.'),
        $item('Chave da assinatura (DKIM)', 'unknown' !== $dns['dkim'], 'ok' === $dns['dkim'], 'A chave usada para assinar é encontrada.', 'A chave usada pelo provedor para assinar não existe no domínio. Depende de correção na Hostinger.', 'Ainda não se sabe qual chave o provedor usa.'),
        $item('Acesso ao servidor de envio', null !== $smtp_auth, $smtp_auth, 'O envio usa conta autenticada.', 'O envio não usa conta autenticada.', 'Não foi possível identificar.'),
        $item('Mensagens aceitas para envio', $accepted > 0, true, $accepted . ' aceitas. Aceite não é entrega.', '', 'Nenhuma ainda.'),
        $item('Recebimento comprovado', (bool) array_filter($own, static function ($x) { return !empty($x['confirmed']); }), true, 'Há mensagem confirmada na caixa do destinatário.', ''),
        $item('Assinatura verificada no destino', $e && $e['dkim'], $e && 'pass' === $e['dkim'], 'Assinatura válida na última mensagem conferida.', 'A assinatura falhou na última mensagem conferida (problema aberto com o provedor).'),
        $item('Remetente alinhado (SPF e DMARC)', $e && $e['dmarc'], $e && 'pass' === $e['dmarc'] && ($e['spf_aligned'] || $e['dkim_aligned']), 'Passou na última mensagem conferida.', 'Falhou na última mensagem conferida.'),
        $item('Classificação como spam', $e && 'unknown' !== $e['spam'], $e && 'spam' !== $e['spam'], 'A última mensagem conferida não foi marcada como spam.', 'A última mensagem conferida foi marcada como spam.'),
        ['Reputação do remetente', 'unknown', 'Não é medida automaticamente.'],
    ];
}

/** Conta autenticada no envio atual, sem ler senha. null quando não dá para saber. */
function agme_smtp_authenticated()
{
    if ('smtp' === agme_settings()['transport']) return defined('AGME_SMTP_USER') && '' !== AGME_SMTP_USER;
    $s = get_option('fluentmail-settings');
    $key = $s['misc']['default_connection'] ?? '';
    if (!$key || !isset($s['connections'][$key]['provider_settings'])) return null;
    return 'yes' === ($s['connections'][$key]['provider_settings']['auth'] ?? '');
}

function agme_view_health()
{
    $s = agme_settings();
    $domain = substr((string) strrchr($s['from_email'], '@'), 1);
    if (!$domain) { echo '<p>Informe o e-mail do remetente em "Envio e teste".</p>'; return; }
    $cache = 'agme_dns_' . md5($domain . '|' . $s['dkim_selector']);
    $dns = get_transient($cache);
    if (!$dns) set_transient($cache, $dns = agme_dns_health($domain, $s['dkim_selector']), HOUR_IN_SECONDS);
    $items = agme_health_items($dns, (int) (agme_queue_health()['counts']['accepted'] ?? 0), (array) get_option('agme_evidence', []), agme_smtp_authenticated());
    $labels = ['ok' => 'Confirmado', 'problem' => 'Com problema', 'unknown' => 'Sem confirmação'];
    $failing = array_filter($items, static function ($i) { return 'problem' === $i[1]; });
    echo '<p><strong>' . ($failing ? 'Há pendências de autenticação: não ative campanhas comerciais.' : 'Nenhum problema encontrado nos itens conferidos.') . '</strong></p>';
    echo '<div class="agme-scroll"><table><thead><tr><th>Item</th><th>Estado</th><th>O que significa</th></tr></thead><tbody>';
    foreach ($items as [$label, $state, $text]) echo '<tr><td>' . esc_html($label) . '</td><td><strong>' . esc_html($labels[$state]) . '</strong></td><td>' . esc_html($text) . '</td></tr>';
    echo '</tbody></table></div>';
}

/* wp agme deliverability [arquivo-com-cabecalho] */
if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('agme deliverability', static function ($args) {
        if (!empty($args[0]) && !agme_record_evidence((string) file_get_contents($args[0]))) WP_CLI::error('Cabeçalho sem dados de autenticação.');
        $s = agme_settings();
        $dns = agme_dns_health(substr((string) strrchr($s['from_email'], '@'), 1), $s['dkim_selector']);
        foreach (agme_deliverability_report($dns, agme_queue_health()['counts']['accepted'] ?? 0) as $label => $value) WP_CLI::line("$label: $value");
    });
}
