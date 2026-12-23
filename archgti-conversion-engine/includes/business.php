<?php
/**
 * Informações das lojas: fonte única para chat, rodapé, "Sobre Nós", dados estruturados e ArchPanel.
 * Contrato em docs/BUSINESS.md. Nada aqui interfere na compra online.
 */
defined('ABSPATH') || exit;

const AGCE_BUSINESS_TZ = 'America/Sao_Paulo';
const AGCE_DAYS = ['mon' => 'Segunda', 'tue' => 'Terça', 'wed' => 'Quarta', 'thu' => 'Quinta', 'fri' => 'Sexta', 'sat' => 'Sábado', 'sun' => 'Domingo'];

function agce_business_defaults()
{
    $week = [['09:30', '18:00']];
    $late = [['09:30', '19:00']];
    return ['locations' => [
        'registro' => ['name' => 'Registro', 'street' => 'Rua Pará, 380', 'district' => 'Vila São Francisco', 'city' => 'Registro', 'state' => 'SP', 'zip' => '11900-000',
            'phone' => '(13) 99702-4932', 'email' => 'mundomasculino12@gmail.com', 'instagram' => 'https://www.instagram.com/mundomasculino12',
            'hours' => ['mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $late, 'sat' => $late, 'sun' => []],
            'service_hours' => null, 'exceptions' => [], 'closure' => ['from' => '', 'to' => '', 'message' => '']],
        // Horário não confirmado: aparece o endereço, sem estado de aberto/fechado.
        'pariquera' => ['name' => 'Pariquera-Açu', 'street' => 'Av. Doutor Carlos Botelho, 612', 'district' => 'Centro', 'city' => 'Pariquera-Açu', 'state' => 'SP', 'zip' => '',
            'phone' => '(13) 99691-1169', 'email' => '', 'instagram' => '', 'hours' => null, 'service_hours' => null, 'exceptions' => [], 'closure' => ['from' => '', 'to' => '', 'message' => '']],
    ], 'messages' => [
        'greeting_open' => '',
        'greeting_closed' => 'Opa! Agora estamos fora do horário. Pode deixar sua mensagem que respondemos quando voltarmos. A loja online continua aberta.',
        'cta_open' => 'Chamar no WhatsApp',
        'cta_closed' => 'Deixar mensagem no WhatsApp',
    ]];
}

function agce_business()
{
    $saved = get_option('agce_business');
    $data = is_array($saved) && !empty($saved['locations']) ? $saved : agce_business_defaults();
    $data['messages'] = array_merge(agce_business_defaults()['messages'], array_filter((array) ($data['messages'] ?? [])));
    return apply_filters('agce_business', $data);
}

function agce_business_location($id = 'registro')
{
    return agce_business()['locations'][$id] ?? null;
}

/** "09:30-12:00, 13:00-18:00" -> pares válidos e crescentes; texto vazio ou "fechado" -> []. */
function agce_business_ranges($value)
{
    $out = [];
    foreach (is_array($value) ? $value : explode(',', (string) $value) as $part) {
        $pair = is_array($part) ? array_values($part) : array_map('trim', explode('-', trim($part)));
        if (2 !== count($pair) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $pair[0]) || !preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $pair[1]) || $pair[0] >= $pair[1]) continue;
        $out[] = [$pair[0], $pair[1]];
    }
    sort($out);
    // Intervalos sobrepostos viram um só.
    $merged = [];
    foreach ($out as $pair) {
        $last = count($merged) - 1;
        if ($last >= 0 && $pair[0] <= $merged[$last][1]) $merged[$last][1] = max($merged[$last][1], $pair[1]); else $merged[] = $pair;
    }
    return $merged;
}

/** Regra do dia: fechamento temporário > exceção (data ou MM-DD anual) > semana. */
function agce_business_day(array $location, DateTimeImmutable $day, $kind = 'store')
{
    $date = $day->format('Y-m-d');
    $closure = $location['closure'] ?? [];
    if (!empty($closure['from']) && $date >= $closure['from'] && (empty($closure['to']) || $date <= $closure['to']))
        return ['ranges' => [], 'special' => (string) ($closure['message'] ?: 'Fechada temporariamente'), 'temporary' => true];
    $found = null;
    foreach ((array) ($location['exceptions'] ?? []) as $exception) {
        if ($exception['date'] === $date) { $found = $exception; break; }
        if ($exception['date'] === $day->format('m-d')) $found = $exception;
    }
    if ($found) return ['ranges' => agce_business_ranges('service' === $kind && is_array($found['service_hours'] ?? null) ? $found['service_hours'] : ($found['hours'] ?? [])), 'special' => (string) ($found['label'] ?: 'Horário especial'), 'temporary' => false];
    $week = 'service' === $kind && is_array($location['service_hours'] ?? null) ? $location['service_hours'] : ($location['hours'] ?? []);
    return ['ranges' => agce_business_ranges($week[strtolower($day->format('D'))] ?? []), 'special' => '', 'temporary' => false];
}

/**
 * Períodos de funcionamento prontos para o navegador (épocas em segundos). null = horário não informado.
 * Quarenta dias cobrem com folga a vida de uma página em cache.
 */
function agce_business_schedule($id = 'registro', $kind = 'store', $now = null, $days = 40)
{
    $location = agce_business_location($id);
    if (!$location) return null;
    $zone = new DateTimeZone(AGCE_BUSINESS_TZ);
    $start = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($zone)->setTime(0, 0);
    $open = $special = [];
    $week = 'service' === $kind && is_array($location['service_hours'] ?? null) ? $location['service_hours'] : ($location['hours'] ?? null);
    if (!is_array($week)) {
        // Sem horário semanal só se sabe o estado durante um fechamento temporário em vigor.
        if (empty(agce_business_day($location, $start, $kind)['temporary'])) return null;
        $to = (string) ($location['closure']['to'] ?? '');
        if ($to) $days = min($days, (int) $start->diff(new DateTimeImmutable($to, $zone))->days + 1);
    }
    for ($i = 0; $i < $days; $i++) {
        $day = $start->modify("+$i day");
        $rule = agce_business_day($location, $day, $kind);
        if ('' !== $rule['special']) $special[$day->format('Y-m-d')] = $rule['special'];
        foreach ($rule['ranges'] as [$from, $to]) {
            $at = static fn($time) => $day->setTime((int) substr($time, 0, 2), (int) substr($time, 3, 2))->getTimestamp();
            $open[] = [$at($from), $at($to)];
        }
    }
    return ['open' => $open, 'special' => (object) $special, 'until' => $start->modify("+$days day")->getTimestamp(), 'tz' => AGCE_BUSINESS_TZ];
}

/** Estado no instante pedido: open, closed ou unknown; closes_at/next_open em épocas. */
function agce_business_status($id = 'registro', $kind = 'store', $now = null)
{
    $now = $now ?? time();
    $schedule = agce_business_schedule($id, $kind, $now);
    if (!$schedule) return ['state' => 'unknown', 'closes_at' => null, 'next_open' => null, 'special' => ''];
    $special = ((array) $schedule['special'])[(new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone(AGCE_BUSINESS_TZ))->format('Y-m-d')] ?? '';
    foreach ($schedule['open'] as [$from, $to]) {
        if ($now >= $to) continue;
        return $now >= $from ? ['state' => 'open', 'closes_at' => $to, 'next_open' => null, 'special' => $special]
            : ['state' => 'closed', 'closes_at' => null, 'next_open' => $from, 'special' => $special];
    }
    return ['state' => 'closed', 'closes_at' => null, 'next_open' => null, 'special' => $special];
}

/** "Seg a qui: 09:30–18:00 · Sex e sáb: 09:30–19:00 · Dom: fechado". */
function agce_business_week_text(array $location)
{
    if (!is_array($location['hours'] ?? null)) return '';
    $groups = [];
    foreach (array_keys(AGCE_DAYS) as $day) {
        $ranges = agce_business_ranges($location['hours'][$day] ?? []);
        $text = $ranges ? implode(' e ', array_map(static fn($r) => $r[0] . '–' . $r[1], $ranges)) : 'fechado';
        $last = count($groups) - 1;
        if ($last >= 0 && $groups[$last][1] === $text) $groups[$last][0][] = $day; else $groups[] = [[$day], $text];
    }
    $short = static fn($d) => mb_substr(AGCE_DAYS[$d], 0, 3);
    return implode(' · ', array_map(static function ($g) use ($short) {
        [$days, $text] = $g;
        $label = $short($days[0]);
        if (count($days) > 1) $label .= (2 === count($days) ? ' e ' : ' a ') . mb_strtolower($short(end($days)));
        return "$label: $text";
    }, $groups));
}

/* ---------- gravação (ArchPanel e tela própria usam a mesma validação) ---------- */

/** AAAA-MM-DD ou MM-DD (anual) que exista no calendário. */
function agce_business_valid_date($value)
{
    if (!is_string($value) || !preg_match('/^(?:(\d{4})-)?(\d{2})-(\d{2})$/D', $value, $m)) return false;
    return checkdate((int) $m[2], (int) $m[3], (int) ($m[1] ?: 2000));
}

/** Linhas da tela própria que seriam descartadas: não salvar, para um erro de digitação não virar "fechado". */
function agce_business_input_errors(array $input)
{
    $errors = [];
    $bad = static function ($text) {
        $text = trim((string) $text);
        if ('' === $text || 'fechado' === mb_strtolower($text)) return false;
        foreach (explode(',', $text) as $part) if (!agce_business_ranges($part)) return true;
        return false;
    };
    foreach ((array) ($input['locations'] ?? []) as $id => $row) {
        foreach (['hours', 'service_hours'] as $key) foreach ((array) ($row[$key] ?? []) as $day => $text)
            if (is_string($text) && $bad($text)) $errors[] = "$id, " . (AGCE_DAYS[$day] ?? $day) . ": $text";
        if (!is_string($row['exceptions'] ?? null)) continue;
        foreach (array_filter(array_map('trim', explode("\n", $row['exceptions']))) as $line) {
            $p = preg_split('/\s+/', $line, 3);
            if (!agce_business_valid_date($p[0]) || $bad($p[1] ?? '')) $errors[] = "$id, feriado: $line";
        }
    }
    return $errors;
}

function agce_business_sanitize(array $input)
{
    $current = agce_business();
    $date = static fn($v) => agce_business_valid_date($v) && 10 === strlen($v) ? $v : '';
    $locations = [];
    foreach ((array) ($input['locations'] ?? []) as $id => $row) {
        $id = sanitize_key($id);
        if (!$id) continue;
        // Campo ausente na entrada (outra tela) mantém o valor gravado.
        $old = (array) ($current['locations'][$id] ?? []);
        $row = (array) $row + array_intersect_key($old, array_flip(['whatsapp', 'legal_name', 'tax_id', 'social_links']));
        $clean = [];
        foreach (['name', 'street', 'district', 'city', 'state', 'zip', 'phone', 'whatsapp', 'legal_name', 'tax_id'] as $key) $clean[$key] = sanitize_text_field($row[$key] ?? '');
        $clean['social_links'] = [];
        foreach ((array) ($row['social_links'] ?? []) as $key => $url) $clean['social_links'][sanitize_key($key)] = esc_url_raw((string) $url, ['https']);
        $clean['email'] = sanitize_email($row['email'] ?? '');
        $clean['instagram'] = esc_url_raw($row['instagram'] ?? '', ['https']);
        foreach (['hours', 'service_hours'] as $key) {
            $week = $row[$key] ?? null;
            $clean[$key] = null;
            // Texto vazio em todos os dias = não informado; listas vazias = fechada a semana toda.
            if (is_array($week) && array_filter($week, static fn($v) => '' !== $v && null !== $v)) foreach (array_keys(AGCE_DAYS) as $day) $clean[$key][$day] = agce_business_ranges($week[$day] ?? []);
        }
        $exceptions = $row['exceptions'] ?? [];
        // Uma por linha: "2026-12-24 09:30-13:00 Véspera" ou "12-25 fechado Natal".
        if (is_string($exceptions)) $exceptions = array_map(static function ($line) use ($old) {
            $p = preg_split('/\s+/', trim($line), 3);
            $line = ['date' => $p[0] ?? '', 'hours' => $p[1] ?? '', 'label' => $p[2] ?? ''];
            foreach ((array) ($old['exceptions'] ?? []) as $e) if ($e['date'] === $line['date'] && isset($e['service_hours'])) $line['service_hours'] = $e['service_hours'];
            return $line;
        }, explode("\n", $exceptions));
        $clean['exceptions'] = [];
        foreach ((array) $exceptions as $e) {
            if (!agce_business_valid_date($e['date'] ?? '')) continue;
            $clean['exceptions'][] = ['date' => $e['date'], 'hours' => agce_business_ranges($e['hours'] ?? []),
                'service_hours' => isset($e['service_hours']) ? agce_business_ranges($e['service_hours']) : null, 'label' => sanitize_text_field($e['label'] ?? '')];
        }
        $clean['closure'] = ['from' => $date($row['closure']['from'] ?? ''), 'to' => $date($row['closure']['to'] ?? ''), 'message' => sanitize_text_field($row['closure']['message'] ?? '')];
        $locations[$id] = $clean;
    }
    $messages = [];
    foreach (array_keys(agce_business_defaults()['messages']) as $key) $messages[$key] = sanitize_text_field($input['messages'][$key] ?? $current['messages'][$key] ?? '');
    $identity = [];
    foreach (['trade_name', 'legal_name', 'tax_id', 'state_registration'] as $key) $identity[$key] = sanitize_text_field($input['identity'][$key] ?? $current['identity'][$key] ?? '');
    return ['identity' => $identity, 'locations' => $locations ?: $current['locations'], 'messages' => $messages];
}

function agce_business_save(array $input)
{
    update_option('agce_business', agce_business_sanitize($input), true);
    // Páginas em cache carregam os períodos: renovar.
    do_action('litespeed_purge_all');
    delete_post_meta_by_key('_elementor_element_cache');
}

/* ---------- vitrine ---------- */

/** O estado nunca é impresso no HTML: o navegador calcula a partir dos períodos. */
function agce_business_enqueue()
{
    if (wp_script_is('agce-business', 'enqueued')) return;
    $data = [];
    foreach (agce_business()['locations'] as $id => $location) $data[$id] = ['store' => agce_business_schedule($id), 'service' => agce_business_schedule($id, 'service')];
    wp_enqueue_script('agce-business', plugins_url('assets/business.js', __DIR__), [], AGCE_VERSION, true);
    wp_add_inline_script('agce-business', 'window.agceBusiness=' . wp_json_encode($data) . ';', 'before');
    wp_enqueue_style('agce-business', plugins_url('assets/business.css', __DIR__), [], AGCE_VERSION);
}
add_action('wp_enqueue_scripts', 'agce_business_enqueue');

function agce_business_status_html($id)
{
    $location = agce_business_location($id);
    $text = $location ? agce_business_week_text($location) : '';
    return $text ? '<span class="agce-hours"><span class="agce-open-state" data-agce-status="' . esc_attr($id) . '"></span><span>' . esc_html($text) . '</span></span>' : '';
}

function agce_business_cards()
{
    $html = '';
    foreach (agce_business()['locations'] as $id => $l) {
        $address = implode(', ', array_filter([$l['street'], $l['district'], $l['city'] . '/' . $l['state'], $l['zip'] ? 'CEP ' . $l['zip'] : '']));
        $html .= '<div class="agce-store"><h3>Loja ' . esc_html($l['name']) . '</h3><p>' . esc_html($address) . '</p>' . agce_business_status_html($id) . '<p>';
        $links = [];
        if ($l['phone']) $links[] = '<a href="tel:+55' . esc_attr(preg_replace('/\D/', '', $l['phone'])) . '">' . esc_html($l['phone']) . '</a>';
        if ($l['email']) $links[] = '<a href="mailto:' . esc_attr($l['email']) . '">' . esc_html($l['email']) . '</a>';
        if ($l['instagram']) $links[] = '<a href="' . esc_url($l['instagram']) . '" target="_blank" rel="noopener">Instagram</a>';
        $html .= implode(' · ', $links) . '</p></div>';
    }
    return '<section class="agce-stores" aria-label="Nossas lojas"><h2>Nossas lojas</h2>' . $html . '</section>';
}
add_shortcode('agce_lojas', 'agce_business_cards');

add_filter('the_content', static function ($content) {
    if (doing_action('wp_head') || !is_page('sobre-nos') || get_the_ID() !== get_queried_object_id() || has_shortcode($content, 'agce_lojas') || false !== strpos($content, 'agce-stores')) return $content;
    return $content . agce_business_cards();
}, 99);

/* Rodapé (modelo do Elementor): horário logo abaixo do endereço que ele já mostra. */
add_filter('elementor/widget/render_content', static function ($content) {
    if (is_admin() || false !== strpos($content, 'agce-hours')) return $content;
    $text = html_entity_decode(wp_strip_all_tags($content));
    foreach (agce_business()['locations'] as $id => $location) {
        $street = trim(preg_replace('/^(R\.|Rua|Av\.|Avenida)\s+/u', '', $location['street']));
        if ($street && false !== mb_stripos($text, $street) && mb_strlen($text) < 160) return $content . agce_business_status_html($id);
    }
    return $content;
}, 20);

/* Dados estruturados na inicial e em "Sobre Nós". */
function agce_business_schema()
{
    $schema = [];
    $names = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];
    foreach (agce_business()['locations'] as $id => $l) {
        $node = ['@type' => 'ClothingStore', '@id' => home_url('/#loja-' . $id), 'name' => get_bloginfo('name') . ' – ' . $l['name'], 'url' => home_url('/'),
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $l['street'] . ' - ' . $l['district'], 'addressLocality' => $l['city'], 'addressRegion' => $l['state'], 'postalCode' => $l['zip'], 'addressCountry' => 'BR'])];
        if ($l['phone']) $node['telephone'] = '+55' . preg_replace('/\D/', '', $l['phone']);
        if ($l['email']) $node['email'] = $l['email'];
        if ($l['instagram']) $node['sameAs'] = [$l['instagram']];
        foreach ((array) ($l['hours'] ?? []) as $day => $ranges) foreach (agce_business_ranges($ranges) as [$from, $to])
            $node['openingHoursSpecification'][] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $names[$day], 'opens' => $from, 'closes' => $to];
        foreach ((array) $l['exceptions'] as $e) {
            if (10 !== strlen($e['date']) || $e['date'] < wp_date('Y-m-d')) continue;
            $range = agce_business_ranges($e['hours'])[0] ?? ['00:00', '00:00'];
            $node['specialOpeningHoursSpecification'][] = ['@type' => 'OpeningHoursSpecification', 'validFrom' => $e['date'], 'validThrough' => $e['date'], 'opens' => $range[0], 'closes' => $range[1]];
        }
        $schema[] = $node;
    }
    return ['@context' => 'https://schema.org', '@graph' => agce_identity_graph($schema, is_front_page())];
}
add_action('wp_head', static function () {
    if (is_front_page() || is_page('sobre-nos')) echo '<script type="application/ld+json">' . wp_json_encode(agce_business_schema(), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
});

/* ---------- administração (o ArchPanel do Codex usa a mesma rota e agce_business_save) ---------- */

function agce_business_screen()
{
    if (!current_user_can('manage_woocommerce')) return;
    if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($_POST['agce_business']) && check_admin_referer('agce_business')) {
        $input = wp_unslash((array) $_POST['agce_business']);
        $errors = agce_business_input_errors($input);
        if ($errors) echo '<div class="notice notice-error"><p>Nada foi salvo. Corrija: ' . esc_html(implode(' | ', $errors)) . '</p></div>';
        else {
            agce_business_save($input);
            echo '<div class="notice notice-success"><p>Informações das lojas salvas.</p></div>';
        }
    }
    $data = agce_business();
    $field = static fn($name, $value, $label) => '<p><label>' . esc_html($label) . '<br><input class="regular-text" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"></label></p>';
    $text = static fn($ranges) => implode(', ', array_map(static fn($r) => implode('-', $r), agce_business_ranges($ranges)));
    echo '<div class="wrap"><h1>Lojas e horários</h1><p>Horários no fuso de São Paulo. Formato: 09:30-18:00 (dois períodos separados por vírgula). Dia vazio = fechado; todos vazios = horário não informado.</p><form method="post">';
    wp_nonce_field('agce_business');
    foreach ($data['locations'] as $id => $l) {
        $base = "agce_business[locations][$id]";
        echo '<h2>' . esc_html($l['name']) . '</h2>';
        foreach (['name' => 'Nome', 'street' => 'Rua e número', 'district' => 'Bairro', 'city' => 'Cidade', 'state' => 'UF', 'zip' => 'CEP', 'phone' => 'Telefone', 'email' => 'E-mail', 'instagram' => 'Instagram'] as $key => $label) echo $field("{$base}[$key]", $l[$key], $label);
        foreach (['hours' => 'Horário da loja', 'service_hours' => 'Horário de atendimento no WhatsApp (vazio = igual à loja)'] as $key => $title) {
            echo '<fieldset><legend><strong>' . esc_html($title) . '</strong></legend>';
            foreach (AGCE_DAYS as $day => $label) echo $field("{$base}[$key][$day]", $text($l[$key][$day] ?? []), $label);
            echo '</fieldset>';
        }
        $lines = implode("\n", array_map(static fn($e) => trim($e['date'] . ' ' . ($text($e['hours']) ? str_replace(' ', '', $text($e['hours'])) : 'fechado') . ' ' . $e['label']), $l['exceptions']));
        echo '<p><label>Feriados e horários especiais (um por linha: 2026-12-24 09:30-13:00 Véspera, ou 12-25 fechado Natal)<br><textarea rows="4" class="large-text" name="' . esc_attr("{$base}[exceptions]") . '">' . esc_textarea($lines) . '</textarea></label></p>';
        echo $field("{$base}[closure][from]", $l['closure']['from'], 'Fechamento temporário: início (AAAA-MM-DD)') . $field("{$base}[closure][to]", $l['closure']['to'], 'Fim (vazio = sem previsão)') . $field("{$base}[closure][message]", $l['closure']['message'], 'Mensagem do fechamento');
    }
    echo '<h2>Mensagens do WhatsApp</h2>';
    foreach (['greeting_closed' => 'Saudação fora do horário', 'cta_open' => 'Botão no horário', 'cta_closed' => 'Botão fora do horário'] as $key => $label) echo $field("agce_business[messages][$key]", $data['messages'][$key], $label);
    submit_button('Salvar');
    echo '</form></div>';
}
add_action('admin_menu', static function () { add_submenu_page('woocommerce', 'Lojas e horários', 'Lojas e horários', 'manage_woocommerce', 'agce-business', 'agce_business_screen'); });
add_action('archpanel/register', static function ($registry) {
    if (is_object($registry) && method_exists($registry, 'route')) $registry->route('store-hours', ['label' => 'Lojas e horários', 'capability' => 'manage_woocommerce', 'icon' => 'clock', 'render' => 'agce_business_screen']);
});
