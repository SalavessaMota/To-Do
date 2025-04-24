<script setup lang="ts">
/**
 * Importações
 */
import { defineProps } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import type { BreadcrumbItem } from '@/types'
import { Button } from '@/components/ui/button'

/**
 * Definição dos tipos
 */
interface TaskFile {
    id: number
    filename: string
    path: string
}

interface Task {
    id: number
    title: string
    notes?: string
    due_date?: string
    start_time?: string
    end_time?: string
    priority?: 'high' | 'medium' | 'low'
    completed: boolean
    files?: TaskFile[]
}

/**
 * Props recebidas
 */
const props = defineProps<{ task: Task }>()

/**
 * Breadcrumbs de navegação
 */
const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Detalhes da Tarefa',
        href: route('tasks.show', props.task.id),
    },
]
</script>

<template>
    <Head title="Detalhes da Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-1/2 mx-auto p-6">
            <h1 class="text-3xl font-bold text-center mb-4">Detalhes da Tarefa</h1>

            <!-- Cartão com os detalhes da tarefa -->
            <div class="shadow rounded p-6 border border-gray-200">
                <p class="text-xl font-semibold text-center">
                    <strong class="mr-2">Título:</strong> {{ task.title }}
                </p>

                <p v-if="task.notes" class="mt-2 text-black dark:text-white">
                    <strong class="mr-2 text-gray-500">Notas:</strong> {{ task.notes }}
                </p>

                <p v-if="task.due_date" class="mt-2 text-gray-500">
                    <strong class="mr-2">Data para Realização:</strong> {{ task.due_date }}
                </p>

                <p v-if="task.start_time && task.end_time" class="mt-2 text-gray-500">
                    <strong class="mr-2">Horário:</strong> {{ task.start_time }} - {{ task.end_time }}
                </p>

                <p v-if="task.priority" class="mt-2 text-gray-500">
                    <strong class="mr-2">Prioridade:</strong>
                    <span
                        :class="{
              'text-red-500': task.priority === 'high',
              'text-yellow-500': task.priority === 'medium',
              'text-green-500': task.priority === 'low'
            }"
                    >
            {{ task.priority === 'high' ? 'Alta' : task.priority === 'medium' ? 'Média' : 'Baixa' }}
          </span>
                </p>

                <p class="mt-2 text-gray-500">
                    <strong class="mr-2">Estado:</strong>
                    <span :class="{ 'text-green-500': task.completed, 'text-gray-500': !task.completed }">
            {{ task.completed ? 'Concluída' : 'Pendente' }}
          </span>
                </p>

                <!-- Lista de anexos -->
                <div v-if="task.files && task.files.length" class="mt-6">
                    <h2 class="text-lg font-semibold mb-2">Anexos</h2>
                    <ul class="list-disc list-inside space-y-2">
                        <li v-for="file in task.files" :key="file.id">
                            <a
                                :href="`/storage/${file.path}`"
                                target="_blank"
                                rel="noopener"
                                class="text-blue-600 hover:underline"
                                download
                            >
                                {{ file.filename }}
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Botões de navegação -->
            <div class="mt-4 flex gap-4">
                <Button variant="secondary" class="flex-1">
                    <Link :href="route('tasks.index')">Ir para as tarefas</Link>
                </Button>

                <Button class="flex-1">
                    <Link :href="route('tasks.edit', task.id)">Editar</Link>
                </Button>
            </div>
        </div>
    </AppLayout>
</template>
