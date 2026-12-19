/* Extend native WordPress editors without overriding Visual/Code switching. */
(() => {
  'use strict';
  const $ = window.jQuery;
  const isContent = window.ArchPanelWorkspace?.kind === 'content';
  const ids = isContent ? ['content'] : ['content', 'excerpt'];
  const root = document.documentElement;
  const tokens = ['--ap-elevated', '--ap-text', '--ap-primary'];
  const configured = new WeakSet();

  function sync(id) {
    const editor = window.tinymce?.get(id);
    if (editor?.initialized && !editor.isHidden()) editor.save();
  }

  function applyTheme(editor) {
    const frame = editor?.getDoc()?.documentElement;
    if (!frame) return;
    const colors = getComputedStyle(root);
    frame.classList.add(isContent ? 'ap-content-editor' : 'ap-product-editor');
    frame.style.setProperty('--ap-editor-scheme', root.dataset.apTheme || 'light');
    for (const token of tokens) frame.style.setProperty(token, colors.getPropertyValue(token));
  }

  function connect(editor) {
    if (!ids.includes(editor?.id) || configured.has(editor)) return;
    configured.add(editor);
    applyTheme(editor);
    if (isContent) return;
    editor.on('input change undo redo', () => {
      editor.getElement()?.dispatchEvent(new Event('ap-product-editor-change', { bubbles: true }));
    });
  }

  $(document).on('tinymce-editor-init.apProductEditor', (_, editor) => connect(editor));
  for (const id of ids) {
    const editor = window.tinymce?.get(id);
    if (editor?.initialized) connect(editor);
  }

  new MutationObserver(() => {
    for (const id of ids) applyTheme(window.tinymce?.get(id));
  }).observe(root, { attributes: true, attributeFilter: ['data-ap-theme'] });

  if (isContent) return;

  document.addEventListener('submit', event => {
    if (event.target.matches('form#post')) ids.forEach(sync);
  }, true);

  window.ArchPanelEditorSwitch = Object.freeze({ sync });
})();
