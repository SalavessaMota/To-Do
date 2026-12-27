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

// Posição do destino ativo; -1 nas páginas que não estão na barra (definições, por exemplo)
const activeIndex = computed(() => items.findIndex((item) => item.active(path.value)));
</script>

<template>
    <!-- pb com a área segura: nos telemóveis sem botões físicos a barra não fica por baixo do gesto de voltar ao início -->
    <nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur min-[769px]:hidden"
        aria-label="Navegação principal"
    >
        <div class="relative mx-auto max-w-md">
            <!-- Traço por cima do destino ativo: na mudança de página desliza de um ícone para o outro -->
            <span
                v-if="activeIndex >= 0"
                class="mobile-nav-indicator pointer-events-none absolute left-0 top-0 h-0.5 w-1/4"
                :style="{ transform: `translateX(${activeIndex * 100}%)` }"
                aria-hidden="true"
            >
                <span class="mx-auto block h-full w-8 rounded-full bg-primary" />
            </span>

            <ul class="grid grid-cols-4">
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
        </div>
    </nav>
</template>
