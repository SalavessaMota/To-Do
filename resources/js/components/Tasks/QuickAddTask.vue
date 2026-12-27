<script setup lang="ts">
/**
 * Criação rápida de tarefas em linguagem natural: o utilizador escreve uma frase, o assistente de IA
 * devolve os campos da tarefa e abre-se o formulário de nova tarefa já preenchido, para confirmar.
 * Nada é guardado sem essa confirmação.
 */
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { draftKey, readDraft, writeDraft } from '@/lib/taskDraft';
import type { SharedData } from '@/types';
import type { TaskPriority } from '@/types/task';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { LoaderCircle, Sparkles } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref } from 'vue';

interface ParsedTask {
    title: string;
    notes: string;
    due_date: string;
    start_time: string;
    end_time: string;
    priority: TaskPriority;
    recurrence: string;
}

const userId = usePage<SharedData>().props.auth.user.id;

const text = ref('');
const loading = ref(false);
const error = ref('');

// Há uma tarefa nova por guardar (escrita à mão no formulário): pergunta-se antes de a substituir
const pendingDraft = ref(false);

// Uma resposta que chega depois de se sair desta página já não faz nada: não substitui o que o
// utilizador entretanto esteja a escrever nem o leva para outro sítio
let mounted = true;

onBeforeUnmount(() => {
    mounted = false;
});

function showError(message: string) {
    error.value = message;

    // O foco volta ao campo, para se corrigir a frase e tentar de novo
    nextTick(() => document.getElementById('quick-add')?.focus());
}

function submit() {
    if (loading.value || text.value.trim() === '') return;

    error.value = '';

    const existing = readDraft(draftKey(userId));

    // Um rascunho que veio do próprio assistente pode ser substituído; um escrito à mão não, sem perguntar
    if (existing && existing.source !== 'assistant') {
        pendingDraft.value = true;

        return;
    }

    parse();
}

function replaceDraft() {
    pendingDraft.value = false;
    parse();
}

function openDraft() {
    pendingDraft.value = false;
    router.visit(route('tasks.create'));
}

async function parse() {
    loading.value = true;

    try {
        const { data } = await axios.post<{ task: ParsedTask | null; message?: string }>(route('tasks.parse'), { text: text.value });

        if (!mounted) return;

        if (!data.task) {
            loading.value = false;
            showError(data.message ?? 'Não foi possível perceber a tarefa.');

            return;
        }

        // O formulário de nova tarefa abre com estes valores, tal como abre com um rascunho por guardar
        const saved = writeDraft(draftKey(userId), {
            ...data.task,
            completed: false,
            tags: [],
            subtasks: [],
            reminder: 'none',
            recurrence_until: '',
            basis: null,
            source: 'assistant',
        });

        if (!saved) {
            loading.value = false;
            showError('Não foi possível abrir o formulário preenchido neste browser. Crie a tarefa em "Nova Tarefa".');

            return;
        }

        // O botão fica bloqueado até a página mudar, para um segundo clique não fazer outro pedido
        router.visit(route('tasks.create'), {
            onFinish: () => {
                loading.value = false;
            },
        });
    } catch (exception) {
        if (!mounted) return;

        loading.value = false;

        const status = axios.isAxiosError(exception) ? exception.response?.status : undefined;

        // Sessão ou token expirados: recarregar leva à página de entrada (ou traz um token novo)
        if (status === 401 || status === 419) {
            window.location.reload();

            return;
        }

        // Só nestas respostas o texto do servidor é uma mensagem em português feita para ser mostrada
        const message =
            status !== undefined && [422, 429, 503].includes(status) && axios.isAxiosError(exception) ? exception.response?.data?.message : undefined;

        showError(
            typeof message === 'string' && message !== ''
                ? message
                : status === undefined
                  ? 'Sem ligação à internet. Verifique a ligação e tente novamente.'
                  : 'O assistente não está disponível neste momento. Pode criar a tarefa à mão.',
        );
    }
}
</script>

<template>
    <form class="flex flex-col gap-2" @submit.prevent="submit">
        <label for="quick-add" class="text-sm font-medium">Criar uma tarefa com uma frase</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <!-- readonly e não disabled enquanto o pedido corre: o campo mantém o foco -->
            <Input
                id="quick-add"
                v-model="text"
                type="text"
                maxlength="500"
                placeholder="Ex.: Dentista amanhã às 15h, levar o cartão"
                :readonly="loading"
                :aria-describedby="error ? 'quick-add-error' : 'quick-add-hint'"
                :aria-invalid="error !== ''"
            />
            <Button type="submit" class="shrink-0" :disabled="loading || text.trim() === ''">
                <LoaderCircle v-if="loading" class="h-4 w-4 animate-spin" aria-hidden="true" />
                <Sparkles v-else class="h-4 w-4" aria-hidden="true" />
                Preencher com IA
            </Button>
        </div>

        <!-- Só aparece se houver uma tarefa nova por guardar -->
        <div v-if="pendingDraft" class="flex flex-col gap-2 rounded-md border p-3 text-sm" role="alert">
            <p>Tem uma tarefa nova por guardar. Se continuar, o que escreveu nela é substituído.</p>
            <div class="flex flex-wrap gap-2">
                <Button type="button" size="sm" variant="outline" @click="openDraft">Abrir essa tarefa</Button>
                <Button type="button" size="sm" @click="replaceDraft">Substituir</Button>
            </div>
        </div>

        <!-- role="alert": o erro é lido quando aparece -->
        <p v-else-if="error" id="quick-add-error" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ error }}</p>
        <p v-else id="quick-add-hint" class="text-sm text-muted-foreground">
            A IA preenche o formulário; a tarefa só é criada depois de a confirmar.
        </p>

        <!-- Para leitores de ecrã: o indicador do botão é só visual -->
        <p class="sr-only" role="status">{{ loading ? 'A interpretar a frase...' : '' }}</p>
    </form>
</template>
