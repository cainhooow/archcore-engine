/**
 * Modal API - JavaScript
 * Arquivo: assets/js/modal-api.js
 */

(function ($) {
    'use strict';

    // Private instance: other plugins cannot change this sanitizer's configuration/hooks.
    const purify = window.DOMPurify && window.DOMPurify(window);
    function renderHTML($target, value) {
        const html = value == null ? '' : String(value);
        $target.empty();
        if (!purify || !purify.isSupported) {
            $target.text(html); // Fail closed if the sanitizer cannot run.
            return;
        }
        const fragment = purify.sanitize(html, {
            RETURN_DOM_FRAGMENT: true,
            USE_PROFILES: { html: true, svg: true },
            FORBID_TAGS: ['style', 'template'],
            FORBID_ATTR: ['srcset', 'autofocus'],
            ALLOW_UNKNOWN_PROTOCOLS: false
        });
        $target[0].appendChild(fragment);
    }

    window.ModalAPI = {
        modals: Object.create(null),
        destroyTimers: Object.create(null),
        previousBodyOverflow: null,
        previousFocus: Object.create(null),
        openOrder: [],
        focusModal: function (id) {
            const modal = this.getModal(id)[0];
            if (!modal || modal.contains(document.activeElement)) return;
            const first = $(modal).find('button:not(:disabled), a[href], input:not(:disabled):not([type=hidden]), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]').filter(':visible').first()[0];
            (first || modal).focus();
        },
        restoreFocus: function (id) {
            const top = this.openOrder[this.openOrder.length - 1];
            if (top) this.focusModal(top);
            else if (this.previousFocus[id] && this.previousFocus[id].isConnected) this.previousFocus[id].focus();
            delete this.previousFocus[id];
        },

        getModal: function (id) {
            return $(document.getElementById(id));
        },

        /**
         * Criar um novo modal
         * @param {Object} options - Configurações do modal
         * @param {string} options.id - ID único do modal
         * @param {string} options.title - Título do modal
         * @param {string} options.body - Conteúdo HTML do corpo
         * @param {string} options.footer - Conteúdo HTML do rodapé
         * @param {string} options.width - Largura do modal (ex: '600px')
         * @param {boolean} options.showClose - Mostrar botão de fechar
         * @param {function} options.onOpen - Callback ao abrir
         * @param {function} options.onClose - Callback ao fechar
         */
        create: function (options) {
            const defaults = {
                id: 'modal-' + Date.now() + '-' + Math.random().toString(36).slice(2),
                title: '',
                body: '',
                footer: '',
                width: 'var(--ag-modal-width,600px)',
                showClose: true,
                onOpen: null,
                onClose: null
            };

            const settings = $.extend({}, defaults, options);
            settings.id = String(settings.id);

            // Se o modal já existe, apenas atualizar e abrir
            if (this.modals[settings.id]) {
                this.update(settings.id, settings);
                this.open(settings.id);
                return settings.id;
            }

            // Criar overlay se não existir
            if ($('#modal-api-overlay').length === 0) {
                $('body').append('<div id="modal-api-overlay" class="modal-api-overlay"></div>');

                $('#modal-api-overlay').on('click', function () {
                    ModalAPI.closeAll();
                });
            }

            // Criar estrutura do modal
            const $modal = $('<div>', { id: settings.id, class: 'modal-api-container archgti-modal wp-dark-mode-ignore', role: 'dialog', 'aria-modal': 'true', 'aria-hidden': 'true', 'aria-labelledby': settings.id + '-title', tabindex: '-1' })
                .css('width', settings.width);
            $modal[0].inert = true;
            const $header = $('<div>', { class: 'modal-api-header' });
            $header.append($('<h3>', { class: 'modal-api-title', id: settings.id + '-title' }).text(settings.title));
            if (settings.showClose) {
                $header.append($('<button>', { class: 'modal-api-close', 'aria-label': 'Fechar', type: 'button' }).text('×'));
            }
            const $body = $('<div>', { class: 'modal-api-body' });
            renderHTML($body, settings.body);
            $modal.append($header, $body);
            if (settings.footer) {
                const $footer = $('<div>', { class: 'modal-api-footer' });
                renderHTML($footer, settings.footer);
                $modal.append($footer);
            }
            if (!document.getElementById('modal-api-root')) {
                $('body').append($('<div>', { id: 'modal-api-root' }));
            }
            $('#modal-api-root').append($modal);

            // Adicionar evento de fechar
            $modal.find('.modal-api-close').on('click', function () {
                ModalAPI.close(settings.id);
            });

            // Prevenir fechar ao clicar no modal
            $modal.on('click', function (e) {
                e.stopPropagation();
            });

            // Armazenar configurações
            this.modals[settings.id] = settings;

            // Abrir modal
            this.open(settings.id);

            return settings.id;
        },

        /**
         * Abrir um modal existente
         * @param {string} id - ID do modal
         */
        open: function (id) {
            if (!this.modals[id]) {
                console.error('Modal não encontrado:', id);
                return;
            }
            if (this.destroyTimers[id]) {
                clearTimeout(this.destroyTimers[id]);
                delete this.destroyTimers[id];
            }

            if (!this.isOpen(id)) this.previousFocus[id] = document.activeElement;
            this.openOrder = this.openOrder.filter(openId => openId !== id);
            this.openOrder.push(id);
            // Mostrar overlay
            $('#modal-api-overlay').addClass('active');

            // Mostrar modal
            const $modal = this.getModal(id);
            if (!$modal.hasClass('active')) {
                // Ensure the hidden state has painted before starting the CSS transition.
                void $modal[0].offsetWidth;
                $modal.addClass('active');
            }

            $modal.attr('aria-hidden', 'false');
            $modal[0].inert = false;
            $modal.css('z-index', 999999 + this.openOrder.length);
            // Callback
            if (typeof this.modals[id].onOpen === 'function') {
                this.modals[id].onOpen();
            }

            this.focusModal(id);

            // Prevenir scroll no body
            if (this.previousBodyOverflow === null) {
                this.previousBodyOverflow = document.body.style.overflow;
            }
            $('body').css('overflow', 'hidden');
        },

        /**
         * Fechar um modal
         * @param {string} id - ID do modal
         */
        close: function (id) {
            if (!this.modals[id]) {
                console.error('Modal não encontrado:', id);
                return;
            }
            if (!this.isOpen(id)) {
                return;
            }

            // Callback antes de fechar
            if (typeof this.modals[id].onClose === 'function') {
                this.modals[id].onClose();
            }

            // Remover classe active
            const modal = this.getModal(id).removeClass('active').attr('aria-hidden', 'true')[0];
            modal.inert = true;
            this.openOrder = this.openOrder.filter(openId => openId !== id);
            this.restoreFocus(id);

            // Verificar se há outros modais abertos
            setTimeout(() => {
                if ($('.modal-api-container.active').length === 0) {
                    $('#modal-api-overlay').removeClass('active');
                    document.body.style.overflow = this.previousBodyOverflow === null ? '' : this.previousBodyOverflow;
                    this.previousBodyOverflow = null;
                }
            }, 300);
        },

        /**
         * Fechar todos os modais
         */
        closeAll: function () {
            const openIds = Object.keys(this.modals).filter(id => this.isOpen(id));
            const restoreId = this.openOrder[0];
            $('.modal-api-container.active').removeClass('active').attr('aria-hidden', 'true').each(function () { this.inert = true; });
            this.openOrder = [];
            if (restoreId) this.restoreFocus(restoreId);
            $('#modal-api-overlay').removeClass('active');
            document.body.style.overflow = this.previousBodyOverflow === null ? '' : this.previousBodyOverflow;
            this.previousBodyOverflow = null;

            // Callbacks
            openIds.forEach(id => {
                if (typeof this.modals[id].onClose === 'function') {
                    this.modals[id].onClose();
                }
            });
        },

        /**
         * Atualizar conteúdo de um modal
         * @param {string} id - ID do modal
         * @param {Object} options - Novas configurações
         */
        update: function (id, options) {
            if (!this.modals[id]) {
                console.error('Modal não encontrado:', id);
                return;
            }

            const $modal = this.getModal(id);

            if (options.title !== undefined) {
                $modal.children('.modal-api-header').children('.modal-api-title').text(options.title);
            }

            if (options.body !== undefined) {
                renderHTML($modal.children('.modal-api-body'), options.body);
            }

            if (options.footer !== undefined) {
                if (options.footer) {
                    let $footer = $modal.children('.modal-api-footer');
                    if (!$footer.length) {
                        $footer = $('<div>', { class: 'modal-api-footer' }).appendTo($modal);
                    }
                    renderHTML($footer, options.footer);
                } else {
                    $modal.children('.modal-api-footer').remove();
                }
            }

            if (options.width !== undefined) {
                $modal.css('width', options.width);
            }
            if (options.showClose !== undefined) {
                const $close = $modal.find('.modal-api-close');
                if (options.showClose && !$close.length) {
                    $modal.find('.modal-api-header').append(
                        $('<button>', { class: 'modal-api-close', 'aria-label': 'Fechar', type: 'button' })
                            .text('×').on('click', () => this.close(id))
                    );
                } else if (!options.showClose) {
                    $close.remove();
                }
            }

            // Atualizar configurações armazenadas
            this.modals[id] = $.extend({}, this.modals[id], options);
        },

        /**
         * Destruir um modal completamente
         * @param {string} id - ID do modal
         */
        destroy: function (id) {
            if (!this.modals[id]) {
                console.error('Modal não encontrado:', id);
                return;
            }

            this.close(id);

            this.destroyTimers[id] = setTimeout(() => {
                if (!this.isOpen(id)) {
                    this.getModal(id).remove();
                    delete this.modals[id];
                }
                delete this.destroyTimers[id];
            }, 300);
        },

        /**
         * Verificar se um modal está aberto
         * @param {string} id - ID do modal
         * @returns {boolean}
         */
        isOpen: function (id) {
            return this.getModal(id).hasClass('active');
        }
    };

    // Fechar modal com ESC
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            ModalAPI.closeAll();
        } else if (e.key === 'Tab' && ModalAPI.openOrder.length) {
            const id = ModalAPI.openOrder[ModalAPI.openOrder.length - 1];
            const modal = ModalAPI.getModal(id)[0];
            const focusable = $(modal).find('button:not(:disabled), a[href], input:not(:disabled):not([type=hidden]), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]').filter(':visible').toArray();
            if (!focusable.length) { e.preventDefault(); modal.focus(); return; }
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (e.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) { e.preventDefault(); first.focus(); }
        }
    });

})(jQuery);
