/**
 * Advanced Header Plugin JavaScript
 */

jQuery(document).ready(function ($) {

    // Variables
    // Elementor can render multiple responsive copies of the shortcode. Attribute
    // selectors intentionally return every copy instead of jQuery's ID shortcut,
    // which only returns the first (and often hidden) instance.
    const $modal = $('[id="search-modal"]');
    const $backdrop = $('[id="search-modal-backdrop"]');
    const $input = $('[id="search-input"]');
    const $openBtn = $('[id="open-search-btn"]');
    const $results = $('[id="search-results"]');
    const $mobileMenu = $('[id="mobile-menu"]');
    const $mobileMenuOverlay = $('[id="mobile-menu-overlay"]');
    const $mobileMenuBtn = $('[id="mobile-menu-btn"]');
    const $mobileMenuClose = $('[id="mobile-menu-close"]');

    // Elementor may keep the overlay portion of a shortcode inside a responsive
    // widget that is hidden while moving the visible header into the document
    // body. Fixed-position UI cannot escape an ancestor with display:none, so
    // mount the overlays at document level before binding interactions.
    $mobileMenuOverlay.appendTo('body');
    $mobileMenu.appendTo('body');
    $modal.appendTo('body');

    let searchTimeout;
    let activeRequest = null;
    let searchGeneration = 0;
    let currentTerm = '';
    const searchCache = new Map();
    const escapeHTML = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    function cancelSearch() {
        searchGeneration++;
        clearTimeout(searchTimeout);
        if (activeRequest) { activeRequest.abort(); activeRequest = null; }
    }
    let selectedIndex = -1;
    let currentResults = [];

    $('[id="search-results"]').on('wheel', function (e) {
        const container = this;
        const scrollTop = container.scrollTop;
        const scrollHeight = container.scrollHeight;
        const containerHeight = container.clientHeight;
        const wheelDelta = e.originalEvent.deltaY;

        if ((scrollTop === 0 && wheelDelta < 0) ||
            (scrollTop >= scrollHeight - containerHeight && wheelDelta > 0)) {
            return;
        }

        e.stopPropagation();
        container.scrollTop += wheelDelta * 0.5;
    });

    // Prevenir scroll individual nos itens de resultado
    $(document).on('wheel', '.search-result-item', function (e) {
        e.preventDefault();
        e.stopPropagation();

        // Delegar o scroll para o container pai
        const container = $(this).closest('[id="search-results"]')[0];
        if (container) {
            container.scrollTop += e.originalEvent.deltaY * 0.5;
        }
    });

    // === SEARCH MODAL ===

    function openModal() {
        $modal.removeClass('hidden').addClass('flex');
        $modal.attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');

        setTimeout(() => {
            $modal.addClass('show');
            setTimeout(() => $input.filter(':visible').first().focus(), 150);
        }, 10);
    }

    function closeModal() {
        cancelSearch();
        currentTerm = '';
        $modal.removeClass('show');

        setTimeout(() => {
            $modal.addClass('hidden').removeClass('flex');
            $modal.attr('aria-hidden', 'true');
            $('body').css('overflow', '');
            $openBtn.filter(':visible').first().focus();

            // Clear search
            $input.val('');
            $results.html('<div class="text-zinc-400 text-sm">Digite para buscar produtos...</div>');
            selectedIndex = -1;
            currentResults = [];
        }, 300);
    }

    // Open modal events
    $openBtn.on('click', openModal);

    // Keyboard shortcuts
    $(document).on('keydown', function (e) {
        const active = document.activeElement;
        const isTyping = active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.isContentEditable);

        if (isTyping && active.id !== 'search-input') return;

        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            openModal();
            return;
        }

        if (e.key === '/') {
            e.preventDefault();
            openModal();
            return;
        }

        if (e.key === 'Escape') {
            if (!$modal.hasClass('hidden')) {
                e.preventDefault();
                closeModal();
            }
        }
    });

    // Close modal events
    $backdrop.on('click', closeModal);
    $('[id="search-close"]').on('click', closeModal);

    // Search functionality
    $input.on('input', function () {
        const searchTerm = $(this).val().trim();

        if (searchTerm === currentTerm) return;
        currentTerm = searchTerm;
        cancelSearch();
        currentResults = [];
        selectedIndex = -1;

        if (searchTerm.length < 2 || searchTerm.length > 80) {
            $results.html('<div style="color: #a1a1aa; font-size: 14px;">Digite pelo menos 2 caracteres...</div>');
            currentResults = [];
            selectedIndex = -1;
            return;
        }

        // Show loading
        $results.html('<div style="display: flex; align-items: center; gap: 8px; color: #a1a1aa; font-size: 14px; padding: 12px;"><div class="search-loading"></div> Buscando...</div>');

        searchTimeout = setTimeout(() => {
            searchProducts(searchTerm);
        }, 300);
    });

    // Keyboard navigation in search results
    $input.on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeModal();
            return;
        }

        if (currentResults.length === 0) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            selectedIndex = (selectedIndex + 1) % currentResults.length;
            updateSelection();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            selectedIndex = selectedIndex <= 0 ? currentResults.length - 1 : selectedIndex - 1;
            updateSelection();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (selectedIndex >= 0 && currentResults[selectedIndex]) {
                document.dispatchEvent(new CustomEvent('mm:search-select', { detail: { url: currentResults[selectedIndex].url, query: $input.val() } }));
                window.location.href = currentResults[selectedIndex].url;
            }
        }
    });

    function searchProducts(searchTerm) {
        if (typeof advanced_header_ajax === 'undefined') {
            $results.html('<div style="color: #a1a1aa; font-size: 14px; padding: 12px;">Busca não configurada</div>');
            return;
        }

        const generation = searchGeneration;
        const cached = searchCache.get(searchTerm);
        if (cached && Date.now() - cached.at < 30000) { displayResults(cached.data); return; }
        activeRequest = $.ajax({
            timeout: 8000,
            url: advanced_header_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'search_products',
                search_term: searchTerm,
                nonce: advanced_header_ajax.nonce
            },
            success: function (response) {
                if (generation !== searchGeneration || currentTerm !== searchTerm) return;
                if (response.success && Array.isArray(response.data) && response.data.length > 0) {
                    if (searchCache.size >= 20) searchCache.delete(searchCache.keys().next().value);
                    searchCache.set(searchTerm, { at: Date.now(), data: response.data.slice(0, 15) });
                    displayResults(response.data);
                    announceResults(response.data.length);
                } else {
                    $results.html('<div style="color: #a1a1aa; font-size: 14px; padding: 12px;">Nenhum resultado encontrado</div>');
                    currentResults = [];
                    selectedIndex = -1;
                    announceResults(0);
                }
            },
            error: function (xhr, status) {
                if (status === 'abort' || generation !== searchGeneration || currentTerm !== searchTerm) return;
                $results.html('<div style="color: #a1a1aa; font-size: 14px; padding: 12px;">Erro na busca. Tente novamente.</div>');
                currentResults = [];
                selectedIndex = -1;
            }
        });
    }

    function displayResults(results) {
        currentResults = results;
        selectedIndex = -1;

        let html = '';

        results.forEach((item, index) => {
            const cleanPrice = typeof item.price_text === 'string' ? item.price_text : $('<div>').html(item.price || '').text();

            html += '<div class="search-result-item" data-index="' + index + '">';

            if (item.type === 'product') {
                html += '<div class="search-result-image">';
                if (item.image) {
                    html += '<img src="' + escapeHTML(item.image) + '" alt="' + escapeHTML(item.title) + '">';
                } else {
                    html += '<i class="ri-image-line"></i>';
                }
                html += '</div>';

                html += '<div class="search-result-content">';
                html += '<div class="search-result-title">' + escapeHTML(item.title) + '</div>';
                html += '<div class="search-result-meta">' + escapeHTML(cleanPrice) + '</div>';
                html += '</div>';

                html += '<div class="search-result-type product">Produto</div>';
            } else if (item.type === 'category') {
                html += '<div class="search-result-image">';
                html += '<i class="ri-folder-line" style="font-size: 18px;"></i>';
                html += '</div>';

                html += '<div class="search-result-content">';
                html += '<div class="search-result-title">' + escapeHTML(item.title) + '</div>';
                html += '<div class="search-result-meta">' + escapeHTML(item.count) + '</div>';
                html += '</div>';

                html += '<div class="search-result-type category">Categoria</div>';
            }

            html += '</div>';
        });

        $results.html(html);

        // Click events for results
        $('.search-result-item').on('click', function () {
            const index = parseInt($(this).data('index'));
            if (currentResults[index]) {
                addToSearchHistory($input.val())
                document.dispatchEvent(new CustomEvent('mm:search-select', { detail: { url: currentResults[index].url, query: $input.val() } }));
                window.location.href = currentResults[index].url;
            }
        });

        // Hover events
        $('.search-result-item').on('mouseenter', function () {
            selectedIndex = parseInt($(this).data('index'));
            updateSelection();
        });

        // Make items focusable for accessibility
        $('.search-result-item').attr('tabindex', '0').on('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).click();
            }
        });
    }

    function updateSelection() {
        $('.search-result-item').removeClass('selected');

        if (selectedIndex >= 0) {
            const $selected = $('.search-result-item[data-index="' + selectedIndex + '"]');
            $selected.addClass('selected');

            // Scroll into view if needed
            const container = $('[id="search-results"]:visible').first()[0];
            const element = $selected[0];

            if (element && container) {
                const containerTop = container.scrollTop;
                const containerBottom = containerTop + container.clientHeight;
                const elementTop = element.offsetTop;
                const elementBottom = elementTop + element.clientHeight;

                if (elementTop < containerTop) {
                    container.scrollTop = elementTop;
                } else if (elementBottom > containerBottom) {
                    container.scrollTop = elementBottom - container.clientHeight;
                }
            }
        }
    }

    // === ACCOUNT DROPDOWN ===

    let accountDropdownTimeout;

    // Toggle account dropdown on click
    $('.account-dropdown-trigger').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();

        const $dropdown = $(this).siblings('.account-dropdown-menu');
        const isOpen = $dropdown.hasClass('show');

        // Close all dropdowns first
        $('.account-dropdown-menu').removeClass('show');
        $('.account-dropdown-trigger').attr('aria-expanded', 'false');
        closeDesktopDropdowns();

        if (!isOpen) {
            $dropdown.addClass('show');
            $(this).attr('aria-expanded', 'true');
        }
    });

    // Close account dropdown on outside click
    $(document).on('click', function (e) {
        if (!$(e.target).closest('.account-dropdown').length) {
            $('.account-dropdown-menu').removeClass('show');
            $('.account-dropdown-trigger').attr('aria-expanded', 'false');
        }
    });

    // Close account dropdown on escape
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            $('.account-dropdown-menu').removeClass('show');
            $('.account-dropdown-trigger').attr('aria-expanded', 'false');
        }
    });

    // Handle logout button click (if exists)
    $('.account-dropdown-menu .logout-btn').on('click', function (e) {
        e.preventDefault();

        // Confirm logout
        if (confirm('Tem certeza que deseja sair?')) {
            // Redirect to logout URL or handle logout
            window.location.href = $(this).data('logout-url') || '/wp-login.php?action=logout';
        }
    });

    // === MOBILE MENU ===
    $mobileMenu.find('.mobile-submenu').attr('inert', '');
    $mobileMenu.find('.mobile-submenu-toggle').attr('aria-expanded', 'false');
    function openMobileMenu() {
        $mobileMenu.removeAttr('inert').attr('aria-hidden', 'false').addClass('open');
        $mobileMenuBtn.attr('aria-expanded', 'true');
        $mobileMenuOverlay.removeClass('hidden').addClass('show');
        $('body').css('overflow', 'hidden');
        $mobileMenuClose.filter(':visible').first().focus();
    }

    function closeMobileMenu() {
        const hadFocus = $mobileMenu.find(document.activeElement).length > 0;
        if (hadFocus) $mobileMenuBtn.filter(':visible').first().focus();
        $mobileMenu.removeClass('open').attr('aria-hidden', 'true').attr('inert', '');
        $mobileMenuBtn.attr('aria-expanded', 'false');
        $mobileMenuOverlay.addClass('hidden').removeClass('show');
        $('body').css('overflow', '');
    }

    $mobileMenuBtn.on('click', openMobileMenu);
    $mobileMenuClose.on('click', closeMobileMenu);
    $mobileMenuOverlay.on('click', closeMobileMenu);

    $mobileMenu.on('keydown', function (e) {
        if (e.key !== 'Tab') return;
        const $items = $(this).find('a,button,input,select,[tabindex]:not([tabindex="-1"])').filter(':visible');
        const first = $items.first()[0], last = $items.last()[0];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault(); if (last) last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault(); if (first) first.focus();
        }
    });

    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && $mobileMenu.hasClass('open')) {
            closeMobileMenu();
        }
    });

    $('.mobile-submenu-toggle').on('click', function (e) {
        e.preventDefault();
        const $submenu = $(this).siblings('.mobile-submenu');
        const $icon = $(this).find('.ri-arrow-down-s-line');

        if ($submenu.hasClass('open')) {
            $submenu.attr('inert', '');
            $(this).attr('aria-expanded', 'false');
            $submenu.css('max-height', $submenu[0].scrollHeight + 'px');
            $submenu[0].offsetHeight;

            $submenu.removeClass('open').css('max-height', '0px');
        } else {
            $submenu.removeAttr('inert');
            $(this).attr('aria-expanded', 'true');
            $submenu.addClass('open').css('max-height', $submenu[0].scrollHeight + 'px');

            $submenu.one('transitionend', function () {
                if ($submenu.hasClass('open')) {
                    $submenu.css('max-height', 'none');
                }
            });
        }

        $icon.toggleClass('rotate-180');
    });

    // === DESKTOP DROPDOWN ===
    const $desktopDropdowns = $('.advanced-header-nav .dropdown-container');
    let dropdownTimeout;
    let clickOpenedMenu = null;

    function closeDesktopDropdowns() {
        clearTimeout(dropdownTimeout);
        clickOpenedMenu = null;
        $desktopDropdowns.find('.dropdown-menu')
            .removeClass('show').attr('aria-hidden', 'true').attr('inert', '');
        $desktopDropdowns.find('.dropdown-trigger').attr('aria-expanded', 'false');
    }

    function openDesktopDropdown($container, focusLast) {
        clearTimeout(dropdownTimeout);
        closeDesktopDropdowns();
        $('.account-dropdown-menu').removeClass('show');
        $('.account-dropdown-trigger').attr('aria-expanded', 'false');
        const $menu = $container.children('.dropdown-menu');
        const navBottom = $container.closest('.advanced-header-nav')[0].getBoundingClientRect().bottom;
        $menu.css('max-height', Math.max(120, window.innerHeight - navBottom - 16) + 'px');
        $menu.addClass('show').attr('aria-hidden', 'false').removeAttr('inert');
        $container.children('.dropdown-trigger').attr('aria-expanded', 'true');
        if (focusLast !== undefined) {
            const $links = $menu.find('a');
            $links.eq(focusLast ? -1 : 0).trigger('focus');
        }
    }

    $desktopDropdowns.find('.dropdown-menu').attr('aria-hidden', 'true').attr('inert', '');
    $desktopDropdowns.children('.dropdown-trigger').attr('aria-expanded', 'false');

    $desktopDropdowns.on('mouseenter', function () {
        if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            openDesktopDropdown($(this));
        }
    }).on('mouseleave', function () {
        const $container = $(this);
        clearTimeout(dropdownTimeout);
        dropdownTimeout = setTimeout(() => {
            if (!$container.has(document.activeElement).length &&
                !$container.is(document.activeElement)) {
                closeDesktopDropdowns();
            }
        }, 180);
    }).on('focusout', function () {
        const container = this;
        setTimeout(() => {
            if (!container.contains(document.activeElement)) {
                closeDesktopDropdowns();
            }
        }, 0);
    });

    $desktopDropdowns.children('.dropdown-trigger').on('click', function () {
        const $container = $(this).parent();
        if (clickOpenedMenu === this) {
            closeDesktopDropdowns();
        } else {
            openDesktopDropdown($container);
            clickOpenedMenu = this;
        }
    }).on('keydown', function (e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            openDesktopDropdown($(this).parent(), e.key === 'ArrowUp');
        } else if (e.key === 'Escape') {
            e.preventDefault();
            closeDesktopDropdowns();
        }
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.advanced-header-nav .dropdown-container').length) {
            closeDesktopDropdowns();
        }
    });

    $desktopDropdowns.on('keydown', '.dropdown-menu a', function (e) {
        const $links = $(this).closest('.dropdown-menu').find('a');
        const index = $links.index(this);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const step = e.key === 'ArrowDown' ? 1 : -1;
            $links.eq((index + step + $links.length) % $links.length).trigger('focus');
        } else if (e.key === 'Escape') {
            e.preventDefault();
            const $container = $(this).closest('.dropdown-container');
            $container.children('.dropdown-trigger').trigger('focus');
            closeDesktopDropdowns();
        }
    });

    // === ACCESSIBILITY IMPROVEMENTS ===

    // Trap focus within modal
    $modal.on('keydown', function (e) {
        if (e.key === 'Tab') {
            const focusableElements = $modal.find('input, button, [tabindex]:not([tabindex="-1"]), .search-result-item');
            const firstElement = focusableElements.first();
            const lastElement = focusableElements.last();

            if (e.shiftKey) {
                if ($(e.target).is(firstElement)) {
                    e.preventDefault();
                    lastElement.focus();
                }
            } else {
                if ($(e.target).is(lastElement)) {
                    e.preventDefault();
                    firstElement.focus();
                }
            }
        }
    });

    // Announce search results to screen readers
    function announceResults(count) {
        const announcement = count > 0 ?
            count + ' resultados encontrados' :
            'Nenhum resultado encontrado';

        // Create temporary element for screen reader announcement
        const $announcement = $('<div>', {
            'aria-live': 'polite',
            'aria-atomic': 'true',
            'class': 'sr-only',
            'text': announcement
        });

        $('body').append($announcement);
        setTimeout(() => $announcement.remove(), 1000);
    }

    // === PERFORMANCE OPTIMIZATIONS ===

    // Debounce resize events
    let resizeTimeout;
    $(window).on('resize', function () {
        clearTimeout(resizeTimeout);
        resizeTimeout = setTimeout(() => {
            // Close mobile menu on resize to desktop
            if ($(window).width() > 1100 && $mobileMenu.hasClass('open')) {
                closeMobileMenu();
            }

            // Close dropdowns on resize
            closeDesktopDropdowns();
            $('.account-dropdown-menu').removeClass('show');
            $('.account-dropdown-trigger').attr('aria-expanded', 'false');
        }, 250);
    });

    // Preload search when user hovers over search button
    let searchPreloaded = false;
    $openBtn.on('mouseenter', function () {
        if (!searchPreloaded && typeof advanced_header_ajax !== 'undefined') {
            // Preload search functionality
            searchPreloaded = true;
        }
    });

    // Navigate within the account dropdown with arrows.
    $('.account-dropdown-menu').on('keydown', 'a, button', function (e) {
        const $links = $(this).closest('.account-dropdown-menu').find('a, button');
        const currentIndex = $links.index(this);

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            const nextIndex = (currentIndex + 1) % $links.length;
            $links.eq(nextIndex).focus();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            const prevIndex = currentIndex > 0 ? currentIndex - 1 : $links.length - 1;
            $links.eq(prevIndex).focus();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            $(this).closest('.account-dropdown-menu').removeClass('show');
            $(this).closest('.account-dropdown').find('.account-dropdown-trigger').focus();
        }
    });

    // === MOBILE MENU KEYBOARD NAVIGATION ===

    $('.mobile-submenu-toggle').on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $(this).click();
        }
    });

    // === ERROR HANDLING AND FALLBACKS ===

    // Global error handler for plugin-specific errors
    window.addEventListener('error', function (e) {
        if (e.message && e.message.includes('advanced-header')) {
            console.warn('Advanced Header Plugin Error:', e.message);

            // Fallback: Ensure basic functionality works
            if ($modal.length && !$modal.data('fallback-initialized')) {
                $modal.data('fallback-initialized', true);

                // Basic modal functionality without animations
                $openBtn.off('click').on('click', function () {
                    $modal.show();
                    $input.focus();
                });

                $backdrop.add('#search-close').off('click').on('click', function () {
                    $modal.hide();
                    $('body').css('overflow', '');
                });
            }

            return true; // Prevent default error handling
        }
        return false;
    });

    // Check for required elements and warn if missing
    if ($modal.length === 0) {
        console.warn('Advanced Header: Search modal element not found. Make sure the plugin shortcode is properly rendered.');
    }

    if ($mobileMenu.length === 0) {
        console.warn('Advanced Header: Mobile menu element not found.');
    }

    if (typeof advanced_header_ajax === 'undefined') {
        console.warn('Advanced Header: Ajax configuration not found. Search functionality may not work.');
    }

    // === SEARCH ENHANCEMENTS ===

    // Clear search when modal opens
    $modal.on('show', function () {
        $input.val('');
        selectedIndex = -1;
        currentResults = [];
        $results.html('<div style="color: #a1a1aa; font-size: 14px;">Digite para buscar produtos...</div>');
    });

    // Search history (simple implementation)
    let searchHistory = [];
    try {
        const raw = localStorage.getItem('advanced_header_search_history') || '[]';
        const stored = raw.length <= 8192 ? JSON.parse(raw) : [];
        if (Array.isArray(stored)) searchHistory = stored.filter(t => typeof t === 'string' && t.length >= 2 && t.length <= 80).slice(0, 10);
    } catch (error) { /* Histórico indisponível não impede a navegação. */ }

    function addToSearchHistory(term) {
        if (typeof term !== 'string' || term.length < 2 || term.length > 80) return;
        // Remove if already exists
        searchHistory = searchHistory.filter(item => item !== term);

        // Add to beginning
        searchHistory.unshift(term);

        // Keep only last 10 searches
        searchHistory = searchHistory.slice(0, 10);

        // Save to localStorage
        try {
            localStorage.setItem('advanced_header_search_history', JSON.stringify(searchHistory));
        } catch (e) {
            // Handle localStorage errors silently
            console.error("Advanced header search history error", e);
        }
    }

    function showSearchHistory() {
        if (searchHistory.length === 0) return;

        let html = '<div class="advanced-search-history" style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #27272a;">';
        html += '<div style="color: #a1a1aa; font-size: 12px; margin-bottom: 8px;">Pesquisas recentes</div>';

        searchHistory.slice(0, 5).forEach(term => {
            html += '<div class="search-history-item" style="padding: 4px 8px; cursor: pointer; border-radius: 4px; font-size: 14px; color: #d4d4d8; margin-bottom: 2px;">';
            html += '<i class="ri-history-line" style="margin-right: 8px; color: #a1a1aa;"></i>' + escapeHTML(term);
            html += '</div>';
        });

        html += '</div>';

        $results.find('.advanced-search-history').remove();
        $results.prepend(html);

        // Click handlers for history items
        $('.search-history-item').on('click', function () {
            const term = $(this).text().trim();
            $input.val(term).trigger('input');
        });
    }

    // Show history when input is focused and empty
    $input.on('focus', function () {
        if ($(this).val().trim() === '' && searchHistory.length > 0) {
            showSearchHistory();
        }
    });

    // Add successful searches to history
    $input.on('keydown', function (e) {
        if (e.key === 'Enter' && selectedIndex >= 0 && currentResults[selectedIndex]) {
            addToSearchHistory($(this).val().trim());
        }
    });

    // === TOUCH IMPROVEMENTS FOR MOBILE ===

    // Improve touch targets
    $('.search-result-item, .mobile-submenu-toggle, .dropdown-trigger, .account-dropdown-trigger').each(function () {
        if ($(this).height() < 44) {
            $(this).css('min-height', '44px');
        }
    });

    // Handle touch events for better mobile experience
    let touchStartY = 0;

    $mobileMenu.on('touchstart', function (e) {
        touchStartY = e.touches[0].clientY;
    });

    $mobileMenu.on('touchmove', function (e) {
        const touchY = e.touches[0].clientY;
        const $menu = $(this);

        // Prevent overscroll
        if ($menu.scrollTop() === 0 && touchY > touchStartY) {
            e.preventDefault();
        }

        const maxScroll = $menu[0].scrollHeight - $menu.height();
        if ($menu.scrollTop() >= maxScroll && touchY < touchStartY) {
            e.preventDefault();
        }
    });

    // === INITIALIZATION COMPLETE ===
    // Mark plugin as initialized
    $('body').addClass('advanced-header-loaded');

    // Dispatch custom event for other scripts
    $(document).trigger('advancedHeaderReady');

    // Debug info (only in development)
    if (window.location.hostname === 'localhost' || window.location.hostname.includes('dev')) {
        console.log('Advanced Header Plugin initialized successfully');
        console.log('Features loaded:', {
            searchModal: $modal.length > 0,
            mobileMenu: $mobileMenu.length > 0,
            ajaxSearch: typeof advanced_header_ajax !== 'undefined',
            searchHistory: searchHistory.length,
            accountDropdown: $('.account-dropdown').length > 0
        });
    }
});

// === EXTERNAL API FOR DEVELOPERS ===
window.AdvancedHeader = {
    openSearch: function () {
        jQuery('[id="open-search-btn"]:visible').first().click();
    },

    closeSearch: function () {
        jQuery('[id="search-close"]:visible').first().click();
    },

    openMobileMenu: function () {
        jQuery('[id="mobile-menu-btn"]:visible').first().click();
    },

    closeMobileMenu: function () {
        jQuery('[id="mobile-menu-close"]:visible').first().click();
    },

    toggleAccountDropdown: function () {
        jQuery('.account-dropdown-trigger').click();
    },

    search: function (term) {
        const $input = jQuery('[id="search-input"]:visible').first();
        $input.val(term).trigger('input');
    },

    clearSearchHistory: function () {
        try {
            localStorage.removeItem('advanced_header_search_history');
            return true;
        } catch (e) {
            return false;
        }
    }
};
