/* Service Worker do ArchPanel: só recebe avisos. Sem "fetch": não intercepta nem guarda página, API, login ou pagamento. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data.json(); } catch (e) { /* aviso genérico */ }
  event.waitUntil(self.registration.showNotification(data.title || 'ArchPanel', { body: data.body || 'Há um novo aviso no painel.', tag: data.tag, icon: data.icon, badge: data.icon, data: { path: data.path || '' } }));
});
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  // O destino é sempre dentro do escopo do painel; o texto do aviso nunca escolhe outro site.
  const path = String(event.notification.data?.path || 'notificacoes').replace(/^\/+/, '');
  const target = new URL(/^[a-z0-9\-\/]*$/i.test(path) ? path : 'notificacoes', self.registration.scope).href;
  event.waitUntil(self.clients.matchAll({ type: 'window' }).then((list) => {
    const open = list.find((c) => c.url.startsWith(self.registration.scope));
    return open ? open.navigate(target).then((c) => c && c.focus()) : self.clients.openWindow(target);
  }));
});
