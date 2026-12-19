<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;

/** Coleções escolhidas pela loja. Preço, estoque e visibilidade continuam no WooCommerce. */
final class Collections {
    public const SCHEMA = 1;
    public const OPTION = 'archcore_vitrine';

    public static function all(): array {
        $saved = get_option(self::OPTION, []);
        return is_array($saved) && ($saved['schema'] ?? null) === self::SCHEMA
            && is_array($saved['collections'] ?? null) ? $saved['collections'] : [];
    }

    /** @return int[] */
    public static function ids(string $slug = 'default', ?int $now = null): array {
        foreach (self::all() as $collection) {
            if (($collection['slug'] ?? '') !== $slug) continue;
            $now ??= time();
            $campaign = $collection['campaign'] ?? null;
            if (is_array($campaign) && !empty($campaign['products'])) {
                $start = self::timestamp((string)($campaign['start'] ?? ''));
                $end = self::timestamp((string)($campaign['end'] ?? ''));
                if ($start && $now >= $start && (!$end || $now < $end)) return $campaign['products'];
            }
            return $collection['products'];
        }
        return $slug === 'default' ? Commerce::curated($now) : [];
    }

    public static function replace(mixed $input): array|\WP_Error {
        if (!is_array($input) || ($input['schema'] ?? null) !== self::SCHEMA || !is_array($input['collections'] ?? null)
            || count($input['collections']) > 24) return self::error('Esquema ou quantidade de coleções inválida.');
        $out = []; $seen = [];
        foreach ($input['collections'] as $entry) {
            if (!is_array($entry)) return self::error('Coleção inválida.');
            if (!is_string($entry['slug'] ?? null) || !is_string($entry['title'] ?? null)) return self::error('Identificador ou título de coleção inválido.');
            $slug = $entry['slug'];
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/D', $slug) || isset($seen[$slug])) return self::error('Identificador de coleção inválido ou repetido.');
            $seen[$slug] = true;
            $title = trim(sanitize_text_field((string)($entry['title'] ?? '')));
            if ($title === '' || mb_strlen($title) > 80) return self::error('Título de coleção inválido.');
            $products = self::products($entry['products'] ?? null);
            if ($products === null) return self::error('Produtos da coleção inválidos.');
            $row = ['slug'=>$slug, 'title'=>$title, 'products'=>$products];
            if (isset($entry['campaign'])) {
                $c = $entry['campaign'];
                if (!is_array($c)) return self::error('Campanha inválida.');
                $selected = self::products($c['products'] ?? null);
                if (!is_string($c['start'] ?? null) || !is_string($c['end'] ?? '')) return self::error('Período de campanha inválido.');
                $start = $c['start']; $end = $c['end'] ?? '';
                $a = self::timestamp($start); $b = $end === '' ? 0 : self::timestamp($end);
                if ($selected === null || !$selected || !$a || ($end !== '' && (!$b || $b <= $a))) return self::error('Período ou produtos de campanha inválidos.');
                $row['campaign'] = ['products'=>$selected, 'start'=>$start, 'end'=>$end];
            }
            $out[] = $row;
        }
        $saved = (array) get_option(self::OPTION, []);
        $saved['schema'] = self::SCHEMA;
        $saved['collections'] = $out;
        update_option(self::OPTION, $saved, false);
        do_action('archgti_mundom/collections_updated', $out);
        return ['schema'=>self::SCHEMA, 'collections'=>$out];
    }

    private static function products(mixed $raw): ?array {
        if (!is_array($raw) || count($raw) > 24) return null;
        $out=[];
        foreach ($raw as $id) {
            if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || (int)$id < 1 || (string)(int)$id !== (string)$id) return null;
            $out[(int)$id] = (int)$id;
        }
        return array_values($out);
    }

    private static function timestamp(string $local): int {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $local)) return 0;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, wp_timezone());
        return $date && $date->format('Y-m-d\TH:i') === $local ? $date->getTimestamp() : 0;
    }

    private static function error(string $message): \WP_Error { return new \WP_Error('archcore_collections', $message, ['status'=>422]); }
}
