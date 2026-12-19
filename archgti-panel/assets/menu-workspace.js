/* WordPress owns the forms, item ordering, capabilities and menu persistence. */
(() => {
'use strict';
const cfg = window.ArchPanelWorkspace;
if (cfg?.kind !== 'menus' || !window.jQuery) return;
const $ = window.jQuery;
const find = (selector, root = document) => root.querySelector(selector);
const all = (selector, root = document) => [...root.querySelectorAll(selector)];
const menuItems = tree => all(':scope > .menu-item', tree);
const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').trim().toLocaleLowerCase('pt-BR');
const resultsText = count => `${count} ${count === 1 ? 'resultado' : 'resultados'}`;

function node(tag, attributes, ...children) {
    const element = document.createElement(tag);
    for (const [key, value] of Object.entries(attributes)) element.setAttribute(key, value);
    element.append(...children);
    return element;
}

function button(label, handler, secondary = true) {
    const control = node('button', {type: 'button', class: secondary ? 'ap-button ap-secondary' : 'ap-button'}, label);
    control.addEventListener('click', handler);
    return control;
}

function feedback(region, message, error = false) {
    region.classList.toggle('is-error', error);
    region.setAttribute('role', error ? 'alert' : 'status');
    region.textContent = message;
}

function heading(wrap) {
    const actions = node('div', {class: 'ap-workspace-actions'});
    const copy = node('div', {class: 'ap-workspace-heading-copy'},
        node('a', {href: cfg.settings, class: 'ap-workspace-back'}, '← Configurações'),
        node('h1', {}, 'Menus de navegação'));
    find(':scope > h1', wrap)?.remove();
    const preview = find(':scope > .page-title-action', wrap);
    if (preview) {
        preview.classList.add('ap-menu-preview');
        find(':scope > nav.nav-tab-wrapper', wrap)?.append(preview);
    }
    wrap.prepend(node('header', {class: 'ap-workspace-heading'}, copy, actions));
    return actions;
}

function translate(selector, translations, root = document) {
    for (const element of all(selector, root)) {
        for (const child of element.childNodes) {
            if (child.nodeType !== Node.TEXT_NODE) continue;
            const label = child.textContent.trim();
            if (Object.hasOwn(translations, label)) child.textContent = child.textContent.replace(label, translations[label]);
        }
    }
}

function localizeNative() {
    translate('#screen-meta-links .show-settings, #contextual-help-link, .nav-tab-wrapper .nav-tab, .ap-menu-preview, .manage-menus :is(label,a,.add-new-menu-action,.add-edit-menu-action,.screen-reader-text), #update-nav-menu > h2, .menu-name-label, .menu-settings h3, .menu-settings label, .menu-settings-group-name, .bulk-select-button-label, .menu-delete, .menu-cancel, #menu-name-desc, .notice-success p, #menu-locations-table :is(th, .locations-row-links a, .locations-row-links span, option[value="0"])', {
        'Screen Options': 'Opções de tela', 'Help': 'Ajuda', 'Manage with Live Preview': 'Pré-visualizar',
        'Edit Menus': 'Editar menus', 'Manage Locations': 'Localizações', 'Select a menu to edit:': 'Menu para editar',
        'create a new menu': 'crie um menu', 'Menu structure': 'Estrutura do menu', 'Menu Settings': 'Configurações do menu',
        'or': 'ou', 'Edit your menu below, or': 'Edite seu menu abaixo ou',
        '. Do not forget to save your changes!': '.', 'Click the Save Menu button to save your changes.': 'Clique em Salvar menu para confirmar as alterações.',
        'Menu Name': 'Nome do menu', 'Bulk Select': 'Selecionar em lote', 'Delete Menu': 'Excluir menu', 'Cancel': 'Cancelar',
        'Auto add pages': 'Adicionar páginas automaticamente', 'Menu location': 'Localizações do menu',
        'Automatically add new top-level pages to this menu': 'Adicionar automaticamente novas páginas de primeiro nível a este menu',
        'Give your menu a name, then click Create Menu.': 'Dê um nome ao menu para criá-lo.',
        'Menu Location': 'Localização', 'Assigned Menu': 'Menu atribuído', '— Select a Menu —': '— Selecione um menu —',
        'Menu locations updated.': 'Localizações atualizadas.',
        'Edit': 'Editar', 'Edit selected menu': 'Editar menu selecionado', 'Use new menu': 'Criar menu para esta localização'
    });
    const values = {'Save Menu': 'Salvar menu', 'Create Menu': 'Criar menu', 'Remove Selected Items': 'Remover itens selecionados', 'Save Changes': 'Salvar localizações', 'Select': 'Selecionar'};
    for (const input of all('input.menu-save, input.menu-items-delete, input#nav-menu-locations, .manage-menus input[type=submit]')) {
        if (Object.hasOwn(values, input.value)) input.value = values[input.value];
    }
    const nav = find('.nav-tab-wrapper');
    nav?.setAttribute('aria-label', 'Administração de menus');
    for (const location of all('.theme-location-set')) {
        const label = location.firstChild;
        if (label?.nodeType === Node.TEXT_NODE) label.textContent = label.textContent.replace('(Currently set to:', '(Menu atual:');
    }
    const guide = find('.nav-tab-wrapper ~ p');
    if (find('#menu-locations-wrap') && /Your theme supports .*menu/.test(guide?.textContent ?? '')) {
        guide.textContent = 'Escolha qual menu aparecerá em cada localização do tema.';
    }
    const instructions = find('.drag-instructions p');
    if (instructions && /Drag the items/i.test(instructions.textContent)) {
        instructions.textContent = 'Arraste os itens para ordenar. Abra um item para mover pelo teclado ou editar seus campos.';
    }
}

function localizePicker(column) {
    translate('.accordion-section-title :is(button,span), .add-menu-item-tabs a, .button-controls label, .customlinkdiv label', {
        'Pages': 'Páginas', 'Posts': 'Posts', 'Products': 'Produtos', 'Custom Links': 'Links personalizados',
        'Categories': 'Categorias', 'Tags': 'Tags', 'Formats': 'Formatos', 'Product brands': 'Marcas de produtos',
        'Product categories': 'Categorias de produtos', 'Product tags': 'Tags de produtos', 'WooCommerce endpoints': 'Endpoints do WooCommerce',
        'Most Recent': 'Mais recentes', 'Most Used': 'Mais usadas', 'View All': 'Ver todos', 'Search': 'Pesquisar',
        'Select All': 'Selecionar todos', 'Link Text': 'Texto do link'
    }, column);
    for (const input of all('input.submit-add-to-menu', column)) {
        if (input.value === 'Add to Menu') input.value = 'Adicionar ao menu';
    }
}

function localizeItem(item) {
    translate('.item-type, .is-submenu, .menu-item-settings label, .menu-item-settings .description span, .field-move-visual-label, .menus-move, .item-delete, .item-cancel', {
        'Custom Link': 'Link personalizado', 'Page': 'Página', 'Product': 'Produto', 'Category': 'Categoria',
        'sub item': 'Subitem', 'Navigation Label': 'Rótulo de navegação',
        'Title Attribute': 'Atributo do título', 'Open link in a new tab': 'Abrir link em nova aba',
        'CSS Classes (optional)': 'Classes CSS (opcional)', 'Link Relationship (XFN)': 'Relação do link (XFN)',
        'Description': 'Descrição', 'The description will be displayed in the menu if the active theme supports it.': 'A descrição aparece no menu se o tema a oferecer.',
        'Menu Parent': 'Item pai', 'Menu Order': 'Posição no menu', 'Move': 'Mover', 'Up one': 'Subir', 'Down one': 'Descer',
        'To the top': 'Mover para o início', 'Remove': 'Remover', 'Cancel': 'Cancelar'
    }, item);
    const edit = find('.item-edit', item);
    const settings = find('.menu-item-settings', item);
    if (!edit || !settings) return;
    edit.setAttribute('role', 'button');
    edit.setAttribute('aria-controls', settings.id);
    edit.setAttribute('aria-expanded', String(item.classList.contains('menu-item-edit-active')));
}

function setupPicker(column, tree, frame, actions, status) {
    const picker = node('dialog', {class: 'ap-dialog ap-menu-picker', 'aria-labelledby': 'ap-menu-picker-title'});
    if (typeof picker.showModal !== 'function') return;
    const open = button('Adicionar itens', () => showPicker(), true);
    const close = button('Fechar', () => picker.close());
    const filter = node('input', {type: 'search', placeholder: 'Filtrar itens carregados…'});
    const result = node('span', {class: 'ap-menu-picker-result', role: 'status'});
    const message = node('div', {class: 'ap-workspace-feedback', role: 'status'});
    const top = node('div', {class: 'ap-menu-picker-heading'}, node('h2', {id: 'ap-menu-picker-title'}, 'Adicionar itens ao menu'), close);
    const search = node('div', {class: 'ap-menu-picker-search'}, node('label', {}, 'Filtro da lista aberta', filter), result);
    picker.append(top, search, message, column);
    frame.append(picker);
    actions.prepend(open);
    localizePicker(column);
    const counts = new WeakMap();
    let returning = false;

    function showPicker(fromHistory = false) {
        if (picker.open || returning) return;
        filter.value = '';
        message.textContent = '';
        picker.showModal();
        if (!fromHistory) history.pushState({...history.state, apMenuItems: true}, '');
        filterItems();
        picker.scrollTop = 0;
        filter.focus({preventScroll: true});
    }

    function filterItems() {
        const term = normalize(filter.value);
        const section = find('.accordion-section.open:not(.hide-if-js)', column);
        const panel = section && find('.tabs-panel-active', section);
        const matches = new Set();
        const rows = panel ? all('li', panel).filter(row => find(':scope > label', row)) : [];
        for (const row of all('.ap-menu-picker-hidden', column)) row.classList.remove('ap-menu-picker-hidden');
        filter.readOnly = !rows.length;
        if (!term || !rows.length) {
            result.textContent = '';
            return;
        }
        let count = 0;
        for (const row of rows) {
            const label = find(':scope > label', row);
            if (!normalize(label.textContent).includes(term) && !find('input:checked', label)) continue;
            count++;
            for (let item = row; item && panel.contains(item); item = item.parentElement.closest('li')) matches.add(item);
        }
        for (const row of rows) row.classList.toggle('ap-menu-picker-hidden', !matches.has(row));
        result.textContent = resultsText(count);
    }

    filter.addEventListener('input', filterItems);
    column.addEventListener('click', event => {
        if (event.target.closest('.accordion-section-title, .nav-tab-link, .select-all, .menu-item-checkbox')) requestAnimationFrame(filterItems);
    });
    picker.addEventListener('close', () => {
        if (history.state?.apMenuItems) {
            returning = true;
            history.back();
        }
        open.focus();
    });
    picker.addEventListener('click', event => {
        if (event.target !== picker) return;
        const bounds = picker.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) picker.close();
    });
    window.addEventListener('popstate', () => {
        returning = false;
        if (history.state?.apMenuItems) showPicker(true);
        else if (picker.open) picker.close();
    });
    // WordPress uses :hidden when saving Screen Options. Give its closed picker measurable boxes during that event.
    document.addEventListener('click', event => {
        if (picker.open || !event.target.matches('input.hide-postbox-tog')) return;
        picker.classList.add('ap-menu-measuring');
        setTimeout(() => picker.classList.remove('ap-menu-measuring'), 0);
    }, true);
    const action = settings => typeof settings.data === 'string' ? new URLSearchParams(settings.data).get('action') : settings.data?.action;
    $(document).on('ajaxSend.apMenuWorkspace', (event, xhr, settings) => {
        if (action(settings) === 'add-menu-item') counts.set(xhr, menuItems(tree).length);
    });
    $(document).on('ajaxComplete.apMenuWorkspace', (event, xhr, settings) => {
        switch (action(settings)) {
            case 'menu-quick-search':
            case 'menu-get-metabox':
                localizePicker(column);
                filterItems();
                break;
            case 'add-menu-item':
                if (menuItems(tree).length > counts.get(xhr)) {
                    if (picker.open) picker.close();
                    feedback(status, 'Itens adicionados. Salve o menu para confirmar.');
                } else {
                    feedback(picker.open ? message : status, 'Os itens não foram adicionados. Confira os dados e tente novamente.', true);
                }
                break;
        }
    });
}

function setupTree(tree) {
    const search = node('input', {type: 'search', placeholder: 'Nome de um item…'});
    const count = node('span', {role: 'status'});
    let matches = [];
    let index = -1;
    const next = button('Próximo resultado', () => {
        index = (index + 1) % matches.length;
        const item = matches[index];
        item.scrollIntoView({block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
        find('.item-edit', item)?.focus({preventScroll: true});
        count.textContent = `${index + 1} de ${resultsText(matches.length)}`;
    });
    tree.before(node('div', {class: 'ap-menu-tools'}, node('label', {}, 'Localizar item no menu', search), next, count));

    function update() {
        const items = menuItems(tree);
        const term = normalize(search.value);
        matches = [];
        index = -1;
        for (const item of items) {
            const match = Boolean(term) && normalize(find('.menu-item-title', item)?.textContent ?? '').includes(term);
            item.classList.toggle('ap-menu-match', match);
            if (match) matches.push(item);
        }
        count.textContent = term ? resultsText(matches.length) : `${items.length} ${items.length === 1 ? 'item' : 'itens'} no menu`;
        next.hidden = !term;
        next.disabled = !matches.length;
    }

    search.addEventListener('input', update);
    search.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        if (matches.length) next.click();
    });
    tree.addEventListener('input', event => {
        if (event.target.matches('.edit-menu-item-title')) update();
    });
    tree.addEventListener('keydown', event => {
        if (event.key !== ' ' || !event.target.matches('.item-edit')) return;
        event.preventDefault();
        event.target.click();
    });
    tree.addEventListener('click', event => {
        if (!event.target.closest('.item-edit, .item-cancel')) return;
        const item = event.target.closest('.menu-item');
        const edit = item && find('.item-edit', item);
        if (edit) requestAnimationFrame(() => edit.setAttribute('aria-expanded', String(item.classList.contains('menu-item-edit-active'))));
    });
    menuItems(tree).forEach(localizeItem);
    new MutationObserver(records => {
        for (const {addedNodes} of records) {
            for (const child of addedNodes) if (child instanceof Element && child.matches('.menu-item')) localizeItem(child);
        }
        update();
    }).observe(tree, {childList: true});
    update();
}

$(function () {
    const frame = find('#nav-menus-frame');
    const locations = find('#menu-locations-wrap');
    const wrap = (frame ?? locations)?.closest('.wrap');
    if (!wrap) return;
    const actions = heading(wrap);
    localizeNative();
    const tree = find('#menu-to-edit', wrap);
    const column = find('#menu-settings-column', wrap);
    const status = node('div', {class: 'ap-workspace-feedback', role: 'status'});
    const save = find('#save_menu_header', wrap);
    if (save) {
        const name = find('#menu-name', wrap);
        actions.append(button(save.value, () => {
            if (!save.disabled) save.click();
            if (name && !name.value.trim()) {
                name.focus();
                name.reportValidity();
            }
        }, false));
        save.classList.add('ap-workspace-original-save');
        save.tabIndex = -1;
        save.setAttribute('aria-hidden', 'true');
    }
    if (tree) setupTree(tree);
    if (frame && column && tree) setupPicker(column, tree, frame, actions, status);
    wrap.querySelector('.ap-workspace-heading').after(status);
    const active = find('.ap-nav-link[href*="nav-menus.php"]');
    active?.classList.add('is-active');
    active?.setAttribute('aria-current', 'page');
    active?.closest('details')?.setAttribute('open', '');
    document.body.classList.add('ap-workspace-ready');
});
})();
