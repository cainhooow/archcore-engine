<?php
/**
 * MUNDO-211: funções operacionais com menor privilégio. Segurança vem de capacidades e escopo de objeto no servidor, não de ocultar menu.
 * O módulo `role-workspaces` só controla a criação das funções; capacidades e escopo valem sempre, com ou sem flag.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Roles {
    public const ROLES = [
        'ag_entregador'  => ['Entregador', ['read' => true, 'ap2_driver' => true]],
        'ag_vendedor'    => ['Vendedor', ['read' => true, 'edit_shop_orders' => true, 'ap2_sales' => true]],
        'ag_atendimento' => ['Atendimento', ['read' => true, 'edit_shop_orders' => true, 'ap2_support' => true]],
        'ag_separador'   => ['Separador', ['read' => true, 'ap2_pack' => true]], // telas de separação chegam com MUNDO-206; hoje sem acesso a pedidos
    ];
    public const CAPS = ['ap2_driver', 'ap2_sales', 'ap2_support', 'ap2_pack'];
    public const VERSION = '1';

    public static function boot(): void {
        add_action('init', [self::class, 'ensure'], 5);
        // Auditoria de atribuição e revogação das funções operacionais (quem mudou, em quem, qual função). Sem dados pessoais além do id.
        add_action('set_user_role', static function ($uid, $role, $old) {
            $mine = array_keys(self::ROLES);
            foreach (array_diff((array) $old, (array) $role) as $r) if (in_array($r, $mine, true)) self::audit('revogar-funcao', $uid, $r);
            if (in_array($role, $mine, true) && !in_array($role, (array) $old, true)) self::audit('atribuir-funcao', $uid, $role);
        }, 10, 3);
        add_action('add_user_role', static function ($uid, $role) { if (isset(self::ROLES[$role])) self::audit('atribuir-funcao', $uid, $role); }, 10, 2);
        add_action('remove_user_role', static function ($uid, $role) { if (isset(self::ROLES[$role])) self::audit('revogar-funcao', $uid, $role); }, 10, 2);
    }
    private static function audit(string $action, $uid, string $role): void {
        static $seen = []; $k = $action . $uid . $role . get_current_user_id(); if (isset($seen[$k]) && $seen[$k] === microtime(true) - fmod(microtime(true), 1)) return; // set_role dispara mais de um gancho para a mesma mudança
        $seen[$k] = microtime(true) - fmod(microtime(true), 1); Audit::log($action, 'funcoes', (string) (int) $uid, [$role]); }
    /** Cria/atualiza as funções quando o módulo está ligado. Nunca remove nem rebaixa usuários ao desligar. */
    public static function ensure(): void {
        if (!Modules::enabled('role-workspaces') || get_option('ap2_roles_v') === self::VERSION) return;
        foreach (self::ROLES as $slug => [$label, $caps]) {
            $r = get_role($slug);
            if (!$r) add_role($slug, $label, $caps);
            else foreach ($caps as $c => $g) $r->add_cap($c, $g);
        }
        update_option('ap2_roles_v', self::VERSION, false);
    }
    /** @return array<string,string> id => nome */
    public static function driverUsers(): array {
        $out = [];
        foreach (get_users(['role' => 'ag_entregador', 'number' => 200, 'fields' => ['ID', 'display_name']]) as $u) $out[(string) $u->ID] = $u->display_name;
        return $out;
    }
    /** Usuário precisa ser entregador e não estar ligado a outro cadastro. */
    public static function linkError(int $uid, int $self): ?string {
        $u = get_userdata($uid);
        if (!$u || !in_array('ag_entregador', (array) $u->roles, true)) return 'O usuário precisa ter a função Entregador.';
        $other = get_posts(['post_type' => 'motorista', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 1, 'exclude' => $self ? [$self] : [], 'fields' => 'ids', 'meta_key' => '_ag_user_id', 'meta_value' => $uid]);
        return $other ? 'Este usuário já está ligado a outro motorista.' : null;
    }
    /** Cadastro de motorista do usuário atual (ativo), ou 0. */
    public static function myDriver(?int $uid = null): int {
        $uid ??= get_current_user_id(); if (!$uid || !user_can($uid, 'ap2_driver')) return 0;
        $ids = get_posts(['post_type' => 'motorista', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_ag_user_id', 'meta_value' => $uid]);
        return $ids && (get_post_meta($ids[0], '_status_motorista', true) ?: 'ativo') === 'ativo' ? (int) $ids[0] : 0;
    }
}
