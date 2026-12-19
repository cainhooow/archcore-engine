<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/** Validação central: somente campos declarados e graváveis chegam às regras de negócio. */
final class Fields {
    public static function validate(array $fields, array $input, bool $creating): array|\WP_Error {
        $map = [];
        foreach ($fields as $field) $map[$field['key']] = $field;
        $errors = [];
        $clean = [];
        foreach ($input as $key => $value) {
            if (!isset($map[$key])) { $errors[$key] = 'Campo desconhecido.'; continue; }
            $field = $map[$key];
            if (!empty($field['readonly']) || ($field['type'] ?? '') === 'readonly') continue;
            if (!$creating && !empty($field['createOnly'])) continue;
            $result = self::value($field, $value);
            if ($result instanceof \WP_Error) $errors[$key] = $result->get_error_message();
            else $clean[$key] = $result;
        }
        foreach ($map as $key => $field) {
            if (empty($field['required']) || !empty($field['readonly'])) continue;
            if (!$creating && !empty($field['createOnly'])) continue;
            $missing = array_key_exists($key, $input) ? ($clean[$key] ?? null) === '' || ($clean[$key] ?? null) === [] : $creating;
            if ($missing && !isset($errors[$key])) $errors[$key] = 'Preencha este campo.';
        }
        if ($errors) return \archpanel2_error('Revise os campos destacados.', 422, $errors);
        return $clean;
    }

    private static function fail(string $message): \WP_Error { return new \WP_Error('field', $message); }

    private static function value(array $field, mixed $value): mixed {
        $type = $field['type'] ?? 'text';
        $max = (int) ($field['max'] ?? 0);
        if ($type === 'boolean') {
            return is_bool($value) || in_array($value, [0, 1, '0', '1'], true) ? (bool) $value : self::fail('Valor inválido.');
        }
        if (in_array($type, ['tags', 'multiselect'], true)) {
            if (!is_array($value) || count($value) > 500) return self::fail('Lista inválida.');
            $list = [];
            foreach ($value as $item) {
                if (!is_scalar($item)) return self::fail('Lista inválida.');
                $list[] = sanitize_text_field((string) $item);
            }
            if ($type === 'multiselect' && array_diff($list, array_column($field['options'] ?? [], 'value'))) return self::fail('Opção inválida.');
            return array_values(array_filter($list, static fn($v) => $v !== ''));
        }
        if ($type === 'gallery' || ($type === 'lookup' && !empty($field['multiple']))) {
            if (!is_array($value) || count($value) > 200) return self::fail('Lista inválida.');
            foreach ($value as $item) if (!is_numeric($item) || (int) $item < 1) return self::fail('Item inválido.');
            return array_values(array_unique(array_map('intval', $value)));
        }
        if ($type === 'media' || $type === 'lookup') {
            if ($value === null || $value === '' || $value === 0) return 0;
            return is_numeric($value) && (int) $value > 0 ? (int) $value : self::fail('Item inválido.');
        }
        if ($type === 'repeater') {
            if (!is_array($value) || count($value) > 300) return self::fail('Lista inválida.');
            $rows = [];
            foreach (array_values($value) as $index => $row) {
                if (!is_array($row)) return self::fail('Linha inválida.');
                $clean = self::validate($field['fields'], $row, true);
                if ($clean instanceof \WP_Error) {
                    $inner = (array) ($clean->get_error_data()['fields'] ?? []);
                    return self::fail('Linha ' . ($index + 1) . ': ' . implode(' ', array_map(static fn($k, $v) => $k . ' — ' . $v, array_keys($inner), $inner)));
                }
                $rows[] = $clean;
            }
            return $rows;
        }
        // Estruturas do motor (condições e fluxo): aqui só tamanho e forma; quem normaliza é o plugin dono.
        if ($type === 'rules' || $type === 'flow') {
            $key = $type === 'rules' ? 'rules' : 'nodes';
            return is_array($value) && is_array($value[$key] ?? null) && strlen((string) wp_json_encode($value)) <= 200000 ? $value : self::fail('Estrutura inválida.');
        }
        if ($value === null) $value = '';
        if (!is_scalar($value)) return self::fail('Valor inválido.');
        $value = (string) $value;
        if (strlen($value) > ($max ?: ($type === 'html' || $type === 'json' ? 500000 : 20000))) return self::fail('Texto longo demais.');
        switch ($type) {
            case 'html':
                return current_user_can('unfiltered_html') ? $value : wp_kses_post($value);
            case 'json':
                json_decode($value);
                return $value === '' || json_last_error() === JSON_ERROR_NONE ? $value : self::fail('Estrutura inválida.');
            case 'textarea':
                return sanitize_textarea_field($value);
            case 'password':
                return $value;
            case 'email':
                $value = trim($value);
                return $value === '' || is_email($value) ? $value : self::fail('E-mail inválido.');
            case 'url':
                $value = trim($value);
                return $value === '' || wp_http_validate_url($value) || str_starts_with($value, '/') ? esc_url_raw($value) : self::fail('Endereço inválido.');
            case 'weight':
            case 'length':
            case 'number':
            case 'integer':
            case 'money':
                $value = trim(str_replace(',', '.', $value));
                if ($value === '') return '';
                if (!is_numeric($value)) return self::fail('Informe um número.');
                if ($type === 'integer' && !preg_match('/^-?\d+$/', $value)) return self::fail('Informe um número inteiro.');
                if (isset($field['min']) && (float) $value < $field['min']) return self::fail('Valor abaixo do mínimo.');
                if ($type === 'money' && (float) $value < 0) return self::fail('O valor não pode ser negativo.');
                return $value;
            case 'date':
                if ($value === '') return '';
                return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : self::fail('Data inválida.');
            case 'datetime':
                return $value === '' || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) ? $value : self::fail('Data e hora inválidas.');
            case 'select':
                $options = array_column($field['options'] ?? [], 'value');
                return in_array($value, $options, true) ? $value : self::fail('Opção inválida.');
            default:
                return sanitize_text_field($value);
        }
    }
}
