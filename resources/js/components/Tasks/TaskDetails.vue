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
    <div class="space-y-4">
        <div class="space-y-2 rounded-lg border border-border bg-background p-4 text-sm">
            <p class="break-words text-base font-semibold">{{ task.title }}</p>

            <p v-if="task.notes" class="whitespace-pre-line break-words text-muted-foreground"><strong>Notas:</strong> {{ task.notes }}</p>

            <p v-if="task.due_date" class="text-muted-foreground"><strong>Data:</strong> {{ formatDate(task.due_date, 'long') }}</p>

            <!-- Só com as duas horas definidas -->
            <p v-if="timeRange" class="text-muted-foreground"><strong class="mr-2">Horário:</strong> {{ timeRange }}</p>

            <p class="text-muted-foreground">
                <strong class="mr-2">Prioridade:</strong>
                <span :class="priority.text">{{ priority.label }}</span>
            </p>

            <p class="text-muted-foreground">
                <strong class="mr-2">Estado:</strong>
                <span :class="task.completed ? 'text-success' : 'text-muted-foreground'">
                    {{ task.completed ? 'Concluída' : 'Pendente' }}
                </span>
            </p>

            <div v-if="task.files && task.files.length" class="mt-4">
                <h3 class="mb-2 text-sm font-semibold">Anexos</h3>
                <ul class="space-y-2">
                    <li v-for="file in task.files" :key="file.id" class="flex items-center justify-between rounded-lg border border-border px-3 py-2">
                        <a :href="route('tasks.files.download', file.id)" class="min-w-0 truncate font-medium text-primary hover:underline">
                            {{ file.filename }}
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="flex justify-end">
            <Button as-child>
                <Link :href="route('tasks.edit', task.id)">Editar</Link>
            </Button>
        </div>
    </div>
</template>
