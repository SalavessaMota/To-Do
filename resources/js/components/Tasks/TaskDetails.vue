<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { formatDate, formatTimeRange } from '@/lib/dates';
import { priorityOf } from '@/lib/priority';
import type { Task } from '@/types/task';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Cartão com os detalhes de uma tarefa (usado no diálogo do calendário)
 */
const props = defineProps<{
    task: Task;
}>();

const priority = computed(() => priorityOf(props.task.priority));
const timeRange = computed(() => formatTimeRange(props.task.start_time, props.task.end_time));
</script>

<template>
    <div class="mx-auto max-w-2xl space-y-6 p-6">
        <!-- Cartão principal da tarefa com cor de acordo com a prioridade -->
        <div class="space-y-4 rounded-lg border bg-white p-6 shadow-lg dark:bg-zinc-800" :class="priority.card">
            <!-- Título da tarefa -->
            <p class="text-xl font-semibold"><strong class="mr-2">Título:</strong> {{ task.title }}</p>

            <!-- Notas opcionais -->
            <p v-if="task.notes" class="whitespace-pre-line text-gray-700 dark:text-gray-300"><strong>Notas:</strong> {{ task.notes }}</p>

            <!-- Data da tarefa -->
            <p v-if="task.due_date" class="text-gray-700 dark:text-gray-300"><strong>Data:</strong> {{ formatDate(task.due_date, 'long') }}</p>

            <!-- Horário, caso ambos estejam definidos -->
            <p v-if="timeRange" class="text-gray-700 dark:text-gray-300"><strong class="mr-2">Horário:</strong> {{ timeRange }}</p>

            <!-- Prioridade com cores distintas -->
            <p class="text-gray-700 dark:text-gray-300">
                <strong class="mr-2">Prioridade:</strong>
                <span :class="priority.text">{{ priority.label }}</span>
            </p>

            <!-- Estado de conclusão -->
            <p class="text-gray-700 dark:text-gray-300">
                <strong class="mr-2">Estado:</strong>
                <span :class="task.completed ? 'text-green-500' : 'text-gray-500'">
                    {{ task.completed ? 'Concluída' : 'Pendente' }}
                </span>
            </p>

            <!-- Lista de ficheiros anexados -->
            <div v-if="task.files && task.files.length" class="mt-4">
                <h3 class="mb-2 text-lg font-semibold">Anexos:</h3>
                <ul class="space-y-2">
                    <li v-for="file in task.files" :key="file.id" class="flex items-center justify-between rounded bg-gray-100 p-2 dark:bg-zinc-700">
                        <a :href="route('tasks.files.download', file.id)" class="text-blue-600 hover:underline dark:text-blue-300">
                            {{ file.filename }}
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Botão de edição da tarefa -->
        <div class="flex justify-center space-x-4">
            <Button as-child>
                <Link :href="route('tasks.edit', task.id)">Editar</Link>
            </Button>
        </div>
    </div>
</template>
