/*
 * Service worker da aplicação.
 *
 * Faz duas coisas:
 * - quando uma navegação falha por não haver rede, mostra a página "/offline" em vez do erro do browser;
 * - mostra as notificações push dos lembretes (no fim do ficheiro).
 *
 * As navegações (abrir uma página, descarregar um anexo) passam por aqui mas vão sempre à rede;
 * só a falha de rede é que usa a cache.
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

/*
 * Notificações push (lembretes de tarefas).
 *
 * O servidor envia um JSON com o título, o texto, o ícone e, em "data.url", a página a abrir
 * (ver App\Notifications\TaskReminderPush). Só chegam a quem ativou as notificações nas definições.
 */
self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        // Uma mensagem que não é JSON mostra-se como texto simples
        payload = { body: event.data ? event.data.text() : '' };
    }

    const { title = 'To Do', ...options } = payload;

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Só se abrem endereços do próprio site
    const target = new URL(event.notification.data?.url ?? '/dashboard', self.location.origin);

    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            // Se a aplicação já está aberta, usa-se essa janela em vez de abrir outra
            const open = windows.find((client) => new URL(client.url).origin === target.origin);

            if (!open) {
                return self.clients.openWindow(target.href);
            }

            // Primeiro o foco (só é permitido logo a seguir ao clique), depois a navegação. Uma janela que
            // este service worker não controla não pode ser navegada: nesse caso abre-se outra.
            return open
                .focus()
                .then((client) => (client ?? open).navigate(target.href))
                .catch(() => self.clients.openWindow(target.href));
        }),
    );
});
