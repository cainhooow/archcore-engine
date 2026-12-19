(() => {
 'use strict';

 const root = document.querySelector('#wpbody-content');
 if (!root) return;
 const screen = location.pathname.split('/').pop();
 const wrap = root.querySelector(':scope > .wrap');
 const table = wrap?.querySelector('table.wp-list-table');
 const form = table?.closest('form');
 if (!form) return;

 wrap.classList.add('ap-list-screen');
 table.classList.add('ap-native-list');
 const title = screen === 'edit-tags.php' ? null : wrap.querySelector(':scope > h1');
 if (title) {
  const heading = document.createElement('header');
  heading.className = 'ap-page-heading ap-list-heading';
  const actions = wrap.querySelectorAll(':scope > .page-title-action');
  title.before(heading);
  heading.append(title);
  for (const action of actions) {
   action.classList.add('ap-button');
   heading.append(action);
  }
 }

 for (const box of wrap.querySelectorAll('p.search-box')) {
  const input = box.querySelector('input[type=search]');
  if (!input) continue;
  box.classList.add('ap-list-search');
  if (!input.placeholder) input.placeholder = box.querySelector('label')?.textContent.trim() || 'Buscar';
 }

 function disclosure(label) {
  const details = document.createElement('details');
  details.className = 'ap-list-disclosure';
  const summary = document.createElement('summary');
  summary.className = 'ap-button ap-secondary ap-list-toggle';
  summary.append(label);
  details.append(summary);
  return {details, summary};
 }

 const counters = [];
 function addControls(bar) {
  const bulk = bar.querySelector(':scope > .bulkactions');
  const extra = [...bar.querySelectorAll(':scope > .actions:not(.bulkactions)')];
  const toolbar = document.createElement('div');
  toolbar.className = 'ap-list-toolbar';
  bar.prepend(toolbar);

  const filters = extra.filter(group => group.children.length > 0);
  if (filters.length && bar.classList.contains('top')) {
   const {details} = disclosure(screen === 'users.php' ? 'Alterar função' : 'Filtros');
   details.open = filters.some(group => [...group.querySelectorAll('select')].some(select => select.selectedIndex > 0));
   details.append(...filters);
   toolbar.append(details);
  }

  if (bulk?.children.length) {
   const {details, summary} = disclosure('Ações em massa');
   const counter = document.createElement('span');
   counter.className = 'ap-list-selection';
   counter.setAttribute('aria-live', 'polite');
   summary.append(counter);
   counters.push(counter);
   details.append(bulk);
   toolbar.append(details);
  }

  if (bar.classList.contains('top')) {
   const options = document.createElement('div');
   options.className = 'ap-list-sort-options';
   for (const cell of table.querySelectorAll('thead th:is(.sortable,.sorted):not(.hidden)')) {
    const source = cell.querySelector('a[href]');
    if (!source) continue;
    const link = document.createElement('a');
    link.href = source.href;
    link.textContent = source.querySelector(':scope > span')?.textContent.trim() || source.textContent.trim();
    link.setAttribute('aria-label', `${link.textContent} ${source.querySelector('.screen-reader-text')?.textContent.trim() || ''}`.trim());
    options.append(link);
   }
   if (options.children.length) {
    const {details} = disclosure('Ordenar');
    details.classList.add('ap-list-sort');
    details.append(options);
    toolbar.append(details);
   }
  }

  if (!toolbar.children.length) toolbar.remove();
 }

 for (const bar of form.querySelectorAll('.tablenav.top,.tablenav.bottom')) addControls(bar);

 function updateRowToggle(button) {
  button.setAttribute('aria-expanded', String(button.closest('tr').classList.contains('is-expanded')));
 }

 for (const button of table.querySelectorAll('tbody .toggle-row')) updateRowToggle(button);
 for (const name of ['focusin', 'click']) {
  table.addEventListener(name, event => {
   const button = event.target.closest('tbody .toggle-row');
   if (button) updateRowToggle(button);
  });
 }

 function updateSelection() {
  const count = table.querySelectorAll('tbody .check-column input[type=checkbox]:checked').length;
  for (const counter of counters) {
   counter.textContent = count === 0 ? '' : String(count);
   counter.setAttribute('aria-label', count === 1 ? '1 item selecionado' : `${count} itens selecionados`);
  }
 }

 // The master checkbox is handled by WordPress. Read its result after core updates the rows.
 if (counters.length) {
  table.addEventListener('change', event => {
   if (event.target.matches('.check-column input[type=checkbox]')) updateSelection();
  });
  form.addEventListener('focusin', event => {
   if (event.target.closest('.ap-list-toolbar')) updateSelection();
  });
  window.addEventListener('pageshow', updateSelection);
  updateSelection();
 }
})();
