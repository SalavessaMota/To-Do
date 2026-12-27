<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import MobileNav from '@/components/MobileNav.vue';
import { Toaster } from '@/components/ui/toast';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <!-- min-w-0: sem isto, um conteúdo largo (um gráfico, uma palavra comprida) alarga a página toda -->
        <AppContent variant="sidebar" class="min-w-0">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <!-- Todas as páginas partilham a mesma largura máxima e as mesmas margens.
                 pb-24 no telemóvel: espaço para a barra de navegação inferior não tapar o fim da página. -->
            <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-4 pb-24 pt-6 sm:px-6 min-[769px]:pb-10 lg:px-8">
                <slot />
            </div>
            <MobileNav />
            <Toaster />
        </AppContent>
    </AppShell>
</template>
