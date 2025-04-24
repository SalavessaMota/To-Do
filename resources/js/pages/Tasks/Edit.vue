<script setup lang="ts">
/**
 * Importações
 */
import { ref, watch, computed, onMounted } from 'vue'
import { Head, useForm, Link } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import InputError from '@/components/InputError.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Calendar } from '@/components/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { CalendarIcon, ClockIcon } from 'lucide-vue-next'
import {
    Select, SelectContent, SelectGroup, SelectItem,
    SelectTrigger, SelectValue
} from '@/components/ui/select'
import type { BreadcrumbItem } from '@/types'
import {
    DateFormatter, getLocalTimeZone, parseDate, today, type DateValue
} from '@internationalized/date'
import { useToast } from '@/components/ui/toast/use-toast'
import { router } from '@inertiajs/vue3'

/**
 * Toast para feedback
 */
const { toast } = useToast()

/**
 * Props recebidas da página
 */
interface Task {
    id: number
    title: string
    notes?: string
    due_date?: string
    start_time?: string
    end_time?: string
    priority?: 'high' | 'medium' | 'low'
    completed: boolean
}
const props = defineProps<{ task: Task }>()

/**
 * Breadcrumb da página
 */
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Editar Tarefa', href: route('tasks.edit', props.task.id) },
]

/**
 * Ficheiros já existentes
 */
const existingFiles = ref(props.task.files || [])

/**
 * Função para eliminar um ficheiro já anexado
 */
const deleteFile = (fileId: number) => {
    router.delete(route('tasks.deleteFile', fileId), {
        preserveScroll: true,
        onSuccess: () => {
            existingFiles.value = existingFiles.value.filter(file => file.id !== fileId)
            toast({
                title: 'Anexo removido!',
                description: 'O ficheiro foi eliminado com sucesso.',
            })
        },
    })
}

/**
 * Data e hora
 */
const df = new DateFormatter('pt-PT', { dateStyle: 'long' })
const todayDate = today(getLocalTimeZone())
const dateValue = ref<DateValue | null>(props.task.due_date ? parseDate(props.task.due_date) : null)

watch(dateValue, (val) => {
    if (val) form.due_date = val.toString()
})

/**
 * Formulário
 */
const form = useForm({
    title: props.task.title,
    notes: props.task.notes || '',
    due_date: props.task.due_date || '',
    start_time: props.task.start_time || '',
    end_time: props.task.end_time || '',
    priority: props.task.priority || 'medium',
    completed: props.task.completed,
})

/**
 * Horas e minutos para seleção
 */
const hourOptions = Array.from({ length: 24 }, (_, i) => i.toString().padStart(2, '0'))
const minuteOptions = Array.from({ length: 60 }, (_, i) => i.toString().padStart(2, '0'))

const startHour = ref('')
const startMinute = ref('')
const endHour = ref('')
const endMinute = ref('')

onMounted(() => {
    if (form.start_time) {
        const [h, m] = form.start_time.split(':')
        startHour.value = h
        startMinute.value = m
    }
    if (form.end_time) {
        const [h, m] = form.end_time.split(':')
        endHour.value = h
        endMinute.value = m
    }
})

watch([startHour, startMinute], ([h, m]) => {
    if (h && m) form.start_time = `${h}:${m}`
})
watch([endHour, endMinute], ([h, m]) => {
    if (h && m) form.end_time = `${h}:${m}`
})

/**
 * Gestão do estado de conclusão da tarefa
 */
const completedString = computed({
    get: () => (form.completed ? 'true' : 'false'),
    set: (val: string) => { form.completed = val === 'true' },
})

/**
 * Verifica se a tarefa tem data futura
 */
const isFutureTask = computed(() => {
    if (!form.due_date) return false
    const today = new Date().toISOString().split('T')[0]
    return form.due_date > today
})

/**
 * Envio do formulário
 */
const submit = () => {
    const formData = new FormData()
    formData.append('_method', 'PUT') // Necessário para o Laravel interpretar como PUT

    formData.append('title', form.title)
    formData.append('notes', form.notes)
    formData.append('due_date', form.due_date)
    formData.append('start_time', form.start_time)
    formData.append('end_time', form.end_time)
    formData.append('priority', form.priority)
    formData.append('completed', form.completed ? '1' : '0')

    newAttachments.value.forEach(file => {
        formData.append('attachments[]', file)
    })

    router.post(route('tasks.update', props.task.id), formData, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            toast({
                title: 'Tarefa atualizada!',
                description: `A tarefa "${form.title}" foi editada.`,
            })
            newAttachments.value = []

            // Atualiza apenas a prop "task"
            router.visit(route('tasks.edit', props.task.id), {
                preserveScroll: true,
                only: ['task'],
            })
        },
        onError: (errors) => {
            console.error('Erros:', errors)
        }
    })
}

/**
 * Novos anexos
 */
const newAttachments = ref<File[]>([])
const handleFileChange = (event: Event) => {
    const files = (event.target as HTMLInputElement)?.files
    newAttachments.value = files ? Array.from(files) : []
}
</script>

<template>
    <Head title="Editar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-1/2 mx-auto p-6">
            <h1 class="text-2xl font-bold mb-4">Editar Tarefa</h1>

            <form @submit.prevent="submit" class="flex flex-col gap-6">
                <!-- Título -->
                <div class="grid gap-2">
                    <Label for="title">Título</Label>
                    <Input id="title" type="text" v-model="form.title" required />
                    <InputError :message="form.errors.title" />
                </div>

                <!-- Notas -->
                <div class="grid gap-2">
                    <Label for="notes">Notas</Label>
                    <Input id="notes" type="text" v-model="form.notes" />
                    <InputError :message="form.errors.notes" />
                </div>

                <!-- Data -->
                <div class="grid gap-2">
                    <Label for="due_date">Data para Realização</Label>
                    <Popover>
                        <PopoverTrigger as-child>
                            <Button variant="outline" class="w-full justify-start text-left font-normal">
                                <CalendarIcon class="mr-2 h-4 w-4" />
                                {{ dateValue ? df.format(dateValue.toDate(getLocalTimeZone())) : 'Escolha uma data' }}
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent class="w-auto p-2">
                            <Calendar v-model="dateValue" :minValue="todayDate" />
                        </PopoverContent>
                    </Popover>
                    <InputError :message="form.errors.due_date" />
                </div>

                <!-- Hora de Início -->
                <div class="grid gap-2">
                    <Label for="start_time">Hora de Início</Label>
                    <Popover>
                        <PopoverTrigger as-child>
                            <Button variant="outline" class="w-full justify-start text-left font-normal">
                                <ClockIcon class="mr-2 h-4 w-4" />
                                {{ form.start_time || 'Escolhe a hora de início' }}
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent class="w-[240px] flex gap-2 p-2">
                            <Select v-model="startHour">
                                <SelectTrigger class="w-[100px]"><SelectValue placeholder="Hora" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="h in hourOptions" :key="h" :value="h">{{ h }}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Select v-model="startMinute">
                                <SelectTrigger class="w-[100px]"><SelectValue placeholder="Minuto" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="m in minuteOptions" :key="m" :value="m">{{ m }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </PopoverContent>
                    </Popover>
                    <InputError :message="form.errors.start_time" />
                </div>

                <!-- Hora de Término -->
                <div class="grid gap-2">
                    <Label for="end_time">Hora de Término</Label>
                    <Popover>
                        <PopoverTrigger as-child>
                            <Button variant="outline" class="w-full justify-start text-left font-normal">
                                <ClockIcon class="mr-2 h-4 w-4" />
                                {{ form.end_time || 'Escolhe a hora de término' }}
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent class="w-[240px] flex gap-2 p-2">
                            <Select v-model="endHour">
                                <SelectTrigger class="w-[100px]"><SelectValue placeholder="Hora" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="h in hourOptions" :key="h" :value="h">{{ h }}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Select v-model="endMinute">
                                <SelectTrigger class="w-[100px]"><SelectValue placeholder="Minuto" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="m in minuteOptions" :key="m" :value="m">{{ m }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </PopoverContent>
                    </Popover>
                    <InputError :message="form.errors.end_time" />
                </div>

                <!-- Prioridade -->
                <div class="grid gap-2">
                    <Label for="priority">Prioridade</Label>
                    <Select id="priority" v-model="form.priority">
                        <SelectTrigger class="w-[180px]">
                            <SelectValue placeholder="Defina a prioridade" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="high">Alta</SelectItem>
                                <SelectItem value="medium">Média</SelectItem>
                                <SelectItem value="low">Baixa</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.priority" />
                </div>

                <!-- Estado -->
                <div class="grid gap-2">
                    <Label for="completed">Estado</Label>
                    <Select id="completed" v-model="completedString">
                        <SelectTrigger class="w-[180px]">
                            <SelectValue placeholder="Defina o estado" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="false">Pendente</SelectItem>
                                <SelectItem value="true" :disabled="isFutureTask">Concluída</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                    <p v-if="isFutureTask" class="text-sm text-yellow-500 mt-1">
                        Não é possível marcar como concluída uma tarefa com data futura.
                    </p>
                    <InputError :message="form.errors.completed" />
                </div>

                <!-- Anexos existentes -->
                <div class="grid gap-2">
                    <Label>Anexos</Label>
                    <p v-if="existingFiles.length < 1" class="text-sm text-gray-500 mt-1">Não existem anexos nesta tarefa</p>
                    <ul class="space-y-1">
                        <li v-for="file in existingFiles" :key="file.id" class="flex items-center justify-between p-2 bg-gray-100 dark:bg-zinc-800 rounded">
                            <a :href="`/storage/${file.path}`" class="text-blue-400 hover:underline" target="_blank">
                                {{ file.filename }}
                            </a>
                            <button type="button" class="text-red-500" @click="deleteFile(file.id)">Eliminar</button>
                        </li>
                    </ul>
                </div>

                <!-- Novos anexos -->
                <div class="grid gap-2">
                    <Label for="attachments">Novos Anexos</Label>
                    <Input id="attachments" name="attachments[]" type="file" multiple @change="handleFileChange" />
                </div>

                <!-- Botões -->
                <div class="mt-4 flex gap-4">
                    <Button variant="secondary" class="flex-1">
                        <Link :href="route('tasks.index')">Ir para as tarefas</Link>
                    </Button>
                    <Button type="submit" class="flex-1" :disabled="form.processing || (form.completed && isFutureTask)">
                        Atualizar Tarefa
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
