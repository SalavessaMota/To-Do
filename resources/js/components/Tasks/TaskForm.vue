<script setup lang="ts">
/**
 * Formulário único para criar e editar tarefas.
 * Com a prop "task" funciona em modo de edição; sem ela, em modo de criação.
 */
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/components/ui/toast/use-toast';
import { formatDate, formatTime } from '@/lib/dates';
import { PRIORITIES, PRIORITY_ORDER } from '@/lib/priority';
import type { Task, TaskPriority } from '@/types/task';
import { Link, router, useForm } from '@inertiajs/vue3';
import { useUserToday } from '@/composables/useUserToday';
import { type DateValue, parseDate } from '@internationalized/date';
import { CalendarIcon, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    task?: Task;
}>();

const { toast } = useToast();

const isEditing = computed(() => props.task !== undefined);

// Tipos aceites pelo servidor (ver TaskRequest::ATTACHMENT_EXTENSIONS)
const ACCEPTED_FILES = '.jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip';

const form = useForm({
    title: props.task?.title ?? '',
    notes: props.task?.notes ?? '',
    due_date: props.task?.due_date ?? '',
    start_time: formatTime(props.task?.start_time),
    end_time: formatTime(props.task?.end_time),
    priority: (props.task?.priority ?? 'medium') as TaskPriority,
    completed: props.task?.completed ?? false,
    attachments: [] as File[],
});

/**
 * Data: o calendário trabalha com DateValue, o formulário guarda Y-m-d
 */
const dateOpen = ref(false);

const dateValue = computed<DateValue | undefined>({
    get: () => (form.due_date ? parseDate(form.due_date) : undefined),
    set: (value) => {
        // O calendário nunca limpa a data (prevent-deselect); para isso existe o botão X
        if (!value) return;

        form.due_date = value.toString();
        dateOpen.value = false;
    },
});

// Ao criar não se podem escolher dias passados; ao editar, a tarefa pode já ser de um dia anterior.
// "Hoje" é o do fuso horário do perfil, o mesmo que o servidor usa para validar.
const userToday = useUserToday();
const minDate = computed(() => (isEditing.value ? undefined : parseDate(userToday)));

/**
 * Estado (só na edição): o select trabalha com texto, o formulário com booleano
 */
const completedValue = computed({
    get: () => (form.completed ? 'true' : 'false'),
    set: (value: string) => {
        form.completed = value === 'true';
    },
});

/**
 * Anexos
 */
const existingFiles = computed(() => props.task?.files ?? []);
const fileInputKey = ref(0);

function handleFileChange(event: Event) {
    const files = (event.target as HTMLInputElement).files;

    form.attachments = files ? Array.from(files) : [];
}

function clearNewAttachments() {
    form.attachments = [];
    fileInputKey.value++;
}

// Os erros dos anexos chegam como "attachments" ou "attachments.0", "attachments.1", ...
const attachmentErrors = computed(() => {
    const messages = Object.entries(form.errors as Record<string, string>)
        .filter(([key]) => key === 'attachments' || key.startsWith('attachments.'))
        .map(([, message]) => message);

    return [...new Set(messages)];
});

function deleteFile(fileId: number) {
    router.delete(route('tasks.deleteFile', fileId), {
        preserveScroll: true,
        onSuccess: () => toast({ title: 'Anexo removido!', description: 'O ficheiro foi eliminado com sucesso.' }),
        onError: () => toast({ title: 'Não foi possível remover o anexo.', variant: 'destructive' }),
    });
}

/**
 * Envio. Os ficheiros obrigam a multipart, por isso a edição segue por POST com _method=PUT.
 */
function submit() {
    if (props.task) {
        form.transform((data) => ({ ...data, _method: 'put' })).post(route('tasks.update', props.task.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast({ title: 'Tarefa atualizada!', description: `A tarefa "${form.title}" foi editada.` });
                clearNewAttachments();
                form.defaults();
            },
        });

        return;
    }

    form.transform((data) => ({
        title: data.title,
        notes: data.notes,
        due_date: data.due_date,
        start_time: data.start_time,
        end_time: data.end_time,
        priority: data.priority,
        attachments: data.attachments,
    })).post(route('tasks.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            toast({ title: 'Tarefa criada com sucesso!', description: `A tarefa "${form.title}" foi adicionada.` });
            form.reset();
            fileInputKey.value++;
        },
    });
}
</script>

<template>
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
            <Textarea id="notes" v-model="form.notes" placeholder="Notas (opcional)" rows="3" />
            <InputError :message="form.errors.notes" />
        </div>

        <!-- Data -->
        <div class="grid gap-2">
            <Label id="due_date_label" for="due_date">Data para Realização</Label>
            <div class="flex gap-2">
                <Popover v-model:open="dateOpen">
                    <PopoverTrigger as-child>
                        <!-- aria-labelledby junta o rótulo e o texto do botão, para a data escolhida também ser lida -->
                        <Button
                            id="due_date"
                            type="button"
                            variant="outline"
                            class="w-full justify-start text-left font-normal"
                            aria-labelledby="due_date_label due_date"
                        >
                            <CalendarIcon class="mr-2 h-4 w-4" aria-hidden="true" />
                            {{ form.due_date ? formatDate(form.due_date, 'long') : 'Escolha uma data' }}
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent class="w-auto p-2">
                        <!-- prevent-deselect: clicar no dia já escolhido não o apaga (para isso existe o botão X) -->
                        <Calendar v-model="dateValue" :min-value="minDate" :week-starts-on="1" locale="pt-PT" prevent-deselect />
                    </PopoverContent>
                </Popover>
                <Button v-if="form.due_date" type="button" variant="ghost" size="icon" aria-label="Limpar data" @click="form.due_date = ''">
                    <X class="h-4 w-4" aria-hidden="true" />
                </Button>
            </div>
            <InputError :message="form.errors.due_date" />
        </div>

        <!-- Horas -->
        <!-- items-start: a mensagem de erro de um dos campos não desalinha o outro -->
        <div class="grid items-start gap-6 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="start_time">Hora de Início</Label>
                <div class="flex gap-2">
                    <Input id="start_time" type="time" v-model="form.start_time" class="dark:[color-scheme:dark]" />
                    <Button
                        v-if="form.start_time"
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Limpar hora de início"
                        @click="form.start_time = ''"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </Button>
                </div>
                <InputError :message="form.errors.start_time" />
            </div>

            <div class="grid gap-2">
                <Label for="end_time">Hora de Término</Label>
                <div class="flex gap-2">
                    <Input id="end_time" type="time" v-model="form.end_time" class="dark:[color-scheme:dark]" />
                    <Button
                        v-if="form.end_time"
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Limpar hora de término"
                        @click="form.end_time = ''"
                    >
                        <X class="h-4 w-4" aria-hidden="true" />
                    </Button>
                </div>
                <InputError :message="form.errors.end_time" />
            </div>
        </div>

        <!-- Prioridade -->
        <div class="grid gap-2">
            <Label for="priority">Prioridade</Label>
            <Select v-model="form.priority">
                <SelectTrigger id="priority" class="w-[180px]">
                    <SelectValue placeholder="Defina a prioridade" />
                </SelectTrigger>
                <SelectContent>
                    <SelectGroup>
                        <SelectItem v-for="priority in PRIORITY_ORDER" :key="priority" :value="priority">
                            {{ PRIORITIES[priority].label }}
                        </SelectItem>
                    </SelectGroup>
                </SelectContent>
            </Select>
            <InputError :message="form.errors.priority" />
        </div>

        <!-- Estado (só na edição) -->
        <div v-if="isEditing" class="grid gap-2">
            <Label for="completed">Estado</Label>
            <Select v-model="completedValue">
                <SelectTrigger id="completed" class="w-[180px]">
                    <SelectValue placeholder="Defina o estado" />
                </SelectTrigger>
                <SelectContent>
                    <SelectGroup>
                        <SelectItem value="false">Pendente</SelectItem>
                        <SelectItem value="true">Concluída</SelectItem>
                    </SelectGroup>
                </SelectContent>
            </Select>
            <InputError :message="form.errors.completed" />
        </div>

        <!-- Anexos existentes (só na edição) -->
        <div v-if="isEditing" class="grid gap-2">
            <p class="text-sm font-medium leading-none">Anexos</p>
            <p v-if="existingFiles.length < 1" class="mt-1 text-sm text-gray-500">Não existem anexos nesta tarefa</p>
            <ul v-else class="space-y-1">
                <li v-for="file in existingFiles" :key="file.id" class="flex items-center justify-between rounded bg-gray-100 p-2 dark:bg-zinc-800">
                    <a :href="route('tasks.files.download', file.id)" class="text-blue-600 hover:underline dark:text-blue-400">
                        {{ file.filename }}
                    </a>
                    <button type="button" class="text-red-500 hover:underline" :aria-label="`Eliminar o anexo ${file.filename}`" @click="deleteFile(file.id)">
                        Eliminar
                    </button>
                </li>
            </ul>
        </div>

        <!-- Novos anexos -->
        <div class="grid gap-2">
            <Label for="attachments">{{ isEditing ? 'Novos Anexos' : 'Anexos' }}</Label>
            <Input :key="fileInputKey" id="attachments" type="file" multiple :accept="ACCEPTED_FILES" @change="handleFileChange" />
            <p class="text-sm text-muted-foreground">Imagens, PDF, Office, txt, csv ou zip. Até 10 ficheiros de 10 MB cada.</p>
            <InputError v-for="message in attachmentErrors" :key="message" :message="message" />
        </div>

        <!-- Ações -->
        <div class="mt-4 flex gap-4">
            <Button variant="secondary" class="flex-1" as-child>
                <Link :href="route('tasks.index')">Ir para as tarefas</Link>
            </Button>
            <Button type="submit" class="flex-1" :disabled="form.processing">
                {{ isEditing ? 'Atualizar Tarefa' : 'Guardar tarefa' }}
            </Button>
        </div>
    </form>
</template>
