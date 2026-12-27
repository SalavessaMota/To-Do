<script setup lang="ts">
/**
 * Cabeçalho de uma página: título (o único h1), descrição opcional e, à direita, as ações principais.
 * Todas as páginas da aplicação começam por este componente, para o título ter sempre o mesmo
 * tamanho e as ações estarem sempre no mesmo sítio.
 */
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0 space-y-1">
            <h1 class="break-words text-2xl font-semibold text-foreground sm:text-[1.75rem]">{{ title }}</h1>
            <p v-if="description || $slots.description" class="text-sm text-muted-foreground">
                <slot name="description">{{ description }}</slot>
            </p>
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
