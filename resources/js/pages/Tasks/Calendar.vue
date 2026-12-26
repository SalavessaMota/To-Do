<script setup lang="ts">
import TasksCalendar from '@/components/Tasks/TasksCalendar.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Calendário', href: '/tasks/calendar' }];
</script>

<template>
    <Head title="Calendário" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="container mx-auto">
            <!-- O calendário pede as tarefas ao servidor para o intervalo que estiver visível -->
            <TasksCalendar />
        </div>
    </AppLayout>
</template>
