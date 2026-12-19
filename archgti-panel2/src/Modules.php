<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Registro versionado de módulos e recursos configuráveis (MUNDO-205).
 * Flag NÃO é permissão: quem pode alterar é decidido pela capacidade da tela; aqui só se decide se o recurso está operando.
 * Regras no servidor: obrigatório nunca desliga, dependências/incompatibilidades, fluxos em andamento impedem desligar.
 */
final class Modules {
    public const OPTION = 'archpanel2_modules';
    public const SCHEMA = 1;
    private static array $defs = [];

    /** id estável (a.b-c), label, description (PT-BR), category, scope store|global, default, required, depends[], conflicts[],
     *  available:callable():true|string(motivo), in_flight:callable():int, on_disable:string(política), config:string(tela), since:int */
    public static function register(array $d): void {
        if (empty($d['id']) || !preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $d['id']) || isset(self::$defs[$d['id']]) || empty($d['label'])) {
            _doing_it_wrong(__METHOD__, 'Módulo inválido ou duplicado.', '2.0');
            return;
        }
        self::$defs[$d['id']] = $d + ['description' => '', 'category' => 'Geral', 'scope' => 'store', 'default' => true, 'required' => false,
            'depends' => [], 'conflicts' => [], 'available' => null, 'in_flight' => null, 'on_disable' => '', 'config' => '', 'since' => 1];
    }
    public static function defs(): array { return self::$defs; }

    private static function stored(): array {
        $o = get_option(self::OPTION, []);
        return is_array($o) && isset($o['state']) && is_array($o['state']) ? $o['state'] : [];
    }
    /** Estado pretendido (escolha da lojista ou padrão), sem considerar bloqueios. */
    public static function choice(string $id): bool {
        $d = self::$defs[$id] ?? null;
        if (!$d) return false;
        if ($d['required']) return true;
        $s = self::stored();
        return isset($s[$id]['on']) ? (bool) $s[$id]['on'] : (bool) $d['default'];
    }
    private static function unavailable(string $id): string {
        $d = self::$defs[$id];
        if (!is_callable($d['available'])) return '';
        $r = ($d['available'])();
        return $r === true ? '' : (string) ($r ?: 'Indisponível neste ambiente.');
    }
    /** @return array{state:string,enabled:bool,reason:string} state: required|enabled|disabled|unavailable|blocked */
    private static bool $loaded = false;
    public static function effective(string $id, int $depth = 0): array {
        // Third-party modules register on `archpanel2/register`, which is lazy: make sure it ran before declaring an id unknown.
        if (!isset(self::$defs[$id]) && !self::$loaded) { self::$loaded = true; Registry::load(); }
        $d = self::$defs[$id] ?? null;
        if (!$d) return ['state' => 'unavailable', 'enabled' => false, 'reason' => 'Módulo desconhecido.'];
        if (($why = self::unavailable($id)) !== '') return ['state' => 'unavailable', 'enabled' => false, 'reason' => $why];
        if (!self::choice($id)) return ['state' => 'disabled', 'enabled' => false, 'reason' => ''];
        if ($depth < 8) {
            foreach ($d['depends'] as $dep) if (!self::effective($dep, $depth + 1)['enabled']) return ['state' => 'blocked', 'enabled' => false, 'reason' => 'Depende de “' . (self::$defs[$dep]['label'] ?? $dep) . '”, que não está operando.'];
            foreach ($d['conflicts'] as $c) if (self::effective($c, $depth + 1)['enabled']) return ['state' => 'blocked', 'enabled' => false, 'reason' => 'Incompatível com “' . (self::$defs[$c]['label'] ?? $c) . '”.'];
        }
        return ['state' => $d['required'] ? 'required' : 'enabled', 'enabled' => true, 'reason' => ''];
    }
    /** Ponto único de consulta para lojas, REST, tarefas e checkout. Desconhecido = desligado (falha fechada). */
    public static function enabled(string $id): bool { return self::effective($id)['enabled']; }

    /** Validação e prévia de impacto no servidor. $desired: id => bool (somente ids a alterar). */
    public static function plan(array $desired): array|\WP_Error {
        $changes = []; $errors = [];
        $future = fn(string $id) => array_key_exists($id, $desired) ? (bool) $desired[$id] : self::choice($id);
        foreach ($desired as $id => $on) {
            $d = self::$defs[$id] ?? null; $on = (bool) $on;
            if (!$d) { $errors[$id] = 'Módulo desconhecido.'; continue; }
            if ($on === self::choice($id)) continue;
            if ($d['required']) { $errors[$id] = 'Controle obrigatório: não pode ser desativado.'; continue; }
            if ($on) {
                if (($why = self::unavailable($id)) !== '') { $errors[$id] = $why; continue; }
                foreach ($d['depends'] as $dep) if (!$future($dep)) { $errors[$id] = 'Ative antes “' . (self::$defs[$dep]['label'] ?? $dep) . '”.'; continue 2; }
                foreach ($d['conflicts'] as $c) if ($future($c)) { $errors[$id] = 'Incompatível com “' . (self::$defs[$c]['label'] ?? $c) . '”, que está ativo.'; continue 2; }
            } else {
                foreach (self::$defs as $oid => $o) if (in_array($id, $o['depends'], true) && $future($oid)) { $errors[$id] = 'Desative antes “' . $o['label'] . '”, que depende deste módulo.'; continue 2; }
                $n = is_callable($d['in_flight']) ? (int) ($d['in_flight'])() : 0;
                if ($n > 0) { $errors[$id] = $n . ' fluxo(s) em andamento dependem deste módulo. Conclua ou drene antes de desativar.'; continue; }
            }
            $changes[$id] = ['before' => self::choice($id), 'after' => $on, 'policy' => $on ? '' : (string) $d['on_disable']];
        }
        return $errors ? new \WP_Error('archpanel2', 'Alguns módulos não podem ser alterados.', ['status' => 422, 'fields' => (object) array_combine(array_map([self::class, 'key'], array_keys($errors)), array_values($errors))]) : $changes;
    }
    public static function apply(array $changes): void {
        if (!$changes) return;
        $state = self::stored(); $now = time(); $by = get_current_user_id();
        foreach ($changes as $id => $c) {
            $state[$id] = ['on' => $c['after'], 'by' => $by, 'at' => $now];
            Audit::log('modulo', 'config-modulos', $id, [$c['before'] ? 'ligado' : 'desligado', '→', $c['after'] ? 'ligado' : 'desligado']);
        }
        update_option(self::OPTION, ['v' => self::SCHEMA, 'state' => $state], false);
        wp_cache_delete(self::OPTION, 'options'); wp_cache_delete('alloptions', 'options');
        foreach ($changes as $id => $c) do_action('archpanel2/module_changed', $id, $c['after'], $c['before']);
    }
    public static function key(string $id): string { return 'm_' . str_replace(['.', '-'], '_', $id); }
    public static function id(string $key): ?string { foreach (self::$defs as $id => $_) if (self::key($id) === $key) return $id; return null; }
}
