<script setup lang="ts">
/**
 * Barra de navegação inferior, só no telemóvel: os quatro destinos principais sempre à mão,
 * sem ser preciso abrir o menu lateral. Aparece até aos 768 px, a mesma largura até à qual a barra
 * lateral passa a painel que abre por cima; em ecrãs maiores a navegação é a da barra lateral.
 */
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { Calendar1, ClipboardList, House, Plus } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();

// Só o caminho: os filtros da lista vão no endereço e não mudam o destino ativo
const path = computed(() => page.url.split('?')[0]);

const items = [
    { title: 'Início', href: '/dashboard', icon: House, active: (current: string) => current === '/dashboard' },
    {
        title: 'Tarefas',
        href: '/tasks',
        icon: ClipboardList,
        // A lista e as páginas de uma tarefa (ver, editar); criar e o calendário têm o seu próprio destino
        active: (current: string) => current === '/tasks' || /^\/tasks\/\d+/.test(current),
    },
    { title: 'Nova', label: 'Nova tarefa', href: '/tasks/create', icon: Plus, active: (current: string) => current === '/tasks/create' },
    { title: 'Calendário', href: '/tasks/calendar', icon: Calendar1, active: (current: string) => current === '/tasks/calendar' },
];
</script>

<template>
    <!-- pb com a área segura: nos telemóveis sem botões físicos a barra não fica por baixo do gesto de voltar ao início -->
    <nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur min-[769px]:hidden"
        aria-label="Navegação principal"
    >
        <ul class="mx-auto grid max-w-md grid-cols-4">
            <li v-for="item in items" :key="item.href">
                <Link
                    :href="item.href"
                    prefetch
                    class="group flex h-14 flex-col items-center justify-center gap-0.5 text-[0.6875rem] font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring"
                    :class="item.active(path) ? 'text-primary' : 'text-muted-foreground hover:text-foreground'"
                    :aria-label="item.label"
                    :aria-current="item.active(path) ? 'page' : undefined"
                >
                    <component
                        :is="item.icon"
                        class="h-5 w-5 transition-transform duration-150 motion-safe:group-active:scale-90"
                        aria-hidden="true"
                    />
                    {{ item.title }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
