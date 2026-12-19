# ArchPanel architecture

ArchPanel is an independent admin-only WordPress plugin. WordPress and WooCommerce remain authoritative. No parallel commerce tables or customer store exist.

The bootstrap loads a small PSR-style namespace autoloader. CoreIntegration registers private typed administrative colors on the existing Core API 1.0.0, without changing published storefront tokens. Standalone defaults follow the approved SVGs. The Core's frontend theme engine and localStorage key are untouched.

Registry accepts trusted PHP routes, quick actions, cards and tools. Every route and extension requires a native capability; authorization occurs before admin headers and again at render time. Native navigation is captured after admin_menu and filtered by capabilities. Native form actions, metaboxes, nonces and plugin menus are preserved.

Plugin activation defaults to global ArchPanel mode, as authorized by the operator. Administrators may choose full or per-account pilot deployment; the native emergency mode is deliberately excluded from ordinary preferences and navigation. NativeRouter redirects equivalent GET entry points only and preserves search/status/pagination. Unknown filters, POST, AJAX and action/nonce links retain their original controllers. Complete product, coupon and HPOS editors retain native forms and metaboxes inside the modern shell. Operational recovery remains available through ARCHPANEL_DISABLED, WP-CLI deactivation or the documented emergency request flag, never as an ordinary admin destination. Gutenberg, Elementor and Customize retain native fullscreen canvases and explicit return paths. Network/user admin and media-picker transport endpoints remain native.

Assets are scoped to administration; editor-specific hooks load adapters in fullscreen editors and Customizer. The head resolves system preference before the first paint. User themes live in user meta, isolated from storefront preferences. Menus and preferences are never shared across authenticated users through page caches.

## Acceptance gates

ARCHPANEL-01 foundation: runtime menu inventory, explicit compatibility matrix, route registry, Core contract, pilot opt-in, unauthenticated denial, restricted action filtering, operational recovery and no storefront payload. Individual routes still require qualification in ARCHPANEL-07; a mapped route is not a tested route.

ARCHPANEL-02 shell: all specified viewport widths, both themes, navigation, drawer, FAB, profile, search, favorites, nonce validation and screenshot inspection. Fixtures contain synthetic operators only. Subsequent operational modules must replace the initial foundation landing content with actual data before release.
