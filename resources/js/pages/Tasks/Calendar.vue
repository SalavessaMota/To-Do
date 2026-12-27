<script setup lang="ts">
import TasksCalendar from '@/components/Tasks/TasksCalendar.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Calendário', href: '/tasks/calendar' }];
</script>

<template>
    <Head title="Calendário" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="container mx-auto">
            <!-- Descarrega as tarefas com data num ficheiro .ics, para importar noutra aplicação de calendário.
                 É um link simples (não do Inertia): o browser trata do download. -->
            <div class="flex justify-end px-4 pt-4">
                <Button variant="outline" size="sm" as-child>
                    <!-- Sem o atributo "download": o nome do ficheiro vem do servidor, e com a sessão expirada o browser
                         segue para a página de entrada em vez de a gravar como ficheiro -->
                    <a :href="route('tasks.export.ics')">
                        <Download class="h-4 w-4" aria-hidden="true" />
                        Exportar (.ics)
                    </a>
                </Button>
            </div>

            <!-- O calendário pede as tarefas ao servidor para o intervalo que estiver visível -->
            <TasksCalendar />
        </div>
    </AppLayout>
</template>
