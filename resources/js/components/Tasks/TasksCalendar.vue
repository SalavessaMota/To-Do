<script setup lang="ts">
import TaskDetails from '@/components/Tasks/TaskDetails.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast/use-toast';
import { formatTime, toLocalDateString, toLocalTimeString } from '@/lib/dates';
import { priorityOf } from '@/lib/priority';
import type { Task } from '@/types/task';
import type { CalendarOptions, EventApi, EventDropArg, EventInput } from '@fullcalendar/core';
import ptLocale from '@fullcalendar/core/locales/pt';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin, { type EventResizeDoneArg } from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import timeGridPlugin from '@fullcalendar/timegrid';
import FullCalendar from '@fullcalendar/vue3';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';

const { toast } = useToast();

/**
 * Estado da tarefa selecionada e controlo do modal
 */
const selectedTask = ref<Task | null>(null);
const showModal = ref(false);

function taskOf(event: EventApi): Task {
    return event.extendedProps.task as Task;
}

function openModal(event: EventApi) {
    selectedTask.value = taskOf(event);
    showModal.value = true;
}

/**
 * Converte uma tarefa num evento do calendário
 */
function toEvent(task: Task): EventInput {
    return {
        id: String(task.id),
        title: task.title,
        start: task.start_time ? `${task.due_date}T${task.start_time}` : (task.due_date ?? undefined),
        end: task.end_time ? `${task.due_date}T${task.end_time}` : undefined,
        allDay: !task.start_time,
        // Uma tarefa de dia inteiro ocupa um só dia: pode ser arrastada, mas não esticada
        durationEditable: !!task.start_time,
        color: priorityOf(task.priority).hex,
        extendedProps: { task },
    };
}

function eventLabel(event: EventApi): string {
    return taskOf(event).completed ? `✅ ${event.title}` : event.title;
}

/**
 * Primeira mensagem de erro devolvida pelo servidor, se houver
 */
function errorMessage(error: unknown): string | undefined {
    if (!axios.isAxiosError(error)) return undefined;

    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;

    return errors ? Object.values(errors)[0]?.[0] : undefined;
}

/**
 * Guarda no servidor a nova data/hora depois de arrastar ou redimensionar um evento.
 * Se falhar, o evento volta ao sítio onde estava.
 */
async function reschedule(info: EventDropArg | EventResizeDoneArg) {
    const event = info.event;
    const start = event.start;

    if (!start) {
        info.revert();
        return;
    }

    const timed = !event.allDay;

    // Uma tarefa de dia inteiro largada numa hora ainda não tem fim: fica com uma hora de duração.
    // Uma tarefa que já tinha hora de início mas não de fim continua sem fim.
    const cameFromAllDay = info.oldEvent.allDay;
    const end = timed ? (event.end ?? (cameFromAllDay ? new Date(start.getTime() + 60 * 60 * 1000) : null)) : null;

    let endTime = end ? toLocalTimeString(end) : null;

    // Uma tarefa pertence a um só dia: se o fim passar da meia-noite, fica no último minuto do dia
    if (end && toLocalDateString(end) !== toLocalDateString(start)) {
        endTime = '23:59';
    }

    try {
        await axios.put(route('tasks.reschedule', event.id), {
            due_date: toLocalDateString(start),
            start_time: timed ? toLocalTimeString(start) : null,
            end_time: endTime,
        });

        toast({ title: 'Tarefa editada!', description: 'As alterações foram guardadas com sucesso.' });

        // As páginas pedidas em antecipação (prefetch) deixaram de estar atualizadas
        router.flushAll();

        // Volta a pedir os eventos para o calendário mostrar exatamente o que ficou guardado
        info.view.calendar.refetchEvents();
    } catch (error) {
        info.revert();

        toast({
            title: 'Não foi possível reagendar a tarefa.',
            description: errorMessage(error) ?? 'Tente novamente.',
            variant: 'destructive',
        });
    }
}

// Em ecrãs estreitos os cabeçalhos da semana ("seg., 21/12") sobrepunham-se: ficam só a inicial e o dia
const isNarrow = window.matchMedia('(max-width: 639px)').matches;

/**
 * Opções de configuração do FullCalendar
 */
const calendarOptions: CalendarOptions = {
    plugins: [dayGridPlugin, interactionPlugin, timeGridPlugin, listPlugin],
    initialView: 'timeGridWeek',
    views: isNarrow ? { timeGridWeek: { dayHeaderFormat: { weekday: 'narrow', day: 'numeric' } } } : {},
    slotLabelInterval: '01:00',
    slotMinTime: '00:00:00',
    slotMaxTime: '24:00:00',
    expandRows: true,
    height: '100%',
    headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
    },
    locale: ptLocale,
    buttonText: {
        today: 'Hoje',
        month: 'Mês',
        week: 'Semana',
        day: 'Dia',
        list: 'Lista',
    },
    allDayText: 'Dia Inteiro',
    noEventsText: 'Nenhum evento encontrado',
    editable: true,
    eventResizableFromStart: true,

    // As tarefas são pedidas ao servidor para o intervalo visível, sempre que este muda
    events: async (info, successCallback, failureCallback) => {
        try {
            const { data } = await axios.get<{ tasks: Task[] }>(route('tasks.calendar.events'), {
                params: { start: info.startStr, end: info.endStr },
            });

            successCallback(data.tasks.map(toEvent));
        } catch (error) {
            failureCallback(error as Error);

            toast({ title: 'Não foi possível carregar as tarefas do calendário.', variant: 'destructive' });
        }
    },

    eventClick: (info) => openModal(info.event),
    eventDrop: reschedule,
    eventResize: reschedule,
};
</script>

<template>
    <div class="flex h-screen flex-col">
        <div class="flex-grow p-6">
            <FullCalendar :options="calendarOptions">
                <!-- O conteúdo do evento é um template Vue, por isso o título é sempre tratado como texto -->
                <template #eventContent="arg">
                    <div
                        v-if="arg.view.type === 'dayGridMonth'"
                        class="text-sm text-black"
                        :style="{ backgroundColor: arg.event.backgroundColor, padding: '2px 4px', borderRadius: '4px' }"
                    >
                        <span v-if="taskOf(arg.event).start_time" class="mr-1 text-xs font-bold text-black"
                            >{{ formatTime(taskOf(arg.event).start_time) }} -
                        </span>
                        <strong>{{ eventLabel(arg.event) }}</strong>
                    </div>
                    <div v-else class="ml-1 p-1 font-bold">{{ eventLabel(arg.event) }}</div>
                </template>
            </FullCalendar>
        </div>

        <Dialog v-model:open="showModal">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Detalhes da Tarefa</DialogTitle>
                    <DialogDescription> Veja as informações da tarefa selecionada. </DialogDescription>
                </DialogHeader>
                <TaskDetails v-if="selectedTask" :task="selectedTask" />
            </DialogContent>
        </Dialog>
    </div>
</template>

<style>
/* Estilos personalizados para o modo escuro do FullCalendar */
.dark .fc .fc-list {
    background-color: #292929 !important;
    color: black !important;
}

.dark .fc-list-cushion .fc-list-day {
    background-color: #121212 !important;
    color: #f3f4f6 !important;
}

.dark .fc .fc-list-event {
    border-color: #4b5563 !important;
    color: white !important;
}

.dark .fc .fc-list-event:hover {
    color: black !important;
}

/* Estilos gerais do calendário */
.fc-theme-standard {
    --fc-event-border-color: black;
    --fc-event-text-color: black;
}

.fc-event {
    overflow: clip;
}

.fc-header-toolbar {
    margin-bottom: 1rem;
    padding: 0.5rem;
    gap: 1rem;
    flex-wrap: wrap;
}

.fc-toolbar-title {
    font-size: 1.25rem;
    font-weight: 600;
}

.fc .fc-button {
    background-color: #1e293b;
    border: none;
    color: white;
    padding: 0.4rem 0.75rem;
    border-radius: 0.375rem;
    transition: background-color 0.2s ease;
}

.fc .fc-button:hover {
    background-color: #334155;
}

/* Foco do teclado nas cores da aplicação, em vez do brilho azul de origem do FullCalendar */
.fc .fc-button:focus,
.fc .fc-button-primary:focus,
.fc .fc-button-primary:not(:disabled):active:focus,
.fc .fc-button-primary:not(:disabled).fc-button-active:focus {
    box-shadow: none;
}

.fc .fc-button:focus-visible {
    outline: 2px solid hsl(var(--ring));
    outline-offset: 2px;
}

.fc-timegrid-slot-minor {
    border: none !important;
}
</style>
