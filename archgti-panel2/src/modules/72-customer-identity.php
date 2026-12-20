<?php
/** MUNDO-229. Administração das contas de clientes do motor de identidade: situação, sessões, auditoria e segurança.
 *  Equipe e administradores NÃO aparecem aqui (continuam no WordPress + MFA do ArchPanel). Nenhum hash, semente ou código é lido ou exibido. */
defined('ABSPATH') || exit;

function ap2_idn_ready(): bool {
    if (!class_exists('\MundoMasculino\Identity\Wp\Connector', false)) {
        $d = WP_PLUGIN_DIR . '/account-manager';
        if (!is_file($d . '/engine/vendor/autoload.php') || !is_file($d . '/connector/Connector.php')) return false;
        require_once $d . '/engine/vendor/autoload.php'; require_once $d . '/connector/WpdbStore.php'; require_once $d . '/connector/Account.php'; require_once $d . '/connector/Mfa.php'; require_once $d . '/connector/External.php'; require_once $d . '/connector/Connector.php';
    }
    try { \MundoMasculino\Identity\Wp\Connector::store()->install(); return true; } catch (\Throwable) { return false; }
}
function ap2_idn_when($t): string { return $t ? wp_date('d/m/Y H:i', (int)$t) : '—'; }
function ap2_idn_actor(): string { return 'wp:' . get_current_user_id(); }

archpanel2_resource([
    'id' => 'contas-clientes', 'label' => 'Contas de clientes', 'singular' => 'Conta', 'module' => 'Sistema', 'icon' => 'users', 'order' => 140,
    'help' => 'Identidade independente dos clientes. A equipe e os administradores seguem pelo WordPress.',
    'caps' => ['list' => 'manage_woocommerce', 'update' => 'manage_options'],
    'columns' => [['key' => 'email', 'label' => 'E-mail'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status'], ['key' => 'authority', 'label' => 'Quem confere a senha'], ['key' => 'factors', 'label' => 'Verificação em 2 etapas'], ['key' => 'sessions', 'label' => 'Sessões ativas']],
    'filters' => [['key' => 'status', 'label' => 'Situação', 'options' => [['value' => 'active', 'label' => 'Ativas'], ['value' => 'suspended', 'label' => 'Suspensas']]]],
    'list' => static function (array $q): array {
        if (!ap2_idn_ready()) return ['total' => 0, 'items' => []];
        $s = \MundoMasculino\Identity\Wp\Connector::store(); $now = time(); $rows = [];
        foreach ($s->all('accounts', []) as $a) {
            if (($q['filters']['status'] ?? '') && $a['status'] !== $q['filters']['status']) continue;
            if ($q['search'] !== '' && mb_stripos((string)$a['email'], $q['search']) === false) continue;
            $f = count(array_filter($s->all('factors', ['account_id' => $a['id']]), static fn($x) => $x['enabled_at'] !== null));
            $n = count(array_filter($s->all('sessions', ['account_id' => $a['id']]), static fn($x) => $x['revoked_at'] === null && (int)$x['expires_at'] > $now));
            $rows[] = ['id' => $a['id'], 'email' => $a['email'], 'status' => $a['status'] === 'active' ? 'Ativa' : ($a['status'] === 'suspended' ? 'Suspensa' : ucfirst((string)$a['status'])), 'authority' => $a['authority'] === 'engine' ? 'Novo sistema de contas' : 'WordPress', 'factors' => $f ? $f . ' ativo(s)' : '—', 'sessions' => $n];
        }
        usort($rows, static fn($x, $y) => strcmp($x['email'], $y['email']));
        return ['total' => count($rows), 'items' => array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'get' => static function (string $id) {
        if (!ap2_idn_ready()) return archpanel2_error('O sistema de contas não está disponível nesta loja.', 404);
        $c = '\MundoMasculino\Identity\Wp\Connector'; $s = $c::store(); $a = $s->find('accounts', ['id' => $id]); if (!$a) return archpanel2_error('Conta não encontrada.', 404);
        $sessions = array_values(array_filter($s->all('sessions', ['account_id' => $id]), static fn($x) => $x['revoked_at'] === null && (int)$x['expires_at'] > time()));
        $audit = array_slice(array_reverse($s->all('audit', ['account_id' => $id])), 0, 40);
        $factors = array_filter($s->all('factors', ['account_id' => $id]), static fn($x) => $x['enabled_at'] !== null);
        $link = $s->find('links', ['account_id' => $id, 'provider' => 'wordpress']);
        return ['_title' => $a['email'], '_active' => $a['status'] === 'active', '_has_factors' => count($factors) > 0, '_sessions' => count($sessions),
            '_panels' => [
                ['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => $a['status'] === 'active' ? 'Ativa' : 'Suspensa'], ['label' => 'Quem confere a senha', 'value' => $a['authority'] === 'engine' ? 'Novo sistema de contas' : 'WordPress'], ['label' => 'Usuário do WordPress', 'value' => $link ? '#' . $link['external_id'] : '—'], ['label' => 'E-mail', 'value' => $a['email_trust'] === 'verified' ? 'Verificado' : 'Herdado'], ['label' => 'Fatores ativos', 'value' => (string)count($factors)]]],
                ['type' => 'table', 'title' => 'Sessões ativas', 'columns' => ['Início', 'Última atividade', 'Expira', 'Método'], 'empty' => 'Nenhuma sessão ativa.', 'rows' => array_map(static fn($x) => ['cells' => [ap2_idn_when($x['created_at']), ap2_idn_when($x['seen_at']), ap2_idn_when($x['expires_at']), (string)($x['amr'] ?: 'senha')]], $sessions)],
                ['type' => 'table', 'title' => 'Auditoria (últimos 40 eventos)', 'columns' => ['Quando', 'Evento'], 'empty' => 'Sem eventos.', 'rows' => array_map(static fn($x) => ['cells' => [ap2_idn_when($x['at']), (string)$x['event']]], $audit)]],
            '_links' => $link ? [['label' => 'Abrir o cliente no WooCommerce', 'legacy' => 'user-edit.php?user_id=' . (int)$link['external_id']]] : []];
    },
    'fields' => [],
    'actions' => [
        'suspender' => ['label' => 'Suspender conta', 'cap' => 'manage_options', 'danger' => true, 'confirm' => 'A conta perde o acesso e todas as sessões caem agora. Os pedidos continuam intactos.', 'visible' => static fn($v) => $v['_active'],
            'run' => static fn(string $id) => ap2_idn_ready() && \MundoMasculino\Identity\Wp\Connector::engine()->operatorStatus($id, 'suspended', ap2_idn_actor()) ? true : archpanel2_error('Não foi possível suspender.')],
        'reativar' => ['label' => 'Reativar conta', 'cap' => 'manage_options', 'confirm' => 'A conta volta a poder entrar com a senha atual.', 'visible' => static fn($v) => !$v['_active'],
            'run' => static fn(string $id) => ap2_idn_ready() && \MundoMasculino\Identity\Wp\Connector::engine()->operatorStatus($id, 'active', ap2_idn_actor()) ? true : archpanel2_error('Não foi possível reativar.')],
        'derrubar-sessoes' => ['label' => 'Encerrar todas as sessões', 'cap' => 'manage_woocommerce', 'confirm' => 'O cliente precisará entrar de novo em todos os aparelhos.', 'visible' => static fn($v) => $v['_sessions'] > 0,
            'run' => static function (string $id) { if (!ap2_idn_ready()) return archpanel2_error('O sistema de contas não está disponível nesta loja.'); \MundoMasculino\Identity\Wp\Connector::engine()->revokeAll($id); \MundoMasculino\Identity\Wp\Connector::engine()->audit('session.operator_revoked_all', $id, [], ['by' => ap2_idn_actor()]); return true; }],
        'zerar-2fa' => ['label' => 'Remover verificação em 2 etapas', 'cap' => 'manage_options', 'danger' => true, 'confirm' => 'Use só depois de confirmar a identidade do cliente por outro meio. O cliente é avisado por e-mail e as sessões caem.', 'visible' => static fn($v) => $v['_has_factors'],
            'run' => static fn(string $id) => ap2_idn_ready() && \MundoMasculino\Identity\Wp\Connector::engine()->operatorResetFactors($id, ap2_idn_actor()) >= 0 ? true : archpanel2_error('Não foi possível remover.')],
    ],
]);

archpanel2_health('Identidade de clientes', static function () {
    if (!ap2_idn_ready()) return [true, 'O sistema de contas não está instalado neste ambiente.'];
    $mode = \MundoMasculino\Identity\Wp\Connector::mode(); $s = \MundoMasculino\Identity\Wp\Connector::store();
    return [true, 'Sistema de contas: ' . ['off' => 'desligado', 'shadow' => 'em preparação', 'enforce' => 'ativo'][$mode] . ' · contas: ' . count($s->all('accounts', [])) . ' · suspensas: ' . count($s->all('accounts', ['status' => 'suspended']))];
});

/** Entrada com o Google e passkeys (MUNDO-30). Padrão: desligado. O segredo do cliente é só de escrita: selado no servidor, nunca exibido nem registrado em auditoria. */
archpanel2_settings([
    'id' => 'entrada-google', 'label' => 'Entrada com o Google', 'module' => 'Sistema', 'icon' => 'key', 'order' => 141, 'cap' => 'manage_options',
    'help' => 'O cliente entra com a conta Google em um toque. Pedimos ao Google só a identificação e o e-mail. Ative depois de publicar a página de privacidade.',
    'fields' => static function (): array {
        $ready = ap2_idn_ready(); $ex = '\MundoMasculino\Identity\Wp\External'; $uri = $ready ? $ex::redirectUri() : add_query_arg('mm-google', 'callback', home_url('/'));
        return [
            ['key' => 'redirect', 'label' => 'Endereço de retorno (copie exatamente no Google Cloud)', 'type' => 'readonly', 'help' => 'No Google Cloud, deixe vazio o campo de origens do JavaScript. ' . ($ready && $ex::keyOutsideDb() ? 'O segredo fica protegido no servidor. Se o suporte mudar essa proteção, digite o segredo de novo.' : 'ATENÇÃO: antes de salvar o segredo, peça ao suporte para ativar a proteção no servidor.')],
            ['key' => 'enabled', 'label' => 'Ativar entrada com o Google', 'type' => 'boolean'],
            ['key' => 'client_id', 'label' => 'ID do cliente (Google Cloud)', 'type' => 'text'],
            ['key' => 'client_secret', 'label' => 'Segredo do cliente (Google Cloud)', 'type' => 'password', 'help' => 'Só de escrita: nunca é exibido. Em branco mantém o atual. Para apagar, digite apenas um traço (-).'],
            ['key' => 'passkeys', 'label' => 'Permitir entrada com chave de acesso (sem senha)', 'type' => 'boolean'],
            ['key' => 'status', 'label' => 'Situação', 'type' => 'readonly'],
        ];
    },
    'load' => static function (): array {
        if (!ap2_idn_ready()) return ['redirect' => add_query_arg('mm-google', 'callback', home_url('/')), 'enabled' => false, 'client_id' => '', 'client_secret' => '', 'passkeys' => false, 'status' => 'O sistema de contas não está disponível nesta loja.'];
        $ex = '\MundoMasculino\Identity\Wp\External'; $c = $ex::config();
        return ['redirect' => $ex::redirectUri(), 'enabled' => $c['on'], 'client_id' => $c['cid'], 'client_secret' => '', 'passkeys' => get_option($ex::OPT_PK, '0') === '1',
            /* O painel pode ser publicado antes do Account Manager novo: sem statusText, mostra o essencial. */
            'status' => method_exists($ex, 'statusText') ? $ex::statusText() : ($ex::enabled() ? 'Ativo' : 'Desligado') . ' · modo ' . \MundoMasculino\Identity\Wp\Connector::mode() . ' · segredo ' . ($c['sec'] === '' ? 'ausente' : ($ex::secretReadable() ? 'configurado' : 'ILEGÍVEL (digite o segredo de novo)'))];
    },
    'save' => static function (array $d) {
        if (!ap2_idn_ready()) return archpanel2_error('O sistema de contas não está disponível nesta loja.');
        $ex = '\MundoMasculino\Identity\Wp\External'; $cid = trim((string)($d['client_id'] ?? '')); $sec = (string)($d['client_secret'] ?? ''); $on = !empty($d['enabled']);
        if ($cid !== '' && !preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $cid)) return new WP_Error('invalid', 'ID do cliente com formato inválido (termina em .apps.googleusercontent.com).');
        $secret = $sec === '' ? null : ($sec === '-' ? '' : $sec); if ($secret !== null && $secret !== '' && strlen($secret) < 16) return new WP_Error('invalid', 'Segredo do cliente muito curto.');
        try { $ex::save($on, $cid, $secret, ap2_idn_actor()); } /* valida, sela e grava em uma etapa; a auditoria já está dentro e não derruba a gravação */
        catch (\RuntimeException $e) { return archpanel2_error($e->getMessage(), 422); }
        catch (\Throwable $t) { error_log('[archpanel2] configuração do Google: ' . get_class($t)); return archpanel2_error('Não foi possível salvar a configuração do Google. Tente de novo.'); }
        update_option($ex::OPT_PK, !empty($d['passkeys']) ? '1' : '0', false);
        return true;
    },
]);
