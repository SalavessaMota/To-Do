<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 297 297" :class="className" v-bind="$attrs">
        <path
            fill="currentColor"
            d="M237.333,33h-50.14c-2.558-18.613-18.556-33-37.86-33s-35.303,14.387-37.86,33h-51.14
      C50.408,33,42,41.075,42,51v228c0,9.925,8.408,18,18.333,18h177c9.925,0,17.667-8.075,17.667-18V51
      C255,41.075,247.258,33,237.333,33z M93.052,48c3.432,18.033,19.084,31,38.092,31h36.379
      c19.008,0,34.66-12.967,38.092-31H223v216H75V48H93.052z M149.333,16c10.456,0,19.242,7.259,21.601,17h-43.201
      C130.091,23.259,138.877,16,149.333,16z"
        />
        <rect fill="currentColor" x="99" y="109" width="50" height="15" />
        <polygon fill="currentColor" points="200.689,105.076 189.645,94.924 175.427,110.39 169.237,105.347 159.763,116.976 176.907,130.944" />
        <rect fill="currentColor" x="99" y="157" width="50" height="15" />
        <polygon fill="currentColor" points="200.689,153.076 189.645,142.924 175.427,158.39 169.237,153.347 159.763,164.976 176.907,178.944" />
        <rect fill="currentColor" x="99" y="205" width="50" height="15" />
        <polygon fill="currentColor" points="200.689,201.076 189.645,190.924 175.427,206.39 169.237,201.347 159.763,212.976 176.907,226.944" />
    </svg>
</template>
