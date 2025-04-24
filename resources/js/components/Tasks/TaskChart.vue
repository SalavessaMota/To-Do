<script setup>
// -------------------------------------------
// Importação dos módulos necessários do Chart.js
// -------------------------------------------
import {
    Chart as ChartJS,
    Title,
    Tooltip,
    CategoryScale,
    LinearScale,
    BarElement
} from 'chart.js'
import { Bar } from 'vue-chartjs'
import ChartDataLabels from 'chartjs-plugin-datalabels'

// Registo dos componentes/módulos do Chart.js
ChartJS.register(
    Title,
    Tooltip,
    CategoryScale,
    LinearScale,
    BarElement,
    ChartDataLabels
)

// -------------------------------------------
// Props recebidas do componente pai
// -------------------------------------------
const props = defineProps({
    chartData: Array, // Espera um array com objetos no formato: { date, low, medium, high }
})

// -------------------------------------------
// Utilitários e formatação
// -------------------------------------------

// Função para formatar as datas como 'dd/MM'
const formatDate = (isoDate) => {
    const date = new Date(isoDate)
    return new Intl.DateTimeFormat('pt-PT', {
        day: '2-digit',
        month: '2-digit',
    }).format(date)
}

// Labels formatadas para o eixo X
const labels = props.chartData.map(item => formatDate(item.date))

// Data atual no formato 'YYYY-MM-DD'
const today = new Date().toISOString().split('T')[0]

// Índice do dia atual na lista de dados
const todayIndex = props.chartData.findIndex(item => item.date === today)

// Função que define a cor de fundo das barras (mais opaca para os dias que não são hoje)
const getBackgrounds = (color) =>
    props.chartData.map((_, i) =>
        i === todayIndex ? color : color + '99'
    )

// Função que define a cor da borda para destacar o dia atual
const getBorders = (color) =>
    props.chartData.map((_, i) =>
        i === todayIndex ? '#000' : 'transparent'
    )

// -------------------------------------------
// Dados do gráfico
// -------------------------------------------
const data = {
    labels,
    datasets: [
        {
            label: 'Baixa',
            data: props.chartData.map(item => item.low),
            backgroundColor: getBackgrounds('#16A34A'),
            borderColor: getBorders('#16A34A'),
            borderWidth: 2,
            barPercentage: 0.5,
            categoryPercentage: 0.6,
        },
        {
            label: 'Média',
            data: props.chartData.map(item => item.medium),
            backgroundColor: getBackgrounds('#FACC15'),
            borderColor: getBorders('#FACC15'),
            borderWidth: 2,
            barPercentage: 0.5,
            categoryPercentage: 0.6,
        },
        {
            label: 'Alta',
            data: props.chartData.map(item => item.high),
            backgroundColor: getBackgrounds('#FB2C36'),
            borderColor: getBorders('#FB2C36'),
            borderWidth: 2,
            barPercentage: 0.5,
            categoryPercentage: 0.6,
        },
    ]
}

// -------------------------------------------
// Opções de configuração do gráfico
// -------------------------------------------
const options = {
    responsive: true,
    layout: {
        padding: { top: 24 }, // Espaçamento no topo para os números das barras
    },
    plugins: {
        legend: { display: false }, // Esconde a legenda interna do gráfico
        title: { display: false },
        datalabels: {
            color: '#9CA3AF',
            anchor: 'end',
            align: 'top',
            font: { weight: 'bold' },
            formatter: v => (v > 0 ? v : ''), // Só mostra números > 0
        },
    },
    scales: {
        x: {
            ticks: {
                color: '#9CA3AF',
                callback: function (value, index) {
                    const label = this.getLabelForValue(index)
                    const isToday = props.chartData[index]?.date === today
                    return isToday ? label : label // Aqui poderias personalizar mais se quisesses
                },
                font: (context) => {
                    const index = context.index
                    const isToday = props.chartData[index]?.date === today
                    return {
                        weight: isToday ? 'bold' : 'normal', // Destaca o dia atual com negrito
                    }
                },
            },
            grid: { color: '#9CA3AF' }, // Linhas verticais do gráfico
        },
        y: {
            ticks: {
                display: false, // Oculta os números do eixo Y
            },
            grid: {
                display: false, // Oculta as linhas horizontais
            },
        },
    },
}
</script>

<template>
    <!-- Container do gráfico -->
    <div class="w-full flex flex-col items-center justify-center px-4">
        <div class="w-full max-w-4xl">
            <!-- Componente do gráfico de barras -->
            <Bar :data="data" :options="options" :height="50" />
        </div>

        <!-- Legenda personalizada -->
        <div class="my-4 flex flex-wrap items-center justify-center gap-4 text-sm font-medium text-gray-800 dark:text-gray-200">
            <span>Prioridade:</span>
            <div class="flex items-center gap-2">
                <span class="inline-block h-3 w-3 rounded-sm bg-green-600"></span> Baixa
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-block h-3 w-3 rounded-sm bg-yellow-400"></span> Média
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-block h-3 w-3 rounded-sm bg-red-500"></span> Alta
            </div>
        </div>
    </div>
</template>
