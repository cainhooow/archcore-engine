<?php
namespace ArchGTi\MundoM\Core\Config;
defined('ABSPATH') || exit;

final class Registry {
    private array $fields = [];
    private array $groups = [];
    public function group(string $id, string $label, string $section = 'components'): void {
        if (!preg_match('/^[a-z][a-z0-9_.-]{0,80}$/D', $id)) throw new \InvalidArgumentException('Grupo inválido.');
        $this->groups[$id] = compact('id', 'label', 'section');
    }
    public function register(string $key, array $field): void {
        if (!preg_match('/^[a-z][a-z0-9_.-]{0,100}$/D', $key) || isset($this->fields[$key])) throw new \InvalidArgumentException('Chave inválida ou repetida: ' . $key);
        if (!in_array($field['type'] ?? '', ['color', 'number', 'enum', 'boolean'], true)) throw new \InvalidArgumentException('Tipo não suportado.');
        if (!array_key_exists('default', $field) || !isset($this->groups[$field['group'] ?? ''])) throw new \InvalidArgumentException('Definição incompleta.');
        if (isset($field['css']) && !preg_match('/^--ag-[a-z0-9-]+$/D', $field['css'])) throw new \InvalidArgumentException('Token CSS inválido.');
        $this->fields[$key] = $field + ['label' => $key, 'description' => '', 'unit' => '', 'owner' => 'core', 'public' => true];
        if ($this->value($key, $field['default']) instanceof \WP_Error) {
            unset($this->fields[$key]);
            throw new \InvalidArgumentException('Valor padrão inválido.');
        }
    }
    public function fields(): array { return $this->fields; }
    public function groups(): array { return $this->groups; }
    public function defaults(): array { return array_map(static fn($field) => $field['default'], $this->fields); }
    public function value(string $key, mixed $value): mixed {
        $f = $this->fields[$key] ?? null;
        if (!$f) return new \WP_Error('ag_unknown_setting', 'Opção não registrada: ' . $key, ['status' => 422]);
        $valid = match ($f['type']) {
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value),
            'number' => (is_int($value) || is_float($value)) && is_finite((float)$value) && $value >= ($f['min'] ?? 0) && $value <= ($f['max'] ?? 100) && (!isset($f['step']) || abs(($value - ($f['min'] ?? 0)) / $f['step'] - round(($value - ($f['min'] ?? 0)) / $f['step'])) < 0.0001),
            'enum' => is_string($value) && array_key_exists($value, $f['choices'] ?? []),
            'boolean' => is_bool($value),
        };
        if (!$valid) return new \WP_Error('ag_invalid_setting', 'Valor inválido em ' . $f['label'] . '.', ['status' => 422, 'key' => $key]);
        if (isset($f['validate']) && is_callable($f['validate'])) {
            $result = ($f['validate'])($value);
            if ($result instanceof \WP_Error) return $result;
            if ($result !== true) return new \WP_Error('ag_invalid_setting', 'Valor não permitido em ' . $f['label'] . '.', ['status' => 422]);
        }
        return $f['type'] === 'color' ? strtolower($value) : $value;
    }
    public function validate(mixed $config): array|\WP_Error {
        if (!is_array($config) || ($config!==[] && array_is_list($config)) || count($config) > 500) return new \WP_Error('ag_invalid_config', 'Configuração inválida.', ['status' => 422]);
        $result = $this->defaults();
        foreach ($config as $key => $value) {
            $normalized = $this->value((string)$key, $value);
            if ($normalized instanceof \WP_Error) return $normalized;
            $result[$key] = $normalized;
        }
        return $result;
    }
    public function publicConfig(array $config): array {
        return array_filter($config, fn($key) => !empty($this->fields[$key]['public']), ARRAY_FILTER_USE_KEY);
    }
}
