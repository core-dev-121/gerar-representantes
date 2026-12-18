/* Service worker do Gerar in Vitro · Representantes.
 * Gerado por public/index.php: __VERSAO__ muda sozinha quando qualquer arquivo de assets/ é atualizado.
 * Estratégia: arquivos do app em "rede primeiro, cache se offline"; a API nunca é cacheada aqui
 * (o próprio app guarda dados e a fila de visitas offline no IndexedDB).
 */
const VERSAO = 'gv-__VERSAO__';
const ARQUIVOS = __ARQUIVOS__;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(VERSAO).then((cache) =>
      Promise.all(ARQUIVOS.map((url) => cache.add(new Request(url, { cache: 'reload' })).catch(() => null)))
    ).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((nomes) => Promise.all(nomes.filter((n) => n.startsWith('gv-') && n !== VERSAO).map((n) => caches.delete(n))))
      .then(() => self.clients.claim())
  );
});

function comTimeout(promessa, ms) {
  return new Promise((resolve, reject) => {
    const t = setTimeout(() => reject(new Error('timeout')), ms);
    promessa.then((r) => { clearTimeout(t); resolve(r); }, (e) => { clearTimeout(t); reject(e); });
  });
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;          // mapas (OpenStreetMap) seguem direto
  const escopo = new URL(self.registration.scope).pathname;
  if (url.pathname.startsWith(escopo + 'api/')) return;        // API: sempre rede

  const navegacao = req.mode === 'navigate';
  event.respondWith((async () => {
    const cache = await caches.open(VERSAO);
    try {
      const resp = await comTimeout(fetch(req), navegacao ? 6000 : 8000);
      if (resp && resp.ok && resp.type === 'basic') {
        cache.put(navegacao ? './' : req, resp.clone());
      }
      return resp;
    } catch (e) {
      const salvo = await cache.match(navegacao ? './' : req, { ignoreSearch: !navegacao });
      if (salvo) return salvo;
      if (navegacao) {
        const raiz = await cache.match('./');
        if (raiz) return raiz;
      }
      return new Response('Sem conexão.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    }
  })());
});

self.addEventListener('message', (event) => {
  if (event.data === 'atualizar') self.skipWaiting();
});
