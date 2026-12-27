<script setup lang="ts">
import TaskForm from '@/components/Tasks/TaskForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Tag, Task } from '@/types/task';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    task: Task;
    tags: Tag[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Editar Tarefa', href: route('tasks.edit', props.task.id) }];
</script>

<template>
    <Head title="Editar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full p-6 md:w-2/3 xl:w-1/2">
            <h1 class="mb-4 text-2xl font-bold">Editar Tarefa</h1>

            <TaskForm :task="task" :tags="tags" />
        </div>
    </AppLayout>
</template>
