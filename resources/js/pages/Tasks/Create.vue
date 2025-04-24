<script setup lang="ts">
/**
 * Importações
 */
import { Head, Link, useForm } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import InputError from '@/components/InputError.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
    Select, SelectContent, SelectGroup, SelectItem,
    SelectTrigger, SelectValue
} from '@/components/ui/select'
import { Calendar } from '@/components/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { CalendarIcon, ClockIcon } from 'lucide-vue-next'
import { ref, watch } from 'vue'
import {
    DateFormatter, getLocalTimeZone, parseDate, today, type DateValue
} from '@internationalized/date'
import { useToast } from '@/components/ui/toast/use-toast'

/**
 * Utilitários
 */
const { toast } = useToast()

const df = new DateFormatter('pt-PT', {
    dateStyle: 'long',
})

/**
 * Breadcrumbs da página
 */
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Adicionar Nova Tarefa', href: '/tasks/create' },
]

/**
 * Formulário da tarefa
 */
const form = useForm({
    title: '',
    notes: '',
    due_date: '',
    start_time: '',
    end_time: '',
    priority: 'medium',
})

/**
 * Estado da data selecionada
 */
const dateValue = ref<DateValue | null>(null)

watch(() => form.due_date, (val) => {
    if (val) dateValue.value = parseDate(val)
})
watch(dateValue, (val) => {
    if (val) form.due_date = val.toString()
})

/**
 * Reset do input de ficheiros
 */
const fileInputKey = ref(0)

/**
 * Submissão do formulário com anexos
 */
const submit = () => {
    const formData = new FormData()
    formData.append('title', form.title)
    formData.append('notes', form.notes)
    formData.append('due_date', form.due_date)
    formData.append('start_time', form.start_time)
    formData.append('end_time', form.end_time)
    formData.append('priority', form.priority)

    attachments.value.forEach(file => {
        formData.append('attachments[]', file)
    })

    form.post(route('tasks.store'), {
        data: formData,
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            toast({
                title: 'Tarefa criada com sucesso!',
                description: `A tarefa "${form.title}" foi adicionada.`,
            })
            form.reset()
            dateValue.value = null
            startHour.value = ''
            startMinute.value = ''
            endHour.value = ''
            endMinute.value = ''
            attachments.value = []
            fileInputKey.value++
        },
        onError: (errors) => {
            console.error('Erros de validação:', errors)
        }
    })
}

/**
 * Data mínima permitida (hoje)
 */
const todayDate = today(getLocalTimeZone())

/**
 * Horas e minutos disponíveis para seleção
 */
const hourOptions = Array.from({ length: 24 }, (_, i) => i.toString().padStart(2, '0'))
const minuteOptions = Array.from({ length: 60 }, (_, i) => i.toString().padStart(2, '0'))

const startHour = ref('')
const startMinute = ref('')
const endHour = ref('')
const endMinute = ref('')

watch([startHour, startMinute], ([h, m]) => {
    if (h && m) form.start_time = `${h}:${m}`
})
watch([endHour, endMinute], ([h, m]) => {
    if (h && m) form.end_time = `${h}:${m}`
})

/**
 * Gestão de anexos
 */
const attachments = ref<File[]>([])

const handleFileChange = (event: Event) => {
    const files = (event.target as HTMLInputElement)?.files
    attachments.value = files ? Array.from(files) : []
}
</script>

<template>
    <Head title="Adicionar Tarefa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-1/2 mx-auto p-6">
            <h1 class="text-2xl font-bold mb-4">Adicionar Nova Tarefa</h1>

            <form @submit.prevent="submit" class="flex flex-col gap-6">
                <!-- Título -->
                <div class="grid gap-2">
                    <Label for="title">Título</Label>
                    <Input id="title" type="text" v-model="form.title" placeholder="Digite o título da tarefa" required />
                    <InputError :message="form.errors.title" />
                </div>

                <!-- Notas -->
                <div class="grid gap-2">
                    <Label for="notes">Notas</Label>
                    <Input id="notes" type="text" v-model="form.notes" placeholder="Notas (opcional)" />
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
                                {{ form.start_time || 'Escolha a hora de início' }}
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
                                {{ form.end_time || 'Escolha a hora de término' }}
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

                <!-- Anexos -->
                <div class="grid gap-2">
                    <Label for="attachments">Anexos</Label>
                    <Input
                        :key="fileInputKey"
                        id="attachments"
                        name="attachments[]"
                        type="file"
                        multiple
                        @change="handleFileChange"
                    />
                </div>

                <!-- Ações -->
                <div class="mt-4 flex gap-4">
                    <Button variant="secondary" class="flex-1">
                        <Link :href="route('tasks.index')">Ir para as tarefas</Link>
                    </Button>
                    <Button type="submit" class="flex-1" :disabled="form.processing">
                        Guardar tarefa
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
