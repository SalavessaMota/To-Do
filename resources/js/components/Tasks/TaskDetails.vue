<script setup lang="ts">
/**
 * Importação de funcionalidades do Vue e componentes externos
 */
import { defineProps } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

/**
 * Interface para os ficheiros associados à tarefa
 */
interface TaskFile {
    id: number;
    filename: string;
    path: string;
}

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
    files?: TaskFile[];
}

/**
 * Recebe a tarefa como propriedade
 */
const props = defineProps<{ task: Task }>();
</script>

<template>
    <div class="mx-auto max-w-2xl space-y-6 p-6">
        <!-- Cartão principal da tarefa com cor de acordo com a prioridade -->
        <div
            class="space-y-4 rounded-lg border bg-white p-6 shadow-lg dark:bg-zinc-800"
            :class="{
                'border-red-600 shadow-red-600': task.priority === 'high',
                'border-yellow-600 shadow-yellow-600': task.priority === 'medium',
                'border-green-500 shadow-green-500': task.priority === 'low',
            }"
        >
            <!-- Título da tarefa -->
            <p class="text-xl font-semibold">
                <strong class="mr-2">Título:</strong> {{ task.title }}
            </p>

            <!-- Notas opcionais -->
            <p v-if="task.notes" class="text-gray-700 dark:text-gray-300">
                <strong>Notas:</strong> {{ task.notes }}
            </p>

            <!-- Data da tarefa -->
            <p v-if="task.due_date" class="text-gray-700 dark:text-gray-300">
                <strong>Data:</strong> {{ task.due_date }}
            </p>

            <!-- Horário, caso ambos estejam definidos -->
            <p v-if="task.start_time && task.end_time" class="text-gray-700 dark:text-gray-300">
                <strong class="mr-2">Horário:</strong> {{ task.start_time }} – {{ task.end_time }}
            </p>

            <!-- Prioridade com cores distintas -->
            <p v-if="task.priority" class="text-gray-700 dark:text-gray-300">
                <strong class="mr-2">Prioridade:</strong>
                <span
                    :class="{
                        'text-red-500': task.priority === 'high',
                        'text-amber-300': task.priority === 'medium',
                        'text-green-500': task.priority === 'low',
                    }"
                >
                    {{ task.priority === 'high' ? 'Alta' : task.priority === 'medium' ? 'Média' : 'Baixa' }}
                </span>
            </p>

            <!-- Estado de conclusão -->
            <p class="text-gray-700 dark:text-gray-300">
                <strong class="mr-2">Status:</strong>
                <span :class="task.completed ? 'text-green-500' : 'text-gray-500'">
                    {{ task.completed ? 'Concluída' : 'Pendente' }}
                </span>
            </p>

            <!-- Lista de ficheiros anexados -->
            <div v-if="task.files && task.files.length" class="mt-4">
                <h3 class="text-lg font-semibold mb-2">Anexos:</h3>
                <ul class="space-y-2">
                    <li
                        v-for="file in task.files"
                        :key="file.id"
                        class="flex items-center justify-between bg-gray-100 dark:bg-zinc-700 p-2 rounded"
                    >
                        <a
                            :href="`/storage/${file.path}`"
                            class="text-blue-600 dark:text-blue-300 hover:underline"
                            target="_blank"
                            download
                        >
                            {{ file.filename }}
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Botão de edição da tarefa -->
        <div class="flex justify-center space-x-4">
            <Button>
                <Link :href="route('tasks.edit', task.id)" class="btn-primary">Editar</Link>
            </Button>
        </div>
    </div>
</template>
