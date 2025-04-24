<script setup lang="ts">
/**
 * Importações de componentes e tipos
 */
import TasksCalendar from '@/components/Tasks/TasksCalendar.vue'
import type { BreadcrumbItem } from '@/types'
import { defineProps } from 'vue'
import { Head } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'

/**
 * Breadcrumbs para navegação da página
 */
const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Calendário',
        href: '/tasks/calendar',
    },
]

/**
 * Props recebidas do backend (lista de tarefas)
 */
const props = defineProps<{
    tasks: Task[]
}>()
</script>

<template>
    <!-- Título da página -->
    <Head title="Calendário" />

    <!-- Layout principal da aplicação com navegação -->
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="container mx-auto">
            <!-- Componente de calendário com as tarefas -->
            <TasksCalendar :tasks="tasks" />
        </div>
    </AppLayout>
</template>
