<script setup lang="ts">
import QuickAddTask from '@/components/Tasks/QuickAddTask.vue';
import TaskChart from '@/components/Tasks/TaskChart.vue';
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast/use-toast';
import { useTaskActions } from '@/composables/useTaskActions';
import { useUserToday } from '@/composables/useUserToday';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate } from '@/lib/dates';
import type { BreadcrumbItem } from '@/types';
import type { Task } from '@/types/task';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { CalendarCheck, Loader2 } from 'lucide-vue-next';
import { ref } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Início', href: '/dashboard' }];

const props = defineProps<{
    todayTasks: Task[];
    uncompletedPastTasks: Task[];
    futureTasks: Task[];
    chartData: { date: string; high: number; medium: number; low: number }[];
    suggestionDefaults: { city: string; interests: string };
}>();

const { toast } = useToast();

const { toggleTask, deleteTask, moveOverdueToToday } = useTaskActions();

// Enquanto o pedido corre, o botão fica bloqueado e mostra o indicador
const movingOverdue = ref(false);

async function moveAllToToday() {
    movingOverdue.value = true;

    try {
        await moveOverdueToToday();
    } finally {
        movingOverdue.value = false;
    }
}

/**
 * Sugestões baseadas em cidade e interesses
 */
// O formulário vem preenchido com a última cidade e os últimos interesses usados
const city = ref(props.suggestionDefaults.city);
const interests = ref(props.suggestionDefaults.interests);
const suggestions = ref<string[]>([]);
const suggestionsMessage = ref('');
const suggestionsFailed = ref(false);
const loadingSuggestions = ref(false);

const GENERIC_ERROR = 'Não foi possível obter sugestões. Tente novamente mais tarde.';

// Só se mostra o texto do servidor nas respostas previstas, que vêm em português.
// Noutros erros (sessão expirada, erro interno) o texto seria uma mensagem técnica em inglês.
function serverMessage(error: unknown): string | undefined {
    if (!axios.isAxiosError(error) || ![422, 429, 503].includes(error.response?.status ?? 0)) {
        return undefined;
    }

    // Num erro de validação mostra-se o primeiro erro de campo, não o resumo ("... e mais 1 erros")
    const fieldErrors = error.response?.data?.errors as Record<string, string[]> | undefined;
    const message = (fieldErrors && Object.values(fieldErrors)[0]?.[0]) ?? error.response?.data?.message;

    return typeof message === 'string' && message !== '' ? message : undefined;
}

/**
 * O servidor responde com 200 e a lista (com uma mensagem se vier vazia), ou com um erro
 * que traz sempre "message": 422 dados inválidos, 429 em período de espera, 503 serviço indisponível.
 */
async function getSuggestions() {
    loadingSuggestions.value = true;
    suggestionsMessage.value = '';
    suggestionsFailed.value = false;

    try {
        const { data } = await axios.post<{ suggestions: string[]; message?: string }>(route('suggestions'), {
            city: city.value,
            interests: interests.value,
        });

        suggestions.value = data.suggestions;
        suggestionsMessage.value = data.message ?? '';

        // O pedido guarda a cidade e os interesses no perfil: as páginas pedidas em antecipação ficaram desatualizadas
        router.flushAll();
    } catch (error) {
        suggestions.value = [];
        suggestionsFailed.value = true;
        suggestionsMessage.value = serverMessage(error) ?? GENERIC_ERROR;
    } finally {
        loadingSuggestions.value = false;
    }
}

/**
 * Criar uma nova tarefa a partir de uma sugestão
 */
const addingSuggestion = ref<string | null>(null);

function createTaskFromSuggestion(suggestion: string) {
    router.post(
        route('tasks.store'),
        { title: suggestion, due_date: userToday, priority: 'medium' },
        {
            preserveScroll: true,
            onStart: () => (addingSuggestion.value = suggestion),
            // O aviso só aparece depois de a tarefa ter sido mesmo criada
            onSuccess: () => toast({ title: 'Tarefa adicionada!', description: `"${suggestion}" foi adicionada à sua lista de tarefas.` }),
            onError: (errors) =>
                toast({
                    title: 'Não foi possível adicionar a tarefa.',
                    description: Object.values(errors)[0],
                    variant: 'destructive',
                }),
            onFinish: () => (addingSuggestion.value = null),
        },
    );
}

// Data de hoje formatada (ex: 28/03), no fuso horário do perfil
const userToday = useUserToday();
const todayFormatted = formatDate(userToday, 'short');
</script>

<template>
    <Head title="Início" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
            <h1 class="sr-only">Início</h1>

            <!-- Criação rápida: uma frase, e o formulário abre preenchido -->
            <div class="motion-rise rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                <QuickAddTask />
            </div>

            <!-- Secção principal de tarefas -->
            <!-- min-w-0: sem isto as colunas da grelha crescem com o conteúdo e a página ganha scroll horizontal -->
            <!-- motion-stagger: ao abrir a página os três painéis entram em sequência; o gráfico e as sugestões vêm a seguir -->
            <div class="motion-stagger grid auto-rows-min gap-6 xl:grid-cols-3">
                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel
                        title="Tarefas por concluir (dias anteriores)"
                        :tasks="uncompletedPastTasks"
                        @toggle="toggleTask"
                        @delete="deleteTask"
                    >
                        <template #actions>
                            <Button variant="outline" size="sm" :disabled="movingOverdue" @click="moveAllToToday">
                                <Loader2 v-if="movingOverdue" class="h-4 w-4 animate-spin" aria-hidden="true" />
                                <CalendarCheck v-else class="h-4 w-4" aria-hidden="true" />
                                Passar todas para hoje
                            </Button>
                        </template>
                    </TaskListPanel>
                </div>

                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel :title="`Tarefas para hoje (${todayFormatted})`" :tasks="todayTasks" @toggle="toggleTask" @delete="deleteTask" />
                </div>

                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel title="Tarefas futuras" :tasks="futureTasks" @toggle="toggleTask" @delete="deleteTask" />
                </div>
            </div>

            <!-- Gráfico de tarefas da semana -->
            <div
                class="motion-rise motion-delay-3 flex w-full min-w-0 flex-col items-center justify-center rounded-xl border border-zinc-300 p-4 dark:border-zinc-700"
            >
                <h2 class="mb-4 text-center text-xl font-semibold">A sua semana</h2>
                <TaskChart :chart-data="chartData" />
            </div>

            <!-- Secção de sugestões personalizadas -->
            <div class="motion-rise motion-delay-4 content-center rounded-xl border border-zinc-300 px-4 py-6 dark:border-zinc-700">
                <h2 class="my-4 text-center text-xl font-semibold">Sem planos para hoje?</h2>
                <p class="mb-4 text-center">Descubra as nossas sugestões, feitas à sua medida!</p>

                <form @submit.prevent="getSuggestions" class="mx-auto max-w-md space-y-4">
                    <div>
                        <label for="city" class="mb-1 block text-sm font-medium text-gray-800 dark:text-gray-300">Cidade</label>
                        <input
                            id="city"
                            v-model="city"
                            type="text"
                            class="w-full rounded border p-2 dark:bg-zinc-800 dark:text-white"
                            placeholder="Ex: Lisboa"
                            maxlength="100"
                            required
                        />
                    </div>

                    <div>
                        <label for="interests" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Interesses</label>
                        <input
                            id="interests"
                            v-model="interests"
                            type="text"
                            class="w-full rounded border p-2 dark:bg-zinc-800 dark:text-white"
                            placeholder="Ex: arte, natureza, comida"
                            maxlength="255"
                            required
                        />
                    </div>

                    <Button type="submit" class="w-full" :disabled="loadingSuggestions">
                        <template v-if="loadingSuggestions">
                            <Loader2 class="mr-2 h-4 w-4 animate-spin" aria-hidden="true" />
                            A carregar...
                        </template>
                        <template v-else> Obter sugestões </template>
                    </Button>

                    <!-- Erros a vermelho; avisos (por exemplo, sem sugestões para estes dados) em tom neutro -->
                    <p
                        v-if="suggestionsMessage"
                        :role="suggestionsFailed ? 'alert' : 'status'"
                        class="text-center text-sm"
                        :class="suggestionsFailed ? 'text-red-600 dark:text-red-500' : 'text-gray-600 dark:text-gray-400'"
                    >
                        {{ suggestionsMessage }}
                    </p>
                </form>

                <!-- Sugestões apresentadas. A região aria-live existe sempre, para o leitor de ecrã anunciar o que lá aparecer. -->
                <div aria-live="polite">
                    <!-- Enquanto o pedido corre, cinco blocos ocupam o lugar das sugestões (só visíveis durante o carregamento) -->
                    <div v-if="loadingSuggestions" class="mt-6 rounded-xl bg-gray-100 p-4 dark:bg-zinc-900" aria-hidden="true">
                        <Skeleton class="mb-4 h-6 w-48 bg-gray-300 dark:bg-zinc-700" />
                        <div class="space-y-2">
                            <Skeleton v-for="row in 5" :key="row" class="h-14 w-full rounded-xl bg-white dark:bg-zinc-800" />
                        </div>
                    </div>
                    <div v-else-if="suggestions.length" class="mt-6 rounded-xl bg-gray-100 p-4 dark:bg-zinc-900">
                        <h3 class="mb-2 font-semibold">Sugestões para hoje:</h3>
                        <p class="my-2 text-center text-xs italic text-gray-500">
                            As sugestões são geradas automaticamente e podem não ser 100% precisas ou disponíveis na sua cidade.
                        </p>

                        <ul class="space-y-2">
                            <li
                                v-for="(suggestion, index) in suggestions"
                                :key="index"
                                class="flex flex-col gap-3 rounded-xl bg-white p-4 dark:bg-zinc-800 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <!-- Em ecrãs estreitos o botão passa para baixo do texto, em vez de o espremer e sair da caixa -->
                                <span class="min-w-0 break-words text-gray-800 dark:text-gray-200">{{ suggestion }}</span>

                                <Button
                                    class="shrink-0 self-start sm:self-auto"
                                    :aria-label="`Adicionar '${suggestion}' como tarefa`"
                                    :disabled="addingSuggestion !== null"
                                    @click="createTaskFromSuggestion(suggestion)"
                                    size="sm"
                                >
                                    Adicionar como tarefa
                                </Button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
