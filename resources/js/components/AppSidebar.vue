<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/vue3';
import { Calendar1, ClipboardList, House, Plus } from 'lucide-vue-next';
import AppLogo from './AppLogo.vue';

const mainNavItems: NavItem[] = [
    {
        title: 'Início',
        href: '/dashboard',
        icon: House,
    },
    {
        title: 'Tarefas',
        href: '/tasks',
        icon: ClipboardList,
    },
    {
        title: 'Calendário',
        href: '/tasks/calendar',
        icon: Calendar1,
    },
];

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="floating">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <!-- A ação principal da aplicação, sempre no mesmo sítio. Com a barra recolhida fica só o ícone. -->
            <!-- relative z-10: com a barra recolhida, o rótulo invisível do grupo seguinte sobe para cima deste botão e roubava os cliques -->
            <SidebarMenu class="relative z-10 px-2 pb-2">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Nova tarefa"
                        class="bg-primary font-medium text-primary-foreground shadow-sm ring-offset-2 ring-offset-sidebar hover:bg-primary/90 hover:text-primary-foreground active:bg-primary/90 active:text-primary-foreground"
                    >
                        <Link :href="route('tasks.create')" prefetch>
                            <Plus />
                            <span>Nova tarefa</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
