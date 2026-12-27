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
import { CalendarCheck, ChevronDown, ListChecks, Paperclip, Repeat, Trash2 } from 'lucide-vue-next';
import { computed, inject } from 'vue';

/**
 * Props recebidas:
 * - task: a tarefa a exibir
 * - isExpanded: estado de expansão do painel de detalhes
 */
const props = defineProps<{
    task: Task;
    isExpanded: boolean;
}>();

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
/* Animações para a transição do conteúdo expandido */
.accordion-enter-active,
.accordion-leave-active {
    transition: all 0.2s ease;
    /* O conteúdo não sai por cima das linhas seguintes enquanto abre ou fecha */
    overflow: hidden;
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
            <!-- min-w-0 e shrink-0: em painéis estreitos o título muda de linha e os botões nunca ficam cortados -->
            <div class="ml-10 flex min-w-0 items-center space-x-2">
                <!-- Botão para expandir/recolher -->
                <button
                    type="button"
                    @click="$emit('toggle-expand', task.id)"
                    class="shrink-0 cursor-pointer rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :aria-expanded="isExpanded"
                    :aria-controls="'task-details-' + task.id"
                    :aria-label="`Detalhes da tarefa ${task.title}`"
                >
                    <ChevronDown
                        class="h-5 w-5 text-gray-400 transition-transform duration-200"
                        :class="{ 'rotate-180': isExpanded }"
                        aria-hidden="true"
                    />
                </button>

                <!-- Informação resumida da tarefa -->
                <div class="flex min-w-0 items-center space-x-2">
                    <!-- Indicador de prioridade (a cor não é a única pista: há texto para leitores de ecrã) -->
                    <div class="h-3 w-3 shrink-0 rounded-sm" :class="priority.dot" :title="`Prioridade ${priority.label}`">
                        <span class="sr-only">Prioridade {{ priority.label }}</span>
                    </div>

                    <!-- Título com possível ícone de anexo e risco se concluída -->
                    <!-- Em painéis estreitos o título muda de linha (com hifenização) e a data/hora passa para baixo,
                         em vez de empurrarem os botões para fora. Quando tudo cabe, fica numa só linha como sempre. -->
                    <!-- O risco vai no título e na data, não no conjunto: assim não atravessa as etiquetas -->
                    <span class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-0.5 font-medium" :class="{ 'text-gray-400': completed }">
                        <span class="flex min-w-0 items-start gap-1">
                            <!-- O clipe acompanha a primeira linha do título -->
                            <span v-if="(task.files_count ?? 0) > 0" class="mx-2 mt-1 shrink-0" title="Tem anexos">
                                <Paperclip class="h-4 w-4" aria-hidden="true" />
                                <span class="sr-only">Tem anexos</span>
                            </span>

                            <!-- Título principal -->
                            <span class="min-w-0 hyphens-auto break-words" :class="{ 'line-through': completed }">{{ task.title }}</span>
                        </span>

                        <!-- Data e hora, se existirem; cada uma fica inteira, mas podem separar-se em duas linhas -->
                        <small
                            v-if="task.due_date || timeRange"
                            class="flex flex-wrap gap-x-1 text-xs text-gray-500 dark:text-gray-400"
                            :class="{ 'line-through decoration-gray-400': completed }"
                        >
                            <span v-if="task.due_date" class="whitespace-nowrap">{{ formatDate(task.due_date, 'short') }}</span>
                            <span v-if="timeRange" class="whitespace-nowrap">{{ timeRange }}</span>
                        </small>

                        <!-- Tarefa que se repete -->
                        <span v-if="recurrence" class="shrink-0 text-gray-500 dark:text-gray-400" :title="`Repete: ${recurrence}`">
                            <Repeat class="h-3.5 w-3.5" aria-hidden="true" />
                            <span class="sr-only">Repete: {{ recurrence }}</span>
                        </span>

                        <!-- Etiquetas, se a tarefa as tiver -->
                        <span v-if="task.tags && task.tags.length" class="flex min-w-0 flex-wrap gap-1">
                            <span class="sr-only">Etiquetas:</span>
                            <TagChip v-for="tag in task.tags" :key="tag.id" :tag="tag" />
                        </span>

                        <!-- Subtarefas concluídas / total -->
                        <small v-if="subtasks.length > 0" class="flex items-center gap-1 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                            <ListChecks class="h-3.5 w-3.5" aria-hidden="true" />
                            <span aria-hidden="true">{{ subtasksDone }}/{{ subtasks.length }}</span>
                            <span class="sr-only">{{ subtasksDone }} de {{ subtasks.length }} subtarefas concluídas</span>
                        </small>
                    </span>

                    <!-- Botão de marcar como concluída: o rótulo é fixo e o estado vem de aria-pressed -->
                    <button
                        type="button"
                        @click.stop="toggleComplete"
                        class="shrink-0 rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :aria-pressed="completed"
                        :aria-label="`Tarefa concluída: ${task.title}`"
                    >
                        <!-- O ícone novo entra com um pequeno salto quando o estado muda (não ao carregar a página) -->
                        <Transition name="motion-pop" mode="out-in">
                            <!-- Ícone de tarefa concluída -->
                            <svg
                                v-if="completed"
                                key="done"
                                class="h-5 w-5 text-green-500"
                                fill="currentColor"
                                viewBox="0 0 20 20"
                                aria-hidden="true"
                            >
                                <path
                                    d="M10 .5a9.5 9.5 0 1 0 9.5 9.5A9.51 9.51 0 0 0 10 .5Zm3.707 8.207-4 4a1 1 0 0 1-1.414 0l-2-2a1 1 0 0 1 1.414-1.414L9 10.586l3.293-3.293a1 1 0 0 1 1.414 1.414Z"
                                />
                            </svg>

                            <!-- Ícone de tarefa por concluir -->
                            <svg
                                v-else
                                key="todo"
                                class="h-5 w-5 text-gray-500 dark:text-gray-400"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 20 20"
                                aria-hidden="true"
                            >
                                <!-- Sem preenchimento: no modo escuro um disco branco parecia uma tarefa selecionada -->
                                <circle cx="10" cy="10" r="9" stroke-width="2" fill="none" />
                            </svg>
                        </Transition>
                    </button>
                </div>
            </div>
        </div>

        <!-- Secção de detalhes expandida -->
        <transition name="accordion">
            <div v-if="isExpanded" :id="'task-details-' + task.id" class="p-6 text-gray-700 dark:text-gray-400">
                <p v-if="task.due_date" class="mb-1"><strong class="mx-3">Data:</strong> {{ formatDate(task.due_date, 'long') }}</p>

                <p v-if="timeRange" class="mb-1"><strong class="mx-3">Hora:</strong> {{ timeRange }}</p>

                <p v-if="timeRange" class="mb-1"><strong class="mx-3">Duração:</strong> {{ formatDuration(task.start_time, task.end_time) }}</p>

                <p class="mb-1">
                    <strong class="mx-3">Prioridade:</strong>
                    <span :class="priority.text">{{ priority.label }}</span>
                </p>

                <p v-if="recurrence" class="mb-1"><strong class="mx-3">Repete:</strong> {{ recurrence }}</p>

                <p v-if="reminder" class="mb-1"><strong class="mx-3">Lembrete:</strong> {{ reminder }}</p>

                <!-- Subtarefas: podem ser concluídas aqui mesmo (só nas listas com ações; noutros sítios ficam só de leitura) -->
                <fieldset v-if="subtasks.length > 0" class="mx-3 mb-2 mt-3" :disabled="!rowState">
                    <legend class="mb-1 font-bold">Subtarefas</legend>
                    <ul class="space-y-1">
                        <li v-for="subtask in subtasks" :key="subtask.id">
                            <label class="flex cursor-pointer items-start gap-2">
                                <!-- Enquanto o pedido anterior corre, o clique é anulado: uma caixa nativa mudava sozinha e ficava ao contrário do servidor -->
                                <input
                                    type="checkbox"
                                    class="mt-1 h-4 w-4 shrink-0 rounded border-gray-400 accent-green-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring dark:[color-scheme:dark]"
                                    :checked="subtask.completed"
                                    @click="rowState?.togglingSubtasks.has(subtask.id) && $event.preventDefault()"
                                    @change="rowState?.toggleSubtask(task.id, subtask.id, !subtask.completed)"
                                />
                                <span class="min-w-0 break-words" :class="{ 'text-gray-400 line-through': subtask.completed }">{{
                                    subtask.title
                                }}</span>
                            </label>
                        </li>
                    </ul>
                </fieldset>

                <!-- Ações: Ver detalhes, editar ou eliminar -->
                <!-- Mesmo espaçamento de antes (8 + 20 + 12 px); flex-wrap deixa os botões mudar de linha em painéis estreitos -->
                <div class="ml-2 mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
                    <!-- prefetch: a página começa a ser pedida ao passar o rato, para abrir mais depressa -->
                    <Button variant="outline" as-child>
                        <Link :href="route('tasks.show', task.id)" prefetch>Detalhes</Link>
                    </Button>

                    <Button variant="secondary" class="ml-2" as-child>
                        <Link :href="route('tasks.edit', task.id)" prefetch>Editar</Link>
                    </Button>

                    <!-- Só nas tarefas atrasadas, e só nas listas com ações -->
                    <Button
                        v-if="overdue && rowState"
                        variant="outline"
                        :aria-label="`Passar para hoje a tarefa ${task.title}`"
                        @click="rowState.moveToToday(task.id)"
                    >
                        <CalendarCheck class="h-4 w-4" aria-hidden="true" />
                        Passar para hoje
                    </Button>

                    <Button variant="destructive" @click="$emit('delete-task', task.id)" :aria-label="`Eliminar a tarefa ${task.title}`">
                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </transition>
    </div>
</template>
