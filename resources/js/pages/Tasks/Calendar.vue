<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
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
        <div class="flex flex-col gap-6">
            <PageHeader title="Calendário" description="Nas vistas de mês, semana e dia, arraste uma tarefa para a mudar de dia ou de hora.">
                <template #actions>
                    <!-- Descarrega as tarefas com data num ficheiro .ics, para importar noutra aplicação de calendário.
                         É um link simples (não do Inertia): o browser trata do download. -->
                    <Button variant="outline" as-child>
                        <!-- Sem o atributo "download": o nome do ficheiro vem do servidor, e com a sessão expirada o browser
                             segue para a página de entrada em vez de a gravar como ficheiro -->
                        <a :href="route('tasks.export.ics')">
                            <Download aria-hidden="true" />
                            Exportar (.ics)
                        </a>
                    </Button>
                </template>
            </PageHeader>

            <!-- O calendário pede as tarefas ao servidor para o intervalo que estiver visível -->
            <TasksCalendar />
        </div>
    </AppLayout>
</template>
