<script setup lang="ts">
/**
 * Estado vazio de uma lista ou de um painel: um ícone, uma frase e, se fizer sentido, uma ação.
 */
import type { Component } from 'vue';

defineProps<{
    icon?: Component;
    title: string;
    description?: string;
    /** Versão mais baixa, para painéis pequenos */
    compact?: boolean;
}>();
</script>

<template>
    <div class="motion-rise flex flex-col items-center justify-center text-center" :class="compact ? 'gap-2 px-4 py-6' : 'gap-3 px-6 py-12'">
        <div
            v-if="icon"
            class="flex items-center justify-center rounded-full bg-muted text-muted-foreground"
            :class="compact ? 'h-9 w-9' : 'h-12 w-12'"
        >
            <component :is="icon" :class="compact ? 'h-4 w-4' : 'h-5 w-5'" aria-hidden="true" />
        </div>
        <div class="space-y-1">
            <p class="text-sm font-medium text-foreground">{{ title }}</p>
            <p v-if="description" class="text-sm text-muted-foreground">{{ description }}</p>
        </div>
        <div v-if="$slots.default" class="mt-1 flex flex-wrap justify-center gap-2">
            <slot />
        </div>
    </div>
</template>
