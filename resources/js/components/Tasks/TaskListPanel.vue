<script setup lang="ts">
import { TASK_ROW_STATE } from '@/composables/useTaskActions';
import type { Task } from '@/types/task';
import { computed, inject, ref } from 'vue';
import TaskItem from './TaskItem.vue';

/**
 * Props recebidas:
 * - title: título da secção
 * - tasks: lista de tarefas
 * - isToday: se a secção representa tarefas do dia atual
 * - emptyMessage: texto a mostrar quando não há tarefas
 */
const props = defineProps<{
    title: string;
    tasks: Task[];
    isToday?: boolean;
    emptyMessage?: string;
}>();

// As tarefas a ser eliminadas saem logo da lista, sem esperar pelo servidor (ver useTaskActions)
const deleting = inject(TASK_ROW_STATE, null)?.deleting;

/**
 * Ordena as tarefas por data e hora
 */
const sortedTasks = computed(() => {
    return props.tasks
        .filter((task) => !deleting?.has(task.id))
        .sort((a, b) => {
            // Se não tiver due_date, fica no fim
            if (!a.due_date) return 1;
            if (!b.due_date) return -1;

            // Compara datas
            const dateComparison = a.due_date.localeCompare(b.due_date);
            if (dateComparison !== 0) return dateComparison;

            // Se datas iguais, compara horas (ou deixa igual se não houver hora)
            if (a.start_time && b.start_time) {
                return a.start_time.localeCompare(b.start_time);
            }

            return 0;
        });
});

const hasNoTasks = computed(() => sortedTasks.value.length === 0);

/**
 * Eventos emitidos:
 * - toggle: alternar estado de conclusão da tarefa
 * - delete: eliminar tarefa
 */
const emit = defineEmits<{
    (e: 'toggle', id: number): void;
    (e: 'delete', id: number): void;
}>();

/**
 * Armazena o ID da tarefa atualmente expandida
 */
const expandedTask = ref<number | null>(null);

function toggle(id: number) {
    expandedTask.value = expandedTask.value === id ? null : id;
}
</script>

<template>
    <div class="mx-auto w-full p-6">
        <!-- Título da secção -->
        <h2
            class="mb-4 mt-10 rounded py-2 text-center text-xl font-semibold"
            :class="isToday ? 'bg-gray-200 text-black dark:bg-gray-700 dark:text-white' : ''"
        >
            {{ isToday ? 'HOJE' : title }}
        </h2>

        <!-- Ações do painel (por exemplo, passar todas as atrasadas para hoje); só com tarefas na lista -->
        <div v-if="$slots.actions && !hasNoTasks" class="mb-3 flex justify-end pr-2">
            <slot name="actions" />
        </div>

        <!-- Lista de tarefas com scroll. É uma div simples: o ScrollArea não limitava a largura
             do conteúdo, por isso as linhas compridas saíam do painel e ficavam cortadas. -->
        <!-- relative: os textos só para leitores de ecrã (sr-only) ficam presos a esta caixa e não esticam a página -->
        <div class="relative max-h-[625px] overflow-y-auto dark:[color-scheme:dark]">
            <!-- As linhas entram, saem e mudam de posição com animação (regras "task-list" em app.css).
                 Sem "appear": ao abrir a página a lista aparece já no sítio, sem animação. -->
            <TransitionGroup name="task-list" tag="div" class="task-list relative pr-2">
                <TaskItem
                    v-for="task in sortedTasks"
                    :key="task.id"
                    :task="task"
                    :is-expanded="expandedTask === task.id"
                    @toggle-expand="toggle"
                    @toggle-complete="(id) => emit('toggle', id)"
                    @delete-task="(id) => emit('delete', id)"
                />
            </TransitionGroup>
        </div>

        <!-- Mensagem quando não há tarefas -->
        <div v-if="hasNoTasks" class="mt-4 text-center text-gray-500">
            {{ emptyMessage ?? `Não tem ${title.toLowerCase()}.` }}
        </div>
    </div>
</template>
