<script setup lang="ts">
/**
 * Importações principais
 */
import { defineProps, ref, computed } from 'vue'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import timeGridPlugin from '@fullcalendar/timegrid'
import listPlugin from '@fullcalendar/list'
import TaskDetails from '@/components/Tasks/TaskDetails.vue'
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog'
import { useToast } from '@/components/ui/toast/use-toast'

const { toast } = useToast()

/**
 * Interfaces
 */
interface TaskFile {
    id: number
    filename: string
    path: string
}

interface Task {
    id: number
    title: string
    due_date?: string
    start_time?: string
    end_time?: string
    priority?: 'high' | 'medium' | 'low'
    completed: boolean
    files?: TaskFile[]
}

/**
 * Props: lista de tarefas
 */
const props = defineProps<{ tasks: Task[] }>()

/**
 * Estado da tarefa selecionada e controlo do modal
 */
const selectedTask = ref<Task | null>(null)
const showModal = ref(false)

/**
 * Abre o modal com os detalhes da tarefa
 */
const openModal = (taskId: number) => {
    selectedTask.value = props.tasks.find(t => t.id === taskId) || null
    showModal.value = true
}

/**
 * Atualiza a tarefa no servidor após movimento ou redimensionamento no calendário
 */
const updateTaskOnServer = async (event: any) => {
    const taskId = Number(event.id)
    if (!taskId || isNaN(taskId)) {
        console.error('ID inválido:', event.id)
        return
    }

    const start = event.start
    let end = event.end

    const task = props.tasks.find(t => t.id === taskId)
    if (!task) return

    const formatDate = (date: Date) => date.toISOString().split('T')[0]
    const formatTime = (date: Date) => date.toTimeString().slice(0, 5)

    const isAllDayToTimed = !event.allDay && (start.getHours() !== 0 || start.getMinutes() !== 0)

    if (isAllDayToTimed && !end) {
        end = new Date(start.getTime() + 60 * 60 * 1000)
    }

    const body = {
        title: task.title,
        priority: task.priority,
        completed: task.completed,
        due_date: formatDate(start),
        start_time: isAllDayToTimed ? formatTime(start) : null,
        end_time: isAllDayToTimed && end ? formatTime(end) : null,
    }

    try {
        const response = await fetch(`/tasks/${taskId}/reschedule`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || ''
            },
            body: JSON.stringify(body)
        })

        if (!response.ok) {
            console.error('Erro ao atualizar tarefa:', await response.text())
        } else {
            toast({
                title: 'Tarefa editada!',
                description: 'As alterações foram guardadas com sucesso.',
            })
        }
    } catch (error) {
        console.error('Erro de rede ao atualizar tarefa:', error)
    }
}

/**
 * Converte tarefas em eventos do calendário
 */
const events = computed(() =>
    props.tasks.filter(t => t.due_date).map(task => ({
        id: task.id,
        title: task.title,
        start: task.start_time ? `${task.due_date}T${task.start_time}` : task.due_date,
        end: task.end_time ? `${task.due_date}T${task.end_time}` : undefined,
        color: task.priority === 'high' ? '#FB2C36' : task.priority === 'medium' ? '#FFD230' : '#00C950'
    }))
)

/**
 * Opções de configuração do FullCalendar
 */
const calendarOptions = computed(() => ({
    plugins: [dayGridPlugin, interactionPlugin, timeGridPlugin, listPlugin],
    initialView: 'timeGridWeek',
    slotLabelInterval: '01:00',
    slotMinTime: '00:00:00',
    slotMaxTime: '24:00:00',
    expandRows: true,
    height: '100%',
    headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
    },
    buttonText: {
        today: 'Hoje',
        month: 'Mês',
        week: 'Semana',
        day: 'Dia',
        list: 'Lista'
    },
    locale: 'pt',
    allDayText: 'Dia Inteiro',
    noEventsText: 'Nenhum evento encontrado',
    editable: true,
    eventResizableFromStart: true,
    events: events.value,
    eventClick: info => openModal(Number(info.event.id)),
    eventDrop: info => updateTaskOnServer(info.event),
    eventResize: info => updateTaskOnServer(info.event),

    /**
     * Personalização da aparência dos eventos
     */
    eventContent: function (arg) {
        const task = props.tasks.find(t => t.id === Number(arg.event.id))
        const isCompleted = task?.completed
        const start = task?.start_time?.slice(0, 5)
        const color = task?.priority === 'high' ? '#FB2C36' : task?.priority === 'medium' ? '#FFD230' : '#00C950'

        if (arg.view.type == 'dayGridMonth') {
            const title = isCompleted ? `✅ ${arg.event.title}` : arg.event.title
            const timePrefix = start ? `<span class="text-xs text-black font-bold mr-1">${start} - </span>` : ''
            return {
                html: `<div style="background-color:${color};padding:2px 4px;border-radius:4px;" class="text-black text-sm">
                    ${timePrefix}<strong>${title}</strong>
                </div>`
            }
        } else {
            const text = isCompleted ? `✅ ${arg.event.title}` : arg.event.title
            return {
                html: `<div class="font-bold ml-1 p-1">${text}</div>`
            }
        }
    }
}))
</script>

<template>
    <div class="flex flex-col h-screen">
        <div class="flex-grow p-6">
            <FullCalendar :options="calendarOptions" />
        </div>

        <Dialog v-model:open="showModal">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Detalhes da Tarefa</DialogTitle>
                    <DialogDescription>
                        Veja as informações da tarefa selecionada.
                    </DialogDescription>
                </DialogHeader>
                <TaskDetails :task="selectedTask!" />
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

.fc-timegrid-slot-minor {
    border: none !important;
}
</style>
