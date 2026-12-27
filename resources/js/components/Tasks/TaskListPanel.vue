<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import { TASK_ROW_STATE } from '@/composables/useTaskActions';
import type { Task } from '@/types/task';
import { CircleCheck } from 'lucide-vue-next';
import { type Component, computed, inject, ref } from 'vue';
import TaskItem from './TaskItem.vue';

/**
 * Props recebidas:
 * - title: título da secção
 * - tasks: lista de tarefas
 * - isToday: se a secção representa tarefas do dia atual
 * - emptyMessage: texto a mostrar quando não há tarefas
 */
const props = withDefaults(
    defineProps<{
        title: string;
        tasks: Task[];
        isToday?: boolean;
        emptyMessage?: string;
        /** Ícone do estado vazio */
        emptyIcon?: Component;
        /** Mostrar a data em cada linha (numa lista agrupada por dia não é preciso) */
        showDate?: boolean;
        /** Desenhar o painel como cartão (início) ou como secção simples (lista por dias) */
        card?: boolean;
        /** Altura máxima da lista, com scroll próprio; sem ela, a lista cresce com o conteúdo */
        scroll?: boolean;
    }>(),
    { showDate: true, card: false, scroll: false },
);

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
    <section
        :class="card ? 'flex h-full flex-col rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5' : 'flex flex-col'"
        :aria-label="title"
    >
        <!-- Cabeçalho: título, número de tarefas e ações do painel -->
        <div class="mb-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <h2 class="flex min-w-0 items-center gap-2 text-sm font-semibold" :class="isToday ? 'text-primary' : 'text-foreground'">
                <span class="truncate">{{ title }}</span>
                <span
                    v-if="!hasNoTasks"
                    class="rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
                    :class="isToday ? 'bg-accent text-accent-foreground' : 'bg-muted text-muted-foreground'"
                >
                    {{ sortedTasks.length }}
                    <span class="sr-only">{{ sortedTasks.length === 1 ? 'tarefa' : 'tarefas' }}</span>
                </span>
            </h2>

            <!-- Ações do painel (por exemplo, passar todas as atrasadas para hoje); só com tarefas na lista -->
            <div v-if="$slots.actions && !hasNoTasks" class="flex shrink-0">
                <slot name="actions" />
            </div>
        </div>

        <!-- relative: os textos só para leitores de ecrã (sr-only) ficam presos a esta caixa e não esticam a página.
             -m-1 p-1: folga para o anel de foco e a sombra das linhas não serem cortados pelo scroll. -->
        <div class="relative -m-1 p-1" :class="scroll ? 'sm:max-h-[26rem] sm:overflow-y-auto' : ''">
            <!-- As linhas entram, saem e mudam de posição com animação (regras "task-list" em app.css).
                 Sem "appear": ao abrir a página a lista aparece já no sítio, sem animação. -->
            <TransitionGroup name="task-list" tag="div" class="task-list relative">
                <TaskItem
                    v-for="task in sortedTasks"
                    :key="task.id"
                    :task="task"
                    :show-date="showDate"
                    :is-expanded="expandedTask === task.id"
                    @toggle-expand="toggle"
                    @toggle-complete="(id) => emit('toggle', id)"
                    @delete-task="(id) => emit('delete', id)"
                />
            </TransitionGroup>
        </div>

        <!-- Sem tarefas -->
        <EmptyState v-if="hasNoTasks" :icon="emptyIcon ?? CircleCheck" :title="emptyMessage ?? `Não tem ${title.toLowerCase()}.`" compact />
    </section>
</template>
