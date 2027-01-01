// Serviço do aplicativo: recebe os avisos (notificações push) e abre a edição quando o leitor toca neles.
// Não guarda páginas para uso sem internet, para o site estar sempre atualizado.
const base = new URL(self.registration.scope).pathname; // "/" ou a pasta do acervo

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (ev) => ev.waitUntil(self.clients.claim()));

function contar(dados, evento) {
  return fetch(base + 'api/push/evento', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ n: dados.n, i: dados.i, k: dados.k, e: evento }),
    keepalive: true,
  }).catch(() => {});
}

self.addEventListener('push', (ev) => {
  let dados = {};
  try { dados = ev.data ? ev.data.json() : {}; } catch { /* aviso sem conteúdo legível */ }
  const titulo = dados.t || 'Gazeta do Rio Pardo';
  ev.waitUntil(Promise.all([
    self.registration.showNotification(titulo, {
      body: dados.c || '',
      icon: base + 'assets/img/icone-192.png',
      badge: base + 'assets/img/selo-96.png',
      image: dados.g || undefined,
      tag: 'aviso-' + (dados.n || 0),
      data: dados,
    }),
    dados.n ? contar(dados, 'entregue') : null,
  ]));
});

self.addEventListener('notificationclick', (ev) => {
  const dados = ev.notification.data || {};
  ev.notification.close();
  const destino = dados.u || base;
  ev.waitUntil(Promise.all([
    dados.n ? contar(dados, 'aberta') : null,
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((janelas) => {
      const aberta = janelas.find((j) => j.url.split('#')[0] === destino.split('#')[0]);
      return aberta ? aberta.focus() : self.clients.openWindow(destino);
    }),
  ]));
});
