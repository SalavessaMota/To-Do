<script setup lang="ts">
/**
 * Importações
 */
import { ref, computed } from 'vue'
import { Popover, PopoverButton, PopoverPanel } from '@headlessui/vue'
import { CalendarIcon } from 'lucide-vue-next'
import { format } from 'date-fns'

/**
 * Estado da data selecionada
 */
const date = ref<Date | null>(null)

/**
 * Obtém o número de dias num determinado mês
 */
const daysInMonth = (year: number, month: number) => {
    return new Date(year, month + 1, 0).getDate()
}

/**
 * Data atual
 */
const today = new Date()
const currentMonth = ref(today.getMonth())
const currentYear = ref(today.getFullYear())

/**
 * Geração da grelha de dias do calendário com espaços em branco no início
 */
const days = computed(() => {
    const total = daysInMonth(currentYear.value, currentMonth.value)
    const firstDay = new Date(currentYear.value, currentMonth.value, 1).getDay()
    const blanks = Array(firstDay).fill(null)
    return [...blanks, ...Array.from({ length: total }, (_, i) => i + 1)]
})

/**
 * Seleciona um dia e atualiza o estado
 */
function selectDay(day: number) {
    date.value = new Date(currentYear.value, currentMonth.value, day)
}
</script>

<template>
    <!-- Popover do seletor de data -->
    <Popover class="relative inline-block">
        <!-- Botão para abrir o calendário -->
        <PopoverButton class="w-[240px] justify-start text-left font-normal border px-4 py-2 rounded-md flex items-center space-x-2">
            <CalendarIcon class="w-4 h-4 text-gray-500" />
            <span class="truncate text-sm">
                {{ date ? format(date, 'PPP') : 'Escolher data' }}
            </span>
        </PopoverButton>

        <!-- Painel do calendário -->
        <PopoverPanel class="absolute z-10 mt-2 bg-white dark:bg-zinc-900 rounded-md shadow-lg p-4 w-[270px]">
            <!-- Cabeçalho com mês e ano atual -->
            <div class="text-sm mb-2 font-semibold text-center text-zinc-800 dark:text-zinc-100">
                {{ format(new Date(currentYear, currentMonth), 'MMMM yyyy') }}
            </div>

            <!-- Dias da semana -->
            <div class="grid grid-cols-7 gap-1 text-xs text-center text-gray-500 mb-1">
                <span>D</span><span>S</span><span>T</span><span>Q</span><span>Q</span><span>S</span><span>S</span>
            </div>

            <!-- Dias do mês com espaços em branco se necessário -->
            <div class="grid grid-cols-7 gap-1">
                <template v-for="(day, index) in days" :key="index">
                    <!-- Botão para dia do mês -->
                    <button
                        v-if="day"
                        @click="selectDay(day)"
                        class="rounded p-1 text-sm hover:bg-zinc-200 dark:hover:bg-zinc-700"
                        :class="{
                            'bg-blue-500 text-white': date?.getDate() === day &&
                                                       date?.getMonth() === currentMonth &&
                                                       date?.getFullYear() === currentYear,
                            'text-zinc-800 dark:text-zinc-100': true
                        }"
                    >
                        {{ day }}
                    </button>
                    <!-- Espaço vazio -->
                    <span v-else></span>
                </template>
            </div>
        </PopoverPanel>
    </Popover>
</template>
