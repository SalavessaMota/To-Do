<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: '/settings/profile',
    },
    {
        title: 'Palavra-passe',
        href: '/settings/password',
    },
    {
        title: 'Etiquetas',
        href: '/settings/tags',
    },
    {
        title: 'Notificações',
        href: '/settings/notifications',
    },
    {
        title: 'Aparência',
        href: '/settings/appearance',
    },
];

const page = usePage<SharedData>();

const currentPath = page.props.ziggy?.location ? new URL(page.props.ziggy.location).pathname : '';
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader title="Definições" description="Aqui pode gerir o seu perfil e definições de conta" />

        <div class="flex flex-col gap-6 lg:flex-row lg:gap-10">
            <!-- No telemóvel as secções ficam numa faixa com scroll horizontal; em ecrãs largos, numa coluna à esquerda -->
            <aside class="lg:w-48 lg:shrink-0">
                <nav
                    class="-mx-1 flex gap-1 overflow-x-auto px-1 py-1 [scrollbar-width:none] sm:flex-wrap sm:overflow-visible lg:flex-col lg:flex-nowrap [&::-webkit-scrollbar]:hidden"
                    aria-label="Secções das definições"
                >
                    <Link
                        v-for="item in sidebarNavItems"
                        :key="item.href"
                        :href="item.href"
                        class="shrink-0 rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="
                            currentPath === item.href
                                ? 'bg-accent text-accent-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        :aria-current="currentPath === item.href ? 'page' : undefined"
                    >
                        {{ item.title }}
                    </Link>
                </nav>
            </aside>

            <!-- Cada bloco da página (o formulário, a zona de eliminar a conta) fica no seu cartão -->
            <section
                class="min-w-0 max-w-2xl flex-1 space-y-5 [&>*]:rounded-xl [&>*]:border [&>*]:border-border [&>*]:bg-card [&>*]:p-4 [&>*]:shadow-sm sm:[&>*]:p-6"
            >
                <slot />
            </section>
        </div>
    </div>
</template>
