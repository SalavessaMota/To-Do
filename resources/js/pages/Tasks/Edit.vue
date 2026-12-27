<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import TaskForm from '@/components/Tasks/TaskForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Tag, Task } from '@/types/task';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    task: Task;
    tags: Tag[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Editar tarefa', href: route('tasks.edit', props.task.id) }];
</script>

<template>
    <Head title="Editar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6">
            <PageHeader title="Editar tarefa" />

            <TaskForm :task="task" :tags="tags" />
        </div>
    </AppLayout>
</template>
