# Extension API 1

Register trusted PHP handlers after the plugin boot, independent of plugin loading order:

```php
add_action('archpanel/register', static function ($registry) {
    $registry->route('my-report', [
        'label'=>'Meu relatório', 'capability'=>'view_woocommerce_reports', 'icon'=>'reports',
        'render'=>static function () { echo '<h1>Meu relatório</h1>'; },
    ]);
    $registry->tool('my-tool', [
        'label'=>'Minha ferramenta', 'capability'=>'manage_options',
        'url'=>admin_url('admin.php?page=my-tool'), 'group'=>'Integrações',
        'description'=>'Abre a ferramenta existente.',
    ]);
    $registry->action('my-action', [
        'label'=>'Criar item', 'capability'=>'edit_posts',
        'url'=>admin_url('post-new.php'), 'icon'=>'plus',
    ]);
    $registry->card('my-card', [
        'label'=>'Meu indicador', 'capability'=>'view_woocommerce_reports',
        'render'=>static function () { echo '<section class="ap-card">Dado autorizado</section>'; },
    ]);
});
```

Routes become navigation entries and appear in global search. Actions appear in the quick action sheet. Cards and tools are consumed by their corresponding modules. URLs must belong to the same admin origin and path. Duplicate IDs, missing capabilities, invalid URLs and non-callable renderers are rejected. Labels and output must be escaped in their output context. A renderer is privileged installed code; it is never accepted from configuration or HTTP input.

Registry filtering controls discovery and rendering; backend mutations must independently enforce native capabilities, object permissions, nonces and business rules. Do not use a visible menu as authorization. Preserve existing third-party workflows through supported URLs and hooks.

Administrative tokens are Core schema keys `archpanel.{dark|light}.{name}` with `public=false`. Publishing them does not export the colors to the storefront. Without Core, approved local defaults apply.

## Media selector

On an ArchPanel screen, call `wp_enqueue_media()` for users with `upload_files` and enqueue `archpanel-media-picker`. Declare that handle as a dependency of the script opening the selector. Call it in response to a user action.

```js
window.ArchPanelMedia.select({
    title: 'Imagens do catálogo',
    button: 'Usar imagens',
    library: {type: 'image'},
    multiple: 'add',
    onSelect(attachments) {
        updateSelection(attachments.map(attachment => attachment.id));
    }
});
```

The selector opens the WordPress media frame and returns whether it could open. `onSelect` receives the selected WordPress attachment models as plain objects. Library options are passed to WordPress, which applies its own filters and capabilities.

## Native WebP and Wishlist adapters (local candidate)

`NativeAdapter` keeps vendor routes, forms and capability enforcement. Only the
ArchPanel stylesheet adjusts the narrow Wishlist premium panel so its native link
wraps within the available width. No third-party source was modified.

Qualification in `.codex-work/2026-12-04-financial-contract/extensions.json` covers
seven routes, four viewport widths and both themes (56 layouts), active navigation,
native Wishlist settings persistence and seven reader denials. Synthetic settings
were restored. WebP conversion, rewrite configuration changes, Wishlist import/
export and populated-list workflows were not executed. Native provider notices
remain visible; this does not close full translation parity or the entire roadmap.

## Native Ryviu settings adapter (local candidate)

The registered `ryviu-setting-admin` route retains the provider Settings API form
and authorized Dashboard action. `extensions-workspace.css` scopes settings cards,
mobile sizing and keyboard toggle presentation; `ryviu-notices.css` preserves native
connection notices on ArchPanel screens when Ryviu is active. No provider source,
shared design tokens, remote reviews or ratings are changed.

Local qualification uses the unmodified official 3.1.30 plugin without a connected
account: eight responsive/theme layouts, priority persistence, permissions, native
API denial and keyboard operation. Remote listing/search/pagination/product
association/moderation remain unqualified. Three malformed input names in the
vendor settings DOM remain a documented limitation. See
`.codex-work/2026-12-05-contract-fiscal-ryviu/RELATORIO.md`.
