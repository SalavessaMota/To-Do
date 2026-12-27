import '../css/app.css';

import { toast } from '@/components/ui/toast/use-toast';
import { createInertiaApp, router } from '@inertiajs/vue3';
import axios from 'axios';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from 'ziggy-js';
import { initializeTheme } from './composables/useAppearance';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
    defaults: {
        // Transição do browser (View Transitions) só ao mudar de página. Ficam de fora os pedidos em
        // antecipação, os envios, os pedidos à própria página (filtros, "carregar mais") e quem pede
        // menos movimento. Num browser sem suporte a página troca como sempre.
        visitOptions: (href, options) => {
            // Cópia dos cabeçalhos: o Inertia marca um pedido em antecipação escrevendo no objeto que recebe,
            // que num <Link> é o do próprio link. Sem a cópia, o clique seguinte seguia marcado como antecipação.
            const base = { headers: { ...options.headers } };

            if (options.prefetch || (options.method ?? 'get') !== 'get') {
                return base;
            }

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return base;
            }

            const target = new URL(href, window.location.href);

            return target.pathname === window.location.pathname ? base : { ...base, viewTransition: true };
        },
    },
});

// Um clique num link cujo pedido em antecipação ainda corre fica à espera desse pedido. Se ele falhar,
// o Inertia não chama nenhum callback da visita; este indicador permite avisar na mesma (ver "exception").
let userVisitPending = false;

// As páginas pedidas em antecipação (prefetch) ficam guardadas uns segundos. Depois de qualquer
// alteração (criar, editar, concluir, eliminar) essas cópias deixam de valer e são descartadas.
router.on('finish', (event) => {
    if (event.detail.visit.method !== 'get') {
        router.flushAll();
    }

    // "async": pedidos em antecipação e recarregamentos de dados, que não são a visita de que se está à espera
    if (!event.detail.visit.async) {
        userVisitPending = false;
    }
});

router.on('before', (event) => {
    const visit = event.detail.visit;

    if (visit.async || visit.method !== 'get') {
        return;
    }

    // Só depois de todos os ouvintes correrem se sabe se a visita foi cancelada (aviso de alterações por guardar)
    queueMicrotask(() => {
        if (!event.defaultPrevented) {
            userVisitPending = true;
        }
    });
});

router.on('navigate', () => {
    userVisitPending = false;
});

// Sem rede, uma navegação dentro da aplicação falha em silêncio (só abrir ou recarregar uma página
// passa pelo service worker). Mostra-se um aviso em vez de deixar o clique sem resposta.
router.on('exception', (event) => {
    const exception = event.detail.exception;

    const prefetch = axios.isAxiosError(exception) && exception.config?.headers?.get('Purpose') === 'prefetch';

    // Um pedido em antecipação que falha sem ninguém à espera dele não é uma ação do utilizador: não há aviso
    if (prefetch && !userVisitPending) {
        return;
    }

    userVisitPending = false;

    const offline = typeof navigator !== 'undefined' && navigator.onLine === false;
    const networkError = axios.isAxiosError(exception) && !exception.response;

    if (offline || networkError) {
        // Num pedido em antecipação o evento segue sem ser cancelado: é assim que o Inertia liberta o link para o clique seguinte
        if (!prefetch) {
            event.preventDefault();
        }

        toast({
            title: 'Sem ligação à internet',
            description: 'Verifique a ligação e tente novamente.',
            variant: 'destructive',
        });
    }
});

// This will set light / dark mode on page load...
initializeTheme();
