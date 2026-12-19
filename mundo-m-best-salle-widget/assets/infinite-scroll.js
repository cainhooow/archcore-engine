(() => {
    'use strict';

    const config = window.mundomBestsellers || {};
    const REQUEST_TIMEOUT = 20000;
    // O HTML pode vir do cache de página com um nonce vencido; o renovado vale para todas as grades.
    let nonce = config.nonce || '';
    let refreshing = null;

    async function request(params) {
        const controller = 'AbortController' in window ? new AbortController() : null;
        const timer = controller ? window.setTimeout(() => controller.abort(), REQUEST_TIMEOUT) : null;
        try {
            const response = await fetch(config.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                },
                body: new URLSearchParams(params).toString(),
                signal: controller ? controller.signal : undefined,
            });
            const text = await response.text();
            let payload = null;
            try {
                payload = JSON.parse(text);
            } catch (error) {
                payload = null;
            }
            return { status: response.status, ok: response.ok, text, payload };
        } finally {
            if (timer) window.clearTimeout(timer);
        }
    }

    // Grades que falham juntas compartilham a mesma renovação.
    function refreshNonce(rejected) {
        if (nonce !== rejected) return Promise.resolve();
        if (!refreshing) refreshing = fetchNonce().finally(() => { refreshing = null; });
        return refreshing;
    }

    async function fetchNonce() {
        const result = await request({ action: 'mundom_bestsellers_nonce' });
        const fresh = result.ok && result.payload && result.payload.success && result.payload.data
            ? result.payload.data.nonce : '';
        if (!fresh) throw new Error('Nonce unavailable');
        nonce = fresh;
    }

    async function requestPage(page, query) {
        const send = (token) => request({ action: 'mundom_load_more_bestsellers', nonce: token, page: String(page), query });
        const used = nonce;
        let result = await send(used);
        // check_ajax_referer responde 403 com "-1". Renova uma única vez, sem laço.
        if (result.status === 403 && result.text.trim() === '-1') {
            await refreshNonce(used);
            result = await send(nonce);
        }
        if (!result.ok) throw new Error(`HTTP ${result.status}`);
        if (!result.payload || !result.payload.success || !result.payload.data) throw new Error('Invalid response');
        return result.payload.data;
    }

    // Evita repetir cards quando o catálogo muda entre o cache da página 1 e os lotes seguintes.
    function appendUnique(grid, html) {
        const idOf = (element) => {
            const match = /(?:^|\s)e-loop-item-(\d+)(?:\s|$)/.exec(element.getAttribute('class') || '');
            return match ? match[1] : null;
        };
        const seen = new Set(Array.from(grid.children, idOf).filter(Boolean));
        const template = document.createElement('template');
        template.innerHTML = html;
        Array.from(template.content.children).forEach((element) => {
            const id = idOf(element);
            if (id && seen.has(id)) element.remove();
            else if (id) seen.add(id);
        });
        grid.appendChild(template.content);
    }

    function initializeShell(shell) {
        if (shell.dataset.infiniteReady === 'true') {
            return;
        }

        const grid = shell.querySelector('.bestsellers-loop-grid');
        const sentinel = shell.querySelector('.bestsellers-loop-sentinel');
        const status = shell.querySelector('.bestsellers-loop-status');
        const statusText = status ? status.querySelector('.bestsellers-loop-status-text') : null;
        const retryButton = status ? status.querySelector('.bestsellers-loop-retry') : null;
        const fallbackLink = status ? status.querySelector('.bestsellers-loop-fallback') : null;
        const maxPages = Number.parseInt(shell.dataset.maxPages || '1', 10);

        if (!grid || !sentinel || !status || maxPages <= 1) {
            shell.dataset.infiniteReady = 'true';
            return;
        }

        shell.dataset.infiniteReady = 'true';
        let loading = false;
        let finished = false;
        let failed = false;
        let observer;
        let placeholders;

        const showPlaceholders = () => {
            if (placeholders) return;
            const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
            placeholders = Array.from({ length: Math.min(4, Math.max(1, columns)) }, () => {
                const card = document.createElement('div');
                card.className = 'mm-product-skeleton';
                card.setAttribute('aria-hidden', 'true');
                card.innerHTML = '<span></span><span></span><span></span>';
                grid.appendChild(card);
                return card;
            });
        };

        const hidePlaceholders = () => {
            if (!placeholders) return;
            placeholders.forEach(card => card.remove());
            placeholders = null;
        };

        const setStatus = (message, isError = false) => {
            status.hidden = false;
            status.classList.toggle('is-error', isError);
            status.setAttribute('aria-busy', isError ? 'false' : 'true');
            if (statusText) {
                statusText.textContent = message;
            }
            if (retryButton) {
                retryButton.hidden = !isError;
            }
            if (fallbackLink) {
                fallbackLink.hidden = !isError;
            }
        };

        const finish = () => {
            finished = true;
            hidePlaceholders();
            status.hidden = false;
            status.classList.remove('is-error');
            status.classList.add('is-finished');
            status.setAttribute('aria-busy', 'false');
            if (statusText) {
                statusText.textContent = config.finishedText || 'Todos os produtos foram carregados.';
            }
            if (retryButton) {
                retryButton.hidden = true;
            }
            if (fallbackLink) {
                fallbackLink.hidden = true;
            }
            if (observer) {
                observer.disconnect();
            }
        };

        const loadNextPage = async () => {
            if (loading || finished) {
                return;
            }

            const currentPage = Number.parseInt(shell.dataset.page || '1', 10);
            if (currentPage >= maxPages) {
                finish();
                return;
            }

            loading = true;
            setStatus(config.loadingText || 'Carregando mais produtos…');
            showPlaceholders();

            try {
                const data = await requestPage(currentPage + 1, shell.dataset.query || '{}');

                hidePlaceholders();
                if (data.html) {
                    appendUnique(grid, data.html);
                }

                const loadedPage = Number.parseInt(data.page || String(currentPage + 1), 10);
                shell.dataset.page = String(loadedPage);
                loading = false;

                document.dispatchEvent(new CustomEvent('mundom:products-loaded', {
                    detail: { shell, page: loadedPage },
                }));

                if (!data.hasMore || loadedPage >= maxPages) {
                    finish();
                } else {
                    status.hidden = true;
                    status.setAttribute('aria-busy', 'false');
                }
            } catch (error) {
                loading = false;
                failed = true;
                hidePlaceholders();
                setStatus(config.errorText || 'Não foi possível carregar. Tente novamente.', true);
            }
        };

        if (retryButton) {
            retryButton.addEventListener('click', () => {
                failed = false;
                loadNextPage();
            });
        }

        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver((entries) => {
                // Após uma falha, só o botão tenta de novo; rolar a página não repete pedidos.
                if (!failed && entries.some((entry) => entry.isIntersecting)) {
                    loadNextPage();
                }
            }, { rootMargin: '600px 0px' });
            observer.observe(sentinel);
        } else {
            retryButton.hidden = false;
            setStatus('Carregar mais produtos', true);
        }
    }

    function initializeAll() {
        document.querySelectorAll('.bestsellers-loop-shell').forEach(initializeShell);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeAll, { once: true });
    } else {
        initializeAll();
    }

    window.addEventListener('elementor/frontend/init', initializeAll);
})();
