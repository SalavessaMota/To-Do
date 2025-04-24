<script setup lang="ts">
/**
 * Importação de funcionalidades essenciais
 */
import { ref, computed } from 'vue'
import { defineProps, defineEmits } from 'vue'
import TaskItem from './TaskItem.vue'
import { ScrollArea } from '@/components/ui/scroll-area'

/**
 * Interface da estrutura de uma tarefa
 */
interface Task {
    id: number
    title: string
    notes?: string
    due_date?: string
    start_time?: string
    end_time?: string
    priority?: 'high' | 'medium' | 'low'
    completed: boolean
}

/**
 * Props recebidas:
 * - title: título da secção
 * - tasks: lista de tarefas
 * - isToday: se a secção representa tarefas do dia atual
 */
const props = defineProps<{
    title: string
    tasks: Task[]
    isToday?: boolean
}>()

/**
 * Ordena as tarefas por data e hora
 */
const sortedTasks = computed(() => {
    return [...props.tasks].sort((a, b) => {
        // Se não tiver due_date, fica no fim
        if (!a.due_date) return 1
        if (!b.due_date) return -1

        // Compara datas
        const dateComparison = a.due_date.localeCompare(b.due_date)
        if (dateComparison !== 0) return dateComparison

        // Se datas iguais, compara horas (ou deixa igual se não houver hora)
        if (a.start_time && b.start_time) {
            return a.start_time.localeCompare(b.start_time)
        }

        return 0
    })
})

//Verificação se existem tarefas ou nao
const hasNoTasks = computed(() => props.tasks.length === 0)

/**
 * Eventos emitidos:
 * - toggle: alternar estado de conclusão da tarefa
 * - delete: eliminar tarefa
 */
const emit = defineEmits<{
    (e: 'toggle', id: number): void
    (e: 'delete', id: number): void
}>()

/**
 * Armazena o ID da tarefa atualmente expandida
 */
const expandedTask = ref<number | null>(null)

/**
 * Alterna a expansão de uma tarefa
 */
function toggle(id: number) {
    expandedTask.value = (expandedTask.value === id) ? null : id
}
</script>

<template>
    <div class="p-6 mx-auto w-full md:w-full">
        <!-- Título da secção -->
        <h2
            class="text-xl font-semibold mb-4 text-center mt-10 py-2 rounded"
            :class="isToday ? 'bg-gray-200 text-black dark:bg-gray-700 dark:text-white' : ''"
        >
            {{ isToday ? 'HOJE' : title }}
        </h2>

        <!-- Lista de tarefas com scroll -->
        <ScrollArea class="max-h-[625px] overflow-y-auto">
            <div class="space-y-2 pr-2">
                <TaskItem
                    v-for="task in sortedTasks"
                    :key="task.id"
                    :task="task"
                    :is-expanded="expandedTask === task.id"
                    @toggle-expand="toggle(task.id)"
                    @toggle-complete="id => emit('toggle', id)"
                    @delete-task="id => emit('delete', id)"
                />
            </div>
        </ScrollArea>

        <!-- Mensagem quando não há tarefas -->
        <div v-if="hasNoTasks" class="text-center text-gray-500 mt-4">
            Não tem {{ title.toLowerCase() }}.
        </div>
    </div>
</template>
