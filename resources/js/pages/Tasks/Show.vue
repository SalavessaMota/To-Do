<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import TagChip from '@/components/Tasks/TagChip.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatTimeRange } from '@/lib/dates';
import { priorityOf } from '@/lib/priority';
import { recurrenceLabel } from '@/lib/recurrence';
import { reminderLabel } from '@/lib/reminders';
import type { BreadcrumbItem } from '@/types';
import type { Task } from '@/types/task';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Check, Circle, CircleCheck, Paperclip, Pencil } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    task: Task;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tarefa', href: route('tasks.show', props.task.id) }];

const priority = computed(() => priorityOf(props.task.priority));
const timeRange = computed(() => formatTimeRange(props.task.start_time, props.task.end_time));
const recurrence = computed(() => recurrenceLabel(props.task));
const reminder = computed(() => reminderLabel(props.task.remind_minutes_before));
</script>

<template>
    <Head title="Detalhes da Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6">
            <PageHeader :title="task.title">
                <template #description>
                    <span class="inline-flex flex-wrap items-center gap-x-3 gap-y-1">
                        <!-- Estado e prioridade, com texto além da cor -->
                        <span
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="task.completed ? 'bg-accent text-accent-foreground' : 'bg-muted text-muted-foreground'"
                        >
                            <CircleCheck v-if="task.completed" class="h-3.5 w-3.5" aria-hidden="true" />
                            <Circle v-else class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ task.completed ? 'Concluída' : 'Pendente' }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium" :class="priority.text">
                            <span class="h-2 w-2 rounded-full" :class="priority.dot" aria-hidden="true" />
                            Prioridade {{ priority.label }}
                        </span>
                    </span>
                </template>
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="route('tasks.index')">
                            <ArrowLeft aria-hidden="true" />
                            Ir para as tarefas
                        </Link>
                    </Button>
                    <Button as-child>
                        <Link :href="route('tasks.edit', task.id)">
                            <Pencil aria-hidden="true" />
                            Editar
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start">
                <!-- Conteúdo da tarefa -->
                <div class="flex min-w-0 flex-col gap-5">
                    <section class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5" aria-labelledby="notes-title">
                        <h2 id="notes-title" class="mb-2 text-sm font-semibold">Notas</h2>
                        <p v-if="task.notes" class="whitespace-pre-line break-words text-sm">{{ task.notes }}</p>
                        <p v-else class="text-sm text-muted-foreground">Sem notas.</p>
                    </section>

                    <!-- Subtarefas (só de leitura; concluem-se nas listas ou ao editar) -->
                    <section
                        v-if="task.subtasks && task.subtasks.length"
                        class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5"
                        aria-labelledby="subtasks-title"
                    >
                        <h2 id="subtasks-title" class="mb-3 text-sm font-semibold">Subtarefas</h2>
                        <ul class="space-y-2 text-sm">
                            <li v-for="subtask in task.subtasks" :key="subtask.id" class="flex items-start gap-2">
                                <Check v-if="subtask.completed" class="mt-0.5 h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
                                <Circle v-else class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="min-w-0 break-words" :class="{ 'text-muted-foreground line-through': subtask.completed }">{{
                                    subtask.title
                                }}</span>
                                <span class="sr-only">{{ subtask.completed ? '(concluída)' : '(por concluir)' }}</span>
                            </li>
                        </ul>
                    </section>

                    <!-- Lista de anexos -->
                    <section
                        v-if="task.files && task.files.length"
                        class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5"
                        aria-labelledby="files-title"
                    >
                        <h2 id="files-title" class="mb-3 text-sm font-semibold">Anexos</h2>
                        <ul class="space-y-2">
                            <li v-for="file in task.files" :key="file.id">
                                <a
                                    :href="route('tasks.files.download', file.id)"
                                    class="flex items-center gap-2 rounded-lg border border-border bg-background px-3 py-2 text-sm font-medium text-primary transition-colors hover:bg-accent"
                                >
                                    <Paperclip class="h-4 w-4 shrink-0" aria-hidden="true" />
                                    <span class="min-w-0 truncate">{{ file.filename }}</span>
                                </a>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Dados da tarefa -->
                <section class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5" aria-labelledby="details-title">
                    <h2 id="details-title" class="mb-3 text-sm font-semibold">Detalhes</h2>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2.5 text-sm">
                        <dt class="text-muted-foreground">Data para Realização</dt>
                        <dd>{{ task.due_date ? formatDate(task.due_date, 'long') : 'Sem data' }}</dd>

                        <template v-if="timeRange">
                            <dt class="text-muted-foreground">Horário</dt>
                            <dd>{{ timeRange }}</dd>
                        </template>

                        <template v-if="recurrence">
                            <dt class="text-muted-foreground">Repete</dt>
                            <dd>{{ recurrence }}</dd>
                        </template>

                        <template v-if="reminder">
                            <dt class="text-muted-foreground">Lembrete</dt>
                            <dd>{{ reminder }}</dd>
                        </template>

                        <dt class="text-muted-foreground">Prioridade</dt>
                        <dd :class="priority.text">{{ priority.label }}</dd>

                        <dt class="text-muted-foreground">Estado</dt>
                        <dd>{{ task.completed ? 'Concluída' : 'Pendente' }}</dd>

                        <template v-if="task.tags && task.tags.length">
                            <dt class="text-muted-foreground">Etiquetas</dt>
                            <dd class="flex flex-wrap gap-1">
                                <TagChip v-for="tag in task.tags" :key="tag.id" :tag="tag" />
                            </dd>
                        </template>
                    </dl>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
