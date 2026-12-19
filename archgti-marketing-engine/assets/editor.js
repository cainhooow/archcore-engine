/* Editor visual de e-mails. Estado editável = documento em blocos; o HTML vem sempre do servidor (/render). */
(() => {
'use strict';
const cfg = window.AGMEEditor;
const root = document.getElementById('agme-app');
if (!cfg || !root) return;

const TYPES = cfg.types;
const clone = (v) => JSON.parse(JSON.stringify(v));
const uid = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');

function h(tag, attrs = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'value') el.value = v;
    else if (k === 'checked' || k === 'disabled' || k === 'selected') el[k] = !!v;
    else if (v !== null && v !== undefined && v !== false) el.setAttribute(k, v);
  }
  for (const kid of kids.flat()) if (kid !== null && kid !== undefined && kid !== false) el.append(kid);
  return el;
}
const button = (label, onclick, attrs = {}) => h('button', { type: 'button', class: 'button', onclick, ...attrs }, label);

async function api(path, { method = 'GET', body, query } = {}) {
  const url = new URL(cfg.rest, location.href);
  if (url.searchParams.has('rest_route')) url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/$/, '') + path);
  else url.pathname = url.pathname.replace(/\/$/, '') + path;
  for (const [k, v] of Object.entries(query || {})) url.searchParams.set(k, v);
  const res = await fetch(url, { method, credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined });
  const data = await res.json().catch(() => null);
  if (!res.ok || data === null) throw Object.assign(new Error((data && data.message) || 'Não foi possível concluir. Verifique a conexão.'), { status: res.status });
  return data;
}

function download(name, text, type) {
  const a = h('a', { href: URL.createObjectURL(new Blob([text], { type })), download: name });
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
const slug = (s) => (s || 'modelo').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'modelo';
async function exportTemplate(id, name, what) {
  const data = await api(`/templates/${id}/export`);
  if (what === 'html') download(`${slug(name)}.html`, data.html, 'text/html');
  else download(`${slug(name)}.json`, JSON.stringify(data.file, null, 2), 'application/json');
}

function dialog(title, content, label) {
  const d = h('dialog', { class: 'agme-dialog', 'aria-label': label || title }, h('header', {}, h('h2', {}, title), button('Fechar', () => d.close())), content);
  d.addEventListener('close', () => d.remove());
  root.append(d); d.showModal();
  return d;
}

/* ---------- lista de modelos ---------- */
async function list() {
  const status = h('p', { role: 'status' });
  const go = (id) => { location.href = cfg.editorUrl.replace('__ID__', id); };
  const run = (fn) => async (event) => {
    const b = event && event.currentTarget; if (b) b.disabled = true;
    try { await fn(); } catch (e) { status.textContent = e.message; } finally { if (b) b.disabled = false; }
  };
  const table = h('div', { class: 'agme-list' });
  const load = async () => {
    const items = await api('/templates');
    table.replaceChildren(...(items.length ? items.map((t) => h('article', { class: 'agme-item' },
      h('div', {}, h('h3', {}, t.name), h('p', {}, `${cfg.kinds[t.kind] || t.kind}`)),
      h('div', { class: 'agme-actions' },
        button('Editar', () => go(t.id), { class: 'button button-primary', 'aria-label': `Editar ${t.name}` }),
        button('Duplicar', run(async () => { await api(`/templates/${t.id}/duplicate`, { method: 'POST' }); await load(); }), { 'aria-label': `Duplicar ${t.name}` }),
        button('Exportar', run(() => exportTemplate(t.id, t.name, 'json')), { 'aria-label': `Exportar ${t.name}` }),
        button('Excluir', run(async () => { if (confirm(`Excluir "${t.name}"?`)) { await api(`/templates/${t.id}`, { method: 'DELETE' }); await load(); } }), { 'aria-label': `Excluir ${t.name}` })
      ))) : [h('p', {}, 'Nenhum modelo ainda. Comece por um dos modelos iniciais.')]));
  };
  const create = (body) => run(async () => go((await api('/templates', { method: 'POST', body })).id));
  const file = h('input', { type: 'file', accept: 'application/json,.json', class: 'agme-hidden', onchange: run(async () => {
    const f = file.files[0]; file.value = '';
    if (!f) return;
    if (f.size > 300000) throw new Error('Arquivo grande demais.');
    go((await api('/templates/import', { method: 'POST', body: { json: await f.text() } })).id);
  }) });
  const starters = h('select', { 'aria-label': 'Modelo inicial' }, cfg.starters.map((s) => h('option', { value: s.slug }, s.name)));
  root.replaceChildren(
    h('div', { class: 'agme-newbar' }, starters, button('Criar a partir do modelo', (e) => create({ starter: starters.value })(e), { class: 'button button-primary' }),
      button('Em branco', create({ kind: 'email', name: 'Novo e-mail' })), button('Novo cabeçalho', create({ kind: 'header', name: 'Novo cabeçalho' })),
      button('Novo rodapé', create({ kind: 'footer', name: 'Novo rodapé' })), button('Importar', () => file.click()), file),
    status, table);
  run(load)();
}

/* ---------- editor ---------- */
async function editor(id) {
  root.replaceChildren(h('p', { role: 'status' }, 'Carregando o modelo…'));
  let tpl, parts;
  try { [tpl, parts] = await Promise.all([api(`/templates/${id}`), api('/templates')]); }
  catch (e) { root.replaceChildren(h('p', { role: 'alert' }, e.message), h('a', { class: 'button', href: cfg.listUrl }, 'Voltar aos modelos')); return; }

  const state = { doc: tpl.doc, name: tpl.name, version: tpl.version, selected: null, mode: 'edit', undo: [], redo: [], render: null, dirty: false, saving: false, conflict: false };
  if (Array.isArray(state.doc.settings)) state.doc.settings = {};
  const backupKey = `agme-draft-${id}`;
  let last = JSON.stringify(state.doc), lastTag = '', lastAt = 0, saveTimer = 0, renderTimer = 0, renderSeq = 0, sortables = [];

  /* --- localizar blocos --- */
  const containers = () => {
    const out = [{ key: 'root', label: 'Corpo do e-mail', list: state.doc.blocks }];
    state.doc.blocks.forEach((b, i) => { if (b.type === 'columns') b.cols.forEach((col, c) => out.push({ key: `${b.id}:${c}`, label: `Colunas (bloco ${i + 1}), coluna ${c + 1}`, list: col })); });
    return out;
  };
  const find = (blockId) => {
    for (const c of containers()) { const index = c.list.findIndex((b) => b.id === blockId); if (index >= 0) return { ...c, index, block: c.list[index] }; }
    return null;
  };
  const newBlock = (type) => {
    const props = {};
    for (const [key, f] of Object.entries(TYPES[type].fields)) props[key] = clone(f[2]);
    const b = { id: uid(), type, props };
    if (type === 'columns') b.cols = [[], []];
    return b;
  };
  const reId = (b) => { b.id = uid(); (b.cols || []).forEach((col) => col.forEach(reId)); return b; };
  const syncColumns = (b) => {
    const n = Number(b.props.count);
    while (b.cols.length < n) b.cols.push([]);
    while (b.cols.length > n) { const extra = b.cols.pop(); b.cols[b.cols.length - 1].push(...extra); }
  };

  /* --- histórico, salvamento e prévia --- */
  function commit(tag = '', structural = true) {
    const now = Date.now(), json = JSON.stringify(state.doc);
    if (json === last) return;
    // Digitação seguida no mesmo campo vira um único passo de desfazer.
    if (!(tag && tag === lastTag && now - lastAt < 1200)) { state.undo.push(last); if (state.undo.length > 100) state.undo.shift(); }
    state.redo = []; last = json; lastTag = tag; lastAt = now;
    touched();
    if (structural) draw(); else { updateHistory(); renderOutline(); }
  }
  function step(from, to) {
    if (!from.length) return;
    to.push(last); last = from.pop(); lastTag = '';
    state.doc = JSON.parse(last);
    if (state.selected && !find(state.selected)) state.selected = null;
    touched(); draw();
  }
  function touched() {
    state.dirty = true; setStatus('Alterações pendentes');
    clearTimeout(saveTimer); saveTimer = setTimeout(() => save(false), 1500);
    clearTimeout(renderTimer); renderTimer = setTimeout(refresh, 350);
  }
  async function save(manual) {
    clearTimeout(saveTimer);
    if (state.conflict) return false;
    if (state.saving) { saveTimer = setTimeout(() => save(manual), 400); return false; }
    state.saving = true;
    const sent = JSON.stringify([state.doc, state.name]);
    setStatus('Salvando…');
    try {
      const r = await api(`/templates/${id}`, { method: 'PUT', body: { doc: state.doc, name: state.name, version: state.version, manual } });
      state.version = r.version;
      state.dirty = sent !== JSON.stringify([state.doc, state.name]);
      try { localStorage.removeItem(backupKey); } catch (e) { /* armazenamento indisponível */ }
      setStatus(manual ? 'Salvo' : 'Salvo automaticamente');
      if (state.dirty) saveTimer = setTimeout(() => save(false), 800);
      return true;
    } catch (e) {
      try { localStorage.setItem(backupKey, JSON.stringify({ version: state.version, doc: state.doc, name: state.name })); } catch (x) { /* sem cópia local */ }
      if (e.status === 409) { state.conflict = true; banner(e.message, [button('Recarregar', () => location.reload())]); setStatus('Não salvo'); }
      else { setStatus(`Não salvo: ${e.message}`); saveTimer = setTimeout(() => save(false), 8000); }
      return false;
    } finally { state.saving = false; }
  }
  async function refresh() {
    const seq = ++renderSeq;
    try {
      const r = await api('/render', { method: 'POST', body: { doc: state.doc } });
      if (seq !== renderSeq) return;
      state.render = r; paint();
    } catch (e) { if (seq === renderSeq) setStatus(`Prévia indisponível: ${e.message}`); }
  }

  /* --- estrutura da tela --- */
  const status = h('span', { class: 'agme-status', role: 'status' }, 'Salvo');
  const setStatus = (t) => { status.textContent = t; };
  const alerts = h('div', { class: 'agme-banner', hidden: 'hidden' });
  const banner = (text, actions) => { alerts.hidden = false; alerts.replaceChildren(h('span', { role: 'alert' }, text), ...actions); };
  const nameInput = h('input', { type: 'text', value: state.name, maxlength: 150, 'aria-label': 'Nome do modelo', oninput: () => { state.name = nameInput.value; touched(); } });
  const undoBtn = button('Desfazer', () => step(state.undo, state.redo), { title: 'Ctrl+Z' });
  const redoBtn = button('Refazer', () => step(state.redo, state.undo), { title: 'Ctrl+Shift+Z' });
  const updateHistory = () => { undoBtn.disabled = !state.undo.length; redoBtn.disabled = !state.redo.length; };
  const modes = { edit: 'Editar', desktop: 'Computador', mobile: 'Celular' };
  const modeButtons = Object.entries(modes).map(([key, label]) => button(label, () => { state.mode = key; draw(); }, { 'data-mode': key }));
  const toolbar = h('div', { class: 'agme-toolbar' },
    h('a', { class: 'button', href: cfg.listUrl }, 'Modelos'), nameInput, status,
    h('div', { class: 'agme-group', role: 'group', 'aria-label': 'Histórico de edição' }, undoBtn, redoBtn),
    h('div', { class: 'agme-group', role: 'group', 'aria-label': 'Visualização' }, modeButtons),
    button('Salvar', () => save(true), { class: 'button button-primary' }),
    h('details', { class: 'agme-more', open: window.matchMedia('(min-width: 1024px)').matches ? '' : null }, h('summary', { class: 'button' }, 'Mais ações'), h('div', { class: 'agme-group' },
      button('Verificar', verify), button('Versões', history),
      button('Enviar teste', testSend), button('Duplicar', async () => { await save(true); const r = await api(`/templates/${id}/duplicate`, { method: 'POST' }); location.href = cfg.editorUrl.replace('__ID__', r.id); }),
      button('Exportar', async () => { await save(true); exportTemplate(id, state.name, 'json'); }), button('Baixar HTML', async () => { await save(true); exportTemplate(id, state.name, 'html'); }))));

  const library = h('div', { class: 'agme-library' });
  const groups = {};
  for (const [type, t] of Object.entries(TYPES)) (groups[t.group] = groups[t.group] || []).push([type, t]);
  for (const [group, items] of Object.entries(groups)) {
    const ul = h('div', { class: 'agme-palette' }, items.map(([type, t]) => button(t.label, () => insert(type), { 'data-type': type, class: 'button agme-tool' })));
    library.append(h('h3', {}, group), ul);
  }
  const outline = h('ol', { class: 'agme-outline' });
  const canvas = h('div', { class: 'agme-stage' });
  const props = h('div', { class: 'agme-props' });
  const panels = {
    library: h('aside', { class: 'agme-panel agme-left', 'aria-label': 'Componentes' }, h('h2', {}, 'Componentes'), h('p', { class: 'agme-hint' }, 'Arraste para o e-mail ou clique para inserir.'), library, h('h3', {}, 'Estrutura'), outline),
    canvas: h('section', { class: 'agme-panel agme-center', 'aria-label': 'E-mail' }, canvas),
    props: h('aside', { class: 'agme-panel agme-right', 'aria-label': 'Propriedades' }, props),
  };
  const work = h('div', { class: 'agme-work', 'data-show': 'canvas' }, panels.library, panels.canvas, panels.props);
  const tabs = h('div', { class: 'agme-tabs-mobile', role: 'group', 'aria-label': 'Painel visível' }, [['library', 'Componentes'], ['canvas', 'E-mail'], ['props', 'Propriedades']].map(([k, l]) => button(l, () => { work.dataset.show = k; }, {})));
  root.replaceChildren(toolbar, alerts, tabs, work);

  function insert(type) {
    // Insere depois do bloco selecionado; colunas nunca entram em colunas.
    let target = { list: state.doc.blocks, index: state.doc.blocks.length };
    const at = state.selected && find(state.selected);
    if (at) target = at.key !== 'root' && type === 'columns' ? target : { list: at.list, index: at.index + 1 };
    const b = newBlock(type);
    target.list.splice(target.index, 0, b);
    state.selected = b.id; work.dataset.show = 'canvas';
    commit(); focusBlock(b.id);
  }
  function move(blockId, delta) {
    const at = find(blockId); if (!at) return;
    const to = at.index + delta; if (to < 0 || to >= at.list.length) return;
    at.list.splice(to, 0, ...at.list.splice(at.index, 1));
    commit(); focusBlock(blockId);
  }
  function duplicate(blockId) {
    const at = find(blockId); if (!at) return;
    const copy = reId(clone(at.block));
    at.list.splice(at.index + 1, 0, copy); state.selected = copy.id; commit(); focusBlock(copy.id);
  }
  function remove(blockId) {
    const at = find(blockId); if (!at) return;
    at.list.splice(at.index, 1);
    state.selected = at.list[Math.min(at.index, at.list.length - 1)]?.id || null;
    commit(); if (state.selected) focusBlock(state.selected);
  }
  const focusBlock = (blockId) => canvas.querySelector(`[data-id="${blockId}"]`)?.focus({ preventScroll: false });
  function select(blockId) {
    if (state.selected === blockId) return;
    state.selected = blockId;
    canvas.querySelectorAll('.agme-block').forEach((el) => el.classList.toggle('is-selected', el.dataset.id === blockId));
    renderProps(); renderOutline();
  }

  /* --- canvas --- */
  function blockElement(b, index, total) {
    const label = TYPES[b.type].label;
    const body = h('div', { class: 'agme-content' });
    const el = h('div', {
      class: `agme-block${state.selected === b.id ? ' is-selected' : ''}`, 'data-id': b.id, tabindex: 0, role: 'group', 'aria-label': `${label}, ${index + 1} de ${total}`,
      onclick: (e) => { e.stopPropagation(); e.preventDefault(); select(b.id); },
      onfocus: () => select(b.id),
      onkeydown: (e) => {
        if (e.target !== el) return;
        if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(b.id, e.key === 'ArrowUp' ? -1 : 1); }
        else if (e.key === 'Delete') { e.preventDefault(); remove(b.id); }
        else if (e.key === 'Enter') { e.preventDefault(); work.dataset.show = 'props'; props.querySelector('input,textarea,select,[contenteditable]')?.focus(); }
      },
    },
    h('div', { class: 'agme-chip' }, h('span', { class: 'agme-handle', title: 'Arraste para mover' }, `⠿ ${label}`),
      button('↑', () => move(b.id, -1), { 'aria-label': `Subir ${label}`, disabled: index === 0 }),
      button('↓', () => move(b.id, 1), { 'aria-label': `Descer ${label}`, disabled: index === total - 1 }),
      button('Duplicar', () => duplicate(b.id), { 'aria-label': `Duplicar ${label}` }),
      button('Excluir', () => remove(b.id), { 'aria-label': `Excluir ${label}` })), body);
    el.querySelector('.agme-chip').addEventListener('click', (e) => e.stopPropagation());
    if (b.type === 'columns') {
      body.append(h('div', { class: 'agme-columns' }, b.cols.map((col, c) => h('div', { class: 'agme-drop agme-column', 'data-key': `${b.id}:${c}`, 'data-empty': `Coluna ${c + 1}: solte blocos aqui` }, col.map((child, i) => blockElement(child, i, col.length))))));
    }
    return el;
  }
  function paint() {
    const r = state.render;
    if (state.mode !== 'edit') {
      const frame = canvas.querySelector('iframe');
      if (frame && r) frame.srcdoc = r.html;
      return;
    }
    if (!r) return;
    canvas.querySelectorAll('.agme-block').forEach((el) => {
      const b = find(el.dataset.id)?.block; if (!b) return;
      const problem = r.errors[b.id] || r.warnings[b.id];
      el.classList.toggle('has-problem', !!r.errors[b.id]);
      el.querySelector(':scope > .agme-note')?.remove();
      if (problem) el.append(h('p', { class: 'agme-note' }, problem));
      if (b.type === 'columns') return;
      const body = el.querySelector(':scope > .agme-content');
      // Fragmento gerado e filtrado pelo servidor.
      const html = r.fragments[b.id];
      if (html !== undefined) body.innerHTML = html || '';
      if (!html) body.append(h('p', { class: 'agme-empty' }, problem || TYPES[b.type].label));
    });
    const head = canvas.querySelector('.agme-fixed-head'), foot = canvas.querySelector('.agme-fixed-foot');
    if (head) head.innerHTML = r.header_html;
    if (foot) foot.innerHTML = r.footer_html;
  }
  function draw() {
    sortables.forEach((s) => s.destroy()); sortables = [];
    updateHistory();
    modeButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.mode === state.mode)));
    work.classList.toggle('is-preview', state.mode !== 'edit');
    if (state.mode !== 'edit') {
      canvas.replaceChildren(h('iframe', { class: `agme-frame is-${state.mode}`, sandbox: '', title: `Prévia: ${modes[state.mode]}` }));
    } else {
      const s = state.doc.settings, brand = cfg.brand;
      const dropRoot = h('div', { class: 'agme-drop', 'data-key': 'root', 'data-empty': 'Solte os blocos aqui' }, state.doc.blocks.map((b, i) => blockElement(b, i, state.doc.blocks.length)));
      const email = h('div', { class: 'agme-email' }, h('div', { class: 'agme-fixed-head', 'aria-label': 'Cabeçalho' }), dropRoot, h('div', { class: 'agme-fixed-foot', 'aria-label': 'Rodapé institucional' }));
      const paper = h('div', { class: 'agme-paper', onclick: () => { state.selected = null; draw(); } }, email);
      paper.style.background = s.bg || brand.bg;
      email.style.background = s.surface || brand.surface;
      email.style.color = s.text || brand.text;
      email.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); });
      canvas.replaceChildren(paper);
      sortableCanvas();
    }
    renderProps(); renderOutline(); paint();
  }
  function sortableCanvas() {
    if (!window.Sortable) return;
    const apply = (e) => {
      const target = containers().find((c) => c.key === e.to.dataset.key);
      const type = e.item.dataset.type;
      if (type && e.from.classList.contains('agme-palette')) {
        e.item.remove();
        if (!target) return draw();
        const b = newBlock(type); target.list.splice(e.newDraggableIndex ?? target.list.length, 0, b); state.selected = b.id;
      } else {
        const at = find(e.item.dataset.id);
        if (!at || !target) return draw();
        const [b] = at.list.splice(at.index, 1);
        target.list.splice(e.newDraggableIndex, 0, b); state.selected = b.id;
      }
      if (JSON.stringify(state.doc) === last) draw(); else commit();
    };
    const accepts = (to, from, dragged) => to.el.dataset.key === 'root' || (dragged.dataset.type || find(dragged.dataset.id)?.block.type) !== 'columns';
    canvas.querySelectorAll('.agme-drop').forEach((el) => sortables.push(window.Sortable.create(el, {
      group: { name: 'agme', put: accepts }, draggable: '.agme-block', handle: '.agme-handle', animation: 120, fallbackOnBody: true, swapThreshold: 0.65,
      onAdd: apply, onUpdate: apply,
    })));
    library.querySelectorAll('.agme-palette').forEach((el) => sortables.push(window.Sortable.create(el, { group: { name: 'agme', pull: 'clone', put: false }, sort: false, draggable: '.agme-tool', delay: 120, delayOnTouchOnly: true })));
  }
  function renderOutline() {
    const line = (b) => {
      const text = String(b.props.value || b.props.title || '').slice(0, 28);
      return h('li', {}, button(`${TYPES[b.type].label}${text ? `: ${text}` : ''}`, () => { select(b.id); focusBlock(b.id); }, { class: 'agme-link', 'aria-current': state.selected === b.id ? 'true' : null }),
        b.cols ? h('ol', {}, b.cols.flatMap((col) => col.map(line))) : null);
    };
    outline.replaceChildren(...state.doc.blocks.map(line));
  }

  /* --- propriedades --- */
  let fieldSeq = 0;
  function wrap(label, control, extra) {
    const fieldId = `agme-f${++fieldSeq}`;
    control.id = fieldId;
    return h('div', { class: 'agme-field' }, h('label', { for: fieldId }, label), control, extra);
  }
  function variables(input, urlOnly, apply) {
    const list = urlOnly ? cfg.urlVars : cfg.textVars;
    return h('select', { class: 'agme-var', 'aria-label': 'Inserir personalização', onchange: (e) => {
      const key = e.target.value; e.target.value = ''; if (!key) return;
      const token = `{{${key}}}`;
      if (urlOnly) input.value = token;
      else input.setRangeText(token, input.selectionStart ?? input.value.length, input.selectionEnd ?? input.value.length, 'end');
      apply();
    } }, h('option', { value: '' }, urlOnly ? 'Usar endereço automático…' : 'Inserir personalização…'), Object.entries(list).map(([k, l]) => h('option', { value: k }, l)));
  }
  function colorField(label, value, fallback, apply) {
    const input = h('input', { type: 'color', value: value || fallback, oninput: () => apply(input.value) });
    return wrap(label, input, value ? button('Usar padrão', () => { apply(''); renderProps(); }, { class: 'agme-link' }) : h('small', {}, 'Padrão'));
  }
  function pickImage(done) {
    const choose = (items) => items[0] && done(items[0].url, items[0].alt || '');
    if (window.ArchPanelMedia && window.ArchPanelMedia.select({ title: 'Biblioteca de mídia', button: 'Usar imagem', library: { type: 'image' }, onSelect: choose })) return;
    if (!window.wp?.media) return;
    const frame = window.wp.media({ title: 'Biblioteca de mídia', button: { text: 'Usar imagem' }, library: { type: 'image' }, multiple: false });
    frame.on('open', () => frame.content.mode('browse'));
    frame.on('select', () => choose(frame.state().get('selection').toJSON()));
    frame.open();
  }
  function picker(type, chosen, apply, multiple) {
    const box = h('div', { class: 'agme-picker' });
    const current = h('ul', { class: 'agme-chosen' }), results = h('ul', { class: 'agme-results' });
    let timer = 0, seq = 0;
    const search = h('input', { type: 'search', placeholder: 'Buscar…', 'aria-label': `Buscar ${type === 'product' ? 'produtos' : type === 'coupon' ? 'cupons' : 'campanhas'}`, oninput: () => { clearTimeout(timer); timer = setTimeout(find_, 300); }, onkeydown: (e) => { if (e.key === 'Enter') { e.preventDefault(); find_(); } } });
    let values = multiple ? [...chosen] : (chosen ? [chosen] : []);
    const labels = {};
    const set = () => { apply(multiple ? [...values] : (values[0] || (type === 'campaign' ? 0 : ''))); showChosen(); };
    const showChosen = () => current.replaceChildren(...values.map((v, i) => h('li', {}, h('span', {}, labels[v] || (type === 'coupon' ? String(v).toUpperCase() : `#${v}`)),
      multiple ? button('↑', () => { if (i) { values.splice(i - 1, 0, ...values.splice(i, 1)); set(); } }, { 'aria-label': 'Subir', disabled: !i }) : null,
      button('Remover', () => { values.splice(i, 1); set(); }))));
    async function find_() {
      const n = ++seq;
      results.replaceChildren(h('li', {}, 'Buscando…'));
      try {
        const items = await api('/catalog', { query: { type, q: search.value } });
        if (n !== seq) return;
        results.replaceChildren(...(items.length ? items.map((it) => h('li', {}, button('', () => {
          labels[it.id] = it.label;
          if (multiple) { if (!values.includes(it.id) && values.length < 8) values.push(it.id); } else values = [it.id];
          set();
        }, { class: 'agme-result' }))) : [h('li', {}, 'Nada encontrado.')]));
        results.querySelectorAll('.agme-result').forEach((el, i) => el.append(items[i].image ? h('img', { src: items[i].image, alt: '', width: 32, height: 32 }) : '', h('span', {}, items[i].label, h('small', {}, items[i].detail))));
      } catch (e) { if (n === seq) results.replaceChildren(h('li', {}, e.message)); }
    }
    box.append(current, search, results);
    showChosen(); find_();
    if (type === 'product' && values.length) api('/catalog', { query: { type, ids: values.join(',') } }).then((items) => { items.forEach((it) => { labels[it.id] = it.label; }); showChosen(); }).catch(() => {});
    if (type === 'campaign') api('/catalog', { query: { type } }).then((items) => { items.forEach((it) => { labels[it.id] = it.label; }); showChosen(); }).catch(() => {});
    return box;
  }
  function richEditor(b, key) {
    const area = h('div', { class: 'agme-rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Texto formatado' });
    area.innerHTML = b.props[key]; // filtrado pelo servidor ao salvar e ao exibir
    area.querySelectorAll('script,style,iframe,object,embed').forEach((n) => n.remove());
    area.querySelectorAll('*').forEach((n) => [...n.attributes].forEach((a) => { if (a.name.startsWith('on') || /^\s*javascript:/i.test(a.value)) n.removeAttribute(a.name); }));
    const apply = () => { b.props[key] = area.innerHTML; commit(`${b.id}.${key}`, false); };
    // Colar sempre como texto puro: nada de marcação externa dentro do editor.
    area.addEventListener('paste', (e) => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); });
    area.addEventListener('drop', (e) => e.preventDefault());
    area.addEventListener('input', apply);
    const cmd = (name, label, value) => button(label, () => { area.focus(); document.execCommand(name, false, value ? value() : null); apply(); }, { onmousedown: (e) => e.preventDefault() });
    const bar = h('div', { class: 'agme-richbar' }, cmd('bold', 'Negrito'), cmd('italic', 'Itálico'), cmd('insertUnorderedList', 'Lista'),
      button('Link', () => { const url = prompt('Endereço do link (https://…)', 'https://'); if (url && /^(https?:|mailto:|tel:)/i.test(url)) { area.focus(); document.execCommand('createLink', false, url); apply(); } }, { onmousedown: (e) => e.preventDefault() }));
    return h('div', { class: 'agme-field' }, h('span', { class: 'agme-label' }, 'Texto'), bar, area);
  }
  function field(b, key, f) {
    const [kind, label, , options] = f;
    const value = b.props[key];
    const set = (v, redraw) => { b.props[key] = v; if (b.type === 'columns' && key === 'count') { syncColumns(b); commit(); } else commit(`${b.id}.${key}`, false); if (redraw) renderProps(); };
    switch (kind) {
      case 'text': case 'url': {
        const input = h('input', { type: 'text', value, oninput: () => set(input.value) });
        return wrap(label, input, variables(input, kind === 'url', () => set(input.value)));
      }
      case 'textarea': {
        const input = h('textarea', { rows: 4, value, oninput: () => set(input.value) });
        return wrap(label, input, variables(input, false, () => set(input.value)));
      }
      case 'code': {
        const input = h('textarea', { rows: 12, class: 'agme-code', spellcheck: 'false', value, oninput: () => set(input.value) });
        return wrap(label, input, h('small', {}, 'Scripts, formulários, iframes e eventos são removidos.'));
      }
      case 'rich': return richEditor(b, key);
      case 'number': {
        const input = h('input', { type: 'number', min: options[0], max: options[1], value, onchange: () => { input.value = Math.max(options[0], Math.min(options[1], Number(input.value) || 0)); set(Number(input.value)); } });
        return wrap(label, input);
      }
      case 'select': {
        const input = h('select', { onchange: () => set(input.value, true) }, Object.entries(options).map(([k, l]) => h('option', { value: k }, l)));
        input.value = value;
        return wrap(label, input);
      }
      case 'check': {
        const input = h('input', { type: 'checkbox', checked: !!value, onchange: () => set(input.checked ? 1 : 0) });
        return h('div', { class: 'agme-field agme-check' }, h('label', {}, input, ` ${label}`));
      }
      case 'color': return colorField(label, value, cfg.brand.text, (v) => set(v));
      case 'image': {
        const input = h('input', { type: 'url', value, oninput: () => set(input.value) });
        return wrap(label, input, button('Biblioteca de mídia', () => pickImage((url, alt) => { b.props[key] = url; if ('alt' in b.props && !b.props.alt) b.props.alt = alt; commit('', false); renderProps(); })));
      }
      case 'products': return h('div', { class: 'agme-field' }, h('span', { class: 'agme-label' }, label), picker('product', value, (v) => set(v), true));
      case 'coupon': return h('div', { class: 'agme-field' }, h('span', { class: 'agme-label' }, label), picker('coupon', value, (v) => set(v), false));
      case 'campaign': return h('div', { class: 'agme-field' }, h('span', { class: 'agme-label' }, label), picker('campaign', value, (v) => set(v), false));
      default: return null;
    }
  }
  function renderProps() {
    const at = state.selected && find(state.selected);
    if (!at) return documentProps();
    const b = at.block;
    const targets = containers().filter((c) => b.type !== 'columns' || c.key === 'root');
    const moveTo = h('select', { onchange: () => {
      const target = containers().find((c) => c.key === moveTo.value), from = find(b.id);
      if (!target || !from || target.key === from.key) return;
      from.list.splice(from.index, 1); target.list.push(b); commit(); focusBlock(b.id);
    } }, targets.map((c) => h('option', { value: c.key }, c.label)));
    moveTo.value = at.key;
    const fields = Object.entries(TYPES[b.type].fields).filter(([key]) => !(key === 'ids' && b.props.source !== 'manual') && !(key === 'limit' && (b.props.source === 'manual')));
    props.replaceChildren(h('h2', {}, TYPES[b.type].label), ...fields.map(([key, f]) => field(b, key, f)), wrap('Posição', moveTo),
      button('Converter em HTML', async () => {
        const html = state.render?.fragments[b.id];
        if (!html || !confirm('O bloco passa a ser editado como HTML e deixa de acompanhar preços e identidade. Continuar?')) return;
        b.type = 'html'; b.props = { ...newBlock('html').props, html, pad_x: 0, pad_y: 0 }; delete b.cols; commit();
      }, { disabled: b.type === 'html' || b.type === 'columns' }),
      button('Fechar bloco', () => { state.selected = null; draw(); }));
  }
  function documentProps() {
    const d = state.doc;
    const text = (key, label, extra = true) => {
      const input = h('input', { type: 'text', value: d[key] || '', oninput: () => { d[key] = input.value; commit(`doc.${key}`, false); } });
      return wrap(label, input, extra ? variables(input, false, () => { d[key] = input.value; commit(`doc.${key}`, false); }) : null);
    };
    const part = (key, label, first) => {
      const input = h('select', { onchange: () => { d[key] = /^\d+$/.test(input.value) ? Number(input.value) : input.value; commit(); } },
        first.map(([v, l]) => h('option', { value: v }, l)), parts.filter((p) => p.kind === key && Number(p.id) !== id).map((p) => h('option', { value: p.id }, p.name)));
      input.value = String(d[key]);
      return wrap(label, input);
    };
    const font = h('select', { onchange: () => { if (font.value) d.settings.font = font.value; else delete d.settings.font; commit(); } }, h('option', { value: '' }, 'Da identidade'), cfg.fonts.map((f) => h('option', { value: f }, f)));
    font.value = d.settings.font || '';
    const colors = { bg: 'Fundo externo', surface: 'Fundo do conteúdo', text: 'Texto', muted: 'Texto secundário', accent: 'Destaque e botões', on_accent: 'Texto dos botões' };
    props.replaceChildren(h('h2', {}, 'Mensagem'), h('p', { class: 'agme-hint' }, 'Selecione um bloco para editar suas propriedades.'),
      text('subject', 'Assunto'), text('preheader', 'Texto de pré-visualização'), text('campaign', 'Identificação nos relatórios (UTM)', false),
      part('header', 'Cabeçalho', [['brand', 'Institucional'], ['none', 'Sem cabeçalho']]),
      part('footer', 'Conteúdo antes do rodapé institucional', [['brand', 'Nenhum']]),
      h('h3', {}, 'Cores e fonte deste modelo'), wrap('Fonte', font),
      ...Object.entries(colors).map(([k, l]) => colorField(l, d.settings[k], cfg.brand[k], (v) => { if (v) d.settings[k] = v; else delete d.settings[k]; commit(`doc.${k}`, false); const paper = canvas.querySelector('.agme-paper'); if (paper) { paper.style.background = d.settings.bg || cfg.brand.bg; paper.firstChild.style.background = d.settings.surface || cfg.brand.surface; } })));
  }

  /* --- ações da barra --- */
  async function verify() {
    clearTimeout(renderTimer); await refresh();
    const r = state.render; if (!r) return;
    const describe = ([key, message]) => {
      const at = find(key);
      return h('li', {}, at ? button(`${TYPES[at.block.type].label}: ${message}`, () => { d.close(); state.mode = 'edit'; draw(); select(key); focusBlock(key); }, { class: 'agme-link' }) : message);
    };
    const errors = Object.entries(r.errors), warnings = Object.entries(r.warnings);
    const d = dialog('Verificação', h('div', {},
      errors.length ? [h('h3', {}, 'Corrigir antes de enviar'), h('ul', {}, errors.map(describe))] : h('p', {}, 'Nada impede o envio deste modelo.'),
      warnings.length ? [h('h3', {}, 'Recomendações'), h('ul', {}, warnings.map(describe))] : null,
      h('h3', {}, 'Versão em texto simples'), h('pre', {}, r.text)));
  }
  async function history() {
    await save(false);
    const body = h('div', {}, 'Carregando…');
    dialog('Versões salvas', body);
    try {
      const items = await api(`/templates/${id}/revisions`);
      const names = { save: 'Salvo', auto: 'Automático', restore: 'Restaurado' };
      body.replaceChildren(h('ul', { class: 'agme-revisions' }, items.map((v, i) => h('li', {}, h('span', {}, `${v.when} · ${names[v.type] || v.type}${v.who ? ` · ${v.who}` : ''}`),
        i ? button('Restaurar', async () => {
          try { await api(`/templates/${id}/restore`, { method: 'POST', body: { revision: v.id, version: state.version } }); state.dirty = false; location.reload(); }
          catch (e) { body.prepend(h('p', { role: 'alert' }, e.message)); }
        }) : h('em', {}, 'atual')))));
    } catch (e) { body.textContent = e.message; }
  }
  function testSend() {
    if (!cfg.recipients.length) { dialog('Enviar teste', h('p', {}, 'Cadastre um endereço de teste em "Envio e teste".')); return; }
    const to = h('select', {}, cfg.recipients.map((r) => h('option', { value: r }, r)));
    const msg = h('p', { role: 'status' });
    const send = button('Enviar teste', async () => {
      send.disabled = true;
      try {
        if (!(await save(true))) throw new Error('Salve o modelo antes de testar.');
        await api(`/templates/${id}/test`, { method: 'POST', body: { email: to.value } });
        msg.textContent = 'Teste colocado na fila de envio.';
      } catch (e) { msg.textContent = e.message; send.disabled = false; }
    }, { class: 'button button-primary' });
    dialog('Enviar teste', h('div', {}, wrap('Para', to), send, msg));
  }

  /* --- atalhos e saída --- */
  document.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey)) return;
    const key = e.key.toLowerCase();
    if (key === 's') { e.preventDefault(); save(true); return; }
    // Dentro de um campo, o desfazer é o do próprio navegador.
    if (e.target.closest('input,textarea,[contenteditable]')) return;
    if (key === 'z') { e.preventDefault(); e.shiftKey ? step(state.redo, state.undo) : step(state.undo, state.redo); }
    else if (key === 'y') { e.preventDefault(); step(state.redo, state.undo); }
    else if (key === 'd' && state.selected) { e.preventDefault(); duplicate(state.selected); }
  });
  window.addEventListener('beforeunload', (e) => { if (state.dirty) { e.preventDefault(); e.returnValue = ''; } });

  draw(); refresh();
  // Rascunho que não chegou ao servidor (queda de conexão ou aba fechada).
  try {
    const draft = JSON.parse(localStorage.getItem(backupKey) || 'null');
    if (draft && draft.version === state.version && JSON.stringify(draft.doc) !== JSON.stringify(state.doc)) {
      banner('Há alterações que não foram salvas na última vez.', [
        button('Restaurar rascunho', () => { state.doc = draft.doc; state.name = draft.name; nameInput.value = draft.name; alerts.hidden = true; commit(); }),
        button('Descartar', () => { localStorage.removeItem(backupKey); alerts.hidden = true; })]);
    }
  } catch (e) { /* armazenamento indisponível */ }
}

if (cfg.template) editor(Number(cfg.template)); else list();
})();
