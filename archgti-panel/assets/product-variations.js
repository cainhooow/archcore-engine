/* ArchPanel product variations: a view over the native WooCommerce fields and actions. */
(function (window, document) {
	'use strict';

	const cfg = window.ArchPanelWorkspace || {};
	const $ = window.jQuery;
	const namespace = '.apProductVariations';
	const instances = new WeakMap();
	let sequence = 0;

	const q = (selector, root = document) => root.querySelector(selector);
	const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));

	function node(tag, properties = {}, ...children) {
		const element = document.createElement(tag);
		for (const [key, value] of Object.entries(properties)) {
			if (key === 'class') element.className = value;
			else if (key === 'text') element.textContent = value;
			else if (['checked', 'disabled', 'hidden', 'indeterminate'].includes(key)) element[key] = Boolean(value);
			else element.setAttribute(key, value);
		}
		for (const child of children) {
			if (child !== null && child !== undefined) element.append(child);
		}
		return element;
	}

	function button(label, handler) {
		const element = node('button', {
			type: 'button',
			class: 'ap-button ap-secondary',
			text: label,
		});
		element.addEventListener('click', handler);
		return element;
	}

	function actionName(data) {
		if (typeof data === 'string') return new URLSearchParams(data).get('action');
		if (data instanceof URLSearchParams || data instanceof FormData) return data.get('action');
		return data && typeof data === 'object' ? data.action || '' : '';
	}

	function normalizedText(value) {
		return String(value || '')
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.toLocaleLowerCase('pt-BR')
			.trim();
	}

	function nativePrice(row, sale = false) {
		return q(`input[name^="variable_${sale ? 'sale' : 'regular'}_price["]`, row);
	}

	function enabledInput(row) {
		return q('input[name^="variable_enabled["]', row);
	}

	function stockInput(row) {
		return q('select[name^="variable_stock_status["]', row);
	}

	function stockManagement(row) {
		return q('.variable_manage_stock', row);
	}

	function skuInput(row) {
		return q('input[name^="variable_sku["]', row);
	}

	function attributeSelects(row) {
		return all('.ap-pv__attribute-fields select', row);
	}

	function attributeKey(select) {
		return (select.name || '').split('[')[0];
	}

	function attributeLabel(select) {
		const first = select.options[0]?.textContent || attributeKey(select);
		return first
			.trim()
			.replace(/^(Any|Qualquer)\s+/i, '')
			.replace(/[….\s]+$/g, '')
			.trim() || attributeKey(select).replace(/^attribute_/, '').replaceAll('_', ' ');
	}

	class VariationWorkspace {
		constructor(form, panel) {
			this.form = form;
			this.panel = panel;
			this.productData = panel.closest('#woocommerce-product-data') || q('#woocommerce-product-data');
			this.requests = new Map();
			this.requestFailed = false;
			this.requestSaved = false;
			this.attributeSignature = '';
			this.id = `ap-pv-${++sequence}`;
			this.root = null;
			this.api = { refresh: () => this.refresh(), panel };
		}

		init() {
			this.buildTools();
			this.bindEvents();
			this.syncBulkControl();
			this.refresh();
			this.panel.classList.add('ap-pv-mounted');
			return this.api;
		}

		buildTools() {
			const existing = q(':scope > .ap-pv', this.panel);
			if (existing) existing.remove();

			this.search = node('input', {
				type: 'search',
				id: `${this.id}-search`,
				placeholder: 'SKU, atributo ou número…',
				autocomplete: 'off',
			});
			this.stock = node('select', { id: `${this.id}-stock`, 'aria-label': 'Filtrar por estoque' });
			for (const [value, label] of [
				['', 'Estoque: todos'],
				['instock', 'Em estoque'],
				['outofstock', 'Sem estoque'],
				['onbackorder', 'Sob encomenda'],
				['managed', 'Com controle próprio'],
				['unmanaged', 'Sem controle próprio'],
			]) this.stock.append(node('option', { value, text: label }));

			this.status = node('select', { id: `${this.id}-status`, 'aria-label': 'Filtrar por disponibilidade' });
			for (const [value, label] of [
				['', 'Disponibilidade: todas'],
				['enabled', 'Habilitadas'],
				['disabled', 'Desativadas'],
			]) this.status.append(node('option', { value, text: label }));

			this.attributes = node('div', { class: 'ap-pv__attribute-filters' });
			this.counter = node('output', { class: 'ap-pv__counter', role: 'status', 'aria-live': 'polite' });
			this.selection = node('input', { type: 'checkbox', id: `${this.id}-selection` });
			this.clearSelection = button('Limpar seleção', () => {
				for (const row of this.rows()) {
					const check = q('.ap-pv__select', row);
					if (check) check.checked = false;
				}
				this.selection.checked = false;
				this.updateSelection();
			});
			this.clearFilters = button('Limpar filtros', () => {
				this.search.value = '';
				this.stock.value = '';
				this.status.value = '';
				for (const filter of all('select', this.attributes)) filter.value = '';
				this.filterRows();
				this.search.focus();
			});

			this.scope = node('select', { id: `${this.id}-scope`, 'aria-label': 'Variações que receberão os valores' });
			this.scope.append(
				node('option', { value: 'selected', text: 'Selecionadas nesta página' }),
				node('option', { value: 'visible', text: 'Visíveis nesta página' }),
			);
			this.type = node('select', { id: `${this.id}-field`, 'aria-label': 'Campo a preencher em massa' });
			for (const [value, label] of [
				['price', 'Preço normal'],
				['sale', 'Preço promocional'],
				['stock', 'Quantidade em estoque'],
				['stock_status', 'Status do estoque'],
				['enabled', 'Disponibilidade para venda'],
				['manage_stock', 'Controle de estoque'],
			]) this.type.append(node('option', { value, text: label }));
			this.amount = node('input', {
				type: 'text',
				id: `${this.id}-value`,
				inputmode: 'decimal',
				placeholder: 'Novo valor',
				'aria-label': 'Novo valor',
			});
			this.choice = node('select', { id: `${this.id}-choice`, 'aria-label': 'Novo valor para as variações', hidden: true });
			this.apply = button('Preencher campos', () => this.applyValues());
			this.feedback = node('p', { class: 'ap-pv__feedback', role: 'status', 'aria-live': 'polite', hidden: true });
			this.empty = node('p', {
				class: 'ap-pv__empty',
				text: 'Nenhuma variação desta página corresponde aos filtros.',
				hidden: true,
			});
			this.loading = node('div', { class: 'ap-pv__loading', role: 'status', 'aria-live': 'polite', hidden: true });

			const filters = node('details', { class: 'ap-pv__options' },
				node('summary', { text: 'Filtros' }),
				node('fieldset', { class: 'ap-pv__filters' },
					node('legend', { class: 'screen-reader-text', text: 'Filtrar variações desta página' }),
					node('label', { for: `${this.id}-stock` }, node('span', { text: 'Estoque' }), this.stock),
					node('label', { for: `${this.id}-status` }, node('span', { text: 'Disponibilidade' }), this.status),
				),
				this.attributes,
			);
			const selection = node('div', { class: 'ap-pv__selection' },
				node('label', { for: `${this.id}-selection` }, this.selection, node('span', { text: 'Selecionar visíveis' })),
				this.clearFilters,
				this.clearSelection,
			);
			const bulk = node('details', { class: 'ap-pv__bulk' },
				node('summary', { text: 'Edição em massa nesta página' }),
				node('div', { class: 'ap-pv__bulk-grid' },
					node('label', { for: `${this.id}-scope` }, node('span', { text: 'Aplicar em' }), this.scope),
					node('label', { for: `${this.id}-field` }, node('span', { text: 'Campo' }), this.type),
					node('div', { class: 'ap-pv__bulk-value' },
						node('label', { for: `${this.id}-value`, class: 'ap-pv__amount-label' }, node('span', { text: 'Valor' }), this.amount),
						node('label', { for: `${this.id}-choice`, class: 'ap-pv__choice-label' }, node('span', { text: 'Valor' }), this.choice),
					),
					this.apply,
				),
				node('p', { text: 'Confira os valores e clique em “Salvar variações” para aplicar as alterações.' }),
			);

			this.root = node('section', { class: 'ap-pv', 'aria-labelledby': `${this.id}-title` },
				node('header', { class: 'ap-pv__header' },
					node('h3', { id: `${this.id}-title`, text: 'Gerenciar variações' }),
					this.counter,
				),
				node('label', { class: 'ap-pv__search', for: `${this.id}-search` },
					node('span', { text: 'Buscar nesta página' }), this.search),
				filters,
				selection,
				bulk,
				this.feedback,
				this.empty,
				this.loading,
			);
			this.panel.prepend(this.root);
		}

		bindEvents() {
			this.search.addEventListener('input', () => this.filterRows());
			this.stock.addEventListener('change', () => this.filterRows());
			this.status.addEventListener('change', () => this.filterRows());
			this.selection.addEventListener('change', () => {
				for (const row of this.visibleRows()) {
					const check = q('.ap-pv__select', row);
					if (check) check.checked = this.selection.checked;
				}
				this.updateSelection();
			});
			this.scope.addEventListener('change', () => this.updateSelection());
			this.type.addEventListener('change', () => this.syncBulkControl());

			$(this.productData).on(`woocommerce_variations_loaded${namespace}`, () => this.refresh());
			$(this.productData).on(`woocommerce_variations_saved${namespace}`, () => this.refresh());
			$(this.panel).on(`woocommerce_variations_added${namespace} reload${namespace}`, () => {
				window.setTimeout(() => this.refresh(), 0);
			});
			$(this.panel).on(`input${namespace} change${namespace}`, '.woocommerce_variations :input', (event) => {
				if (event.target.classList.contains('ap-pv__select')) return;
				const row = event.target.closest('.woocommerce_variation');
				if (!row) return;
				window.setTimeout(() => {
					this.syncRow(row);
					if (!row.contains(document.activeElement)) this.filterRows();
					else this.updateSelection();
				}, 0);
			});
			this.panel.addEventListener('focusout', (event) => {
				const row = event.target.closest('.woocommerce_variation');
				if (row && !row.contains(event.relatedTarget)) requestAnimationFrame(() => this.filterRows());
			});
			$(this.panel).on(`click${namespace}`, '.woocommerce_variation > h3', () => {
				window.setTimeout(() => this.syncExpansions(), 420);
			});
			$(this.panel).on(`click${namespace}`, '.expand_all, .close_all', () => {
				window.setTimeout(() => this.syncExpansions(), 0);
			});
			$(this.panel).on(`keydown${namespace}`, '.woocommerce_variation h3 .sort', (event) => {
				if (event.key === 'Enter' || event.key === ' ') {
					event.preventDefault();
					event.currentTarget.click();
				}
			});

			this.form.addEventListener('invalid', (event) => {
				const row = event.target.closest?.('.woocommerce_variation');
				if (!row || !this.panel.contains(row)) return;
				this.search.value = '';
				this.stock.value = '';
				this.status.value = '';
				for (const filter of all('select', this.attributes)) filter.value = '';
				this.filterRows();
				q('.variations_tab a')?.click();
				$(row).removeClass('closed').addClass('open');
				$(q('.woocommerce_variable_attributes', row)).stop(true, true).show();
				this.syncExpansion(row, true);
			}, true);
			this.form.addEventListener('change', (event) => {
				if (!event.target.matches('#_manage_stock, #_stock, #_stock_status, #_thumbnail_id')) return;
				for (const row of this.rows()) this.syncRow(row);
				this.filterRows();
			});

			const watched = [
				'woocommerce_load_variations',
				'woocommerce_save_variations',
				'woocommerce_add_variation',
				'woocommerce_remove_variations',
				'woocommerce_link_all_variations',
				'woocommerce_bulk_edit_variations',
				'woocommerce_add_attributes_and_variations',
			];
			$(document).on(`ajaxSend${namespace}`, (event, xhr, settings) => {
				const action = actionName(settings.data);
				if (!watched.includes(action)) return;
				if (!this.requests.size) {
					this.requestFailed = false;
					this.requestSaved = false;
				}
				this.requests.set(xhr, action);
				this.panel.setAttribute('aria-busy', 'true');
				this.loading.replaceChildren(node('p', {
					text: action === 'woocommerce_save_variations' ? 'Salvando variações pelo WooCommerce…' : 'Atualizando variações pelo WooCommerce…',
				}));
				if (!this.rows().length && typeof cfg.loading === 'string') {
					const skeleton = node('div', { class: 'ap-pv__skeleton', 'aria-hidden': 'true' });
					skeleton.innerHTML = cfg.loading;
					this.loading.append(skeleton);
				}
				this.loading.hidden = false;
				this.updateSelection();
			});
			$(document).on(`ajaxComplete${namespace}`, (event, xhr) => {
				const action = this.requests.get(xhr);
				if (!action) return;
				this.requests.delete(xhr);
				const response = xhr.responseText?.trim() || '';
				const saving = action === 'woocommerce_save_variations';
				const validationError = saving && /class=["'][^"']*\b(?:error|notice-error)\b/i.test(response);
				const applicationError = xhr.responseJSON?.success === false || response === '-1' || validationError;
				if (xhr.status < 200 || xhr.status >= 300 || applicationError) this.requestFailed = true;
				else if (saving) this.requestSaved = true;
				if (this.requests.size) return;
				this.loading.hidden = true;
				this.panel.setAttribute('aria-busy', 'false');
				this.refresh();
				if (this.requestFailed) {
					this.notify('Uma ou mais operações não foram concluídas. Confira os avisos do WooCommerce e os dados antes de tentar novamente.', true);
				} else if (this.requestSaved) {
					this.notify('Variações salvas.');
				}
			});
		}

		list() {
			return q('#variable_product_options_inner > .woocommerce_variations', this.panel)
				|| q('.woocommerce_variations', this.panel);
		}

		rows() {
			const list = this.list();
			return list ? all(':scope > .woocommerce_variation', list) : [];
		}

		visibleRows() {
			return this.rows().filter((row) => !row.classList.contains('ap-pv-filtered'));
		}

		stockState(row) {
			const managed = Boolean(stockManagement(row)?.checked);
			const inherited = !managed && Boolean(q('#_manage_stock', this.form)?.checked);
			const status = inherited ? q('#_stock_status', this.form) : stockInput(row);
			const quantity = inherited ? q('#_stock', this.form) : q('input[name^="variable_stock["]', row);
			return { managed, inherited, status, quantity };
		}

		formatPagination() {
			for (const links of all('.variations-pagenav .pagination-links', this.panel)) {
				const page = q(':scope > .paging-select', links);
				if (!page) continue;
				page.classList.add('ap-pv__page-counter');
				const pagination = node('span', { class: 'ap-pv__pagination' }, ...links.childNodes);
				links.append(pagination);
			}
		}

		refresh() {
			if (!this.panel.isConnected) return;
			if (!this.root?.isConnected) this.buildTools();
			const list = this.list();
			this.root.hidden = !list || (!this.rows().length && Number(list.dataset.total || 0) === 0 && !this.requests.size);
			if (list) {
				list.classList.add('ap-pv__list');
				list.setAttribute('role', 'list');
				list.setAttribute('aria-label', 'Variações da página atual');
			}
			const save = q('button.save-variation-changes', this.panel);
			if (save && save.textContent !== 'Salvar variações') save.textContent = 'Salvar variações';
			this.formatPagination();
			for (const row of this.rows()) this.decorateRow(row);
			this.syncAttributeFilters();
			this.syncExpansions();
			this.filterRows();
		}

		decorateRow(row) {
			const heading = q(':scope > h3', row);
			const content = q(':scope > .woocommerce_variable_attributes', row);
			if (!heading || !content) return;
			row.classList.add('ap-pv-item');
			row.setAttribute('role', 'listitem');
			const id = q('.variable_post_id', row)?.value || q('.remove_variation', row)?.getAttribute('rel') || 'nova';
			if (!heading.id) heading.id = `${this.id}-variation-${id}-${++sequence}`;
			if (!content.id) content.id = `${heading.id}-editor`;
			row.setAttribute('aria-labelledby', heading.id);
			content.classList.add('ap-pv__editor');
			heading.classList.add('ap-pv__summary');

			if (!q(':scope > .ap-pv__main', heading)) {
				const strong = q(':scope > strong', heading);
				const main = node('span', { class: 'ap-pv__main' },
					node('span', { class: 'ap-pv__title' }, strong || node('strong', { text: `#${id}` })),
					node('span', { class: 'ap-pv__meta' }),
				);
				const pick = node('input', {
					type: 'checkbox',
					class: 'ap-pv__select',
					'aria-label': `Selecionar variação ${id}`,
				});
				pick.addEventListener('click', (event) => event.stopPropagation());
				pick.addEventListener('input', (event) => event.stopPropagation());
				pick.addEventListener('change', (event) => {
					event.stopPropagation();
					this.updateSelection();
				});
				const pickLabel = node('label', { class: 'ap-pv__pick' }, pick,
					node('span', { class: 'screen-reader-text', text: `Selecionar variação ${id}` }));
				pickLabel.addEventListener('click', (event) => event.stopPropagation());

				const thumb = node('span', {
					class: 'ap-pv__thumb',
					'aria-hidden': 'true',
				});
				const actions = node('span', { class: 'ap-pv__actions' });
				for (const element of [q(':scope > .sort', heading), q(':scope > .edit_variation', heading), q(':scope > .remove_variation', heading)]) {
					if (element) actions.append(element);
				}
				const sort = q('.sort', actions);
				if (sort) {
					sort.setAttribute('role', 'button');
					sort.setAttribute('tabindex', '0');
					sort.setAttribute('aria-label', `Definir ordem da variação ${id}`);
					sort.append(node('span', { class: 'ap-pv__order-label', text: 'Ordenar' }));
				}
				const edit = q('.edit_variation', actions);
				if (edit) {
					edit.textContent = 'Editar';
					edit.setAttribute('aria-label', `Editar variação ${id}`);
					edit.setAttribute('aria-controls', content.id);
					edit.setAttribute('aria-expanded', 'false');
				}
				const remove = q('.remove_variation', actions);
				if (remove) {
					remove.textContent = 'Remover';
					remove.setAttribute('aria-label', `Remover variação ${id}`);
				}
				heading.prepend(pickLabel, thumb);
				thumb.after(main);
				heading.append(actions);
			}

			if (!q('.ap-pv__attribute-fields', row)) {
				const selects = all(':scope > select', heading);
				const fields = node('fieldset', { class: 'ap-pv__attribute-fields' },
					node('legend', { text: 'Combinação de atributos' }));
				for (const select of selects) {
					const key = attributeKey(select);
					const label = node('label', {}, node('span', { text: attributeLabel(select) }), select);
					label.setAttribute('data-attribute', key);
					fields.append(label);
				}
				if (selects.length) {
					const data = q(':scope > .data', content) || content;
					data.prepend(fields);
				}
			}
			this.syncRow(row);
		}

		syncRow(row) {
			const id = q('.variable_post_id', row)?.value || 'nova';
			const combination = attributeSelects(row).map((select) => select.selectedOptions[0]?.textContent.trim() || '').filter(Boolean);
			const title = q('.ap-pv__title', row);
			if (title) {
				let output = q('.ap-pv__combination', title);
				if (!output) {
					output = node('span', { class: 'ap-pv__combination' });
					title.append(output);
				}
				output.textContent = combination.join(' · ') || 'Qualquer combinação';
				output.title = output.textContent;
				q('.ap-pv__summary', row)?.setAttribute('aria-label', `Variação ${id}: ${output.textContent}`);
			}
			const skuField = skuInput(row);
			const sku = skuField?.value.trim() || skuField?.placeholder.trim() || 'Sem SKU';
			const regular = nativePrice(row)?.value.trim();
			const sale = nativePrice(row, true)?.value.trim();
			const price = regular ? `Preço ${regular}` : 'Sem preço';
			const stock = this.stockState(row);
			const stockStatus = stock.status?.value || 'instock';
			const stockLabel = stock.status?.selectedOptions[0]?.textContent.trim() || 'Em estoque';
			const stockSummary = stock.inherited ? `Estoque do produto: ${stock.quantity?.value || '0'}`
				: stock.managed ? `Estoque ${stock.quantity?.value || '0'}` : stockLabel;
			const enabled = enabledInput(row)?.checked !== false;
			const meta = q('.ap-pv__meta', row);
			if (meta) {
				meta.replaceChildren(
					node('span', { class: 'ap-pv__sku', text: sku, title: sku }),
					node('span', { class: 'ap-pv__price', text: sale ? `${price} · Promoção ${sale}` : price }),
					node('span', { class: 'ap-pv__stock', 'data-stock': stockStatus, text: stockSummary }),
					node('span', { class: 'ap-pv__state', 'data-enabled': enabled ? 'yes' : 'no', text: enabled ? 'Habilitada' : 'Desativada' }),
				);
			}
			const image = Number(q('.upload_image_id', row)?.value)
				? q('.upload_image img', row) : q('#set-post-thumbnail img', this.form);
			const source = image?.getAttribute('src');
			const thumb = q('.ap-pv__thumb', row);
			if (thumb && source) {
				let thumbnail = q('img', thumb);
				if (!thumbnail) {
					thumb.replaceChildren();
					thumbnail = node('img', { alt: '', loading: 'lazy' });
					thumb.append(thumbnail);
				}
				if (thumbnail.getAttribute('src') !== source) thumbnail.setAttribute('src', source);
			} else if (thumb && !q('.dashicons', thumb)) {
				thumb.replaceChildren(node('span', { class: 'dashicons dashicons-format-image' }));
			}
			row.classList.toggle('ap-pv-dirty', row.classList.contains('variation-needs-update'));
		}

		syncExpansions() {
			for (const row of this.rows()) this.syncExpansion(row);
		}

		syncExpansion(row, forced) {
			const content = q(':scope > .woocommerce_variable_attributes', row);
			if (!content) return;
			const expanded = typeof forced === 'boolean' ? forced : content.style.display !== 'none';
			q('.edit_variation', row)?.setAttribute('aria-expanded', String(expanded));
			row.classList.toggle('ap-pv-expanded', expanded);
		}

		syncAttributeFilters() {
			const definitions = new Map();
			for (const row of this.rows()) {
				for (const select of attributeSelects(row)) {
					const key = attributeKey(select);
					if (!key) continue;
					if (!definitions.has(key)) definitions.set(key, { label: attributeLabel(select), options: new Map() });
					const definition = definitions.get(key);
					for (const option of select.options) {
						if (option.value !== '') definition.options.set(option.value, option.textContent.trim());
					}
				}
			}
			const signature = JSON.stringify(Array.from(definitions, ([key, value]) => [key, value.label, Array.from(value.options)]));
			if (signature === this.attributeSignature) return;
			const previous = new Map(all('select', this.attributes).map((select) => [select.dataset.attribute, select.value]));
			this.attributeSignature = signature;
			this.attributes.replaceChildren();
			for (const [key, definition] of definitions) {
				const id = `${this.id}-filter-${++sequence}`;
				const select = node('select', { id, 'data-attribute': key, 'aria-label': `Filtrar por ${definition.label}` });
				select.append(node('option', { value: '', text: `${definition.label}: todos` }));
				for (const [value, label] of definition.options) select.append(node('option', { value, text: label }));
				select.value = previous.get(key) || '';
				if (select.value !== (previous.get(key) || '')) select.value = '';
				select.addEventListener('change', () => this.filterRows());
				this.attributes.append(node('label', { for: id }, node('span', { text: definition.label }), select));
			}
			this.attributes.hidden = !definitions.size;
		}

		matches(row) {
			const term = normalizedText(this.search.value);
			const attributes = attributeSelects(row);
			const options = attributes.map((select) => select.selectedOptions[0]?.textContent || '').join(' ');
			const sku = skuInput(row)?.value || skuInput(row)?.placeholder || '';
			const id = q('.variable_post_id', row)?.value || '';
			const price = nativePrice(row)?.value || '';
			if (term && !normalizedText(`${options} ${sku} ${id} ${price}`).includes(term)) return false;
			const stock = this.stockState(row);
			if (['managed', 'unmanaged'].includes(this.stock.value) && (this.stock.value === 'managed') !== stock.managed) return false;
			if (['instock', 'outofstock', 'onbackorder'].includes(this.stock.value) && stock.status?.value !== this.stock.value) return false;
			const enabled = enabledInput(row)?.checked !== false;
			if (this.status.value && (this.status.value === 'enabled') !== enabled) return false;
			for (const filter of all('select', this.attributes)) {
				if (!filter.value) continue;
				const native = attributes.find((select) => attributeKey(select) === filter.dataset.attribute);
				if (native?.value !== filter.value) return false;
			}
			return true;
		}

		filterRows() {
			let shown = 0;
			const rows = this.rows();
			for (const row of rows) {
				const match = this.matches(row);
				row.classList.toggle('ap-pv-filtered', !match);
				if (match) shown += 1;
			}
			this.empty.hidden = shown > 0 || !rows.length;
			this.updateSelection();
		}

		updateSelection() {
			const visible = this.visibleRows();
			const rows = this.rows();
			const selected = rows.filter((row) => q('.ap-pv__select', row)?.checked);
			const selectedVisible = visible.filter((row) => q('.ap-pv__select', row)?.checked);
			const outsideFilters = selected.length - selectedVisible.length;
			const selection = outsideFilters ? `${selected.length} selecionadas (${outsideFilters} fora dos filtros)` : `${selected.length} selecionadas`;
			this.counter.textContent = `${visible.length} de ${rows.length} na página · ${selection}`;
			this.selection.checked = visible.length > 0 && selectedVisible.length === visible.length;
			this.selection.indeterminate = selectedVisible.length > 0 && selectedVisible.length < visible.length;
			this.apply.disabled = this.requests.size > 0 || (this.scope.value === 'selected' ? !selected.length : !visible.length);
			this.clearSelection.disabled = !selected.length;
			this.clearFilters.disabled = !this.search.value && !this.stock.value && !this.status.value && !all('select', this.attributes).some((select) => select.value);
		}

		syncBulkControl() {
			const options = {
				enabled: [['yes', 'Ativar para venda'], ['no', 'Desativar']],
				stock_status: [['instock', 'Em estoque'], ['outofstock', 'Sem estoque'], ['onbackorder', 'Sob encomenda']],
				manage_stock: [['yes', 'Controlar estoque'], ['no', 'Não controlar estoque']],
			};
			const values = options[this.type.value];
			this.choice.replaceChildren();
			this.choice.hidden = !values;
			q('.ap-pv__choice-label', this.root).hidden = !values;
			this.amount.hidden = Boolean(values);
			q('.ap-pv__amount-label', this.root).hidden = Boolean(values);
			if (values) for (const [value, label] of values) this.choice.append(node('option', { value, text: label }));
			this.amount.placeholder = this.type.value === 'sale' ? 'Valor ou vazio para limpar' : 'Novo valor';
		}

		applyValues() {
			const targets = (this.scope.value === 'selected' ? this.rows() : this.visibleRows())
				.filter((row) => this.scope.value === 'visible' || q('.ap-pv__select', row)?.checked);
			if (!targets.length || this.requests.size) return;
			const field = this.type.value;
			const value = this.amount.value.trim();
			const decimal = window.woocommerce_admin_meta_boxes?.currency_format_decimal_sep || '.';
			const normalized = value.replace(/\s+/g, '').split(decimal).join('.');
			const numeric = ['price', 'sale', 'stock'].includes(field);
			const emptySale = field === 'sale' && value === '';
			const validNumber = field === 'stock' ? /^-?\d+(?:\.\d+)?$/.test(normalized) : /^\d+(?:\.\d+)?$/.test(normalized);
			if (numeric && !emptySale && (!value || !validNumber || !Number.isFinite(Number(normalized)))) {
				this.notify(field === 'stock' ? 'Informe uma quantidade válida.' : 'Informe um preço válido, usando o formato monetário da loja.', true);
				this.amount.focus();
				return;
			}

			let changed = 0;
			let skipped = 0;
			for (const row of targets) {
				let input;
				let rowChanged = false;
				if (field === 'enabled' || field === 'stock_status' || field === 'manage_stock') {
					if (field === 'stock_status') {
						const stock = this.stockState(row);
						if (stock.managed || stock.inherited) {
							skipped += 1;
							continue;
						}
					}
					input = field === 'enabled' ? enabledInput(row) : field === 'stock_status' ? stockInput(row) : stockManagement(row);
					if (input) {
						if (input.type === 'checkbox') {
							rowChanged = input.checked !== (this.choice.value === 'yes');
							input.checked = this.choice.value === 'yes';
						} else {
							rowChanged = input.value !== this.choice.value;
							input.value = this.choice.value;
						}
						if (rowChanged) $(input).trigger('change');
					}
				} else {
					if (field === 'stock') {
						const manage = stockManagement(row);
						if (!manage) continue;
						if (!manage.checked) {
							manage.checked = true;
							$(manage).trigger('change');
							rowChanged = true;
						}
						input = q('input[name^="variable_stock["]', row);
					} else input = nativePrice(row, field === 'sale');
					if (input) {
						const next = emptySale ? '' : field === 'stock' ? normalized : normalized.replace('.', decimal);
						if (input.value !== next) {
							input.value = next;
							$(input).trigger('input').trigger('change');
							rowChanged = true;
						}
					}
				}
				if (rowChanged) changed += 1;
				this.syncRow(row);
			}
			const result = changed ? `${changed} variações com alterações pendentes. Clique em “Salvar variações” para aplicar.`
				: 'Nenhum valor alterado.';
			const explanation = skipped ? ` ${skipped} variações têm status calculado pelo controle de estoque.` : '';
			this.notify(result + explanation);
			window.setTimeout(() => {
				this.filterRows();
				this.updateSelection();
			}, 0);
		}

		notify(message, error = false) {
			this.feedback.hidden = false;
			this.feedback.classList.toggle('is-error', error);
			this.feedback.setAttribute('role', error ? 'alert' : 'status');
			this.feedback.textContent = message;
		}
	}

	function mount(form) {
		if (!$ || (cfg.kind && cfg.kind !== 'product')) return null;
		if (form?.jquery) form = form[0];
		if (!form?.querySelector) return null;
		const panel = q('#variable_product_options', form);
		if (!panel) return null;
		if (instances.has(form)) {
			const instance = instances.get(form);
			instance.refresh();
			return instance.api;
		}
		const instance = new VariationWorkspace(form, panel);
		instances.set(form, instance);
		return instance.init();
	}

	window.ArchPanelProductVariations = Object.freeze({ mount });
})(window, document);
