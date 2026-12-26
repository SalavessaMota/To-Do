<script setup lang="ts">
/**
 * Composables e bibliotecas
 */
import { ref, computed, reactive } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Inertia } from '@inertiajs/inertia'

/**
 * Componentes e ícones
 */
import AppLayout from '@/layouts/AppLayout.vue'
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ClipboardPen } from 'lucide-vue-next'
import {
    Select, SelectContent, SelectGroup, SelectItem,
    SelectTrigger, SelectValue
} from '@/components/ui/select'
import {
    Dialog, DialogContent, DialogDescription, DialogFooter,
    DialogHeader, DialogTitle
} from '@/components/ui/dialog'

/**
 * Props recebidas
 */
const props = defineProps<{
    tasks: Task[]
    filters: { state: string, priority: string, due_date: string }
}>()

/**
 * Estado local e reativos
 */
const today = new Date().toISOString().split('T')[0]

const filters = reactive({
    state: props.filters?.state || 'all',
    priority: props.filters?.priority || 'all',
    due_date: props.filters?.due_date || '',
})

/**
 * Submete os filtros via Inertia
 */
function applyFilters() {
    Inertia.get(route('tasks.index'), filters, {
        preserveState: true,
        preserveScroll: true
    })
}

/**
 * Alterna o estado de conclusão de uma tarefa
 */
const toggleTask = (id: number) =>
    Inertia.patch(route('tasks.toggle', id), {}, {
        preserveScroll: true
    })

/**
 * Modal de eliminação
 */
const showDeleteModal = ref(false)
const taskToDelete = ref<number | null>(null)

const openDeleteModal = (id: number) => {
    taskToDelete.value = id
    showDeleteModal.value = true
}

const cancelDelete = () => {
    taskToDelete.value = null
    showDeleteModal.value = false
}

const confirmDelete = () => {
    if (taskToDelete.value)
        Inertia.delete(route('tasks.destroy', taskToDelete.value))
    cancelDelete()
}

/**
 * Agrupa tarefas por data
 */
const groupedTasks = computed(() => {
    const groups: Record<string, Task[]> = {}
    props.tasks.forEach(task => {
        const date = task.due_date || 'Sem data'
        if (!groups[date]) groups[date] = []
        groups[date].push(task)
    })
    return Object.entries(groups)
        .map(([date, tasks]) => ({ date, tasks }))
        .sort((a, b) => {
            if (a.date === 'Sem data') return 1
            if (b.date === 'Sem data') return -1
            return a.date.localeCompare(b.date)
        })
})

/**
 * Botão para redirecionar para a criação de tarefa
 */
const goToCreateTask = () => {
    Inertia.visit(route('tasks.create'))
}

/**
 * Gera os dias da semana atual com indicação do "hoje"
 */
const daysOfWeek = computed(() => {
    const days: { label: string; date: string; isToday: boolean }[] = []
    const today = new Date()
    const start = new Date(today)
    start.setDate(today.getDate() - today.getDay())

    for (let i = 0; i < 7; i++) {
        const date = new Date(start)
        date.setDate(start.getDate() + i)

        const isoDate = date.toISOString().split('T')[0]
        const label = date.toLocaleDateString('pt-PT', {
            weekday: 'short',
            day: 'numeric',
            month: 'short'
        })

        days.push({
            label: label.charAt(0).toUpperCase() + label.slice(1),
            date: isoDate,
            isToday: isoDate === today.toISOString().split('T')[0]
        })
    }

    return days
})
</script>

<template>
    <Head title="Tarefas" />

    <AppLayout title="Tarefas">
        <!-- Cabeçalho -->
        <div class="p-6">
            <div class="flex flex-col sm:flex-row justify-start mx-auto my-5">
                <h1 class="text-3xl font-bold mr-3">As minhas tarefas</h1>
                <Button @click="goToCreateTask">
                    <ClipboardPen class="w-4 h-4 mr-2" /> Nova Tarefa
                </Button>
            </div>

            <!-- Filtros -->
            <form @submit.prevent="applyFilters" class="mb-6 mt-3 flex flex-col sm:flex-row gap-4">
                <div class="flex flex-col">
                    <label class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Estado</label>
                    <Select v-model="filters.state">
                        <SelectTrigger class="w-[180px]"><SelectValue placeholder="Todos os estados" /></SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="pending">Pendentes</SelectItem>
                                <SelectItem value="completed">Concluídas</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col">
                    <label class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Prioridade</label>
                    <Select v-model="filters.priority">
                        <SelectTrigger class="w-[180px]"><SelectValue placeholder="Todas as prioridades" /></SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Todas</SelectItem>
                                <SelectItem value="high">Alta</SelectItem>
                                <SelectItem value="medium">Média</SelectItem>
                                <SelectItem value="low">Baixa</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col">
                    <label class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Data de Vencimento</label>
                    <Input
                        id="due_date"
                        type="date"
                        v-model="filters.due_date"
                        class="w-[180px] border p-2 dark:bg-black dark:text-white"
                        placeholder="Data de vencimento"
                    />
                </div>

                <div class="flex flex-col sm:flex-row gap-3 justify-between">
                    <Button type="submit" variant="secondary" class="mt-auto">Aplicar</Button>
                    <Button
                        type="button"
                        variant="outline"
                        class="mt-auto"
                        @click="filters.state = 'all'; filters.priority = 'all'; filters.due_date = ''; applyFilters()"
                    >
                        Limpar
                    </Button>
                </div>
            </form>
        </div>

        <!-- Filtros rápidos por dia -->
        <div class="flex flex-col gap-3 justify-between mb-10 mt-14">
            <div class="flex flex-col lg:flex-row overflow-x-auto px-6 mx-auto items-center gap-2">
                <Button
                    v-for="day in daysOfWeek"
                    :key="day.date"
                    @click="filters.due_date = day.date; applyFilters()"
                    variant="outline"
                    :class="[
            filters.due_date === day.date
              ? 'bg-black text-white'
              : 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-white',
            day.isToday
              ? 'border-black dark:border-white font-semibold dark:border-gray-300'
              : 'border-gray-300 dark:border-none'
          ]"
                >
                    {{ day.label }}
                </Button>
            </div>

            <Button
                variant="outline"
                class="mx-auto mt-3"
                @click="filters.due_date = ''; applyFilters()"
            >
                Mostrar todos os dias
            </Button>
        </div>

        <!-- Listagem de tarefas agrupadas -->
        <div class="flex flex-col overflow-y-auto w-1/2 mx-auto">
            <div
                v-for="group in groupedTasks"
                :key="group.date"
            >
                <TaskListPanel
                    :title="group.date"
                    :is-today="group.date === today"
                    :tasks="group.tasks"
                    @toggle="toggleTask"
                    @delete="openDeleteModal"
                />
            </div>
        </div>

        <!-- Modal de confirmação de eliminação -->
        <Dialog v-model:open="showDeleteModal">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Confirmar eliminação</DialogTitle>
                    <DialogDescription>
                        Tem a certeza que deseja eliminar esta tarefa?
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="flex justify-end space-x-2 mt-4">
                    <Button variant="outline" @click="cancelDelete">Cancelar</Button>
                    <Button variant="destructive" @click="confirmDelete">Eliminar</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
