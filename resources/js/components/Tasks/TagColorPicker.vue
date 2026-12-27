<script setup lang="ts">
import { tagStyle } from '@/lib/tags';
import type { TagColor } from '@/types/task';

/**
 * Seletor de cor de uma etiqueta: um grupo de botões de opção (radio) mostrados como círculos.
 * - name: tem de ser único na página, para cada grupo ter a sua seleção
 */
defineProps<{
    colors: TagColor[];
    name: string;
    legend: string;
}>();

const color = defineModel<TagColor>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="mb-2 text-sm font-medium leading-none">{{ legend }}</legend>
        <div class="flex flex-wrap gap-2">
            <label v-for="option in colors" :key="option" class="cursor-pointer" :title="tagStyle(option).label">
                <input v-model="color" type="radio" :name="name" :value="option" class="peer sr-only" />
                <!-- O anel mostra a cor escolhida e também o foco do teclado -->
                <span
                    class="block h-7 w-7 rounded-full ring-offset-2 ring-offset-background peer-checked:ring-2 peer-checked:ring-foreground peer-focus-visible:ring-2 peer-focus-visible:ring-ring"
                    :class="tagStyle(option).swatch"
                    aria-hidden="true"
                />
                <span class="sr-only">{{ tagStyle(option).label }}</span>
            </label>
        </div>
    </fieldset>
</template>
