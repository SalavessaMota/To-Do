<script setup lang="ts">
import TaskForm from '@/components/Tasks/TaskForm.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Adicionar Nova Tarefa', href: '/tasks/create' }];
</script>

<template>
    <Head title="Adicionar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full p-6 md:w-2/3 xl:w-1/2">
            <h1 class="mb-4 text-2xl font-bold">Adicionar Nova Tarefa</h1>

            <TaskForm />
        </div>
    </AppLayout>
</template>
