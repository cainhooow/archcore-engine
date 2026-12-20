<?php
// Testes do conector Google dentro do WordPress real (MariaDB real). Só laboratório: nunca produção.
// Uso: MMR8_MODE=<key|nokey|otherkey> php identity-wp.php   (a chave MM_IDENTITY_KEY do wp-config deve corresponder ao modo)
//   key       : chave K1 definida (≥32 caracteres): selo, estado, status, auditoria, concorrência
//   nokey     : sem MM_IDENTITY_KEY: recusa, configuração anterior preservada, segredo v2 mostra "chave ausente"
//   otherkey  : chave K2 diferente da que selou: segredo v2 mostra ILEGÍVEL
declare(strict_types=1);
$wpLoad = getenv("MMID_WP") ?: "/var/www/html/wp-load.php"; // nome próprio: não sobrescrever o global $wp do WordPress
define("WP_USE_THEMES", false); require $wpLoad;
$mode = getenv('MMR8_MODE') ?: 'key';
$d = WP_PLUGIN_DIR . '/account-manager';
require_once $d . '/engine/vendor/autoload.php'; require_once $d . '/connector/WpdbStore.php'; require_once $d . '/connector/Account.php';
require_once $d . '/connector/Mfa.php'; require_once $d . '/connector/External.php'; require_once $d . '/connector/Connector.php';
use MundoMasculino\Identity\Wp\{Connector, External};

global $wpdb;
$fails = 0; $n = 0;
$ck = static function (string $name, bool $ok, string $extra = '') use (&$fails, &$n): void { $n++; if (!$ok) $fails++; echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok || $extra === '' ? '' : ' :: ' . $extra) . "\n"; };
$CID = '123456789-labr8.apps.googleusercontent.com';
$SEC = 'GOCSPX-synthetic-r8-secret-0001';
$reset = static function () use ($wpdb): void {
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name IN ('mm_identity_google','mm_identity_google_check','mm_identity_secret','mm_identity_mode')");
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'mm\\_g\\_%'");
    Connector::store()->install(); wp_cache_flush();
};
$writeState = static function (string $state, int $exp) use ($wpdb): void {
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", 'mm_g_' . hash('sha256', $state), wp_json_encode(['n' => 'n', 'p' => 'login', 'row' => '', 'to' => '', 'exp' => $exp])));
};
if ($mode === 'key') $reset(); /* só o modo key zera; nokey/otherkey leem o estado deixado pela rodada anterior */
Connector::load();

if ($mode === 'key') {
    echo "== modo key (MM_IDENTITY_KEY definida)\n";
    $ck('chave definida e com ≥32 caracteres', External::keyOutsideDb());
    External::save(false, $CID, $SEC, 'lab');
    $ck('salvar segredo sela (prefixo v2) e não grava texto puro', str_starts_with(External::config()['sec'], 'v2:') && !str_contains((string)get_option(External::OPT), $SEC));
    $ck('segredo recém-salvo abre na mesma requisição e na próxima (estado ok)', External::secretState() === 'ok' && External::open(External::config()['sec']) === $SEC);
    $ck('configurado sem ativo: modo off mantém enabled() falso', External::configured() && !External::enabled());
    $ck('segredo interno criado antes da gravação', Connector::hasInternalSecret());
    // Sem identidade ativa: ligar é recusado, o estado diz o motivo e nenhum botão sai
    try { External::save(true, $CID, null, 'lab'); $ck('modo desligado: ligar o Google é recusado', false); }
    catch (\RuntimeException $e) { $ck('modo desligado: ligar o Google é recusado com o motivo', str_contains($e->getMessage(), 'ainda não foi ligado')); }
    $ck('modo desligado: estado "sem ativação", sem botão', External::readiness()[0] === 'sem_ativacao' && External::button('login') === '');
    update_option(External::OPT, array_merge(External::config(), ['on' => true]), false);
    $ck('opção já marcada com identidade desligada: tela diz que NÃO aparece e não há botão', str_starts_with(External::readiness()[1], 'Ativado, mas') && External::button('login') === '');
    External::save(true, $CID, null, 'lab'); $ck('opção já marcada continua salvável', External::config()['on'] === true);
    update_option('mm_identity_mode', 'enforce');
    $ck('identidade ativa + ligado + credenciais: estado "pronta" e botão no login e no cadastro', External::readiness()[0] === 'pronta' && str_contains(External::button('login'), 'mm-google=start') && str_contains(External::button('register'), 'Cadastrar-se com o Google'));
    External::save(false, $CID, null, 'lab');
    $ck('desligado: estado "desligada", sem botão', External::readiness()[0] === 'desligada' && External::button('login') === '');
    update_option(External::OPT, ['on' => true, 'cid' => $CID, 'sec' => ''], false);
    $ck('sem segredo: estado "incompleta", sem botão', External::readiness()[0] === 'incompleta' && External::button('login') === '');
    External::save(false, $CID, $SEC, 'lab');
    update_option(External::OPT, array_merge(External::config(), ['on' => true, 'cid' => 'invalid']), false);
    $ck('ID inválido com credencial LEGÍVEL e identidade ativa: sem botão, não habilitado', External::secretState() === 'ok' && !External::configured() && !External::enabled() && External::button('login') === '' && External::readiness()[0] === 'invalida');
    try { External::save(false, 'invalid', null, 'lab'); $ck('gravar ID inválido é recusado', false); } catch (\RuntimeException $e) { $ck('gravar ID inválido é recusado', str_contains($e->getMessage(), 'formato inválido')); }
    update_option(External::OPT, ['on' => true, 'cid' => 'xyz', 'sec' => 'v2:AAAA'], false);
    $ck('ID inválido: estado "invalida", sem botão', External::readiness()[0] === 'invalida' && External::button('login') === '');
    External::save(false, $CID, $SEC, 'lab');
    $before = External::config();
    External::save(true, $CID, null, 'lab');
    $ck('manter segredo (null) preserva o selo', External::config()['sec'] === $before['sec']);
    $ck('ativar sem segredo novo funciona quando o selo abre', External::config()['on'] === true);
    External::save(false, $CID, '', 'lab'); $ck('traço/vazio apaga o segredo', External::config()['sec'] === '');
    External::save(false, $CID, $SEC, 'lab');
    // Falha preserva a configuração anterior
    $prev = get_option(External::OPT);
    try { External::save(true, '', '', 'lab'); $ck('ativar sem ID é recusado', false); } catch (\RuntimeException $e) { $ck('ativar sem ID é recusado (mensagem PT-BR)', str_contains($e->getMessage(), 'ID do cliente')); }
    $ck('falha de validação preserva a configuração anterior', get_option(External::OPT) === $prev);
    // Auditoria falhando não transforma gravação em erro
    $wpdb->query('RENAME TABLE ' . $wpdb->prefix . 'mmid_audit TO ' . $wpdb->prefix . 'mmid_audit_r8off');
    try { External::save(false, '987654321-x.apps.googleusercontent.com', $SEC, 'lab'); $ck('falha de auditoria não vira erro e a gravação fica', External::config()['cid'] === '987654321-x.apps.googleusercontent.com'); }
    catch (\Throwable $t) { $ck('falha de auditoria não vira erro e a gravação fica (' . $t->getMessage() . ')', false); }
    $wpdb->query('RENAME TABLE ' . $wpdb->prefix . 'mmid_audit_r8off TO ' . $wpdb->prefix . 'mmid_audit');
    External::save(false, $CID, $SEC, 'lab');
    // Estado: formato exato, uso único, expiração
    $st = bin2hex(random_bytes(32)); $writeState($st, time() + 600);
    $ck('estado válido é consumido uma vez', is_array(External::consumeState($st)));
    $ck('repetição do mesmo estado é recusada (uso único)', External::consumeState($st) === null);
    $old = bin2hex(random_bytes(32)); $writeState($old, time() - 5); $ck('estado vencido é recusado e removido', External::consumeState($old) === null && $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", 'mm_g_' . hash('sha256', $old))) === '0');
    $good = bin2hex(random_bytes(32)); $writeState($good, time() + 600);
    foreach (['', strtoupper($good), substr($good, 0, 63), $good . '0', ' ' . $good, $good . "\n", $good . '%0A', substr($good, 0, 62) . 'G0'] as $bad) {
        $ck('formato inválido não é "limpo" e não consome: ' . json_encode(substr($bad, -4)), External::consumeState($bad) === null);
    }
    $ck('estado íntegro continua disponível depois das tentativas malformadas', is_array(External::consumeState($good)));
    // Segredo selado antes da correção (sem prefixo v2) com chave presente: não ativa e pede digitação
    update_option(External::OPT, ['on' => false, 'cid' => $CID, 'sec' => base64_encode(random_bytes(60))], false);
    $ck('com chave, segredo antigo mostra "digite novamente"', External::secretState() === 'antigo' && str_contains(External::statusRows()['segredo do cliente'], 'digite novamente'));
    try { External::save(true, $CID, null, 'lab'); $ck('com chave, ativar com segredo antigo é recusado', false); } catch (\RuntimeException $e) { $ck('com chave, ativar com segredo antigo é recusado (salvo antes da correção)', str_contains($e->getMessage(), 'antes da correção')); }
    External::save(false, $CID, $SEC, 'lab');
    // Destino de retorno restrito à própria loja
    $home = (string)wp_parse_url(home_url('/'), PHP_URL_HOST);
    $ck('destino externo é descartado', External::safeTarget('https://evil.example.test/x') === '');
    $ck('destino protocolo-relativo é descartado', External::safeTarget('//evil.example.test/x') === '');
    $ck('destino com barra invertida é descartado', External::safeTarget('/\\evil.example.test') === '');
    $ck('javascript: é descartado', External::safeTarget('javascript:alert(1)') === '');
    $ck('caminho interno é aceito', str_contains(External::safeTarget('/minha-conta/'), '/minha-conta/'));
    $ck('URL absoluta do próprio host é aceita', External::safeTarget(home_url('/loja/')) === home_url('/loja/'));
    $ck('host parecido não é aceito', External::safeTarget('https://' . $home . '.evil.example.test/') === '');
    // Cliente apagado no WordPress não deixa conta ativa no motor (MUNDO-30, achado na ativação)
    update_option('mm_identity_mode', 'shadow'); Connector::boot();
    $dpw = wp_generate_password(20); $dem = 'apagar-' . wp_generate_password(6, false) . '@example.invalid'; $duid = wc_create_new_customer($dem, $dem, $dpw);
    $dacc = Connector::store()->find('links', ['provider' => 'wordpress', 'external_id' => (string)$duid])['account_id'] ?? null;
    $ck('cliente novo tem conta no motor', is_int($duid) && $dacc !== null);
    require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($duid);
    $da = Connector::store()->find('accounts', ['id' => $dacc]);
    $ck('apagar o usuário apaga a conta do motor (erased, sem credencial, sem vínculo)', $da && $da['status'] === 'erased' && !Connector::store()->find('credentials', ['account_id' => $dacc]) && !Connector::store()->find('links', ['account_id' => $dacc, 'provider' => 'wordpress']) && !str_contains((string)$da['email'], 'apagar-'));
    update_option('mm_identity_mode', 'off');
    // O que o lojista lê não tem vocabulário técnico (nome de configuração, protocolo, modo interno)
    $tech = '/MM_IDENTITY|OAuth|wp-config|\bmodo\b|migra|motor|enforce|shadow|openid|passkey|token|selo|selagem/iu'; $seen = [];
    foreach ([['on' => true, 'cid' => $CID, 'sec' => ''], ['on' => true, 'cid' => 'xyz', 'sec' => 'v2:AAAA'], ['on' => true, 'cid' => $CID, 'sec' => base64_encode('antigo')], ['on' => false, 'cid' => $CID, 'sec' => '']] as $cfg) { update_option(External::OPT, $cfg, false); foreach (['off', 'enforce'] as $m) { update_option('mm_identity_mode', $m); $seen[] = External::readiness()[1]; $seen[] = External::statusText(); } }
    External::save(false, $CID, $SEC, 'lab'); foreach (['off', 'enforce'] as $m) { update_option('mm_identity_mode', $m); $seen[] = External::statusText(); }
    $ck('textos da tela do lojista sem vocabulário técnico (' . count($seen) . ' estados)', !array_filter($seen, static fn($t) => preg_match($tech, $t)), implode(' | ', array_filter($seen, static fn($t) => preg_match($tech, $t))));
    update_option('mm_identity_mode', 'off');
    // Status: sem "validado" sem troca real
    $rows = External::statusRows();
    $ck('status não afirma validação sem troca real', str_starts_with($rows['validação OAuth'], 'não validada'));
    $ck('status mostra configurado e ativo separados', $rows['configurado'] === 'sim' && $rows['ativo'] === 'não');
    // G1: falha ao criar o usuário da loja depois da conta do motor não deixa sobra; a repetição conclui uma vez
    update_option('mm_identity_mode', 'enforce'); $e = Connector::engine();
    $e->enableProvider(new \MundoMasculino\Identity\Providers\GoogleOidc($CID, 's', 'k', static fn() => [], new class implements \MundoMasculino\Identity\Clock { public function now(): int { return time(); } }));
    $project = new \ReflectionMethod(External::class, 'project'); $mail = 'g1-' . bin2hex(random_bytes(4)) . '@example.test';
    $claims = ['subject' => 'g1-' . bin2hex(random_bytes(6)), 'email' => $mail, 'email_verified' => true];
    $rows = static fn() => (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}mmid_accounts WHERE email = %s", $mail));
    $break = static fn() => []; add_filter('wp_pre_insert_user_data', $break, 99);
    $r = $e->loginExternal('google', $claims, []);
    $ck('G1: projeção que falha não devolve usuário e não deixa conta, vínculo nem sessão', $r['ok'] && $project->invoke(null, $e, (string)$r['account'], $mail, true) === null && $rows() === 0 && !$e->linkedAccount('google', $claims['subject']) && !email_exists($mail));
    remove_filter('wp_pre_insert_user_data', $break, 99);
    $r = $e->loginExternal('google', $claims, []); $u = $project->invoke(null, $e, (string)$r['account'], $mail, true);
    $ck('G1: nova tentativa cria uma conta e um usuário', $u instanceof \WP_User && $rows() === 1 && $e->linkedAccount('google', $claims['subject']) === $r['account']);
    if ($u) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($u->ID); }
    update_option('mm_identity_mode', 'off');
    // Concorrência: escritas simultâneas deixam um selo legível (ver race.php)
} elseif ($mode === 'samekey') {
    echo "== modo samekey (processo novo, mesma chave)\n";
    $ck('selo gravado em outro processo abre com a mesma chave (regressão do segredo ilegível)', External::secretState() === 'ok' && External::open(External::config()['sec']) === $SEC);
} elseif ($mode === 'nokey') {
    echo "== modo nokey (sem MM_IDENTITY_KEY)\n";
    $ck('chave ausente', !External::keyOutsideDb());
    $prev = get_option(External::OPT);
    try { External::save(true, $CID, $SEC, 'lab'); $ck('sem chave, gravar segredo é recusado', false); }
    catch (\RuntimeException $e) { $ck('sem chave, gravar segredo é recusado com mensagem clara', str_contains($e->getMessage(), 'chave de proteção')); }
    $ck('sem chave, nada é gravado (configuração idêntica)', get_option(External::OPT) === $prev);
    $ck('sem chave, o segredo interno não é tocado nem quebra a tela', is_string(Connector::internalSecret()));
    // Segredo v2 existente sem chave
    update_option(External::OPT, ['on' => false, 'cid' => $CID, 'sec' => 'v2:AAAA'], false);
    $ck('segredo v2 sem chave mostra "chave ausente", não ativo', External::secretState() === 'sem_chave' && !External::configured());
    // Segredo selado ANTES da correção (formato sem prefixo, derivação antiga)
    update_option(External::OPT, ['on' => false, 'cid' => $CID, 'sec' => base64_encode(random_bytes(60))], false);
    $ck('segredo antigo (sem prefixo) mostra "digite novamente", sem decifrar', External::secretState() === 'antigo' && str_contains(External::statusRows()['segredo do cliente'], 'digite novamente'));
    try { External::save(true, $CID, null, 'lab'); $ck('sem chave, ativar com segredo antigo é recusado', false); } catch (\RuntimeException $e) { $ck('sem chave, ativar com segredo antigo pede a chave primeiro', str_contains($e->getMessage(), 'chave de proteção')); }
    update_option(External::OPT, $prev, false);
} elseif ($mode === 'otherkey') {
    echo "== modo otherkey (chave K2, diferente da que selou)\n";
    $cfg = External::config();
    update_option('mm_identity_mode', 'enforce');
    $ck('chave trocada: estado "ilegivel" mesmo com identidade ativa, sem botão', External::readiness()[0] === 'ilegivel' && External::button('login') === '');
    $ck('segredo selado com a chave anterior aparece ILEGÍVEL (não ativo)', $cfg['sec'] !== '' && External::secretState() === 'ilegivel' && !External::configured());
    $ck('mensagem pede para digitar de novo', str_contains(External::statusRows()['segredo do cliente'], 'ILEGÍVEL'));
    try { External::save(true, $CID, null, 'lab'); $ck('ativar com segredo ilegível é recusado', false); } catch (\RuntimeException $e) { $ck('ativar com segredo ilegível é recusado', str_contains($e->getMessage(), 'não pode mais ser lido')); }
}
echo "identity-wp[$mode]: " . ($n - $fails) . "/$n checks passed\n";
exit($fails ? 1 : 0);
