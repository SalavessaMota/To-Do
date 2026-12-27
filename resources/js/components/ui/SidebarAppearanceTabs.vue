<script setup lang="ts">
/**
 * Importa o composable responsável pela aparência (tema claro/escuro)
 */
import { type Appearance, useAppearance } from '@/composables/useAppearance'
import { Moon, Sun } from 'lucide-vue-next'

/**
 * Estado atual e função para alterar o tema
 */
const { appearance, updateAppearance } = useAppearance()

/**
 * Lista de opções de tema disponíveis
 */
const tabs: { value: Appearance; Icon: typeof Sun; label: string }[] = [
    { value: 'light', Icon: Sun, label: 'Claro' },
    { value: 'dark', Icon: Moon, label: 'Escuro' }
]
</script>

<template>
    <!-- Versão expandida da sidebar -->
    <div class="flex max-w-full items-center gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800 sidebar-expanded mx-1">
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            @click="updateAppearance(value)"
            class="flex-1 flex items-center justify-center rounded-md px-3.5 py-1.5 text-sm transition-colors"
            :class="appearance === value
                ? 'bg-white shadow-sm dark:bg-neutral-700 dark:text-neutral-100'
                : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60'"
        >
            <component :is="Icon" class="mr-2 h-4 w-4" />
            <span>{{ label }}</span>
        </button>
    </div>

    <!-- Versão colapsada da sidebar -->
    <div class="hidden flex-col items-center sidebar-collapsed p-1">
        <div class="flex flex-col items-center bg-neutral-100 dark:bg-neutral-800 rounded-lg gap-1">
            <button
                v-for="{ value, Icon } in tabs"
                :key="value"
                @click="updateAppearance(value)"
                class="p-2 w-10 h-10 flex items-center justify-center rounded-md transition-colors"
                :class="appearance === value
                    ? 'bg-white shadow-sm dark:bg-neutral-700 text-black dark:text-white'
                    : 'text-neutral-500 hover:bg-neutral-200 dark:hover:bg-neutral-700'"
            >
                <component :is="Icon" class="h-5 w-5" />
            </button>
        </div>
    </div>
</template>

<style scoped>
/* Exibe a versão expandida por padrão */
.sidebar-expanded {
    display: flex;
}

/* Oculta a versão colapsada por padrão */
.sidebar-collapsed {
    display: none;
}

/* Mostra/oculta os modos conforme o estado de colapso */
.group[data-state="collapsed"][data-collapsible="icon"] .sidebar-expanded {
    display: none;
}

.group[data-state="collapsed"][data-collapsible="icon"] .sidebar-collapsed {
    display: flex;
}
</style>
