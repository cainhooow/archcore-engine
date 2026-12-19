<?php
/** API pública de extensão. Registre dentro da ação `archpanel2/register`. Ver docs/SDK.md. */
defined('ABSPATH') || exit;

function archpanel2_resource(array $def): void { \ArchGTi\Panel2\Registry::add('resource', $def); }
function archpanel2_settings(array $def): void { \ArchGTi\Panel2\Registry::add('settings', $def); }
function archpanel2_view(array $def): void { \ArchGTi\Panel2\Registry::add('view', $def); }
function archpanel2_widget(array $def): void { \ArchGTi\Panel2\Registry::widget($def); }
/** Aviso para a equipe: chave estável do evento + category, title e, se houver, body, priority (1-3) e link do painel. */
function archpanel2_notify(string $key, array $event): void { \ArchGTi\Panel2\Notifications::emit($key, $event); }
function archpanel2_lookup(string $id, string $cap, callable $search): void { \ArchGTi\Panel2\Registry::lookup($id, $cap, $search); }
function archpanel2_health(string $label, callable $check): void { \ArchGTi\Panel2\Registry::health($label, $check); }
function archpanel2_audit(string $action, string $resource, string|int $object = '', array $fields = []): void { \ArchGTi\Panel2\Audit::log($action, $resource, $object, $fields); }

/** Opções de um mapa valor=>rótulo no formato consumido pela interface. */
function archpanel2_options(array $map): array {
    $out = [];
    foreach ($map as $value => $label) $out[] = ['value' => (string) $value, 'label' => html_entity_decode(wp_strip_all_tags((string) $label), ENT_QUOTES, 'UTF-8')];
    return $out;
}
function archpanel2_error(string $message, int $status = 422, array $fields = []): WP_Error {
    return new WP_Error('archpanel2', $message, ['status' => $status, 'fields' => (object) $fields]);
}

/** Extensão nativa (ex.: ArchCore Studio), com assets do plugin dono e capacidade própria. */
function archpanel2_extension(array $def): void { \ArchGTi\Panel2\Extensions::register($def); }

/** Módulo/recurso configurável (MUNDO-205). Registre em `archpanel2/register`. Ver Modules::register para os campos. */
function archpanel2_module(array $def): void { \ArchGTi\Panel2\Modules::register($def); }
/** Consulta única do estado efetivo (habilitado e operando). Desconhecido = false. Flag não substitui permissão. */
function archpanel2_module_enabled(string $id): bool { return \ArchGTi\Panel2\Modules::enabled($id); }
