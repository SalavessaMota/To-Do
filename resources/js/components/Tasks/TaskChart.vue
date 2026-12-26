<script setup lang="ts">
import { useUserToday } from '@/composables/useUserToday';
import { formatDate } from '@/lib/dates';
import { PRIORITIES } from '@/lib/priority';
import type { TaskPriority } from '@/types/task';
import { BarElement, CategoryScale, Chart as ChartJS, type ChartData, type ChartOptions, LinearScale, Title, Tooltip } from 'chart.js';
import { useMediaQuery } from '@vueuse/core';
import ChartDataLabels from 'chartjs-plugin-datalabels';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';

ChartJS.register(Title, Tooltip, CategoryScale, LinearScale, BarElement, ChartDataLabels);

interface ChartDay {
    date: string;
    high: number;
    medium: number;
    low: number;
}

const props = defineProps<{
    chartData: ChartDay[];
}>();

// Ordem das barras dentro de cada dia
const SERIES: TaskPriority[] = ['low', 'medium', 'high'];

const today = useUserToday();

const isNarrow = useMediaQuery('(max-width: 767px)');

const todayIndex = computed(() => props.chartData.findIndex((day) => day.date === today));

/**
 * Dados do gráfico. São calculados a partir das props, por isso o gráfico
 * acompanha as alterações (por exemplo, depois de eliminar uma tarefa).
 */
const data = computed<ChartData<'bar'>>(() => ({
    labels: props.chartData.map((day) => formatDate(day.date, 'short')),
    datasets: SERIES.map((priority) => {
        const color = PRIORITIES[priority].hex;

        return {
            label: PRIORITIES[priority].label,
            data: props.chartData.map((day) => day[priority]),
            // O dia atual fica com a cor cheia e contorno; os restantes, mais transparentes
            backgroundColor: props.chartData.map((_, index) => (index === todayIndex.value ? color : color + '99')),
            borderColor: props.chartData.map((_, index) => (index === todayIndex.value ? '#000' : 'transparent')),
            borderWidth: 2,
            // Em ecrãs estreitos as barras ocupam mais do espaço de cada dia, senão ficam um risco
            barPercentage: isNarrow.value ? 0.9 : 0.5,
            categoryPercentage: isNarrow.value ? 0.85 : 0.6,
        };
    }),
}));

const options = computed<ChartOptions<'bar'>>(() => ({
    responsive: true,
    // A altura é dada pelo contentor, para o gráfico não ficar esmagado em ecrãs estreitos
    maintainAspectRatio: false,
    layout: {
        padding: { top: 24 }, // Espaço no topo para os números das barras
    },
    plugins: {
        legend: { display: false },
        title: { display: false },
        datalabels: {
            color: '#9CA3AF',
            anchor: 'end',
            align: 'top',
            font: { weight: 'bold' },
            formatter: (value: number) => (value > 0 ? value : ''), // Só mostra números > 0
        },
    },
    scales: {
        x: {
            ticks: {
                color: '#9CA3AF',
                // Destaca o dia atual com negrito
                font: (context) => ({ weight: context.index === todayIndex.value ? 'bold' : 'normal' }),
            },
            grid: { color: '#9CA3AF' },
        },
        y: {
            ticks: { display: false },
            grid: { display: false },
        },
    },
}));
</script>

<template>
    <div class="flex w-full min-w-0 flex-col items-center justify-center px-4">
        <!-- relative + min-w-0: o gráfico acompanha a largura do contentor quando a janela encolhe -->
        <div class="relative h-40 w-full min-w-0 max-w-4xl md:h-28">
            <Bar :data="data" :options="options" />
        </div>

        <!-- Legenda -->
        <div class="my-4 flex flex-wrap items-center justify-center gap-4 text-sm font-medium text-gray-800 dark:text-gray-200">
            <span>Prioridade:</span>
            <div v-for="priority in SERIES" :key="priority" class="flex items-center gap-2">
                <span class="inline-block h-3 w-3 rounded-sm" :style="{ backgroundColor: PRIORITIES[priority].hex }"></span>
                {{ PRIORITIES[priority].label }}
            </div>
        </div>
    </div>
</template>
