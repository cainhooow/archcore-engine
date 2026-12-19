<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/** Registro único de telas. Tipos: resource (lista + cadastro), settings (formulário), view (blocos). */
final class Registry {
    /** @var array<string,array> */
    private static array $items = [];
    private static array $widgets = [];
    private static array $lookups = [];
    private static array $health = [];
    private static bool $loaded = false;

    public static function load(): void {
        if (self::$loaded) return;
        self::$loaded = true;
        do_action('archpanel2/register');
    }
    public static function add(string $type, array $def): void {
        if (empty($def['id']) || !preg_match('/^[a-z0-9-]+$/', $def['id']) || isset(self::$items[$def['id']])) {
            _doing_it_wrong(__METHOD__, 'Identificador inválido ou duplicado.', '2.0');
            return;
        }
        $def['type'] = $type;
        $def += ['module' => 'Extensões', 'order' => 100, 'icon' => 'box', 'nav' => true];
        self::$items[$def['id']] = $def;
    }
    public static function get(string $id, string $type = ''): ?array {
        self::load();
        $def = self::$items[$id] ?? null;
        return $def && ($type === '' || $def['type'] === $type) ? $def : null;
    }
    public static function all(): array {
        self::load();
        $items = self::$items;
        uasort($items, static fn($a, $b) => $a['order'] <=> $b['order']);
        return $items;
    }
    public static function widget(array $def): void { self::$widgets[] = $def + ['cap' => 'manage_options', 'order' => 100]; }
    public static function widgets(): array {
        self::load();
        $widgets = self::$widgets;
        usort($widgets, static fn($a, $b) => $a['order'] <=> $b['order']);
        return $widgets;
    }
    public static function lookup(string $id, string $cap, callable $search): void { self::$lookups[$id] = ['cap' => $cap, 'search' => $search]; }
    public static function getLookup(string $id): ?array { self::load(); return self::$lookups[$id] ?? null; }
    public static function health(string $label, callable $check): void { self::$health[] = ['label' => $label, 'check' => $check]; }
    public static function healthRows(): array {
        self::load();
        return array_map(static function (array $item): array {
            try {
                [$ok, $detail] = ($item['check'])();
            } catch (\Throwable $e) {
                [$ok, $detail] = [false, 'Falha ao verificar.'];
            }
            return [$item['label'], $ok ? 'Operacional' : 'Atenção', (string) $detail];
        }, self::$health);
    }
}
