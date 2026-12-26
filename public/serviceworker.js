/*
 * Service worker da aplicação.
 *
 * Faz uma só coisa: quando uma navegação falha por não haver rede, mostra a página "/offline"
 * em vez do erro do browser. As navegações (abrir uma página, descarregar um anexo) passam
 * por aqui mas vão sempre à rede; só a falha de rede é que usa a cache.
 *
 * Não guarda páginas nem dados da aplicação (são privados e mudam a cada pedido) e não toca
 * em pedidos que não sejam navegações: chamadas à API, envios de formulários, imagens e
 * scripts seguem diretamente para a rede.
 */

// Tem de mudar sempre que a página offline mudar, para os browsers voltarem a guardá-la.
// O teste tests/Feature/PwaTest.php calcula o valor certo e falha se este ficar desatualizado.
const VERSION = 'offline-225f84b0e0';
const CACHE = `to-do-${VERSION}`;

const OFFLINE_URL = '/offline';

// A página offline é autónoma (o ícone vai embutido), por isso é o único ficheiro em cache
const PRECACHE = [OFFLINE_URL];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            // "reload" ignora a cache HTTP, para guardar sempre a versão atual
            .then((cache) => cache.addAll(PRECACHE.map((url) => new Request(url, { cache: 'reload' }))))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) =>
                Promise.all(
                    names
                        // Caches de versões anteriores deste ficheiro ("pwa-..." era o nome mais antigo)
                        .filter((name) => name !== CACHE && (name.startsWith('to-do-offline-') || name.startsWith('pwa-')))
                        .map((name) => caches.delete(name)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(async () => {
            const cache = await caches.open(CACHE);
            const offlinePage = await cache.match(OFFLINE_URL);

            return offlinePage ?? Response.error();
        }),
    );
});
