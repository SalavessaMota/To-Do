<script setup lang="ts">
import { useUserToday } from '@/composables/useUserToday';
import { formatDate } from '@/lib/dates';
import { PRIORITIES } from '@/lib/priority';
import type { TaskPriority } from '@/types/task';
import { useMediaQuery } from '@vueuse/core';
import { BarElement, CategoryScale, Chart as ChartJS, LinearScale, Title, Tooltip, type ChartData, type ChartOptions } from 'chart.js';
import ChartDataLabels from 'chartjs-plugin-datalabels';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';

/**
 * Gráfico de barras do início: tarefas de cada dia da semana, por prioridade, com o dia de hoje em destaque.
 */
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

/**
 * Cores do tema para o gráfico (o Chart.js desenha num canvas e não lê classes CSS).
 * São lidas ao montar e sempre que o tema muda entre claro e escuro.
 */
function themeColor(name: string, fallback: string): string {
    if (typeof window === 'undefined') return fallback;

    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    return value ? `hsl(${value})` : fallback;
}

const colors = ref({ text: '#6b7280', grid: '#e5e7eb', today: '#4f46e5' });

function readColors() {
    colors.value = {
        text: themeColor('--muted-foreground', '#6b7280'),
        grid: themeColor('--border', '#e5e7eb'),
        today: themeColor('--primary', '#4f46e5'),
    };
}

let themeObserver: MutationObserver | null = null;

onMounted(() => {
    readColors();

    // O tema muda pela classe "dark" no <html>
    themeObserver = new MutationObserver(readColors);
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});

onBeforeUnmount(() => themeObserver?.disconnect());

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
            // O dia atual fica com a cor cheia e contorno; os restantes, a 60% ('99' em hexadecimal)
            backgroundColor: props.chartData.map((_, index) => (index === todayIndex.value ? color : color + '99')),
            borderColor: props.chartData.map((_, index) => (index === todayIndex.value ? colors.value.today : 'transparent')),
            borderWidth: 2,
            borderRadius: 4,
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
            color: colors.value.text,
            anchor: 'end',
            align: 'top',
            font: { weight: 'bold' },
            formatter: (value: number) => (value > 0 ? value : ''), // Só mostra números > 0
        },
    },
    scales: {
        x: {
            ticks: {
                color: colors.value.text,
                // Destaca o dia atual com negrito
                font: (context) => ({ weight: context.index === todayIndex.value ? 'bold' : 'normal' }),
            },
            // Só a linha de base: as linhas verticais entre dias davam ao gráfico um ar de grelha vazia
            grid: { display: false },
            border: { color: colors.value.grid },
        },
        y: {
            ticks: { display: false },
            grid: { display: false },
            border: { display: false },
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
        <div class="my-4 flex flex-wrap items-center justify-center gap-4 text-sm font-medium text-muted-foreground">
            <span>Prioridade:</span>
            <div v-for="priority in SERIES" :key="priority" class="flex items-center gap-2">
                <span class="inline-block h-3 w-3 rounded-sm" :style="{ backgroundColor: PRIORITIES[priority].hex }"></span>
                {{ PRIORITIES[priority].label }}
            </div>
        </div>
    </div>
</template>
