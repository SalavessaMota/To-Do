<script setup lang="ts">
/**
 * Formulário único para criar e editar tarefas.
 * Com a prop "task" funciona em modo de edição; sem ela, em modo de criação.
 */
import InputError from '@/components/InputError.vue';
import LeaveConfirmDialog from '@/components/LeaveConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { ToastAction } from '@/components/ui/toast';
import { useToast } from '@/components/ui/toast/use-toast';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { useUserToday } from '@/composables/useUserToday';
import { formatDate, formatTime } from '@/lib/dates';
import { PRIORITIES, PRIORITY_ORDER } from '@/lib/priority';
import { RECURRENCE_ORDER, RECURRENCES } from '@/lib/recurrence';
import { REMINDERS } from '@/lib/reminders';
import { tagStyle } from '@/lib/tags';
import { clearTaskDrafts, draftKey, readDraft, removeDraft, writeDraft } from '@/lib/taskDraft';
import type { SharedData } from '@/types';
import type { Subtask, Tag, Task, TaskPriority } from '@/types/task';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { type DateValue, parseDate } from '@internationalized/date';
import { useDebounceFn, useTextareaAutosize } from '@vueuse/core';
import { CalendarIcon, Check, LoaderCircle, Plus, X } from 'lucide-vue-next';
import { computed, h, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    task?: Task;
    /** Etiquetas do utilizador, para escolher as da tarefa */
    tags?: Tag[];
}>();

const { toast } = useToast();

const isEditing = computed(() => props.task !== undefined);

// Tipos aceites pelo servidor (ver TaskRequest::ATTACHMENT_EXTENSIONS)
const ACCEPTED_FILES = '.jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip';

/**
 * Subtarefa no formulário: "id" é o da base de dados (null nas novas) e "key" só serve para a lista no ecrã.
 */
interface SubtaskField {
    key: number;
    id: number | null;
    title: string;
    completed: boolean;
}

const MAX_SUBTASKS = 30;

let nextSubtaskKey = 0;

function subtaskField(subtask: Pick<Subtask, 'title' | 'completed'> & { id: number | null }): SubtaskField {
    return { key: nextSubtaskKey++, id: subtask.id, title: subtask.title, completed: subtask.completed };
}

const form = useForm({
    title: props.task?.title ?? '',
    notes: props.task?.notes ?? '',
    due_date: props.task?.due_date ?? '',
    start_time: formatTime(props.task?.start_time),
    end_time: formatTime(props.task?.end_time),
    priority: (props.task?.priority ?? 'medium') as TaskPriority,
    completed: props.task?.completed ?? false,
    // 'none' em vez de vazio: o select não aceita valores vazios
    recurrence: (props.task?.recurrence ?? 'none') as string,
    recurrence_until: props.task?.recurrence_until?.slice(0, 10) ?? '',
    // 'none' ou os minutos de antecedência, em texto (o select trabalha com texto)
    reminder: props.task?.remind_minutes_before == null ? 'none' : String(props.task.remind_minutes_before),
    // Pela ordem em que as etiquetas aparecem no formulário (a mesma que toggleTag mantém)
    tags: (props.tags ?? []).map((tag) => tag.id).filter((id) => (props.task?.tags ?? []).some((tag) => tag.id === id)),
    subtasks: (props.task?.subtasks ?? []).map(subtaskField),
    attachments: [] as File[],
});

/**
 * Etiquetas: cada uma é um botão que liga e desliga
 */
const availableTags = computed(() => props.tags ?? []);

// Os erros chegam como "tags" ou "tags.0", "tags.1", ...: mostra-se o primeiro
const tagErrors = computed(
    () => Object.entries(form.errors as Record<string, string>).find(([key]) => key === 'tags' || key.startsWith('tags.'))?.[1],
);

/**
 * Subtarefas: uma linha por passo, com caixa de concluída, texto e botão de remover
 */
function focusSubtask(index: number) {
    nextTick(() => document.getElementById(`subtask-${form.subtasks[index]?.key}`)?.focus());
}

function addSubtask(after = form.subtasks.length - 1) {
    if (form.subtasks.length >= MAX_SUBTASKS) return;

    form.subtasks.splice(after + 1, 0, subtaskField({ id: null, title: '', completed: false }));
    focusSubtask(after + 1);
}

function removeSubtask(index: number) {
    form.subtasks.splice(index, 1);

    // O foco não se perde: vai para a linha seguinte, a anterior ou o botão de adicionar
    if (form.subtasks.length > 0) {
        focusSubtask(Math.min(index, form.subtasks.length - 1));
    } else {
        nextTick(() => document.getElementById('add-subtask')?.focus());
    }
}

// O botão de limpar desaparece ao ser usado: o foco passa para o campo, em vez de se perder
function clearRecurrenceUntil() {
    form.recurrence_until = '';
    document.getElementById('recurrence_until')?.focus();
}

// Repetição tal como o servidor a espera: vazia se a tarefa não se repete, e nesse caso sem data de fim
function recurrencePayload() {
    const repeats = form.recurrence !== 'none';

    return {
        recurrence: repeats ? form.recurrence : '',
        recurrence_until: repeats ? form.recurrence_until : '',
        // Vazio = sem lembrete
        remind_minutes_before: form.reminder === 'none' ? '' : form.reminder,
    };
}

// Linhas deixadas em branco não são enviadas
function subtasksPayload() {
    return form.subtasks.filter((subtask) => subtask.title.trim() !== '').map(({ id, title, completed }) => ({ id, title: title.trim(), completed }));
}

// Os erros chegam como "subtasks" ou "subtasks.0.title", ...: mostra-se o primeiro
const subtaskErrors = computed(
    () => Object.entries(form.errors as Record<string, string>).find(([key]) => key === 'subtasks' || key.startsWith('subtasks.'))?.[1],
);

// A lista segue sempre a ordem das etiquetas disponíveis: desligar e voltar a ligar uma etiqueta
// deixa o formulário igual ao que estava, sem contar como alteração
function toggleTag(id: number) {
    const chosen = form.tags.includes(id) ? form.tags.filter((tagId) => tagId !== id) : [...form.tags, id];

    form.tags = availableTags.value.map((tag) => tag.id).filter((tagId) => chosen.includes(tagId));
}

// Uma etiqueta apagada noutro separador deixa de poder ser escolhida, e também de ser enviada
watch(availableTags, (tags) => {
    const known = form.tags.filter((id) => tags.some((tag) => tag.id === id));

    if (known.length !== form.tags.length) {
        form.tags = known;
    }
});

/**
 * Rascunho: o que se escreve fica guardado no separador (sem os anexos) e é recuperado
 * se a página for recarregada ou se se voltar a ela. Apaga-se ao guardar a tarefa e ao sair sem guardar.
 */
const userId = usePage<SharedData>().props.auth.user.id;
const draftName = draftKey(userId, props.task?.id);
const draftBasis = () => props.task?.updated_at ?? null;

// Rascunhos deixados no separador por outra conta não ficam à espera
clearTaskDrafts(userId);

// Enquanto está a true nada é escrito: uma gravação atrasada não pode ressuscitar um rascunho acabado de apagar
let draftLocked = false;
let draftRestored = false;
// Os valores vieram do assistente de IA (criação rápida), não de algo que o utilizador escreveu aqui
let draftFromAssistant = false;

const savedDraft = readDraft(draftName);

if (savedDraft && savedDraft.basis === draftBasis()) {
    form.title = savedDraft.title;
    form.notes = savedDraft.notes;
    form.due_date = savedDraft.due_date;
    form.start_time = savedDraft.start_time;
    form.end_time = savedDraft.end_time;
    form.priority = savedDraft.priority;
    form.completed = savedDraft.completed;
    form.recurrence = savedDraft.recurrence ?? 'none';
    form.recurrence_until = savedDraft.recurrence_until ?? '';
    form.reminder = savedDraft.reminder ?? 'none';
    draftFromAssistant = savedDraft.source === 'assistant';
    // Rascunhos antigos não têm etiquetas; as que entretanto foram apagadas ficam de fora
    form.tags = (savedDraft.tags ?? []).filter((id) => (props.tags ?? []).some((tag) => tag.id === id));
    // As linhas que já existiam ficam com a mesma "key": assim, desfazer as alterações deixa o formulário igual ao inicial
    const initialKeys = new Map(form.subtasks.map((subtask) => [subtask.id, subtask.key]));

    form.subtasks = (savedDraft.subtasks ?? []).map((subtask) => {
        const field = subtaskField(subtask);
        const key = subtask.id === null ? undefined : initialKeys.get(subtask.id);

        if (key !== undefined) {
            field.key = key;
            initialKeys.delete(subtask.id);
        }

        return field;
    });
    draftRestored = true;
} else if (savedDraft) {
    // Escrito sobre uma versão anterior da tarefa: já não serve
    removeDraft(draftName);
}

const saveDraft = useDebounceFn(() => {
    if (draftLocked) return;

    if (!form.isDirty) {
        removeDraft(draftName);
        return;
    }

    writeDraft(draftName, {
        title: form.title,
        notes: form.notes,
        due_date: form.due_date,
        start_time: form.start_time,
        end_time: form.end_time,
        priority: form.priority,
        completed: form.completed,
        recurrence: form.recurrence,
        recurrence_until: form.recurrence_until,
        reminder: form.reminder,
        tags: form.tags,
        subtasks: form.subtasks.map(({ id, title, completed }) => ({ id, title, completed })),
        basis: draftBasis(),
    });
}, 400);

// Observa o estado e não os eventos dos campos: a data e os selects mudam sem evento "input"
watch(
    () => [
        form.title,
        form.notes,
        form.due_date,
        form.start_time,
        form.end_time,
        form.priority,
        form.completed,
        form.recurrence,
        form.recurrence_until,
        form.reminder,
        form.tags,
        form.subtasks,
    ],
    saveDraft,
    { deep: true },
);

function discardDraft() {
    draftLocked = true;
    removeDraft(draftName);
}

function resumeDrafts() {
    nextTick(() => {
        draftLocked = false;
    });
}

/**
 * Um rascunho recuperado enche o formulário com valores que não estão guardados. Diz-se isso
 * num aviso, com um botão para voltar aos valores originais.
 */
function discardRestoredDraft() {
    discardDraft();
    form.reset();
    form.clearErrors();
    fileInputKey.value++;
    resumeDrafts();
}

let restoredNotice: { dismiss: () => void } | null = null;

onMounted(() => {
    if (!draftRestored) return;

    restoredNotice = toast({
        title: draftFromAssistant ? 'Tarefa preenchida pela IA' : 'Rascunho recuperado',
        description: draftFromAssistant ? 'Confirme os dados e guarde a tarefa.' : 'Recuperámos o que escreveu e não chegou a guardar.',
        duration: 8000,
        action: h(
            ToastAction,
            {
                altText: draftFromAssistant ? 'Descartar a tarefa preenchida pela IA' : 'Descartar o rascunho recuperado',
                onClick: discardRestoredDraft,
            },
            () => 'Descartar',
        ),
    });
});

// O aviso não sobrevive ao formulário: fora dele, "Descartar" já não teria efeito
onBeforeUnmount(() => restoredNotice?.dismiss());

/**
 * Aviso ao sair com alterações por guardar (também durante o envio, para não se perder um carregamento a meio).
 * Ao confirmar a saída deixa de se escrever o rascunho, mas ele só é apagado quando a página muda mesmo:
 * se a visita falhar (sem rede, por exemplo) continua tudo como estava.
 */
const { leaveDialogOpen, confirmLeave, cancelLeave } = useLeaveGuard(() => form.isDirty, {
    onConfirm: () => {
        draftLocked = true;
    },
    onLeft: () => {
        // Fecha de novo as escritas: uma gravação atrasada não pode repor o rascunho depois de se sair
        draftLocked = true;
        removeDraft(draftName);
    },
    onFailed: () => {
        draftLocked = false;
        saveDraft();
    },
});

/**
 * As notas crescem com o texto. Vazias mantêm a altura mínima do componente, por isso em repouso nada muda.
 */
const notesField = ref<InstanceType<typeof Textarea> | null>(null);

useTextareaAutosize({
    element: computed(() => notesField.value?.$el as HTMLTextAreaElement | undefined),
    input: computed(() => form.notes),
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
        form.transform((data) => ({ ...data, ...recurrencePayload(), subtasks: subtasksPayload(), _method: 'put' })).post(
            route('tasks.update', props.task.id),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast({ title: 'Tarefa atualizada!', description: `A tarefa "${form.title}" foi editada.` });
                    restoredNotice?.dismiss();
                    discardDraft();
                    clearNewAttachments();
                    // As subtarefas novas já têm id: o formulário passa a usar as que o servidor devolveu
                    form.subtasks = (props.task?.subtasks ?? []).map(subtaskField);
                    form.defaults();
                    resumeDrafts();
                },
            },
        );

        return;
    }

    form.transform((data) => ({
        title: data.title,
        notes: data.notes,
        due_date: data.due_date,
        start_time: data.start_time,
        end_time: data.end_time,
        priority: data.priority,
        ...recurrencePayload(),
        tags: data.tags,
        subtasks: subtasksPayload(),
        attachments: data.attachments,
    })).post(route('tasks.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            toast({ title: 'Tarefa criada com sucesso!', description: `A tarefa "${form.title}" foi adicionada.` });
            // O "Descartar" do aviso de rascunho recuperado já não pode apagar o que se escrever a seguir
            restoredNotice?.dismiss();
            discardDraft();
            form.reset();
            fileInputKey.value++;
            resumeDrafts();
        },
    });
}
</script>

<template>
    <!-- Duas colunas em ecrãs largos: à esquerda o conteúdo da tarefa, à direita quando e como -->
    <!-- A margem de scroll evita que um campo focado pelo teclado fique escondido atrás da barra de ações -->
    <form
        @submit.prevent="submit"
        class="grid gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start [&_:is(input,button,textarea)]:scroll-mb-28"
    >
        <div class="flex min-w-0 flex-col gap-5">
            <section class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <!-- Título -->
                <div class="grid gap-2">
                    <Label for="title">Título</Label>
                    <Input id="title" type="text" v-model="form.title" placeholder="Digite o título da tarefa" required />
                    <InputError :message="form.errors.title" />
                </div>
                <!-- Notas -->
                <div class="grid gap-2">
                    <Label for="notes">Notas</Label>
                    <Textarea ref="notesField" id="notes" v-model="form.notes" placeholder="Notas (opcional)" rows="3" />
                    <InputError :message="form.errors.notes" />
                </div>
            </section>
            <section class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <!-- Subtarefas -->
                <div class="grid gap-2">
                    <!-- Durante o envio a lista fica bloqueada: no fim é substituída pela que o servidor devolve -->
                    <p id="subtasks_label" class="text-sm font-medium leading-none">Subtarefas</p>
                    <ul v-if="form.subtasks.length > 0" class="grid gap-2" aria-labelledby="subtasks_label">
                        <li v-for="(subtask, index) in form.subtasks" :key="subtask.key" class="flex items-center gap-2">
                            <input
                                v-model="subtask.completed"
                                type="checkbox"
                                :disabled="form.processing"
                                class="h-4 w-4 shrink-0 rounded border-input accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :aria-label="`Subtarefa ${index + 1} concluída`"
                            />
                            <!-- Enter acrescenta uma linha a seguir, em vez de enviar o formulário -->
                            <Input
                                :id="`subtask-${subtask.key}`"
                                v-model="subtask.title"
                                type="text"
                                maxlength="255"
                                placeholder="O que há a fazer"
                                :disabled="form.processing"
                                :aria-label="`Subtarefa ${index + 1}`"
                                @keydown.enter.prevent="!$event.isComposing && addSubtask(index)"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :disabled="form.processing"
                                :aria-label="`Remover a subtarefa ${index + 1}`"
                                @click="removeSubtask(index)"
                            >
                                <X class="h-4 w-4" aria-hidden="true" />
                            </Button>
                        </li>
                    </ul>
                    <div>
                        <Button
                            id="add-subtask"
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="form.processing || form.subtasks.length >= MAX_SUBTASKS"
                            @click="addSubtask()"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            Adicionar subtarefa
                        </Button>
                    </div>
                    <InputError :message="subtaskErrors" />
                </div>
            </section>
            <section class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <!-- Anexos existentes (só na edição) -->
                <div v-if="isEditing" class="grid gap-2">
                    <p class="text-sm font-medium leading-none">Anexos</p>
                    <p v-if="existingFiles.length < 1" class="text-sm text-muted-foreground">Não existem anexos nesta tarefa</p>
                    <ul v-else class="space-y-1">
                        <li
                            v-for="file in existingFiles"
                            :key="file.id"
                            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background px-3 py-2 text-sm"
                        >
                            <a :href="route('tasks.files.download', file.id)" class="min-w-0 truncate font-medium text-primary hover:underline">
                                {{ file.filename }}
                            </a>
                            <button
                                type="button"
                                class="shrink-0 text-danger hover:underline"
                                :aria-label="`Eliminar o anexo ${file.filename}`"
                                @click="deleteFile(file.id)"
                            >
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
            </section>
        </div>

        <div class="flex min-w-0 flex-col gap-5">
            <section class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-semibold">Quando</h2>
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
                                    class="min-w-0 flex-1 justify-start overflow-hidden text-left font-normal"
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
                <!-- Lado a lado só quando a coluna tem largura para isso: entre lg e 2xl a coluna da direita é estreita -->
                <div class="grid items-start gap-5 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="start_time">Hora de Início</Label>
                        <div class="flex gap-2">
                            <Input id="start_time" type="time" v-model="form.start_time" />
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
                            <Input id="end_time" type="time" v-model="form.end_time" />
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
                <!-- Repetição -->
                <!-- Lado a lado só quando a coluna tem largura para isso: entre lg e 2xl a coluna da direita é estreita -->
                <div class="grid items-start gap-5 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="recurrence">Repetir</Label>
                        <Select v-model="form.recurrence">
                            <SelectTrigger id="recurrence">
                                <SelectValue placeholder="Não repete" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="none">Não repete</SelectItem>
                                    <SelectItem v-for="option in RECURRENCE_ORDER" :key="option" :value="option">{{
                                        RECURRENCES[option]
                                    }}</SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.recurrence" />
                    </div>

                    <!-- Só para tarefas que se repetem -->
                    <div v-if="form.recurrence !== 'none'" class="grid gap-2">
                        <Label for="recurrence_until">Repetir até (opcional)</Label>
                        <div class="flex gap-2">
                            <!-- Sem "min": uma data anterior à da tarefa recebe a mensagem da aplicação, não o balão de validação do browser -->
                            <Input id="recurrence_until" type="date" v-model="form.recurrence_until" />
                            <Button
                                v-if="form.recurrence_until"
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label="Limpar a data de fim da repetição"
                                @click="clearRecurrenceUntil"
                            >
                                <X class="h-4 w-4" aria-hidden="true" />
                            </Button>
                        </div>
                        <InputError :message="form.errors.recurrence_until" />
                    </div>
                    <p v-if="form.recurrence !== 'none'" class="text-sm text-muted-foreground sm:col-span-2 lg:col-span-1 2xl:col-span-2">
                        Ao concluir a tarefa, é criada a ocorrência seguinte, com as mesmas etiquetas e subtarefas.
                    </p>
                </div>
                <!-- Lembrete -->
                <div class="grid gap-2">
                    <Label for="reminder">Lembrete</Label>
                    <Select v-model="form.reminder">
                        <SelectTrigger id="reminder">
                            <SelectValue placeholder="Sem lembrete" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="none">Sem lembrete</SelectItem>
                                <SelectItem v-for="reminder in REMINDERS" :key="reminder.minutes" :value="String(reminder.minutes)">{{
                                    reminder.label
                                }}</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                    <p v-if="form.reminder !== 'none'" class="text-sm text-muted-foreground">
                        {{ form.start_time ? 'Conta a partir da hora de início.' : 'Sem hora de início, a tarefa conta como às 09:00.' }}
                        <!-- Sem link: sair daqui a meio de uma tarefa abria o aviso de alterações por guardar -->
                        Chega por email e, se as tiver ativado em Definições, por notificação.
                    </p>
                    <InputError :message="(form.errors as Record<string, string>).remind_minutes_before" />
                </div>
            </section>
            <section class="flex flex-col gap-5 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-semibold">Organização</h2>
                <!-- Prioridade -->
                <div class="grid gap-2">
                    <Label for="priority">Prioridade</Label>
                    <Select v-model="form.priority">
                        <SelectTrigger id="priority">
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
                        <SelectTrigger id="completed">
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
                <!-- Etiquetas -->
                <div class="grid gap-2">
                    <p id="tags_label" class="text-sm font-medium leading-none">Etiquetas</p>
                    <div v-if="availableTags.length > 0" class="flex flex-wrap gap-2" role="group" aria-labelledby="tags_label">
                        <!-- A escolha não depende só da cor: há o visto e aria-pressed -->
                        <button
                            v-for="tag in availableTags"
                            :key="tag.id"
                            type="button"
                            class="inline-flex max-w-full items-center gap-1 rounded-full border px-3 py-1 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            :class="
                                form.tags.includes(tag.id)
                                    ? [tagStyle(tag.color).chip, 'border-transparent']
                                    : 'border-input text-muted-foreground hover:bg-accent'
                            "
                            :aria-pressed="form.tags.includes(tag.id)"
                            @click="toggleTag(tag.id)"
                        >
                            <Check v-if="form.tags.includes(tag.id)" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            <span class="truncate">{{ tag.name }}</span>
                        </button>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="availableTags.length === 0">Ainda não tem etiquetas. </template>
                        <Link :href="route('tags.index')" class="underline underline-offset-4 hover:text-foreground">
                            {{ availableTags.length === 0 ? 'Criar etiquetas' : 'Gerir etiquetas' }}
                        </Link>
                    </p>
                    <InputError :message="tagErrors" />
                </div>
            </section>
        </div>

        <!-- Ações -->
        <!-- Fica colada ao fundo do ecrã: guardar está sempre à mão, por comprido que o formulário seja.
             No telemóvel fica acima da barra de navegação inferior. -->
        <div class="sticky bottom-16 z-10 flex gap-3 rounded-xl border border-border bg-card p-3 shadow-md min-[769px]:bottom-4 lg:col-span-2">
            <Button variant="outline" class="flex-1 sm:flex-none" as-child>
                <Link :href="route('tasks.index')" prefetch>Ir para as tarefas</Link>
            </Button>
            <Button type="submit" class="flex-1 sm:ml-auto sm:flex-none sm:px-8" :disabled="form.processing">
                <!-- Só visível enquanto o pedido corre -->
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                {{ isEditing ? 'Atualizar Tarefa' : 'Guardar tarefa' }}
            </Button>
        </div>
    </form>

    <!-- Só aparece ao tentar sair com alterações por guardar -->
    <LeaveConfirmDialog v-model:open="leaveDialogOpen" @confirm="confirmLeave" @cancel="cancelLeave" />
</template>
