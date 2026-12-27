<script setup lang="ts">
import { Toaster } from '@/components/ui/toast';
import AuthLayout from '@/layouts/auth/AuthSplitLayout.vue';

// Com dois elementos na raiz, os atributos extra (as props do Inertia que as páginas não declaram) não têm para onde ir
defineOptions({ inheritAttrs: false });

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description">
        <slot />
    </AuthLayout>

    <!-- Serve para o aviso "Sem ligação à internet" também aparecer nestas páginas. Fica fora do layout:
         lá dentro, a caixa vazia dos avisos contava como mais um bloco e deslocava o conteúdo. -->
    <Toaster />
</template>
