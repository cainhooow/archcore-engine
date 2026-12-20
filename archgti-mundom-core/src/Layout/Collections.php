<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;

/** Coleções escolhidas pela loja. Preço, estoque e visibilidade continuam no WooCommerce. */
final class Collections {
    public const SCHEMA = 1;
    /** Esquema gravado quando há conteúdo oculto ou de look: leitores antigos (só o 1) passam a não mostrar nada em vez de publicar rascunho. */
    public const GUARDED_SCHEMA = 2;
    /** Recursos que quem grava precisa declarar em 'features' para não apagá-los sem perceber. */
    public const FEATURES = ['draft', 'period', 'repeat', 'fill', 'look'];
    public const OPTION = 'archcore_vitrine';
    /** Fontes que podem completar os itens fixados. */
    public const FILL = ['recent', 'popular', 'featured', 'sale'];

    public static function all(): array {
        $saved = get_option(self::OPTION, []);
        return is_array($saved) && in_array($saved['schema'] ?? null, [self::SCHEMA, self::GUARDED_SCHEMA], true)
            && is_array($saved['collections'] ?? null) ? $saved['collections'] : [];
    }

    /** Coleção pelo código (inclui rascunhos; a loja só enxerga o que não é rascunho). */
    public static function find(string $slug): ?array {
        foreach (self::all() as $collection) if (($collection['slug'] ?? '') === $slug) return $collection;
        return null;
    }

    /** draft | scheduled | active | expired, pelo período de exibição no horário da loja. */
    public static function state(array $c, ?int $now = null): string {
        if (!empty($c['draft'])) return 'draft';
        $now ??= time();
        $from = self::timestamp((string)($c['from'] ?? ''));
        $until = self::timestamp((string)($c['until'] ?? ''));
        if ($from && $now < $from) return 'scheduled';
        return $until && $now >= $until ? 'expired' : 'active';
    }

    /** @return int[] */
    public static function ids(string $slug = 'default', ?int $now = null): array {
        foreach (self::all() as $collection) {
            if (($collection['slug'] ?? '') !== $slug) continue;
            $now ??= time();
            if (self::state($collection, $now) !== 'active') return [];   // rascunho, ainda não começou ou já terminou
            $campaign = $collection['campaign'] ?? null;
            if (is_array($campaign) && !empty($campaign['products'])) {
                $window = self::window($campaign, $now);
                if ($window && $now >= $window[0]) return $campaign['products'];
            }
            return $collection['products'];
        }
        return $slug === 'default' ? Commerce::curated($now) : [];
    }

    /** Repetições aceitas e o passo de cada uma no calendário da loja. */
    public const REPEAT = ['weekly' => '+%d week', 'monthly' => '+%d month', 'yearly' => '+%d year'];

    /**
     * Janela em curso ou a próxima de uma campanha: [início, fim] em epoch (fim 0 = sem fim); null quando já passou.
     * A repetição anda no calendário local, preservando o horário; em meses sem o dia (ex.: 31) aquela ocorrência é pulada.
     * @return array{0:int,1:int}|null
     */
    public static function window(array $campaign, int $now): ?array {
        $start = self::timestamp((string)($campaign['start'] ?? ''));
        $end = self::timestamp((string)($campaign['end'] ?? ''));
        if (!$start) return null;
        $step = self::REPEAT[$campaign['repeat'] ?? ''] ?? null;
        if (!$step || !$end) return !$end || $now < $end ? [$start, $end] : null;
        $first = (new \DateTimeImmutable('@' . $start))->setTimezone(wp_timezone());
        $length = $end - $start;
        for ($i = 0; $i <= 1200; $i++) {
            $at = $first->modify(sprintf($step, $i));
            if ($campaign['repeat'] !== 'weekly' && $at->format('d') !== $first->format('d')) continue;
            if ($now < $at->getTimestamp() + $length) return [$at->getTimestamp(), $at->getTimestamp() + $length];
        }
        return null;
    }

    public static function replace(mixed $input): array|\WP_Error {
        if (!is_array($input) || ($input['schema'] ?? null) !== self::SCHEMA || !is_array($input['collections'] ?? null)
            || count($input['collections']) > 24) return self::error('Esquema ou quantidade de coleções inválida.');
        $unknown = array_diff(self::used(self::all()), array_filter((array) ($input['features'] ?? []), 'is_string'));
        if ($unknown) return self::error('A Vitrine tem rascunhos, períodos ou looks que esta versão do painel não conhece. Atualize o ArchPanel antes de salvar; nada foi alterado.');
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
            $fill = $entry['fill'] ?? '';
            if ($fill !== '' && !in_array($fill, self::FILL, true)) return self::error('Preenchimento automático inválido.');
            if ($fill !== '') $row['fill'] = $fill;
            if (!empty($entry['draft'])) $row['draft'] = true;
            foreach (['optional', 'swaps'] as $key) {
                if (empty($entry[$key])) continue;
                $list = self::products($entry[$key]);
                if (!is_array($list)) return self::error('Peças do look inválidas.');
                if ($list) $row[$key] = $list;
            }
            if (!empty($entry['cover'])) $row['cover'] = max(0, (int) $entry['cover']);
            $from = (string)($entry['from'] ?? ''); $until = (string)($entry['until'] ?? '');
            $a = $from === '' ? 0 : self::timestamp($from);
            $b = $until === '' ? 0 : self::timestamp($until);
            if (($from !== '' && !$a) || ($until !== '' && !$b) || ($a && $b && $b <= $a)) return self::error('Confira o período de exibição.');
            if ($from !== '') $row['from'] = $from;
            if ($until !== '') $row['until'] = $until;
            if (isset($entry['campaign'])) {
                $c = $entry['campaign'];
                if (!is_array($c)) return self::error('Campanha inválida.');
                $selected = self::products($c['products'] ?? null);
                if (!is_string($c['start'] ?? null) || !is_string($c['end'] ?? '')) return self::error('Período de campanha inválido.');
                $start = $c['start']; $end = $c['end'] ?? '';
                $a = self::timestamp($start); $b = $end === '' ? 0 : self::timestamp($end);
                if ($selected === null || !$selected || !$a || ($end !== '' && (!$b || $b <= $a))) return self::error('Período ou produtos de campanha inválidos.');
                $row['campaign'] = ['products'=>$selected, 'start'=>$start, 'end'=>$end];
                $repeat = $c['repeat'] ?? '';
                if ($repeat !== '') {
                    $longest = ['weekly' => 7, 'monthly' => 28, 'yearly' => 365];
                    if (!isset($longest[$repeat]) || !$b || $b - $a >= $longest[$repeat] * 86400) return self::error('Repetição exige um fim, com duração menor que o intervalo.');
                    $row['campaign']['repeat'] = $repeat;
                }
            }
            $out[] = $row;
        }
        $saved = (array) get_option(self::OPTION, []);
        $saved['schema'] = self::used($out) ? self::GUARDED_SCHEMA : self::SCHEMA;
        $saved['collections'] = $out;
        update_option(self::OPTION, $saved, false);
        do_action('archgti_mundom/collections_updated', $out);
        return ['schema'=>self::SCHEMA, 'collections'=>$out];
    }

    /** Recursos de visibilidade e look presentes. @return string[] */
    public static function used(array $collections): array {
        $used = [];
        foreach ($collections as $c) {
            if (!empty($c['draft'])) $used['draft'] = 'draft';
            if (!empty($c['from']) || !empty($c['until'])) $used['period'] = 'period';
            if (!empty($c['campaign']['repeat'])) $used['repeat'] = 'repeat';
            if (!empty($c['fill'])) $used['fill'] = 'fill';
            if (!empty($c['optional']) || !empty($c['swaps']) || !empty($c['cover'])) $used['look'] = 'look';
        }
        return array_values($used);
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
