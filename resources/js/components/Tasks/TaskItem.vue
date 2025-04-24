<script setup lang="ts">
/**
 * Importação de funcionalidades essenciais
 */
import { defineProps } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

/**
 * Interface da estrutura da tarefa recebida como prop
 */
interface Task {
    id: number;
    title: string;
    notes?: string;
    due_date?: string;
    start_time?: string;
    end_time?: string;
    priority?: 'high' | 'medium' | 'low';
    completed: boolean;
}

/**
 * Props recebidas:
 * - task: a tarefa a exibir
 * - isExpanded: estado de expansão do painel de detalhes
 */
const props = defineProps<{
    task: Task;
    isExpanded: boolean;
}>();

/**
 * Verifica se a tarefa é futura (apenas baseada na data)
 */
function isFutureTask(task: Task) {
    if (!task.due_date) return false;
    const today = new Date().toISOString().split('T')[0];
    return task.due_date > today;
}

/**
 * Calcula a duração entre hora de início e fim
 */
function computeDuration(task: Task): string {
    if (!task.start_time || !task.end_time) return '';
    const [sh, sm] = task.start_time.split(':').map(Number);
    const [eh, em] = task.end_time.split(':').map(Number);
    let start = sh * 60 + sm;
    let end = eh * 60 + em;
    if (end < start) end += 24 * 60;
    const diff = end - start;
    const hrs = Math.floor(diff / 60);
    const mins = diff % 60;
    return hrs ? `${hrs}h ${mins}m` : `${mins}m`;
}
</script>

<style scoped>
/* Animações para a transição do conteúdo expandido */
.accordion-enter-active,
.accordion-leave-active {
    transition: all 0.2s ease;
}

.accordion-enter-from,
.accordion-leave-to {
    opacity: 0;
    max-height: 0;
}

.accordion-enter-to,
.accordion-leave-from {
    opacity: 1;
    max-height: 200px;
}
</style>

<template>
    <div class="border-b border-gray-700">
        <!-- Cabeçalho da tarefa (linha principal) -->
        <div class="flex items-center justify-between py-3">
            <div class="ml-10 flex items-center space-x-2">
                <!-- Botão para expandir/recolher -->
                <button
                    @click="$emit('toggle-expand', task.id)"
                    class="cursor-pointer focus:outline-none"
                    :aria-expanded="isExpanded.toString()"
                    :aria-controls="'task-details-' + task.id"
                    :aria-label="isExpanded ? 'Recolher detalhes da tarefa' : 'Expandir detalhes da tarefa'"
                >
                    <svg
                        class="h-5 w-5 text-gray-400 transition-transform duration-200"
                        :class="{ 'rotate-180': isExpanded }"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <!-- Informação resumida da tarefa -->
                <div class="flex items-center space-x-2">
                    <!-- Indicador de prioridade -->
                    <div
                        class="h-3 w-3 rounded-sm"
                        :class="{
                            'bg-red-500': task.priority === 'high',
                            'bg-yellow-400': task.priority === 'medium',
                            'bg-green-600': task.priority === 'low',
                        }"
                    ></div>

                    <!-- Título com possível ícone de anexo e risco se concluída -->
                    <span class="flex items-center gap-1 font-medium" :class="{ 'text-gray-400 line-through': task.completed }">
                        <span v-if="task.files_count > 0" class="mx-2" title="Tem anexos">
                            <i class="fa-solid fa-paperclip"></i>
                        </span>

                        <!-- Título principal -->
                        {{ task.title }}

                        <!-- Data e hora, se existirem -->
                        <small v-if="task.due_date || (task.start_time && task.end_time)" class="ml-2 text-xs text-gray-500 dark:text-gray-400">
                            <span v-if="task.due_date">
                                {{ new Date(task.due_date).getDate().toString().padStart(2, '0') }}/{{
                                    (new Date(task.due_date).getMonth() + 1).toString().padStart(2, '0')
                                }}
                            </span>
                            <span v-if="task.start_time && task.end_time">
                                &nbsp;{{ task.start_time.slice(0, 5) }} – {{ task.end_time.slice(0, 5) }}
                            </span>
                        </small>
                    </span>

                    <!-- Botão de marcar como concluída -->
                    <button
                        :disabled="isFutureTask(task)"
                        @click.stop="!isFutureTask(task) && $emit('toggle-complete', task.id)"
                        class="disabled:cursor-not-allowed"
                        v-bind:aria-pressed="task.completed ? 'true' : 'false'"
                        v-bind:aria-expanded="isExpanded ? 'true' : 'false'"
                        :aria-label="task.completed ? 'Tarefa completa' : 'Marcar como completa'"
                    >
                        <!-- Ícone de tarefa concluída -->
                        <svg v-if="task.completed" class="h-5 w-5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path
                                d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"
                            />
                        </svg>

                        <!-- Ícone de tarefa por concluir -->
                        <svg v-else class="h-5 w-5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 20 20">
                            <circle cx="10" cy="10" r="9" stroke-width="2" fill="white" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Secção de detalhes expandida -->
        <transition name="accordion">
            <div v-if="isExpanded" :id="'task-details-' + task.id" class="p-6 text-gray-700 dark:text-gray-400">
                <p v-if="task.due_date" class="mb-1"><strong class="mx-3">Data:</strong> {{ task.due_date }}</p>

                <p v-if="task.start_time && task.end_time" class="mb-1">
                    <strong class="mx-3">Hora:</strong> {{ task.start_time }} – {{ task.end_time }}
                </p>

                <p v-if="task.start_time && task.end_time" class="mb-1"><strong class="mx-3">Duração:</strong> {{ computeDuration(task) }}</p>

                <p v-if="task.priority" class="mb-1">
                    <strong class="mx-3">Prioridade:</strong>
                    <span
                        :class="{
                            'text-red-500': task.priority === 'high',
                            'text-yellow-500': task.priority === 'medium',
                            'text-green-600': task.priority === 'low',
                        }"
                    >
                        {{ task.priority === 'high' ? 'Alta' : task.priority === 'medium' ? 'Média' : 'Baixa' }}
                    </span>
                </p>

                <!-- Ações: Ver detalhes, editar ou eliminar -->
                <div class="mt-2 flex items-center space-x-3">
                    <Button variant="outline" class="ml-2">
                        <Link :href="route('tasks.show', task.id)" class="hover:underline"> Detalhes </Link>
                    </Button>

                    <Link :href="route('tasks.edit', task.id)">
                        <Button variant="secondary" class="ml-2" aria-label="Editar tarefa"> Editar </Button>
                    </Link>

                    <Button variant="destructive" @click="$emit('delete-task', task.id)" aria-label="Eliminar tarefa">
                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                    </Button>
                </div>
            </div>
        </transition>
    </div>
</template>
