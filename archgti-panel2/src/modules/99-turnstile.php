<?php
/** MUNDO-237: liga/desliga da verificação Turnstile. Chaves ficam só no wp-config.php; aqui nunca aparecem. */
defined('ABSPATH') || exit;
use ArchGTi\MundoM\Core\Security\Turnstile;

if (class_exists(Turnstile::class)) archpanel2_settings(['id' => 'config-turnstile', 'label' => 'Proteção contra mensagens automáticas', 'module' => 'Sistema', 'icon' => 'shield', 'order' => 70, 'cap' => 'manage_options',
    'help' => 'Pede uma confirmação rápida de que quem está usando a loja é uma pessoa. Ligue uma área de cada vez e faça um teste depois de ligar. Se algo der errado, peça ao suporte para desligar tudo de uma vez.',
    'fields' => static fn() => [
        ['key' => 'status', 'label' => 'Situação', 'type' => 'readonly'],
        ['key' => 'login', 'label' => 'Entrada na conta e recuperação de senha', 'type' => 'boolean'],
        ['key' => 'register', 'label' => 'Criação de conta', 'type' => 'boolean'],
        ['key' => 'checkout', 'label' => 'Finalização de compra', 'type' => 'boolean'],
        ['key' => 'forms', 'label' => 'Inscrição em ofertas e avisos de produto', 'type' => 'boolean'],
    ],
    'load' => static function (): array {
        $o = (array) get_option(Turnstile::OPTION, []);
        $areas = ['login', 'register', 'checkout', 'forms'];
        $on = array_filter(array_intersect_key($o, array_flip($areas)));
        $status = defined('MUNDOM_TURNSTILE_OFF') && MUNDOM_TURNSTILE_OFF
            ? 'Desligada pelo suporte.'
            : (!Turnstile::configured() ? 'Ainda não está pronta: fale com o suporte para concluir a configuração.' : ($on ? 'Ligada nas áreas marcadas abaixo.' : 'Pronta, mas nenhuma área está ligada.'));
        return ['status' => $status] + array_combine($areas, array_map(static fn(string $k) => !empty($o[$k]), $areas));
    },
    'save' => static function (array $d) {
        $v = ['login' => !empty($d['login']), 'register' => !empty($d['register']), 'checkout' => !empty($d['checkout']), 'forms' => !empty($d['forms'])];
        if (array_filter($v) && !Turnstile::configured()) return archpanel2_error('A proteção ainda não está pronta. Fale com o suporte antes de ligar.', 422, ['login' => 'Ainda não está pronta.']);
        update_option(Turnstile::OPTION, $v, true);
        return true;
    },
]);
