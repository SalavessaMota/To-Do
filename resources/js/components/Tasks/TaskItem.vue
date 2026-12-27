<script setup lang="ts">
import TagChip from '@/components/Tasks/TagChip.vue';
import { Button } from '@/components/ui/button';
import { TASK_ROW_STATE } from '@/composables/useTaskActions';
import { useUserToday } from '@/composables/useUserToday';
import { formatDate, formatDuration, formatTimeRange } from '@/lib/dates';
import { priorityOf } from '@/lib/priority';
import { recurrenceLabel } from '@/lib/recurrence';
import { reminderLabel } from '@/lib/reminders';
import type { Task } from '@/types/task';
import { Link } from '@inertiajs/vue3';
import { Bell, CalendarCheck, CalendarDays, ChevronDown, Clock, Eye, ListChecks, Paperclip, Pencil, Repeat, Trash2 } from 'lucide-vue-next';
import { computed, inject } from 'vue';

/**
 * Linha de uma tarefa numa lista: visto, título, metadados e um painel de detalhes que abre na própria linha.
 * As ações que mexem em dados (concluir, subtarefas, passar para hoje) vêm de useTaskActions; sem ele, a linha é só de leitura.
 */
const props = withDefaults(
    defineProps<{
        task: Task;
        isExpanded: boolean;
        /** Mostrar a data na linha. Numa lista já agrupada por dia não é preciso. */
        showDate?: boolean;
    }>(),
    { showDate: true },
);

const emit = defineEmits<{
    (e: 'toggle-expand', id: number): void;
    (e: 'toggle-complete', id: number): void;
    (e: 'delete-task', id: number): void;
}>();

const priority = computed(() => priorityOf(props.task.priority));
const timeRange = computed(() => formatTimeRange(props.task.start_time, props.task.end_time));
const recurrence = computed(() => recurrenceLabel(props.task));
const reminder = computed(() => reminderLabel(props.task.remind_minutes_before));

/**
 * Estado "concluída" mostrado: o do clique, enquanto o servidor não responde, ou o da tarefa.
 * Assim o visto muda no instante em que se clica (ver useTaskActions).
 */
const rowState = inject(TASK_ROW_STATE, null);
const completed = computed(() => rowState?.completed.get(props.task.id) ?? props.task.completed);

/**
 * Subtarefas, com o estado do clique enquanto o servidor não responde
 */
const subtasks = computed(() =>
    (props.task.subtasks ?? []).map((subtask) => ({
        ...subtask,
        completed: rowState?.subtasks.get(subtask.id) ?? subtask.completed,
    })),
);
const subtasksDone = computed(() => subtasks.value.filter((subtask) => subtask.completed).length);

// Atrasada: de um dia anterior e por concluir. Só essas podem ser passadas para hoje.
// "Hoje" é lido de cada vez: com a página aberta de um dia para o outro, as linhas acompanham os dados novos
const overdue = computed(() => !completed.value && !!props.task.due_date && props.task.due_date.slice(0, 10) < useUserToday());

function toggleComplete() {
    // O pedido anterior desta tarefa ainda corre: o clique é ignorado, para o visto não ficar ao contrário do servidor
    if (rowState?.toggling.has(props.task.id)) return;

    rowState?.completed.set(props.task.id, !completed.value);
    emit('toggle-complete', props.task.id);
}
</script>

<style scoped>
/* O painel de detalhes abre e fecha em altura: a linha da grelha vai de 0 à altura do conteúdo */
.details {
    display: grid;
    grid-template-rows: 1fr;
}

.details > div {
    min-height: 0;
    overflow: hidden;
}

.accordion-enter-active,
.accordion-leave-active {
    transition:
        grid-template-rows 0.2s ease,
        opacity 0.2s ease;
}

.accordion-enter-from,
.accordion-leave-to {
    grid-template-rows: 0fr;
    opacity: 0;
}
</style>

<template>
    <article
        class="group relative overflow-hidden rounded-lg border border-border bg-card shadow-sm transition-[color,background-color,border-color,transform] duration-150 hover:border-input [@media(hover:hover)]:hover:shadow-md motion-safe:[@media(hover:hover)]:hover:-translate-y-px"
        :class="{ 'bg-muted/40': completed }"
    >
        <!-- A barra à esquerda tem a cor da prioridade; o nome aparece ao passar o rato e, para leitores de ecrã, em texto -->
        <span class="absolute inset-y-0 left-0 w-1.5" :class="[priority.dot, { 'opacity-40': completed }]" :title="`Prioridade ${priority.label}`" />

        <!-- Linha principal -->
        <div class="flex items-start gap-3 py-2.5 pl-4 pr-2">
            <!-- Marcar como concluída: o rótulo é fixo e o estado vem de aria-pressed -->
            <button
                type="button"
                class="mt-0.5 shrink-0 rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                :aria-pressed="completed"
                :aria-label="`Tarefa concluída: ${task.title}`"
                @click.stop="toggleComplete"
            >
                <!-- O ícone novo entra com um pequeno salto quando o estado muda (não ao carregar a página) -->
                <Transition name="motion-pop" mode="out-in">
                    <svg v-if="completed" key="done" class="h-5 w-5 text-primary" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path
                            d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"
                        />
                    </svg>
                    <svg
                        v-else
                        key="todo"
                        class="h-5 w-5 text-muted-foreground transition-colors group-hover:text-primary"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 20 20"
                        aria-hidden="true"
                    >
                        <circle cx="10" cy="10" r="8.5" stroke-width="1.75" fill="none" />
                    </svg>
                </Transition>
            </button>

            <!-- Título e metadados -->
            <div class="min-w-0 flex-1">
                <!-- Um título comprido fica em duas linhas; ao abrir os detalhes mostra-se inteiro -->
                <p
                    class="hyphens-auto break-words text-sm font-medium leading-6"
                    :class="[completed ? 'text-muted-foreground line-through' : 'text-foreground', { 'line-clamp-2': !isExpanded }]"
                >
                    {{ task.title }}
                </p>
                <span class="sr-only">Prioridade {{ priority.label }}</span>

                <!-- Só aparece se houver alguma coisa para mostrar -->
                <div
                    v-if="
                        (showDate && task.due_date) ||
                        timeRange ||
                        recurrence ||
                        reminder ||
                        subtasks.length > 0 ||
                        (task.files_count ?? 0) > 0 ||
                        (task.tags && task.tags.length)
                    "
                    class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                >
                    <span
                        v-if="showDate && task.due_date"
                        class="inline-flex items-center gap-1 whitespace-nowrap"
                        :class="{ 'font-medium text-danger': overdue }"
                    >
                        <CalendarDays class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ formatDate(task.due_date, 'short') }}
                        <span v-if="overdue" class="sr-only">(atrasada)</span>
                    </span>

                    <span v-if="timeRange" class="inline-flex items-center gap-1 whitespace-nowrap">
                        <Clock class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ timeRange }}
                    </span>

                    <span v-if="recurrence" class="inline-flex items-center" :title="`Repete: ${recurrence}`">
                        <Repeat class="h-3.5 w-3.5" aria-hidden="true" />
                        <span class="sr-only">Repete: {{ recurrence }}</span>
                    </span>

                    <span v-if="reminder" class="inline-flex items-center" :title="`Lembrete: ${reminder}`">
                        <Bell class="h-3.5 w-3.5" aria-hidden="true" />
                        <span class="sr-only">Lembrete: {{ reminder }}</span>
                    </span>

                    <span v-if="subtasks.length > 0" class="inline-flex items-center gap-1 whitespace-nowrap">
                        <ListChecks class="h-3.5 w-3.5" aria-hidden="true" />
                        <span aria-hidden="true">{{ subtasksDone }}/{{ subtasks.length }}</span>
                        <span class="sr-only">{{ subtasksDone }} de {{ subtasks.length }} subtarefas concluídas</span>
                    </span>

                    <span v-if="(task.files_count ?? 0) > 0" class="inline-flex items-center" title="Tem anexos">
                        <Paperclip class="h-3.5 w-3.5" aria-hidden="true" />
                        <span class="sr-only">Tem anexos</span>
                    </span>

                    <span v-if="task.tags && task.tags.length" class="flex min-w-0 flex-wrap gap-1">
                        <span class="sr-only">Etiquetas:</span>
                        <TagChip v-for="tag in task.tags" :key="tag.id" :tag="tag" />
                    </span>
                </div>
            </div>

            <!-- Abrir e fechar os detalhes -->
            <button
                type="button"
                class="shrink-0 rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :aria-expanded="isExpanded"
                :aria-controls="'task-details-' + task.id"
                :aria-label="`Detalhes da tarefa ${task.title}`"
                @click="$emit('toggle-expand', task.id)"
            >
                <ChevronDown class="h-4 w-4 transition-transform duration-200" :class="{ 'rotate-180': isExpanded }" aria-hidden="true" />
            </button>
        </div>

        <!-- Detalhes -->
        <Transition name="accordion">
            <div v-if="isExpanded" :id="'task-details-' + task.id" class="details">
                <div>
                    <div class="space-y-3 border-t border-border py-3 pl-4 pr-3 text-sm">
                        <p v-if="task.notes" class="whitespace-pre-line break-words text-muted-foreground">{{ task.notes }}</p>

                        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                            <template v-if="task.due_date">
                                <dt class="text-muted-foreground">Data</dt>
                                <dd>{{ formatDate(task.due_date, 'long') }}</dd>
                            </template>
                            <template v-if="timeRange">
                                <dt class="text-muted-foreground">Hora</dt>
                                <dd>
                                    {{ timeRange }}
                                    <span v-if="formatDuration(task.start_time, task.end_time)" class="text-muted-foreground">
                                        ({{ formatDuration(task.start_time, task.end_time) }})
                                    </span>
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">Prioridade</dt>
                            <dd :class="priority.text">{{ priority.label }}</dd>
                            <template v-if="recurrence">
                                <dt class="text-muted-foreground">Repete</dt>
                                <dd>{{ recurrence }}</dd>
                            </template>
                            <template v-if="reminder">
                                <dt class="text-muted-foreground">Lembrete</dt>
                                <dd>{{ reminder }}</dd>
                            </template>
                        </dl>

                        <!-- Subtarefas: podem ser concluídas aqui mesmo (só nas listas com ações; noutros sítios ficam só de leitura) -->
                        <fieldset v-if="subtasks.length > 0" :disabled="!rowState">
                            <legend class="mb-1.5 text-xs font-medium uppercase tracking-wide text-muted-foreground">Subtarefas</legend>
                            <ul class="space-y-1.5">
                                <li v-for="subtask in subtasks" :key="subtask.id">
                                    <label class="flex cursor-pointer items-start gap-2">
                                        <!-- Enquanto o pedido anterior corre, o clique é anulado: uma caixa nativa mudava sozinha e ficava ao contrário do servidor -->
                                        <input
                                            type="checkbox"
                                            class="mt-0.5 h-4 w-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            :checked="subtask.completed"
                                            @click="rowState?.togglingSubtasks.has(subtask.id) && $event.preventDefault()"
                                            @change="rowState?.toggleSubtask(task.id, subtask.id, !subtask.completed)"
                                        />
                                        <span class="min-w-0 break-words" :class="{ 'text-muted-foreground line-through': subtask.completed }">{{
                                            subtask.title
                                        }}</span>
                                    </label>
                                </li>
                            </ul>
                        </fieldset>

                        <!-- Ações -->
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <!-- prefetch: a página começa a ser pedida ao passar o rato, para abrir mais depressa -->
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="route('tasks.show', task.id)" prefetch>
                                    <Eye aria-hidden="true" />
                                    Detalhes
                                </Link>
                            </Button>

                            <Button variant="outline" size="sm" as-child>
                                <Link :href="route('tasks.edit', task.id)" prefetch>
                                    <Pencil aria-hidden="true" />
                                    Editar
                                </Link>
                            </Button>

                            <!-- Só nas tarefas atrasadas, e só nas listas com ações -->
                            <Button
                                v-if="overdue && rowState"
                                variant="outline"
                                size="sm"
                                :aria-label="`Passar para hoje a tarefa ${task.title}`"
                                @click="rowState.moveToToday(task.id)"
                            >
                                <CalendarCheck aria-hidden="true" />
                                Passar para hoje
                            </Button>

                            <Button
                                variant="ghost"
                                size="sm"
                                class="ml-auto text-danger hover:bg-danger/10 hover:text-danger"
                                :aria-label="`Eliminar a tarefa ${task.title}`"
                                @click="$emit('delete-task', task.id)"
                            >
                                <Trash2 aria-hidden="true" />
                                Eliminar
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </article>
</template>
