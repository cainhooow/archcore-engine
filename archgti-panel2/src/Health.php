<?php
/**
 * MUNDO-214: saúde operacional da loja inteira. Verificações limitadas (tempo e quantidade), executadas pelo cron do WordPress a cada 15 minutos
 * ou sob demanda, guardadas como retrato com horário e evidência. Alertas pelo serviço de notificações existente, uma vez por mudança de estado.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Health {
    public const OPT = 'ap2_health_snapshot', HOOK = 'ap2_health_run', HIST = 'ap2_health_history', CONFIRM = 2, STATES = ['ok' => 'OK', 'warn' => 'Atenção', 'fail' => 'Falha', 'unknown' => 'Não verificável'];
    /** id => [área, rótulo, impacto comercial, ação recomendada, tela] */
    public const META = [
        'storefront' => ['Loja', 'Vitrine responde', 'Clientes não conseguem navegar nem comprar.', 'Verifique hospedagem, cache e plugins recentes.', 'sistema'],
        'checkout' => ['Loja', 'Checkout responde', 'Nenhuma venda é concluída.', 'Teste o checkout e revise plugins de pagamento e cache.', 'fluid-checkout'],
        'pagbank' => ['Pagamentos', 'PagBank', 'Cartão, Pix e boleto param de funcionar.', 'Revise credenciais e pedidos que falharam.', 'pagamentos'],
        'melhor_envio' => ['Entrega', 'Melhor Envio', 'Sem cotação nem etiqueta de transportadora.', 'Reconecte a conta e confira peso/medidas.', 'entrega-diagnostico'],
        'delirevey' => ['Entrega', 'Entrega própria (Delirevey)', 'Entrega da loja sem motorista ou sem forma de entrega.', 'Cadastre motorista ativo e confira zonas.', 'entregas-loja'],
        'email' => ['E-mails', 'Fila de e-mails e tarefas', 'Confirmações e avisos atrasam ou não saem.', 'Revise a fila e a conexão SMTP.', 'smtp-conexoes'],
        'catalog' => ['Catálogo', 'Catálogo publicado', 'Produtos sem foto, preço ou estoque coerente vendem pior.', 'Corrija na qualidade do catálogo.', 'qualidade-do-catalogo'],
        'modules' => ['Módulos', 'Módulos prontos para o cliente', 'Recurso ligado que o cliente não consegue usar.', 'Complete a configuração indicada.', 'modulos'],
        'cron' => ['Sistema', 'Agendador do WordPress', 'Tarefas agendadas (avisos, campanhas) atrasam.', 'Confirme o cron do servidor.', 'sistema'],
        'glitchtip' => ['Sistema', 'Monitoramento de erros (GlitchTip)', 'Erros em produção passam despercebidos.', 'Configure o DSN no plugin de monitoramento.', 'sistema'],
    ];

    private static function get(string $url, int $t = 5): array {
        $s = microtime(true); $r = wp_remote_get($url, ['timeout' => $t, 'redirection' => 2, 'sslverify' => true, 'user-agent' => 'ArchPanel2-Health']);
        $ms = (int) round((microtime(true) - $s) * 1000);
        return is_wp_error($r) ? [0, $ms, $r->get_error_message()] : [(int) wp_remote_retrieve_response_code($r), $ms, ''];
    }
    private static function plugin(string $needle): bool { foreach ((array) get_option('active_plugins', []) as $p) if (str_contains($p, $needle)) return true; return false; }
    private static function res(string $state, string $ev): array { return ['state' => $state, 'evidence' => $ev]; }

    public static function checks(): array {
        global $wpdb;
        return [
            'storefront' => static function () { [$c, $ms, $e] = self::get(home_url('/')); return $c >= 200 && $c < 400 ? self::res($ms > 3000 ? 'warn' : 'ok', "HTTP $c em $ms ms") : self::res('fail', $c ? "HTTP $c em $ms ms" : 'Sem resposta: ' . mb_substr($e, 0, 120)); },
            'checkout' => static function () { $u = wc_get_checkout_url(); [$c, $ms, $e] = self::get($u); return $c >= 200 && $c < 400 ? self::res($ms > 4000 ? 'warn' : 'ok', "HTTP $c em $ms ms") : self::res('fail', $c ? "HTTP $c em $ms ms" : 'Sem resposta: ' . mb_substr($e, 0, 120)); },
            'pagbank' => static function () {
                if (!self::plugin('pagbank')) return self::res('unknown', 'Plugin PagBank inativo.');
                $gws = array_filter(WC()->payment_gateways()->payment_gateways(), static fn($g) => stripos($g->id, 'pagbank') !== false && $g->enabled === 'yes');
                if (!$gws) return self::res('fail', 'Nenhum meio PagBank habilitado no checkout.');
                $failed = count(wc_get_orders(['limit' => 100, 'return' => 'ids', 'status' => ['failed'], 'date_created' => '>' . (time() - DAY_IN_SECONDS), 'payment_method' => array_keys($gws)]));
                return self::res($failed >= 5 ? 'warn' : 'ok', count($gws) . ' meio(s) habilitado(s); ' . $failed . ' pedido(s) com falha nas últimas 24 h. Credenciais não são exibidas nem testadas aqui (sem cobrança de teste).');
            },
            'melhor_envio' => static function () {
                if (!self::plugin('melhor-envio')) return self::res('unknown', 'Plugin Melhor Envio inativo.');
                $tok = self::melhor_envio_token(); return $tok ? self::res('ok', 'Plugin ativo e conta conectada (token presente; validade não é consultada).') : self::res('fail', 'Plugin ativo, mas sem conta conectada.');
            },
            'delirevey' => static function () {
                if (!Modules::enabled('own-delivery')) return self::res('unknown', 'Módulo de entregas da loja desligado.');
                $n = count(get_posts(['post_type' => 'motorista', 'post_status' => 'publish', 'numberposts' => 100, 'meta_key' => '_status_motorista', 'meta_value' => 'ativo', 'fields' => 'ids']));
                $has = false; foreach (\WC_Shipping_Zones::get_zones() as $z) foreach ($z['shipping_methods'] as $m) if ($m->enabled === 'yes' && stripos($m->id, 'motorista') !== false) $has = true;
                if (!$n) return self::res('fail', 'Nenhum motorista ativo cadastrado.'); return self::res($has ? 'ok' : 'warn', $n . ' motorista(s) ativo(s); ' . ($has ? 'forma de entrega própria ativa em zona.' : 'nenhuma zona com a entrega própria ativa.'));
            },
            'email' => static function () use ($wpdb) {
                if (!function_exists('as_get_scheduled_actions')) return self::res('unknown', 'Agendador de ações indisponível.');
                $failed = count(as_get_scheduled_actions(['status' => \ActionScheduler_Store::STATUS_FAILED, 'per_page' => 50, 'date' => gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS), 'date_compare' => '>='], 'ids'));
                $late = count(as_get_scheduled_actions(['status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 50, 'date' => gmdate('Y-m-d H:i:s', time() - 900), 'date_compare' => '<='], 'ids'));
                $st = $failed >= 10 || $late >= 25 ? 'fail' : ($failed || $late >= 5 ? 'warn' : 'ok');
                return self::res($st, $failed . ' ação(ões) com falha em 24 h; ' . $late . ' pendente(s) atrasada(s) há mais de 15 min' . (function_exists('fluentMailGetSettings') ? '; FluentSMTP ativo.' : '; SMTP não detectado.'));
            },
            'catalog' => static function () use ($wpdb) {
                $pub = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish'");
                $noimg = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_thumbnail_id' WHERE p.post_type='product' AND p.post_status='publish' AND (m.meta_value IS NULL OR m.meta_value='')");
                $noprice = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_price' WHERE p.post_type='product' AND p.post_status='publish' AND (m.meta_value IS NULL OR m.meta_value='')");
                if (!$pub) return self::res('fail', 'Nenhum produto publicado.');
                return self::res($noimg || $noprice ? 'warn' : 'ok', $pub . ' publicado(s); ' . $noimg . ' sem foto; ' . $noprice . ' sem preço.');
            },
            'modules' => static function () {
                $bad = array_keys(array_filter(Modules::defs(), static fn($d, $id) => Modules::choice($id) && !Modules::enabled($id), ARRAY_FILTER_USE_BOTH)); $ps = Pickup::status(); $notes = [];
                if ($bad) $notes[] = 'bloqueados por dependência: ' . implode(', ', $bad);
                if (in_array($ps['code'], ['no_hours', 'no_capacity', 'full'], true)) $notes[] = 'retirada agendada: ' . $ps['text'];
                if (Modules::enabled('incidents') && (int) get_option(Incidents::OPT_DCAP, 0) < 1) $notes[] = 'reagendamento pelo cliente sem capacidade diária (não é oferecido)';
                return self::res($notes ? 'warn' : 'ok', $notes ? implode('; ', $notes) . '.' : 'Todos os módulos ligados estão prontos para uso.');
            },
            'cron' => static function () {
                if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) $mode = 'cron externo'; else $mode = 'cron do WordPress';
                $next = wp_next_scheduled(self::HOOK); $overdue = 0; foreach ((array) _get_cron_array() as $ts => $_) if ($ts < time() - 1800) $overdue++;
                return self::res($overdue > 3 ? 'fail' : ($overdue ? 'warn' : 'ok'), $mode . '; ' . $overdue . ' grupo(s) de tarefas atrasados há mais de 30 min; próxima verificação ' . ($next ? wp_date('H:i', $next) : 'não agendada') . '.');
            },
            'glitchtip' => static function () {
                if (!self::plugin('wp-sentry')) return self::res('unknown', 'Plugin de monitoramento não está ativo neste site.');
                $php = (defined('WP_SENTRY_PHP_DSN') && WP_SENTRY_PHP_DSN !== '') || (defined('WP_SENTRY_DSN') && WP_SENTRY_DSN !== '');
                $browser = defined('WP_SENTRY_BROWSER_DSN') && WP_SENTRY_BROWSER_DSN !== '';
                if (!$php && $browser) return self::res('warn', 'DSN do navegador configurado; o DSN de PHP (servidor) não: erros do servidor não são enviados.');
                $dsn = $php;
                return $dsn ? self::res('ok', 'Plugin ativo e DSN configurado. Quantidade de erros não é consultada (a API exige token que este painel não guarda).') : self::res('warn', 'Plugin ativo sem DSN: erros não são enviados.');
            },
        ];
    }

    /** Executa tudo com tempo total limitado (25 s); o que não couber fica "não verificável" com o motivo. */
    /** O plugin guarda o token na opção do ambiente ativo (produção/sandbox); só a presença é lida, nunca o valor. */
    public static function melhor_envio_token(): bool {
        $env = (string) get_option('wpmelhorenvio_token_environment', 'production');
        return (bool) get_option($env === 'sandbox' ? 'wpmelhorenvio_token_sandbox' : 'wpmelhorenvio_token', '');
    }

    public static function run(): array {
        $prev = self::snapshot()['checks'] ?? []; $out = []; $deadline = microtime(true) + 25;
        foreach (self::checks() as $id => $fn) {
            if (microtime(true) > $deadline) { $out[$id] = ['state' => 'unknown', 'evidence' => 'Tempo limite da rodada atingido; tentará de novo na próxima.'] + ($prev[$id] ?? []); $out[$id]['ts'] = time(); continue; }
            try { $r = $fn(); } catch (\Throwable $e) { $r = self::res('unknown', 'Erro ao verificar: ' . mb_substr($e->getMessage(), 0, 100)); }
            $was = $prev[$id] ?? null; $r['ts'] = time(); $same = $was && $was['state'] === $r['state'];
            $r['since'] = $same ? ($was['since'] ?? $was['ts']) : time();
            // Falso positivo: uma falha isolada só alerta na segunda rodada seguida com o mesmo estado ruim.
            $bad = in_array($r['state'], ['warn', 'fail'], true); $r['streak'] = $bad && $same ? ((int) ($was['streak'] ?? 1)) + 1 : 1;
            if ($bad && $r['streak'] === self::CONFIRM) self::alert($id, $r);
            if ($r['state'] === 'ok' && $was && in_array($was['state'], ['warn', 'fail'], true)) { if ((int) ($was['streak'] ?? 1) >= self::CONFIRM) self::recovered($id, $r, $was); self::log($id, 'ok', $r['evidence']); }
            elseif (!$same && $bad) self::log($id, $r['state'], $r['evidence']);
            $out[$id] = $r;
        }
        update_option(self::OPT, ['ts' => time(), 'checks' => $out], false);
        return $out;
    }
    /** Um alerta por mudança de estado: a chave inclui o instante em que o estado começou, então repetir a rodada não duplica. */
    private static function alert(string $id, array $r): void {
        $m = self::META[$id]; Notifications::emit('saude:' . $id . ':' . $r['state'] . ':' . $r['since'], ['category' => 'sistema', 'priority' => $r['state'] === 'fail' ? 3 : 2, 'title' => $m[1] . ': ' . mb_strtolower(self::STATES[$r['state']]), 'body' => $r['evidence'] . ' ' . $m[3], 'link' => $m[4]]);
    }
    private static function recovered(string $id, array $r, array $was): void {
        $m = self::META[$id]; Notifications::emit('saude:' . $id . ':recuperado:' . $r['ts'], ['category' => 'sistema', 'priority' => 1, 'title' => $m[1] . ': recuperado', 'body' => $r['evidence'], 'link' => $m[4]]);
    }
    /** Histórico curto de transições (últimas 60), sem PII: apenas id do ponto, novo estado, evidência já sanitizada e horário. */
    private static function log(string $id, string $state, string $ev): void {
        $h = get_option(self::HIST, []); $h = is_array($h) ? $h : []; array_unshift($h, ['id' => $id, 'state' => $state, 'ev' => mb_substr($ev, 0, 160), 'ts' => time()]);
        update_option(self::HIST, array_slice($h, 0, 60), false);
    }
    public static function history(): array { $h = get_option(self::HIST, []); return is_array($h) ? $h : []; }
    public static function snapshot(): array { $s = get_option(self::OPT, []); return is_array($s) ? $s : []; }
    public static function boot(): void {
        add_action(self::HOOK, [self::class, 'run']);
        add_filter('cron_schedules', static fn($s) => $s + ['ap2_15min' => ['interval' => 900, 'display' => 'A cada 15 minutos']]);
        add_action('init', static function () { if (!wp_next_scheduled(self::HOOK)) wp_schedule_event(time() + 120, 'ap2_15min', self::HOOK); });
    }
}
