/* Media management keeps WordPress views, uploads, metadata handlers and plugin hooks. */
(($) => {
 'use strict';
 const cfg = window.ArchPanelMediaWorkspace;
 if (!cfg || !$) return;
 const initialParams = new URL(location.href).searchParams;

 function element(tag, className, text) {
  const item = document.createElement(tag);
  if (className) item.className = className;
  if (text) item.textContent = text;
  return item;
 }

 function link(label, url, variant = 'ap-secondary') {
  const item = element('a', 'ap-button ' + variant, label);
  item.href = url;
  return item;
 }

 function viewSwitcher(grid) {
  const group = element('nav', 'ap-media-view-switch');
  group.setAttribute('aria-label', 'Visualização da biblioteca');
  let query = initialParams.get('s') || initialParams.get('search') || '';
  if (grid) document.getElementById('wp-media-grid').addEventListener('input', event => {
   if (event.target.id === 'media-search-input') query = event.target.value;
  });
  for (const [mode, label] of [['grid', 'Grade'], ['list', 'Lista']]) {
   const target = new URL(cfg.library);
   for (const key of ['s', 'm', 'post_mime_type', 'attachment-filter', 'author']) {
    if (initialParams.has(key)) target.searchParams.set(key, initialParams.get(key));
   }
   target.searchParams.set('mode', mode);
   const item = link(label, target);
   if ((mode === 'grid') === grid) item.setAttribute('aria-current', 'page');
   item.addEventListener('click', () => {
    if (!grid || mode !== 'list') return;
    if (query) target.searchParams.set('s', query);
    else target.searchParams.delete('s');
    const month = document.getElementById('media-attachment-date-filters')?.value;
    if (month && month !== 'all') target.searchParams.set('m', month);
    else target.searchParams.delete('m');
    const type = document.getElementById('media-attachment-filters')?.value;
    target.searchParams.delete('post_mime_type');
    if (type && type !== 'all') {
     const namedFilters = {unattached:'detached',mine:'mine',trash:'trash'};
     target.searchParams.set('attachment-filter', namedFilters[type] || 'post_mime_type:' + type);
    } else target.searchParams.delete('attachment-filter');
    item.href = target;
   });
   group.append(item);
  }
  return group;
 }

 $(function () {
  const wrap = document.querySelector('#wpbody-content > .wrap');
  if (!wrap) return;
  const title = wrap.querySelector('h1');
  if (!title) return;
  const grid = wrap.id === 'wp-media-grid';
  const library = cfg.kind === 'library';
  const head = title.closest('.ap-list-heading') || element('header', 'ap-page-heading ap-list-heading');
  if (!head.parentNode) {
   title.before(head);
   head.append(title);
  }
  head.classList.add('ap-media-heading');
  const copy = element('div', 'ap-media-heading-copy');
  const actions = element('div', 'ap-media-heading-actions');
  head.prepend(copy);
  head.append(actions);
  copy.append(title);

  const upload = wrap.querySelector('.page-title-action');
  if (upload) {
   upload.classList.add('ap-button');
   upload.textContent = 'Enviar arquivos';
   actions.append(upload);
  }
  if (library) {
   title.textContent = 'Biblioteca de mídia';
   copy.append(element('p','ap-muted','Encontre a imagem e abra seus detalhes para ajustar título, legenda e texto alternativo.'));
   const guide=element('details','ap-card ap-media-guide'),summary=element('summary','','Como organizar as fotos dos produtos');
   guide.append(summary,element('p','','Selecione uma imagem para conferir seus detalhes. O texto alternativo descreve a foto para quem não consegue vê-la. Para trocar a foto principal ou a ordem da galeria, abra o cadastro do produto.'));
   head.after(guide);
   const navigation = element('div', 'ap-media-navigation');
   navigation.append(viewSwitcher(grid));
   if (cfg.video) navigation.append(link('Otimizador de vídeo', cfg.video));
   const point = grid ? wrap.querySelector(':scope > hr.wp-header-end') : head;
   (point || head).after(navigation);
   const search = initialParams.get('s');
   if (grid && search) {
    const restoreSearch = () => {
     const input = wrap.querySelector('#media-search-input');
     if (!input || input.value === search) return;
     input.value = search;
     input.dispatchEvent(new Event('input',{bubbles:true}));
    };
    if (wrap.querySelector('#media-search-input')) restoreSearch();
    else $(wrap).one('wp-media-grid-ready', restoreSearch);
   }
  } else {
   title.textContent = cfg.kind === 'upload' ? 'Enviar arquivos' : 'Editar mídia';
   copy.prepend(link('← Biblioteca de mídia', cfg.library, 'ap-media-back'));
  }
  wrap.classList.add('ap-media-workspace');
  document.body.classList.add('ap-media-' + cfg.kind);
 });
})(window.jQuery);
