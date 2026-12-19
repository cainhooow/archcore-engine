/* Carrega os editores do Marketing Engine no documento do ArchPanel e fornece o seletor de mídia. */
(() => {
  const boot = JSON.parse(document.getElementById('ap-studio-boot').textContent);
  let theme;
  try { theme = localStorage.getItem('archpanel-theme'); } catch {}
  document.documentElement.dataset.theme = theme === 'dark' || (theme !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
  window[boot.global] = boot.config;

  const el = (tag, props = {}, ...children) => { const node = Object.assign(document.createElement(tag), props); node.append(...children); return node; };
  const api = async (path, options = {}) => {
    const response = await fetch(boot.media + path, { credentials: 'same-origin', ...options, headers: { 'X-WP-Nonce': boot.config.nonce } });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Não foi possível concluir.');
    return data;
  };
  // Mesmo contrato do seletor compartilhado que o editor já usa: select({onSelect}) devolve true.
  window.ArchPanelMedia = {
    select({ title, button, onSelect }) {
      const grid = el('div', { className: 'ap-media-grid' });
      const status = el('p', { role: 'status' });
      const dialog = el('dialog', { className: 'ap-media' });
      const done = (item) => { dialog.close(); onSelect([{ id: item.id, url: item.url, alt: item.alt || item.label || '' }]); };
      const load = async (search = '') => {
        const { items } = await api('/lookup/media?search=' + encodeURIComponent(search));
        grid.replaceChildren(...items.filter((i) => i.image).map((item) => el('button', { type: 'button', title: item.label, onclick: () => done(item) }, el('img', { src: item.image, alt: item.label }))));
        status.textContent = items.length ? '' : 'Nada encontrado.';
      };
      const upload = el('input', { type: 'file', accept: 'image/*', onchange: async (e) => {
        const body = new FormData(); body.append('file', e.target.files[0]); status.textContent = 'Enviando…';
        try { await api('/upload', { method: 'POST', body }); await load(); } catch (error) { status.textContent = error.message; }
      } });
      let timer;
      dialog.append(el('h2', {}, title || 'Biblioteca de mídia'),
        el('input', { type: 'search', placeholder: 'Buscar na biblioteca', ariaLabel: 'Buscar na biblioteca', oninput: (e) => { clearTimeout(timer); timer = setTimeout(() => load(e.target.value), 250); } }),
        el('label', {}, 'Enviar arquivo ', upload), status, grid,
        el('button', { type: 'button', className: 'button', onclick: () => dialog.close() }, button ? 'Cancelar' : 'Fechar'));
      dialog.addEventListener('close', () => dialog.remove());
      document.body.append(dialog); dialog.showModal();
      load().catch((error) => { status.textContent = error.message; });
      return true;
    },
  };

  // Os originais dependem desta ordem (biblioteca antes do editor).
  boot.scripts.reduce((chain, src) => chain.then(() => new Promise((resolve, reject) => document.body.append(el('script', { src, onload: resolve, onerror: reject })))), Promise.resolve())
    .catch(() => { document.querySelector('main').replaceChildren(el('p', { role: 'alert' }, 'Não foi possível carregar o editor.')); });
})();
