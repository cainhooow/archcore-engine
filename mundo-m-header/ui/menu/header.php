<?php
$options = get_option('advanced_header_options');
$banner_image = isset($options['banner_image']) ? $options['banner_image'] : '';
$banner_mobile = isset($options['banner_mobile']) ? $options['banner_mobile'] : '';
$logo_image = isset($options['logo_image']) ? $options['logo_image'] : '';
$menu_id = isset($options['menu_location']) ? $options['menu_location'] : '';
$banner_path = $banner_image ? wp_parse_url($banner_image, PHP_URL_PATH) : '';
$banner_extension = $banner_path ? strtolower(pathinfo($banner_path, PATHINFO_EXTENSION)) : '';
$banner_is_video = in_array($banner_extension, array('mp4', 'webm', 'ogg'), true);
$banner_mobile_path = $banner_mobile ? wp_parse_url($banner_mobile, PHP_URL_PATH) : '';
$banner_mobile_extension = $banner_mobile_path ? strtolower(pathinfo($banner_mobile_path, PATHINFO_EXTENSION)) : '';
$banner_mobile_is_video = in_array($banner_mobile_extension, array('mp4', 'webm', 'ogg'), true);
$banner_mime_types = array(
    'mp4' => 'video/mp4',
    'webm' => 'video/webm',
    'ogg' => 'video/ogg',
);

?>
<!-- 
Header Intelij Mundo Masculino12
Criado por: KairosDev | Cainhooow
-->
<header class="banner-header">
    <?php if ($banner_image): ?>
        <?php if ($banner_is_video): ?>
            <video
                class="advanced-header-banner-video"
                autoplay
                muted
                loop
                playsinline
                preload="none"
                poster="<?php echo esc_url(plugins_url('../../assets/banner-poster-perf01.webp', __FILE__)); ?>"
                aria-label="Banner"
                data-desktop-src="<?php echo esc_url($banner_image); ?>"
                data-mobile-src="<?php echo $banner_mobile_is_video ? esc_url($banner_mobile) : ''; ?>"
            ></video>
            <script>
                (function () {
                    var script = document.currentScript;
                    var video = script ? script.previousElementSibling : null;

                    if (!video) {
                        return;
                    }

                    var useMobile = window.matchMedia('(max-width: 640px)').matches;
                    var source = useMobile && video.dataset.mobileSrc
                        ? video.dataset.mobileSrc
                        : video.dataset.desktopSrc;

                    if (!source) return;

                    // Keep the same responsive video and autoplay; let critical
                    // styles, scripts and the homepage hero finish before streaming.
                    var start = function () {
                        if (video.dataset.perfStarted) return;
                        video.dataset.perfStarted = 'true';
                        video.src = source;
                    };
                    var schedule = function () {
                        if ('requestIdleCallback' in window) {
                            window.requestIdleCallback(start, { timeout: 3000 });
                        } else {
                            window.setTimeout(start, 300);
                        }
                    };
                    if (document.readyState === 'complete') schedule();
                    else window.addEventListener('load', schedule, { once: true });
                }());
            </script>
            <noscript>
                <video muted loop playsinline preload="metadata" aria-label="Banner">
                    <source src="<?php echo esc_url($banner_image); ?>" type="<?php echo esc_attr($banner_mime_types[$banner_extension]); ?>">
                </video>
            </noscript>
        <?php else: ?>
            <img src="<?php echo esc_url($banner_image); ?>" alt="Banner">
        <?php endif; ?>
    <?php endif; ?>
    <?php $announcement = self::text_option('announcement_text'); ?>
    <?php if ($banner_image && '' !== $announcement): // dentro do header: ele é movido para o body no tema. ?>
        <p class="mm-announcement"><?php echo esc_html($announcement); ?></p>
    <?php endif; ?>
    <?php if (is_front_page()): // título da página inicial; só para leitores de tela e buscadores, dentro do header (que o tema move). ?>
        <h1 class="mm-home-title" style="position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip-path:inset(50%);white-space:nowrap;border:0"><?php echo esc_html(wp_get_document_title()); ?></h1>
    <?php endif; ?>
</header>
<nav class="advanced-header-nav" aria-label="Navegação principal">
    <div class="container">
        <div class="header-left">
            <button id="mobile-menu-btn" type="button" aria-label="Abrir menu" aria-controls="mobile-menu" aria-expanded="false">
                <i class="ri-menu-line" aria-hidden="true"></i>
            </button>

            <div class="header-logo">
                <a href="<?php echo home_url(); ?>">
                    <?php if ($logo_image): ?>
                        <img src="<?php echo esc_url($logo_image); ?>" alt="Logo">
                    <?php else: ?>
                        <span><?php bloginfo('name'); ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="desktop-menu">
                <?php
                if ($menu_id) {
                    $menu_items = wp_get_nav_menu_items($menu_id);
                    $menu_tree = $this->build_menu_tree($menu_items);
                    $this->render_desktop_menu($menu_tree);
                }
                ?>
            </div>
        </div>

        <div class="header-center">
            <button id="open-search-btn" type="button" class="search-button" aria-haspopup="dialog">
                <i class="ri-search-2-line" aria-hidden="true"></i>
                <span>Buscar produtos…</span>
            </button>
        </div>

        <?php
        $login_page = '';
        if (function_exists('um_get_core_page') && um_get_core_page('login')) {
            $um_login_id = um_get_core_page('login');
            if ($um_login_id) {
                $login_page = $um_login_id;
            }
        }

        if (empty($login_page)) {
            $custom_auth_page = get_option('mundom_auth_page_url');
            if ($custom_auth_page) {
                $login_page = $custom_auth_page;
            }
        }

        if (empty($login_page) && class_exists('WooCommerce')) {
            $wc_account_page = wc_get_page_permalink('myaccount');
            if ($wc_account_page && $wc_account_page !== get_permalink(wc_get_page_id('shop'))) {
                $login_page = $wc_account_page;
            }
        }

        if (empty($login_page)) {
            $login_page = wp_login_url();
        }

        $register_page = '';
        if (function_exists('um_get_core_page') && um_get_core_page('register')) {
            $um_register_id = um_get_core_page('register');
            if ($um_register_id) {
                $register_page = $um_register_id . '?section=register&action=new-user';
            }
        }

        if (empty($register_page)) {
            $custom_auth_page = get_option('mundom_auth_page_url');
            if ($custom_auth_page) {
                $register_page = add_query_arg(
                    array('section' => 'register', 'action' => 'new-user'),
                    $custom_auth_page
                );
            }
        }


        if (empty($register_page) && class_exists('WooCommerce')) {
            $register_page = wc_get_page_permalink('myaccount');
        }

        if (empty($register_page) && get_option('users_can_register')) {
            $register_page = wp_registration_url();
        }

        $account_page = '';
        if (function_exists('um_get_core_page') && um_get_core_page('account')) {
            $um_account_id = um_get_core_page('account');
            if ($um_account_id) {
                $account_page = $um_account_id;
            }
        }

        if (empty($account_page) && class_exists('WooCommerce')) {
            $account_page = wc_get_page_permalink('myaccount');
        }

        if (empty($account_page)) {
            $account_page = get_edit_user_link() ?: admin_url('profile.php');
        }

        $logout_url = wp_logout_url(home_url());
        ?>

        <div class="header-right header-icons">
            <?php if (class_exists('WooCommerce')) :
                $cart_count = WC()->cart->get_cart_contents_count();
                $count_class = $cart_count == 0 ? 'mundom-header-cart-count empty' : 'mundom-header-cart-count';
            ?>
                <a href="<?php echo esc_url(wc_get_cart_url()); ?>" class="mundom-header-cart" id="mundom-header-cart-main" aria-label="Abrir carrinho" data-cart-trigger>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3 3H5L5.4 5M7 13H17L21 5H5.4M7 13L5.4 5M7 13L4.7 15.3C4.3 15.7 4.6 16.5 5.1 16.5H17M17 13V13C17 13 17 13 17 13M9 19.5C9.8 19.5 10.5 20.2 10.5 21S9.8 22.5 9 22.5 7.5 21.8 7.5 21 8.2 19.5 9 19.5ZM20 19.5C20.8 19.5 21.5 20.2 21.5 21S20.8 22.5 20 22.5 18.5 21.8 18.5 21 19.2 19.5 20 19.5Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <span class="<?php echo $count_class; ?>"><?php echo $cart_count; ?></span>
                </a>
            <?php else: ?>
                <a href="#" style="opacity: 0.5; pointer-events: none;">
                    <i class="ri-shopping-cart-line"></i>
                </a>
            <?php endif; ?>

            <!-- Account Dropdown -->
            <div class="account-dropdown">
                <button class="account-dropdown-trigger" type="button" aria-label="Minha conta" aria-expanded="false">
                    <i class="ri-account-circle-2-line" aria-hidden="true"></i>
                </button>

                <div class="account-dropdown-menu">
                    <?php if (is_user_logged_in()): ?>
                        <?php $current_user = wp_get_current_user(); ?>

                        <?php if ($account_page): ?>
                            <a href="<?php echo esc_url($account_page); ?>">
                                <i class="ri-user-line"></i>
                                Minha Conta
                            </a>
                        <?php endif; ?>

                        <?php /** if (class_exists('WooCommerce')): ?>
                                    <a href="<?php echo wc_get_account_endpoint_url('orders'); ?>">
                                        <i class="ri-file-list-3-line"></i>
                                        Meus Pedidos
                                    </a>

                                    <a href="<?php echo wc_get_account_endpoint_url('downloads'); ?>">
                                        <i class="ri-download-line"></i>
                                        Downloads
                                    </a>

                                    <div class="separator"></div>
                                <?php endif; */ ?>

                        <button class="logout-btn" data-logout-url="<?php echo esc_url($logout_url); ?>">
                            <i class="ri-logout-box-line"></i>
                            Sair
                        </button>
                    <?php else: ?>
                        <a href="<?php echo esc_url($login_page); ?>">
                            <i class="ri-login-box-line"></i>
                            Fazer Login
                        </a>

                        <a href="<?php echo esc_url($register_page); ?>">
                            <i class="ri-user-add-line"></i>
                            Criar Conta
                        </a>

                        <?php if (class_exists('WooCommerce')): ?>
                            <div class="separator"></div>
                            <a href="<?php echo wc_get_cart_url(); ?>">
                                <i class="ri-shopping-cart-2-line"></i>
                                Ver Carrinho
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</nav>

<div id="mobile-menu-overlay"></div>

<div id="mobile-menu" class="mobile-menu" role="dialog" aria-modal="true" aria-label="Menu principal" aria-hidden="true" inert>
    <div class="mobile-menu-header">
        <?php if ($logo_image): ?>
            <img src="<?php echo esc_url($logo_image); ?>" alt="Logo">
        <?php else: ?>
            <span><?php bloginfo('name'); ?></span>
        <?php endif; ?>
        <button id="mobile-menu-close" type="button" aria-label="Fechar menu">
            <i class="ri-close-line" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="mobile-nav">
        <?php
        if ($menu_id) {
            $this->render_mobile_menu($menu_tree);
        }
        ?>
    </nav>
</div>

<div id="search-modal" class="hidden" role="dialog" aria-modal="true" aria-label="Buscar produtos" aria-hidden="true">
    <div id="search-modal-backdrop"></div>

    <div class="modal-content">
        <div class="modal-inner">
            <div class="search-input-section">
                <i class="ri-search-2-line"></i>
                <input id="search-input" name="s" type="search" autocomplete="off" aria-label="Buscar produtos" placeholder="Buscar produtos…" />
                <button id="search-close" aria-label="Fechar">
                    <i class="ri-close-line"></i>
                </button>
            </div>

            <div class="search-results-section">
                <div class="search-results-label">Resultados da busca</div>
                <div id="search-results">
                    <div style="color: #a1a1aa; font-size: 14px;">Digite para buscar produtos...</div>
                </div>
            </div>
        </div>
    </div>
</div>
