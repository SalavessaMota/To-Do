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

/**
 * Calendário das tarefas (FullCalendar). Pede as tarefas ao servidor para o intervalo visível,
 * abre os detalhes ao clicar e guarda a nova data ou hora ao arrastar ou redimensionar.
 */
const { toast } = useToast();

// Tarefa aberta no diálogo de detalhes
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
        // Fundo suave na cor da prioridade ('33' em hexadecimal = 20% de opacidade) e rebordo na cor cheia:
        // os eventos distinguem-se sem abafarem o resto da página
        backgroundColor: priorityOf(task.priority).hex + '33',
        borderColor: priorityOf(task.priority).hex,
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

// Ecrã estreito (abaixo de sm). Lido uma vez ao montar: rodar o telemóvel não muda a vista inicial.
const isNarrow = window.matchMedia('(max-width: 639px)').matches;

// Fica falso até o calendário aparecer pela primeira vez
let calendarShown = false;
const calendarCard = ref<HTMLElement | null>(null);

const calendarOptions: CalendarOptions = {
    plugins: [dayGridPlugin, interactionPlugin, timeGridPlugin, listPlugin],
    // No telemóvel a grelha da semana fica ilegível: abre-se em lista
    initialView: isNarrow ? 'listWeek' : 'timeGridWeek',
    // Os cabeçalhos da semana ("seg., 21/12") sobrepunham-se: ficam só a inicial e o dia
    views: isNarrow ? { timeGridWeek: { dayHeaderFormat: { weekday: 'narrow', day: 'numeric' } } } : {},
    slotLabelInterval: '01:00',
    slotMinTime: '00:00:00',
    slotMaxTime: '24:00:00',
    expandRows: true,
    // Altura fixa em relação ao ecrã, com scroll próprio dentro da grelha
    height: '72vh',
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

    // Ao mudar de mês, de semana ou de vista, a grelha nova aparece com um fade curto (não ao abrir a página)
    datesSet: () => {
        const grid = calendarCard.value?.querySelector<HTMLElement>('.fc-view-harness');

        if (!grid) return;

        if (!calendarShown) {
            calendarShown = true;
            return;
        }

        grid.classList.remove('motion-fade');
        // Ler a largura obriga o browser a recomeçar a animação
        void grid.offsetWidth;
        grid.classList.add('motion-fade');
    },

    eventClick: (info) => openModal(info.event),
    eventDrop: reschedule,
    eventResize: reschedule,
};
</script>

<template>
    <div class="flex flex-col">
        <div ref="calendarCard" class="rounded-xl border border-border bg-card p-3 shadow-sm sm:p-4">
            <FullCalendar :options="calendarOptions">
                <!-- O conteúdo do evento é um template Vue, por isso o título é sempre tratado como texto -->
                <template #eventContent="arg">
                    <div
                        v-if="arg.view.type === 'dayGridMonth'"
                        class="truncate text-xs text-foreground"
                        :style="{ backgroundColor: arg.event.backgroundColor, padding: '2px 4px', borderRadius: '4px' }"
                    >
                        <span v-if="taskOf(arg.event).start_time" class="mr-1 text-xs font-semibold"
                            >{{ formatTime(taskOf(arg.event).start_time) }} -
                        </span>
                        <span class="font-medium">{{ eventLabel(arg.event) }}</span>
                    </div>
                    <div v-else class="px-1.5 py-1 text-xs font-medium leading-snug text-foreground">{{ eventLabel(arg.event) }}</div>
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
/*
 * O FullCalendar é pintado com as cores do tema da aplicação (variáveis de app.css),
 * por isso acompanha o modo claro e o escuro sem regras à parte.
 * Sem "scoped": o FullCalendar cria o seu próprio HTML, que os estilos com âmbito não alcançam.
 */
.fc {
    --fc-border-color: hsl(var(--border));
    --fc-page-bg-color: hsl(var(--card));
    --fc-neutral-bg-color: hsl(var(--muted));
    --fc-neutral-text-color: hsl(var(--muted-foreground));
    --fc-today-bg-color: hsl(var(--accent));
    --fc-now-indicator-color: hsl(var(--primary));
    --fc-list-event-hover-bg-color: hsl(var(--accent));
    --fc-button-text-color: hsl(var(--foreground));
    --fc-button-bg-color: hsl(var(--background));
    --fc-button-border-color: hsl(var(--input));
    --fc-button-hover-bg-color: hsl(var(--accent));
    --fc-button-hover-border-color: hsl(var(--input));
    --fc-button-active-bg-color: hsl(var(--primary));
    --fc-button-active-border-color: hsl(var(--primary));
    --fc-event-text-color: hsl(var(--foreground));
    font-size: 0.875rem;
}

/* O texto de um evento curto não sai da caixa */
.fc-event {
    overflow: clip;
}

/* Só o rebordo esquerdo, mais grosso, na cor da prioridade */
.fc .fc-timegrid-event,
.fc .fc-daygrid-block-event {
    border-width: 0 0 0 3px;
    border-radius: 0.375rem;
}

.fc .fc-header-toolbar {
    margin-bottom: 1rem;
    gap: 0.75rem;
    flex-wrap: wrap;
}

.fc .fc-toolbar-title {
    font-size: 1.125rem;
    font-weight: 600;
    letter-spacing: -0.01em;
}

.fc .fc-button {
    padding: 0.375rem 0.75rem;
    border-radius: calc(var(--radius) - 2px);
    font-size: 0.875rem;
    font-weight: 500;
    text-transform: none;
    box-shadow: none;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.fc .fc-button:hover {
    color: hsl(var(--accent-foreground));
}

/* A vista escolhida fica com a cor de marca */
.fc .fc-button-primary:not(:disabled).fc-button-active,
.fc .fc-button-primary:not(:disabled):active {
    color: hsl(var(--primary-foreground));
}

.fc .fc-button-primary:disabled {
    background-color: hsl(var(--muted));
    border-color: hsl(var(--border));
    color: hsl(var(--muted-foreground));
    opacity: 1;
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

.fc .fc-col-header-cell-cushion,
.fc .fc-list-day-cushion {
    padding: 0.5rem;
    font-weight: 600;
    color: hsl(var(--foreground));
}

.fc .fc-daygrid-day-number,
.fc .fc-timegrid-slot-label-cushion,
.fc .fc-timegrid-axis-cushion {
    color: hsl(var(--muted-foreground));
}

/* O dia de hoje tem o número na cor de marca */
.fc .fc-day-today .fc-daygrid-day-number,
.fc .fc-day-today .fc-col-header-cell-cushion {
    color: hsl(var(--accent-foreground));
}

.fc .fc-list-event-title,
.fc .fc-list-event-time {
    color: hsl(var(--foreground));
}

.fc .fc-list-empty {
    background-color: transparent;
    color: hsl(var(--muted-foreground));
}

.fc .fc-scrollgrid {
    border-radius: var(--radius);
    overflow: hidden;
}

/* Sem a linha das meias horas: só as horas certas têm traço */
.fc-timegrid-slot-minor {
    border: none !important;
}
</style>
