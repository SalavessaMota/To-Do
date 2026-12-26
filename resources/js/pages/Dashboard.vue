<script setup lang="ts">
/**
 * Importações essenciais
 */
import { ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import { Inertia } from '@inertiajs/inertia'
import axios from 'axios'

/**
 * Componentes reutilizáveis e layout
 */
import AppLayout from '@/layouts/AppLayout.vue'
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue'
import TaskChart from '@/components/Tasks/TaskChart.vue'
import { Button } from '@/components/ui/button'
import { Loader2 } from 'lucide-vue-next'
import { useToast } from '@/components/ui/toast/use-toast'
import { todayLocal } from '@/lib/dates'
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog'

/**
 * Breadcrumbs de navegação
 */
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Início', href: '/dashboard' },
]

/**
 * Props recebidas do backend
 */
const props = defineProps<{
    todayTasks: Task[]
    uncompletedPastTasks: Task[]
    futureTasks: Task[]
    chartData: { date: string; high: number; medium: number; low: number }[]
}>()

/**
 * Toast para feedback
 */
const { toast } = useToast()

/**
 * Alternar estado de conclusão da tarefa
 */
const toggleTask = (id: number) => {
    Inertia.patch(route('tasks.toggle', id), {}, { preserveScroll: true })
}

/**
 * Estado do modal de confirmação de eliminação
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
    toast({
        title: 'Tarefa eliminada!',
        description: 'A tarefa foi removida com sucesso da sua lista.',
    })

    setTimeout(() => {
        if (taskToDelete.value) {
            Inertia.delete(route('tasks.destroy', taskToDelete.value), {
                preserveScroll: true,
                preserveState: true,
            })
        }
        cancelDelete()
    }, 2000)
}

/**
 * Sugestões baseadas em cidade e interesses
 */
const city = ref('')
const interests = ref('')
const suggestions = ref('')
const loadingSuggestions = ref(false)

async function getSuggestions() {
    loadingSuggestions.value = true
    try {
        const response = await axios.post('/suggestions', {
            city: city.value,
            interests: interests.value,
        })
        suggestions.value = response.data.suggestions
    } catch (error) {
        console.error('Erro ao obter sugestões:', error)
        suggestions.value = 'Erro ao obter sugestões. Tenta novamente mais tarde.'
    } finally {
        loadingSuggestions.value = false
    }
}

/**
 * Criar uma nova tarefa a partir de uma sugestão
 */
async function createTaskFromSuggestion(suggestion: string) {
    try {
        toast({
            title: 'Tarefa adicionada!',
            description: `"${suggestion}" foi adicionada à sua lista de tarefas.`,
        })

        setTimeout(() => {
            Inertia.post(route('tasks.store'), {
                title: suggestion,
                due_date: todayLocal(),
                priority: 'medium',
            })
        }, 2000)
    } catch (error) {
        console.error('Erro ao criar tarefa:', error)
        alert('Erro ao criar tarefa.')
    }
}

// Data de hoje formatada (ex: 28/03)
const todayFormatted = new Date().toLocaleDateString('pt-PT', {
    day: '2-digit',
    month: '2-digit',
})
</script>

<template>
    <Head title="Início" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 rounded-xl h-full flex-1">
            <!-- Secção principal de tarefas -->
            <div class="grid auto-rows-min gap-6 xl:grid-cols-3">
                <div class="rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel title="Tarefas por concluir (dias anteriores)" :tasks="uncompletedPastTasks" @toggle="toggleTask" @delete="openDeleteModal" />
                </div>

                <div class="rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel
                        :title="`Tarefas para hoje (${todayFormatted})`"
                        :tasks="todayTasks"
                        @toggle="toggleTask"
                        @delete="openDeleteModal"
                    />
                </div>

                <div class="rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel title="Tarefas futuras" :tasks="futureTasks" @toggle="toggleTask" @delete="openDeleteModal" />
                </div>
            </div>

            <!-- Gráfico de tarefas (visível apenas em telas md ou maiores) -->
            <div class="hidden md:flex flex-col items-center justify-center rounded-xl border border-zinc-300 dark:border-zinc-700 p-4 w-full">
                <h1 class="text-center text-xl font-semibold mb-4">A sua semana</h1>
                <TaskChart :chartData="props.chartData" />
            </div>

            <!-- Secção de sugestões personalizadas -->
            <div class="content-center rounded-xl border border-zinc-300 px-4 py-6 dark:border-zinc-700">
                <h1 class="my-4 text-center text-xl font-semibold">Sem planos para hoje?</h1>
                <p class="mb-4 text-center">Descubra as nossas sugestões, feitas à sua medida!</p>

                <form @submit.prevent="getSuggestions" class="mx-auto max-w-md space-y-4">
                    <div>
                        <label for="city" class="mb-1 block text-sm font-medium text-gray-800 dark:text-gray-300">Cidade</label>
                        <input
                            id="city"
                            v-model="city"
                            type="text"
                            class="w-full rounded border p-2 dark:bg-zinc-800 dark:text-white"
                            placeholder="Ex: Lisboa"
                            required
                        />
                    </div>

                    <div>
                        <label for="interests" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Interesses</label>
                        <input
                            id="interests"
                            v-model="interests"
                            type="text"
                            class="w-full rounded border p-2 dark:bg-zinc-800 dark:text-white"
                            placeholder="Ex: arte, natureza, comida"
                            required
                        />
                    </div>

                    <Button type="submit" class="w-full" :disabled="loadingSuggestions">
                        <template v-if="loadingSuggestions">
                            <Loader2 class="mr-2 h-4 w-4 animate-spin" />
                            A carregar...
                        </template>
                        <template v-else> Obter sugestões </template>
                    </Button>
                </form>

                <!-- Sugestões apresentadas -->
                <div v-if="Array.isArray(suggestions) && suggestions.length" class="mt-6 rounded-xl bg-gray-100 p-4 dark:bg-zinc-900">
                    <h3 class="mb-2 font-semibold">Sugestões para hoje:</h3>
                    <p class="my-2 text-center text-xs italic text-gray-500">
                        As sugestões são geradas automaticamente e podem não ser 100% precisas ou disponíveis na sua cidade.
                    </p>

                    <ul class="space-y-2">
                        <li
                            v-for="(suggestion, index) in suggestions"
                            :key="index"
                            class="flex items-center justify-between rounded-xl bg-white p-4 dark:bg-zinc-800"
                        >
                            <span class="text-gray-800 dark:text-gray-200">{{ suggestion }}</span>

                            <Button
                                v-if="
                  !suggestion.toLowerCase().includes('erro') &&
                  !suggestion.toLowerCase().includes('aguarde') &&
                  !suggestion.toLowerCase().includes('dados inseridos') &&
                  suggestion.length > 10
                "
                                aria-label="Adicionar '{{ suggestion }}' como tarefa"
                                @click="createTaskFromSuggestion(suggestion)"
                                size="sm"
                            >
                                Adicionar como tarefa
                            </Button>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Modal de confirmação de eliminação -->
            <Dialog v-model:open="showDeleteModal">
                <DialogContent class="max-w-sm" role="dialog" aria-modal="true" aria-labelledby="delete-dialog-title">
                    <DialogHeader>
                        <DialogTitle id="delete-dialog-title">Confirmar eliminação</DialogTitle>
                        <DialogDescription>Tem a certeza que deseja eliminar esta tarefa?</DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="mt-4 flex justify-end space-x-2">
                        <Button variant="outline" @click="cancelDelete">Cancelar</Button>
                        <Button variant="destructive" @click="confirmDelete">Eliminar</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    </AppLayout>
</template>
