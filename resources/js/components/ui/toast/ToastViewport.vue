<script setup lang="ts">
import { cn } from '@/lib/utils'
import { ToastViewport, type ToastViewportProps } from 'reka-ui'
import { computed, type HTMLAttributes } from 'vue'

// Alterado em relação ao shadcn-vue: os avisos aparecem sempre em cima, à direita
// (em baixo tapavam a barra de guardar do formulário e a barra de navegação do telemóvel)
const props = defineProps<ToastViewportProps & { class?: HTMLAttributes['class'] }>()

const delegatedProps = computed(() => {
  const { class: _, ...delegated } = props

  return delegated
})
</script>

<template>
  <ToastViewport v-bind="delegatedProps" :class="cn('fixed right-0 top-0 z-[100] flex max-h-screen w-full flex-col-reverse p-4 md:max-w-[420px]', props.class)" />
</template>
