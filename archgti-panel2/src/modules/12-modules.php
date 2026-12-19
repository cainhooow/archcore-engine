<?php
/** Configurações › Módulos e recursos (MUNDO-205): registro, estado efetivo e alteração segura de recursos opcionais. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Modules;

archpanel2_settings(['id' => 'config-modulos', 'label' => 'Módulos e recursos', 'module' => 'Configurações', 'icon' => 'layout', 'order' => 90, 'cap' => 'manage_woocommerce',
    'help' => 'Ligue ou desligue recursos opcionais da loja. Controles de segurança, auditoria e consistência de pedidos são obrigatórios e não podem ser desligados. Nada é excluído: o histórico e as configurações são preservados.',
    'fields' => static function (): array {
        $out = [];
        foreach (Modules::defs() as $id => $d) {
            $e = Modules::effective($id);
            $status = match ($e['state']) { 'required' => 'Obrigatório', 'enabled' => 'Operando', 'disabled' => 'Desativado', 'unavailable' => 'Indisponível', default => 'Bloqueado' };
            $parts = [$d['description'], 'Estado: ' . $status . ($e['reason'] ? ' — ' . $e['reason'] : '') . '.'];
            if ($d['depends']) $parts[] = 'Depende de: ' . implode(', ', array_map(static fn($x) => Modules::defs()[$x]['label'] ?? $x, $d['depends'])) . '.';
            if ($d['on_disable'] && !$d['required']) $parts[] = 'Ao desativar: ' . $d['on_disable'];
            $out[] = ['key' => Modules::key($id), 'label' => $d['label'], 'type' => $d['required'] ? 'readonly' : 'boolean', 'group' => $d['category'], 'help' => implode(' ', array_filter($parts))];
        }
        return $out;
    },
    'load' => static function (): array {
        $v = [];
        foreach (Modules::defs() as $id => $d) $v[Modules::key($id)] = $d['required'] ? 'Sempre ligado (obrigatório)' : Modules::choice($id);
        return $v;
    },
    'save' => static function (array $values) {
        $desired = [];
        foreach ($values as $key => $on) if (($id = Modules::id((string) $key)) !== null) $desired[$id] = Modules::defs()[$id]['required'] ? true : (bool) $on;
        // Compara com a escolha gravada (não com o estado efetivo): um módulo bloqueado por dependência mantém a escolha.
        $plan = Modules::plan($desired);
        if ($plan instanceof WP_Error) return $plan;
        Modules::apply($plan);
        return true;
    },
]);
