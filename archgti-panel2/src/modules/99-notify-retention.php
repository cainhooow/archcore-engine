<?php
/** MUNDO-158: por quanto tempo o painel guarda os avisos internos da equipe. Não afeta dados de clientes nem consentimento. */
defined('ABSPATH') || exit;

archpanel2_settings(['id' => 'config-historico-avisos', 'label' => 'Histórico de notificações da equipe', 'module' => 'Configurações', 'icon' => 'bell', 'order' => 72, 'cap' => 'manage_options',
    'help' => 'Por quantos dias o painel guarda as notificações internas (sino e central). As mais antigas são apagadas todos os dias. Isto não altera pedidos, clientes nem registros de segurança.',
    'fields' => static fn() => [['key' => 'days', 'label' => 'Guardar por (dias)', 'type' => 'integer', 'min' => 7, 'max' => 365, 'help' => 'Entre 7 e 365. O padrão é 90.']],
    'load' => static fn() => ['days' => (string) max(7, min(365, (int) get_option('archpanel2_notify_retention', 90)))],
    'save' => static function (array $d) {
        $days = (int) ($d['days'] ?? 0);
        if ($days < 7 || $days > 365) return archpanel2_error('Informe de 7 a 365 dias.', 422, ['days' => 'De 7 a 365.']);
        update_option('archpanel2_notify_retention', $days, false);
        \ArchGTi\Panel2\Audit::log('notify.retention', 'config-historico-avisos', '', ['days' => $days]);
        return true;
    },
]);
