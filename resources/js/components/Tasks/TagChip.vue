<script setup lang="ts">
import { tagStyle } from '@/lib/tags';
import type { Tag } from '@/types/task';

defineProps<{
    tag: Pick<Tag, 'name' | 'color'>;
}>();
</script>

<template>
    <!-- max-w-full + truncate: um nome comprido não alarga a linha onde a etiqueta está -->
    <span class="inline-block max-w-full truncate rounded-full px-2 py-0.5 align-middle text-xs font-medium" :class="tagStyle(tag.color).chip">
        {{ tag.name }}
    </span>
</template>
