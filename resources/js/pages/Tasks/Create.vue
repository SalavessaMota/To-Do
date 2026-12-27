<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import TaskForm from '@/components/Tasks/TaskForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Tag } from '@/types/task';
import { Head } from '@inertiajs/vue3';

defineProps<{
    tags: Tag[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Nova tarefa', href: '/tasks/create' }];
</script>

<template>
    <Head title="Adicionar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6">
            <PageHeader title="Nova tarefa" />

            <TaskForm :tags="tags" />
        </div>
    </AppLayout>
</template>
