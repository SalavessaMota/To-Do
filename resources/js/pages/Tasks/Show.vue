<script setup lang="ts">
import TagChip from '@/components/Tasks/TagChip.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatTimeRange } from '@/lib/dates';
import { priorityOf } from '@/lib/priority';
import type { BreadcrumbItem } from '@/types';
import type { Task } from '@/types/task';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    task: Task;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Detalhes da Tarefa', href: route('tasks.show', props.task.id) }];

const priority = computed(() => priorityOf(props.task.priority));
const timeRange = computed(() => formatTimeRange(props.task.start_time, props.task.end_time));
</script>

<template>
    <Head title="Detalhes da Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full p-6 md:w-2/3 xl:w-1/2">
            <h1 class="mb-4 text-center text-3xl font-bold">Detalhes da Tarefa</h1>

            <!-- Cartão com os detalhes da tarefa -->
            <div class="rounded border border-gray-200 p-6 shadow">
                <p class="text-center text-xl font-semibold"><strong class="mr-2">Título:</strong> {{ task.title }}</p>

                <p v-if="task.notes" class="mt-2 whitespace-pre-line text-black dark:text-white">
                    <strong class="mr-2 text-gray-500">Notas:</strong> {{ task.notes }}
                </p>

                <p v-if="task.due_date" class="mt-2 text-gray-500">
                    <strong class="mr-2">Data para Realização:</strong> {{ formatDate(task.due_date, 'long') }}
                </p>

                <p v-if="timeRange" class="mt-2 text-gray-500"><strong class="mr-2">Horário:</strong> {{ timeRange }}</p>

                <p class="mt-2 text-gray-500">
                    <strong class="mr-2">Prioridade:</strong>
                    <span :class="priority.text">{{ priority.label }}</span>
                </p>

                <p class="mt-2 text-gray-500">
                    <strong class="mr-2">Estado:</strong>
                    <span :class="{ 'text-green-500': task.completed, 'text-gray-500': !task.completed }">
                        {{ task.completed ? 'Concluída' : 'Pendente' }}
                    </span>
                </p>

                <p v-if="task.tags && task.tags.length" class="mt-2 flex flex-wrap items-center gap-1 text-gray-500">
                    <strong class="mr-2">Etiquetas:</strong>
                    <TagChip v-for="tag in task.tags" :key="tag.id" :tag="tag" />
                </p>

                <!-- Lista de anexos -->
                <div v-if="task.files && task.files.length" class="mt-6">
                    <h2 class="mb-2 text-lg font-semibold">Anexos</h2>
                    <ul class="list-inside list-disc space-y-2">
                        <li v-for="file in task.files" :key="file.id">
                            <a :href="route('tasks.files.download', file.id)" class="text-blue-600 hover:underline dark:text-blue-400">
                                {{ file.filename }}
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Botões de navegação -->
            <div class="mt-4 flex gap-4">
                <Button variant="secondary" class="flex-1" as-child>
                    <Link :href="route('tasks.index')">Ir para as tarefas</Link>
                </Button>

                <Button class="flex-1" as-child>
                    <Link :href="route('tasks.edit', task.id)">Editar</Link>
                </Button>
            </div>
        </div>
    </AppLayout>
</template>
