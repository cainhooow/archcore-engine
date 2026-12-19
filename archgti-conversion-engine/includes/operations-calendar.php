<?php
/** Calendário operacional de leitura, derivado da configuração única agce_business. */
defined('ABSPATH') || exit;

function agce_operations_calendar(string $location_id, string $from, int $days = 7, string $kind = 'store'): array|WP_Error
{
    $location = agce_business_location($location_id);
    if (!$location) return new WP_Error('agce_calendar_location', 'Loja não encontrada.', ['status' => 404]);
    if (!in_array($kind, ['store', 'service'], true) || $days < 1 || $days > 31)
        return new WP_Error('agce_calendar_range', 'Tipo ou período inválido.', ['status' => 422]);
    $zone = new DateTimeZone(AGCE_BUSINESS_TZ);
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $zone);
    if (!$start || $start->format('Y-m-d') !== $from)
        return new WP_Error('agce_calendar_date', 'Data inicial inválida.', ['status' => 422]);
    $week = $kind === 'service' && is_array($location['service_hours'] ?? null)
        ? $location['service_hours'] : ($location['hours'] ?? null);
    $configured = is_array($week);
    $dates = [];
    for ($i = 0; $i < $days; $i++) {
        $day = $start->modify("+$i day");
        $rule = agce_business_day($location, $day, $kind);
        $known = $configured || !empty($rule['temporary']);
        $dates[] = [
            'date' => $day->format('Y-m-d'),
            'state' => !$known ? 'unknown' : ($rule['ranges'] ? 'open' : 'closed'),
            'intervals' => $known ? array_map(static fn($r) => ['start' => $r[0], 'end' => $r[1]], $rule['ranges']) : [],
            'label' => $rule['special'],
            'temporary_closure' => (bool) $rule['temporary'],
        ];
    }
    return ['schema' => 1, 'location' => $location_id, 'name' => $location['name'] ?? $location_id,
        'kind' => $kind, 'timezone' => AGCE_BUSINESS_TZ, 'from' => $from, 'days' => $dates];
}

add_action('rest_api_init', static function (): void {
    register_rest_route('agce/v1', '/operations/calendar', [
        'methods' => 'GET',
        'permission_callback' => static fn() => current_user_can('manage_woocommerce'),
        'callback' => static function ($request) {
            $location = $request['location'] ?? '';
            $from = $request['from'] ?? '';
            $days = $request['days'] ?? '7';
            $kind = $request['kind'] ?? 'store';
            if (!is_string($location) || !is_string($from) || !is_string($kind)
                || (!is_int($days) && !(is_string($days) && ctype_digit($days))))
                return new WP_Error('agce_calendar_range', 'Parâmetros inválidos.', ['status'=>422]);
            return agce_operations_calendar($location, $from, (int)$days, $kind);
        },
    ]);
});
