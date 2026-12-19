<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Rest {
    public static function permission(string $capability): callable {
        return static function (\WP_REST_Request $request) use ($capability): bool|\WP_Error {
            if (!is_user_logged_in() || !current_user_can($capability)) return new \WP_Error('archpanel_forbidden','Você não tem permissão para esta operação.',['status'=>403]);
            if (!wp_verify_nonce($request->get_header('X-WP-Nonce'),'wp_rest')) return new \WP_Error('archpanel_nonce','Sessão expirada. Recarregue a página.',['status'=>403]);
            return true;
        };
    }
    public static function native(string $method, string $route, array $params = []): \WP_REST_Response|\WP_Error {
        $request = new \WP_REST_Request($method, $route);
        if ($method==='GET') $request->set_query_params($params); else $request->set_body_params($params);
        $response = rest_do_request($request);
        if ($response->is_error()) return $response->as_error();
        return $response;
    }
    public static function boot(): void {
        add_filter('rest_post_dispatch', static function ($response, $server, $request) {
            if (str_starts_with($request->get_route(), '/archpanel/v1/')) {
                $response->header('Cache-Control','private, no-store, max-age=0');
                $response->header('Vary','Cookie, X-WP-Nonce');
            }
            return $response;
        }, 10, 3);
    }
}
