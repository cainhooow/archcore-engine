<?php
/** MUNDO-237: liga/desliga da verificação Turnstile. Chaves ficam só no wp-config.php; aqui nunca aparecem. */
defined('ABSPATH') || exit;
use ArchGTi\MundoM\Core\Security\Turnstile;

if (class_exists(Turnstile::class)) archpanel2_settings(['id' => 'config-turnstile', 'label' => 'Proteção contra robôs', 'module' => 'Sistema', 'icon' => 'shield', 'order' => 70, 'cap' => 'manage_options',
    'help' => 'Verificação do Cloudflare no login, no cadastro e no pagamento. As chaves sozinhas não protegem nada: ligue cada item abaixo. Comece por um item de cada vez e faça um teste depois de ligar. Para desligar tudo numa emergência, acrescente MUNDOM_TURNSTILE_OFF ao wp-config.php.',
    'fields' => static fn() => [
        ['key' => 'status', 'label' => 'Chaves do Cloudflare', 'type' => 'readonly'],
        ['key' => 'login', 'label' => 'Proteger login e recuperação de senha', 'type' => 'boolean'],
        ['key' => 'register', 'label' => 'Proteger cadastro', 'type' => 'boolean'],
        ['key' => 'checkout', 'label' => 'Proteger o pagamento (checkout)', 'type' => 'boolean'],
    ],
    'load' => static function (): array {
        $o = (array) get_option(Turnstile::OPTION, []);
        return ['status' => defined('MUNDOM_TURNSTILE_OFF') && MUNDOM_TURNSTILE_OFF ? 'Desligado por emergência (wp-config.php)' : (!Turnstile::configured() ? 'Não configuradas: nada é verificado' : (array_filter(array_intersect_key($o, ['login' => 1, 'register' => 1, 'checkout' => 1])) ? 'Configuradas' : 'Configuradas, mas nenhum item está ligado: nada é verificado ainda')),
            'login' => !empty($o['login']), 'register' => !empty($o['register']), 'checkout' => !empty($o['checkout'])];
    },
    'save' => static function (array $d) {
        $v = ['login' => !empty($d['login']), 'register' => !empty($d['register']), 'checkout' => !empty($d['checkout'])];
        if (array_filter($v) && !Turnstile::configured()) return archpanel2_error('Coloque as duas chaves no wp-config.php antes de ligar a proteção.', 422, ['login' => 'Chaves ausentes.']);
        update_option(Turnstile::OPTION, $v, true);
        return true;
    },
]);
