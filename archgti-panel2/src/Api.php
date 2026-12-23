<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Contrato REST archpanel/v2. Toda rota exige sessão (o cookie só vale com nonce, o que cobre CSRF)
 * e a capacidade declarada pela tela; operações por item passam também por `object_cap`.
 */
final class Api {
    private const NS = 'archpanel/v2';

    public static function boot(): void {
        add_action('rest_api_init', [self::class, 'routes']);
        add_filter('rest_post_dispatch', static function ($response, $server, $request) {
            if (str_starts_with($request->get_route(), '/' . self::NS)) {
                $response->header('Cache-Control', 'private, no-store, max-age=0');
                $response->header('X-LiteSpeed-Cache-Control', 'no-cache');
            }
            return $response;
        }, 10, 3);
    }

    public static function routes(): void {
        $team = static function () {
            if (!is_user_logged_in()) return \archpanel2_error('Sua sessão expirou. Entre novamente.', 401);
            return current_user_can('archpanel_access') ? true : \archpanel2_error('Acesso negado.', 403);
        };
        $add = static function (string $path, string $methods, callable $callback) use ($team): void {
            register_rest_route(self::NS, $path, ['methods' => $methods, 'permission_callback' => $team, 'callback' => static function (\WP_REST_Request $r) use ($callback) {
                try {
                    return $callback($r);
                } catch (\WC_Data_Exception $e) {
                    return \archpanel2_error(wp_strip_all_tags($e->getMessage()), 422);
                } catch (\Throwable $e) {
                    error_log('[archpanel2] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
                    return \archpanel2_error('Não foi possível concluir a operação. Veja o registro de erros.', 500);
                }
            }]);
        };
        // Minha agenda (Visão geral): a função vive no módulo agenda, que carrega sob demanda.
        $add('/agenda/month', 'GET', static function (\WP_REST_Request $r) { Registry::all(); return function_exists('ap2_agenda_month') ? ap2_agenda_month($r) : \archpanel2_error('Agenda indisponível.', 404); });
        $id = '(?P<screen>[a-z0-9-]+)';
        $item = '(?P<item>[A-Za-z0-9_.\-]+)';
        $add('/schema', 'GET', [self::class, 'schema']);
        $add('/preferences', 'POST', [self::class, 'preferences']);
        $add('/legacy/open', 'POST', static function (\WP_REST_Request $r) {
            if (!current_user_can('archpanel_legacy')) return \archpanel2_error('Seu usuário não está autorizado a abrir a administração legada.', 403);
            $path = ltrim(sanitize_text_field((string) $r->get_param('path')), '/');
            if (str_contains($path, '..') || str_contains($path, '://')) return \archpanel2_error('Endereço inválido.', 422);
            // A rota legada funciona antes de fechar o caminho direto.
            if (preg_match('/(^|\/)(theme-editor|plugin-editor)\.php(?:[?]|$)/i', $path)) return \archpanel2_error('Editores de arquivo bloqueados.', 403);
            $ready = Routing::prepareAlias();
            if ($ready instanceof \WP_Error) return $ready;
            $ok = Routing::grant();
            return $ok instanceof \WP_Error ? $ok : ['url' => Routing::legacyUrl($path)];
        });
        $add('/notifications', 'GET', [Notifications::class, 'list']);
        $add('/notifications/read', 'POST', [Notifications::class, 'read']);
        $add('/notifications/preferences', 'GET', [Notifications::class, 'readPreferences']);
        $add('/notifications/preferences', 'POST', [Notifications::class, 'savePreferences']);
        $add('/push', 'GET', [Push::class, 'status']);
        $add('/push/subscribe', 'POST', [Push::class, 'subscribe']);
        $add('/push/revoke', 'POST', [Push::class, 'revoke']);
        $add('/push/test', 'POST', [Push::class, 'test']);
        $add('/push/diag', 'POST', [Push::class, 'diagnose']);
        $add('/lookup/' . $id, 'GET', [self::class, 'lookup']);
        $add('/upload', 'POST', [self::class, 'upload']);
        $add("/r/$id", 'GET', [self::class, 'listing']);
        $add("/r/$id", 'POST', [self::class, 'create']);
        $add("/r/$id/new", 'GET', [self::class, 'blank']);
        $add("/r/$id/bulk", 'POST', [self::class, 'bulk']);
        $history = '/r/(?P<screen>posts|paginas|padroes-sincronizados|menus-de-blocos)/(?P<item>[1-9][0-9]*)/revisoes';
        $add($history, 'GET', [PostRevisions::class, 'read']);
        $add($history, 'POST', static fn($r) => self::locked('r:' . $r['screen'] . ':' . $r['item'], static fn() => PostRevisions::restore($r)));
        $add("/r/$id/$item", 'GET', [self::class, 'read']);
        $add("/r/$id/$item", 'PUT', [self::class, 'update']);
        $add("/r/$id/$item", 'DELETE', [self::class, 'delete']);
        $add("/r/$id/$item/actions/(?P<action>[a-z0-9-]+)", 'POST', [self::class, 'action']);
        $add("/settings/$id", 'GET', [self::class, 'settingsRead']);
        $add("/settings/$id", 'PUT', [self::class, 'settingsSave']);
        $add("/view/$id", 'GET', [self::class, 'view']);
        $add("/view/$id/actions/(?P<action>[a-z0-9-]+)", 'POST', [self::class, 'viewAction']);
    }

    /** Editores visuais (telas com href) abrem em documento próprio: o servidor redireciona antes de entregar o painel (mesma regra do cliente, sem baixar o JS da SPA só para sair dela). */
    public static function editorRedirect(string $tail): ?string {
        $parts = array_values(array_filter(explode('/', trim($tail, '/')), 'strlen'));
        if (!$parts) return null;
        $def = Registry::get($parts[0]);
        if (!$def || empty($def['href']) || ($def['component'] ?? '') === 'season' || $def['type'] === 'settings' || !self::can($def, 'list')) return null;
        $item = $parts[1] ?? '';
        return (string) $def['href'] . ($item !== '' && $item !== 'novo' ? '?id=' . rawurlencode($item) : '');
    }
    private static function can(array $def, string $verb): bool {
        $cap = $def['type'] === 'resource' ? ($def['caps'][$verb] ?? null) : ($def['cap'] ?? null);
        return $cap !== null && current_user_can($cap);
    }
    private static function screen(\WP_REST_Request $r, string $type, string $verb = 'list'): array|\WP_Error {
        $def = Registry::get((string) $r['screen'], $type);
        if (!$def) return \archpanel2_error('Tela não encontrada.', 404);
        return self::can($def, $verb) ? $def : \archpanel2_error('Você não tem permissão para esta operação.', 403);
    }
    private static function allowed(array $def, string $verb, string $item): true|\WP_Error {
        if (isset($def['object_cap']) && !($def['object_cap'])($verb, $item)) return \archpanel2_error('Você não tem permissão sobre este registro.', 403);
        return true;
    }
    private static function fields(array $def, ?string $item): array {
        $fields = $def['fields'] ?? [];
        return is_callable($fields) ? $fields($item) : $fields;
    }
    /** Ações podem ser declaradas por closure, resolvida só quando a tela é pedida. */
    private static function actionList(array $def): array {
        $list = $def['actions'] ?? [];
        return $list instanceof \Closure ? $list() : $list;
    }
    /** Trava por registro: ler, conferir a revisão e gravar acontecem sem outro pedido no meio. */
    private static function locked(string $key, callable $run): mixed {
        global $wpdb;
        $name = 'ap2_' . md5($wpdb->prefix . $key);
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $name))) return \archpanel2_error('Outra gravação está em andamento neste registro. Tente de novo.', 409);
        try { return $run(); } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); }
    }
    private static function actions(array $def, ?array $values = null): array {
        $out = [];
        foreach (self::actionList($def) as $key => $action) {
            if (!current_user_can($action['cap'] ?? $def['caps']['update'] ?? $def['cap'] ?? 'manage_options')) continue;
            if ($values !== null && isset($action['visible']) && !($action['visible'])($values)) continue;
            $fields = $action['fields'] ?? [];
            $out[] = ['id' => $key, 'label' => $action['label'], 'confirm' => $action['confirm'] ?? '', 'danger' => !empty($action['danger']), 'bulk' => !empty($action['bulk']), 'featured' => !empty($action['featured']),
                'fields' => is_callable($fields) ? $fields($values) : $fields];
        }
        return $out;
    }
    private static function body(\WP_REST_Request $r): array { return (array) $r->get_json_params(); }
    /** Revisão por conteúdo: impede sobrescrever uma alteração feita em outra aba ou tela. */
    private static function revision(array $values, array $fields): string {
        return hash('sha256', (string) wp_json_encode(self::editable($values, $fields)));
    }

    /** Só o que a pessoa edita entra na detecção de conflito: campos calculados (somente leitura) podem mudar sozinhos. */
    private static function editable(array $values, array $fields): array {
        $out = [];
        foreach ($fields as $f) {
            $k = $f['key'];
            if (($f['type'] ?? '') === 'readonly' || !array_key_exists($k, $values)) continue;
            $out[$k] = ($f['type'] ?? '') === 'repeater' ? array_map(static fn($row) => self::editable((array) $row, $f['fields']), (array) $values[$k]) : $values[$k];
        }
        ksort($out);
        return $out;
    }

    public static function schema(): array {
        $screens = [];
        foreach (Registry::all() as $def) {
            if (!self::can($def, 'list')) continue;
            $screen = ['href' => $def['href'] ?? '', 'id' => $def['id'], 'type' => $def['type'], 'label' => $def['label'], 'module' => $def['module'], 'icon' => $def['icon'], 'nav' => (bool) $def['nav'], 'create' => isset($def['create']) && self::can($def, 'create'), 'singular' => $def['singular'] ?? $def['label'], 'help' => $def['help'] ?? '', 'component' => $def['component'] ?? '', 'workspace' => self::workspace($def), 'group' => self::navGroup($def)];
            $screens[] = $screen;
        }
        $prefs = get_user_meta(get_current_user_id(), 'archpanel2_prefs', true);
        $prefs = is_array($prefs) ? $prefs : [];
        // Preferência nunca amplia acesso: favoritos e recentes de telas hoje proibidas ficam guardados, mas não saem.
        $allowed = array_flip(array_column($screens, 'id'));
        $creatable = array_column($screens, 'create', 'id'); // atalhos de ação ("Novo produto") valem só enquanto a conta puder criar
        if (isset($prefs['favorites'])) $prefs['favorites'] = array_values(array_filter((array) $prefs['favorites'], static fn($f) => isset($allowed[preg_replace('#/novo$#', '', (string) ($f['id'] ?? ''))]) && (!str_ends_with((string) $f['id'], '/novo') || !empty($creatable[substr($f['id'], 0, -5)]))));
        if (isset($prefs['recent'])) $prefs['recent'] = array_values(array_filter((array) $prefs['recent'], static fn($id) => isset($allowed[$id])));
        return ['screens' => $screens, 'preferences' => (object) $prefs];
    }
    /** Links do detalhe: aceita `screen`+`id` (atalho dos módulos) e entrega `to`, que é o que a interface abre. */
    private static function links(array $links): array {
        $out = [];
        foreach (array_values($links) as $l) {
            if (!is_array($l)) continue;
            if (isset($l['screen']) && !isset($l['to'])) { $l['to'] = $l['screen'] . (isset($l['id']) && $l['id'] !== '' ? '/' . rawurlencode((string) $l['id']) : ''); unset($l['screen'], $l['id']); }
            $out[] = $l;
        }
        return $out;
    }
    /** Subgrupo dentro da área Entregas e retirada: o dia a dia, os cadastros e a configuração ficam separados. */
    private static function navGroup(array $def): string {
        if (self::workspace($def) !== 'entrega') return '';
        if (in_array($def['id'], ['agenda', 'separacao', 'retiradas', 'entregas-loja', 'minhas-entregas'], true)) return 'Dia a dia';
        if (in_array($def['id'], ['motoristas', 'entrega-propria-zonas'], true)) return 'Cadastros';
        return 'Configuração';
    }
    /** Área de trabalho do menu. A tela pode declarar `workspace`; sem isso, vale o módulo registrado no SDK. */
    private static function workspace(array $def): string {
        if (isset($def['workspace'])) return (string) $def['workspace'];
        $byId = ['cupons' => 'vendas', 'motoristas' => 'entrega', 'entrega-propria-zonas' => 'entrega', 'entrega-propria-opcoes' => 'entrega',
            'meu-perfil' => 'config', 'vendas-resumo' => 'analises', 'vendas-origem' => 'analises', 'vendas-produtos' => 'analises', 'vendas-clientes' => 'analises',
            'vendas-pagamento' => 'analises', 'vendas-horarios' => 'analises', 'vendas-situacao' => 'analises', 'vendas-estoque' => 'analises', 'vendas-engajamento' => 'analises'];
        $byModule = ['Início' => 'visao', 'Vendas' => 'vendas', 'Catálogo' => 'catalogo', 'Relacionamento' => 'clientes', 'Marketing' => 'marketing',
            'Relatórios' => 'analises', 'Análises' => 'analises', 'Conteúdo' => 'loja', 'Configurações' => 'config', 'Entrega' => 'entrega', 'Pagamentos' => 'config',
            'E-mails' => 'config', 'E-mails da loja' => 'config', 'Impostos' => 'config', 'Negócio' => 'config', 'Privacidade' => 'config'];
        return $byId[$def['id']] ?? $byModule[$def['module']] ?? 'tecnica';
    }
    public static function preferences(\WP_REST_Request $r): array|\WP_Error {
        $clean = Fields::validate([['key' => 'theme', 'type' => 'select', 'options' => \archpanel2_options(['light' => 'Claro', 'dark' => 'Escuro', 'system' => 'Sistema'])], ['key' => 'collapsed', 'type' => 'boolean']], array_diff_key(self::body($r), ['favorites' => 1, 'recent' => 1, 'widgets' => 1]), false);
        if ($clean instanceof \WP_Error) return $clean;
        $body = self::body($r);
        $permitted = static function ($id): bool {
            $action = is_string($id) && str_ends_with($id, '/novo'); // atalho de ação: tela + /novo
            $def = is_string($id) ? Registry::get($action ? substr($id, 0, -5) : $id) : null;
            return $def && self::can($def, 'list') && (!$action || (isset($def['create']) && self::can($def, 'create')));
        };
        if (isset($body['favorites'])) {
            if (!is_array($body['favorites']) || count($body['favorites']) > 24) return \archpanel2_error('Use no máximo 24 favoritos.', 422);
            $clean['favorites'] = [];
            foreach ($body['favorites'] as $favorite) {
                $id = is_array($favorite) ? ($favorite['id'] ?? null) : null;
                if (!$permitted($id)) return \archpanel2_error('Favorito inválido ou sem permissão.', 422);
                $label = is_string($favorite['label'] ?? null) ? mb_substr(sanitize_text_field($favorite['label']), 0, 40) : '';
                $clean['favorites'][$id] = ['id' => $id] + ($label !== '' ? ['label' => $label] : []);
            }
            $clean['favorites'] = array_values($clean['favorites']);
        }
        if (isset($body['widgets'])) {
            // Ordem e visibilidade do dashboard; só os blocos conhecidos, cada um uma vez.
            $known = ['agenda', 'kpis', 'grafico', 'atencao', 'avisos', 'favoritos', 'pedidos', 'vendidos', 'google'];
            if (!is_array($body['widgets'])) return \archpanel2_error('Painel inválido.', 422);
            $clean['widgets'] = [];
            foreach ($body['widgets'] as $widget) {
                $id = is_array($widget) ? ($widget['id'] ?? null) : null;
                if (!in_array($id, $known, true)) return \archpanel2_error('Bloco do painel inválido.', 422);
                $size = $widget['size'] ?? null;
                if ($size !== null && !in_array($size, ['small', 'medium', 'large'], true)) return \archpanel2_error('Tamanho do bloco inválido.', 422);
                $clean['widgets'][$id] = ['id' => $id, 'on' => !empty($widget['on'])] + ($size ? ['size' => $size] : []);
            }
            $clean['widgets'] = array_values($clean['widgets']);
        }
        if (isset($body['recent'])) $clean['recent'] = array_slice(array_values(array_unique(array_filter((array) $body['recent'], $permitted))), 0, 8);
        $prefs = (array) get_user_meta(get_current_user_id(), 'archpanel2_prefs', true);
        update_user_meta(get_current_user_id(), 'archpanel2_prefs', array_merge(array_filter($prefs, static fn($k) => is_string($k), ARRAY_FILTER_USE_KEY), $clean));
        return ['ok' => true];
    }
    public static function lookup(\WP_REST_Request $r): array|\WP_Error {
        $lookup = Registry::getLookup((string) $r['screen']);
        if (!$lookup) return \archpanel2_error('Busca não encontrada.', 404);
        if (!current_user_can($lookup['cap'])) return \archpanel2_error('Acesso negado.', 403);
        $ids = array_filter(array_map('intval', explode(',', (string) $r->get_param('ids'))));
        return ['items' => ($lookup['search'])(sanitize_text_field((string) $r->get_param('search')), $ids)];
    }
    public static function upload(\WP_REST_Request $r): array|\WP_Error {
        if (!current_user_can('upload_files')) return \archpanel2_error('Você não pode enviar arquivos.', 403);
        $files = $r->get_file_params();
        if (empty($files['file']) || !empty($files['file']['error'])) return \archpanel2_error('Nenhum arquivo recebido ou arquivo grande demais.');
        $allowed = ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4'];
        $check = wp_check_filetype_and_ext($files['file']['tmp_name'], $files['file']['name'], $allowed);
        if (empty($check['type'])) return \archpanel2_error('Tipo de arquivo não permitido. Use imagem, PDF ou MP4.', 415);
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $_FILES['file'] = $files['file'];
        $id = media_handle_upload('file', 0, [], ['test_form' => false, 'mimes' => $allowed]);
        if (is_wp_error($id)) return \archpanel2_error($id->get_error_message());
        Audit::log('enviar', 'media', $id);
        return ['id' => $id, 'label' => get_the_title($id), 'image' => (string) wp_get_attachment_image_url($id, 'thumbnail')];
    }

    public static function listing(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource');
        if ($def instanceof \WP_Error) return $def;
        $filters = [];
        $defined = is_callable($def['filters'] ?? null) ? ($def['filters'])() : ($def['filters'] ?? []);
        foreach ($defined as $filter) {
            $value = (string) $r->get_param($filter['key']);
            if ($value !== '' && in_array($value, array_column($filter['options'], 'value'), true)) $filters[$filter['key']] = $value;
        }
        $query = ['page' => max(1, min(10000, (int) $r->get_param('page') ?: 1)), 'per_page' => max(1, min(100, (int) $r->get_param('per_page') ?: 20)),
            'search' => substr(sanitize_text_field((string) $r->get_param('search')), 0, 100), 'filters' => $filters];
        $result = ($def['list'])($query);
        if ($result instanceof \WP_Error) return $result;
        $summary = is_callable($def['summary'] ?? null) ? ($def['summary'])($query) : [];
        return $result + ['summary' => $summary, 'page' => $query['page'], 'per_page' => $query['per_page'], 'columns' => $def['columns'], 'filters' => $defined,
            'singular' => $def['singular'] ?? $def['label'], 'label' => $def['label'], 'help' => $def['help'] ?? '',
            'can' => ['create' => isset($def['create']) && self::can($def, 'create'), 'open' => isset($def['get'])],
            'bulk' => array_values(array_filter(self::actions($def), static fn($a) => $a['bulk']))];
    }
    public static function blank(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource', 'create');
        if ($def instanceof \WP_Error) return $def;
        if (!isset($def['create'])) return \archpanel2_error('Criação não disponível.', 405);
        $fields = self::fields($def, null);
        return ['fields' => $fields, 'values' => (object) ($def['defaults'] ?? []), 'singular' => $def['singular'] ?? $def['label'], 'label' => $def['label'], 'wizard' => self::wizard($def), 'editor' => $def['editor'] ?? null];
    }
    /** Passo a passo opcional da tela: lista de etapas, ou closure que as monta na hora. */
    private static function wizard(array $def): ?array {
        $wizard = $def['wizard'] ?? null;
        return is_callable($wizard) ? $wizard() : $wizard;
    }
    private static function record(array $def, string $item): array|\WP_Error {
        $values = ($def['get'])($item);
        if ($values instanceof \WP_Error) return $values;
        $fields = self::fields($def, $item);
        return ['id' => $item, 'values' => $values, 'fields' => $fields, 'revision' => self::revision($values, $fields),
            'title' => $values['_title'] ?? ($def['singular'] ?? $def['label']), 'panels' => $values['_panels'] ?? [], 'links' => self::links($values['_links'] ?? []),
            'singular' => $def['singular'] ?? $def['label'], 'label' => $def['label'], 'panelsLast' => !empty($def['panels_last']), 'editor' => $def['editor'] ?? null, 'wizard' => self::wizard($def),
            'can' => ['update' => isset($def['update']) && self::can($def, 'update') && (self::allowed($def, 'update', $item) === true),
                'delete' => isset($def['delete']) && self::can($def, 'delete') && (self::allowed($def, 'delete', $item) === true)],
            'actions' => self::actions($def, $values)];
    }
    public static function read(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource');
        if ($def instanceof \WP_Error) return $def;
        if (!isset($def['get'])) return \archpanel2_error('Detalhe não disponível.', 405);
        $ok = self::allowed($def, 'read', (string) $r['item']);
        return $ok === true ? self::record($def, (string) $r['item']) : $ok;
    }
    public static function create(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource', 'create');
        if ($def instanceof \WP_Error) return $def;
        if (!isset($def['create'])) return \archpanel2_error('Criação não disponível.', 405);
        $data = Fields::validate(self::fields($def, null), (array) (self::body($r)['values'] ?? []), true);
        if ($data instanceof \WP_Error) return $data;
        $id = ($def['create'])($data);
        if ($id instanceof \WP_Error) return $id;
        Audit::log('criar', $def['id'], $id, array_keys($data));
        return ['id' => (string) $id];
    }
    public static function update(\WP_REST_Request $r): array|\WP_Error {
        return self::locked('r:' . $r['screen'] . ':' . $r['item'], static fn() => self::doUpdate($r));
    }
    private static function doUpdate(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource', 'update');
        if ($def instanceof \WP_Error) return $def;
        $item = (string) $r['item'];
        if (!isset($def['update'], $def['get'])) return \archpanel2_error('Edição não disponível.', 405);
        $ok = self::allowed($def, 'update', $item);
        if ($ok !== true) return $ok;
        $current = self::record($def, $item);
        if ($current instanceof \WP_Error) return $current;
        $body = self::body($r);
        if (!hash_equals($current['revision'], (string) ($body['revision'] ?? ''))) return \archpanel2_error('Este registro mudou enquanto você editava. Recarregue antes de salvar.', 409);
        $data = Fields::validate($current['fields'], (array) ($body['values'] ?? []), false);
        if ($data instanceof \WP_Error) return $data;
        $result = ($def['update'])($item, $data);
        if ($result instanceof \WP_Error) return $result;
        Audit::log('editar', $def['id'], $item, array_keys($data));
        return self::record($def, $item);
    }
    public static function delete(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource', 'delete');
        if ($def instanceof \WP_Error) return $def;
        $item = (string) $r['item'];
        if (!isset($def['delete'])) return \archpanel2_error('Exclusão não disponível.', 405);
        $ok = self::allowed($def, 'delete', $item);
        if ($ok !== true) return $ok;
        if (!$r->get_param('confirm')) return \archpanel2_error('Confirme a exclusão.', 428);
        $result = ($def['delete'])($item);
        if ($result instanceof \WP_Error) return $result;
        Audit::log('excluir', $def['id'], $item);
        return ['ok' => true];
    }
    private static function runAction(array $def, string $key, ?string $item, \WP_REST_Request $r): array|\WP_Error {
        $action = self::actionList($def)[$key] ?? null;
        if (!$action) return \archpanel2_error('Ação não encontrada.', 404);
        if (!current_user_can($action['cap'] ?? $def['caps']['update'] ?? $def['cap'] ?? 'manage_options')) return \archpanel2_error('Você não tem permissão para esta ação.', 403);
        if ($item !== null) {
            $ok = self::allowed($def, 'update', $item);
            if ($ok !== true) return $ok;
        }
        $body = self::body($r);
        if (!empty($action['confirm']) && empty($body['confirm'])) return \archpanel2_error('Confirmação necessária.', 428);
        $values = $item !== null && isset($def['get']) ? ($def['get'])($item) : null;
        if ($values instanceof \WP_Error) return $values;
        if ($values !== null && isset($action['visible']) && !($action['visible'])($values)) return \archpanel2_error('Ação indisponível no estado atual.', 409);
        $fields = $action['fields'] ?? [];
        $data = Fields::validate(is_callable($fields) ? $fields($values) : $fields, (array) ($body['values'] ?? []), true);
        if ($data instanceof \WP_Error) return $data;
        $result = $item !== null ? ($action['run'])($item, $data) : ($action['run'])($data);
        if ($result instanceof \WP_Error) return $result;
        Audit::log($key, $def['id'], (string) $item, array_keys($data));
        return is_array($result) ? $result + ['ok' => true] : ['ok' => true];
    }
    public static function action(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource');
        return $def instanceof \WP_Error ? $def : self::runAction($def, (string) $r['action'], (string) $r['item'], $r);
    }
    public static function bulk(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'resource');
        if ($def instanceof \WP_Error) return $def;
        $body = self::body($r);
        $key = sanitize_key($body['action'] ?? '');
        if (empty($def['actions'][$key]['bulk'])) return \archpanel2_error('Ação em massa não disponível.', 404);
        $ids = array_slice(array_values(array_unique(array_map('strval', (array) ($body['ids'] ?? [])))), 0, 100);
        if (!$ids) return \archpanel2_error('Selecione ao menos um registro.');
        $done = 0;
        $failed = [];
        foreach ($ids as $item) {
            $result = self::runAction($def, $key, $item, $r);
            if ($result instanceof \WP_Error) $failed[] = '#' . $item . ': ' . $result->get_error_message();
            else $done++;
        }
        return ['done' => $done, 'failed' => $failed];
    }

    public static function settingsRead(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'settings');
        if ($def instanceof \WP_Error) return $def;
        $values = ($def['load'])();
        if ($values instanceof \WP_Error) return $values;
        $fields = self::fields($def, null);
        return ['label' => $def['label'], 'help' => $def['help'] ?? '', 'fields' => $fields, 'values' => (object) $values, 'revision' => self::revision($values, $fields)];
    }
    public static function settingsSave(\WP_REST_Request $r): array|\WP_Error {
        return self::locked('s:' . $r['screen'], static fn() => self::doSettingsSave($r));
    }
    private static function doSettingsSave(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'settings');
        if ($def instanceof \WP_Error) return $def;
        $current = self::settingsRead($r);
        if ($current instanceof \WP_Error) return $current;
        $body = self::body($r);
        if (!hash_equals($current['revision'], (string) ($body['revision'] ?? ''))) return \archpanel2_error('As configurações mudaram em outro lugar. Recarregue antes de salvar.', 409);
        $data = Fields::validate($current['fields'], (array) ($body['values'] ?? []), false);
        if ($data instanceof \WP_Error) return $data;
        $result = ($def['save'])($data + (array) $current['values']);
        if ($result instanceof \WP_Error) return $result;
        Audit::log('configurar', $def['id'], '', array_keys($data));
        return self::settingsRead($r);
    }
    public static function view(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'view');
        if ($def instanceof \WP_Error) return $def;
        $params = array_map('sanitize_text_field', array_filter($r->get_query_params(), 'is_string'));
        $blocks = ($def['blocks'])($params);
        if ($blocks instanceof \WP_Error) return $blocks;
        $filters = $def['filters'] ?? [];
        return ['label' => $def['label'], 'help' => $def['help'] ?? '', 'blocks' => $blocks, 'actions' => self::actions($def), 'filters' => is_callable($filters) ? $filters() : $filters];
    }
    public static function viewAction(\WP_REST_Request $r): array|\WP_Error {
        $def = self::screen($r, 'view');
        return $def instanceof \WP_Error ? $def : self::runAction($def, (string) $r['action'], null, $r);
    }
}
