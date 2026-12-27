<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import QuickAddTask from '@/components/Tasks/QuickAddTask.vue';
import TaskChart from '@/components/Tasks/TaskChart.vue';
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast/use-toast';
import { useTaskActions } from '@/composables/useTaskActions';
import { useUserToday } from '@/composables/useUserToday';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate } from '@/lib/dates';
import type { BreadcrumbItem, SharedData } from '@/types';
import type { Task } from '@/types/task';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { CalendarCheck, CalendarClock, CircleAlert, Loader2, Plus, Sparkles, Sun } from 'lucide-vue-next';
import { computed, ref } from 'vue';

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
const todayLong = formatDate(userToday, 'full');

// Primeiro nome, para a saudação
const firstName = computed(() => usePage<SharedData>().props.auth.user.name.trim().split(/\s+/)[0]);

/**
 * Resumo no topo: o que há para hoje, o que ficou para trás e o que vem a seguir
 */
const stats = computed(() => [
    {
        label: 'Para hoje',
        value: props.todayTasks.length,
        hint:
            props.todayTasks.length === 0
                ? 'Nada marcado'
                : `${props.todayTasks.filter((task) => task.completed).length} de ${props.todayTasks.length} concluídas`,
        icon: Sun,
        tone: 'bg-accent text-accent-foreground',
    },
    {
        label: 'Atrasadas',
        value: props.uncompletedPastTasks.length,
        hint: props.uncompletedPastTasks.length === 0 ? 'Tudo em dia' : 'De dias anteriores',
        icon: CircleAlert,
        tone: props.uncompletedPastTasks.length === 0 ? 'bg-muted text-muted-foreground' : 'bg-destructive/10 text-danger',
    },
    {
        label: 'Próximas',
        value: props.futureTasks.length,
        hint: 'Nos próximos dias',
        icon: CalendarClock,
        tone: 'bg-muted text-muted-foreground',
    },
]);
</script>

<template>
    <Head title="Início" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6">
            <!-- Sem botão de nova tarefa aqui: está sempre na barra lateral e, no telemóvel, na barra inferior -->
            <PageHeader :title="`Olá, ${firstName}`" :description="todayLong" />

            <!-- Resumo em números -->
            <!-- No telemóvel os três cabem lado a lado, mais compactos e sem a frase de apoio -->
            <ul class="motion-stagger grid grid-cols-3 gap-2 sm:gap-3" aria-label="Resumo">
                <li
                    v-for="stat in stats"
                    :key="stat.label"
                    class="flex flex-col gap-2 rounded-xl border border-border bg-card p-3 shadow-sm sm:flex-row sm:items-center sm:gap-3 sm:p-4"
                >
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg sm:h-10 sm:w-10" :class="stat.tone">
                        <component :is="stat.icon" class="h-5 w-5" aria-hidden="true" />
                    </span>
                    <p class="min-w-0">
                        <span class="block text-sm text-muted-foreground">{{ stat.label }}</span>
                        <span class="flex items-baseline gap-2">
                            <!-- Quando o número muda (não ao abrir a página), dá um pequeno salto -->
                            <Transition name="motion-bump">
                                <span :key="stat.value" class="inline-block text-2xl font-semibold tabular-nums text-foreground">{{
                                    stat.value
                                }}</span>
                            </Transition>
                            <span class="hidden truncate text-xs text-muted-foreground sm:inline">{{ stat.hint }}</span>
                        </span>
                    </p>
                </li>
            </ul>

            <!-- Criação rápida: uma frase, e o formulário abre preenchido -->
            <div class="motion-rise rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <QuickAddTask />
            </div>

            <!-- Painéis de tarefas -->
            <!-- min-w-0: sem isto as colunas da grelha crescem com o conteúdo e a página ganha scroll horizontal -->
            <!-- motion-stagger: ao abrir a página os três painéis entram em sequência; o gráfico e as sugestões vêm a seguir -->
            <!-- Os cartões de cada linha têm a mesma altura: o fundo fica alinhado -->
            <div class="motion-stagger grid gap-4 xl:grid-cols-3">
                <div class="min-w-0">
                    <TaskListPanel
                        title="Para hoje"
                        :tasks="todayTasks"
                        :show-date="false"
                        is-today
                        card
                        scroll
                        empty-message="Não tem tarefas para hoje."
                        :empty-icon="Sun"
                        @toggle="toggleTask"
                        @delete="deleteTask"
                    />
                </div>

                <div class="min-w-0">
                    <TaskListPanel
                        title="Atrasadas"
                        :tasks="uncompletedPastTasks"
                        card
                        scroll
                        empty-message="Não tem tarefas atrasadas."
                        @toggle="toggleTask"
                        @delete="deleteTask"
                    >
                        <template #actions>
                            <Button variant="outline" size="sm" :disabled="movingOverdue" @click="moveAllToToday">
                                <Loader2 v-if="movingOverdue" class="animate-spin" aria-hidden="true" />
                                <CalendarCheck v-else aria-hidden="true" />
                                Passar todas para hoje
                            </Button>
                        </template>
                    </TaskListPanel>
                </div>

                <div class="min-w-0">
                    <TaskListPanel
                        title="Próximas"
                        :tasks="futureTasks"
                        card
                        scroll
                        empty-message="Não tem tarefas futuras."
                        :empty-icon="CalendarClock"
                        @toggle="toggleTask"
                        @delete="deleteTask"
                    />
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-5">
                <!-- Gráfico de tarefas da semana -->
                <section
                    class="motion-rise motion-delay-3 min-w-0 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5 lg:col-span-3"
                    aria-labelledby="week-title"
                >
                    <h2 id="week-title" class="mb-4 text-sm font-semibold">A sua semana</h2>
                    <TaskChart :chart-data="chartData" />
                </section>

                <!-- Sugestões de atividades -->
                <section
                    class="motion-rise motion-delay-4 min-w-0 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5 lg:col-span-2"
                    aria-labelledby="suggestions-title"
                >
                    <h2 id="suggestions-title" class="flex items-center gap-2 text-sm font-semibold">
                        <Sparkles class="h-4 w-4 text-primary" aria-hidden="true" />
                        Sem planos para hoje?
                    </h2>
                    <p class="mb-4 mt-1 text-sm text-muted-foreground">Descubra as nossas sugestões, feitas à sua medida!</p>

                    <form class="space-y-3" @submit.prevent="getSuggestions">
                        <div class="grid gap-1.5">
                            <Label for="city">Cidade</Label>
                            <Input id="city" v-model="city" type="text" placeholder="Ex: Lisboa" maxlength="100" required />
                        </div>

                        <div class="grid gap-1.5">
                            <Label for="interests">Interesses</Label>
                            <Input id="interests" v-model="interests" type="text" placeholder="Ex: arte, natureza, comida" maxlength="255" required />
                        </div>

                        <Button type="submit" variant="secondary" class="w-full" :disabled="loadingSuggestions">
                            <template v-if="loadingSuggestions">
                                <Loader2 class="animate-spin" aria-hidden="true" />
                                A carregar...
                            </template>
                            <template v-else> Obter sugestões </template>
                        </Button>

                        <!-- Erros a vermelho; avisos (por exemplo, sem sugestões para estes dados) em tom neutro -->
                        <p
                            v-if="suggestionsMessage"
                            :role="suggestionsFailed ? 'alert' : 'status'"
                            class="text-sm"
                            :class="suggestionsFailed ? 'text-danger' : 'text-muted-foreground'"
                        >
                            {{ suggestionsMessage }}
                        </p>
                    </form>

                    <!-- Sugestões apresentadas. A região aria-live existe sempre, para o leitor de ecrã anunciar o que lá aparecer. -->
                    <div aria-live="polite">
                        <!-- Enquanto o pedido corre, cinco blocos ocupam o lugar das sugestões (só visíveis durante o carregamento) -->
                        <div v-if="loadingSuggestions" class="mt-4 space-y-2" aria-hidden="true">
                            <Skeleton v-for="row in 5" :key="row" class="h-12 w-full rounded-lg" />
                        </div>
                        <div v-else-if="suggestions.length" class="mt-4">
                            <h3 class="text-sm font-medium">Sugestões para hoje</h3>
                            <p class="mb-3 mt-0.5 text-xs text-muted-foreground">
                                As sugestões são geradas automaticamente e podem não ser 100% precisas ou disponíveis na sua cidade.
                            </p>

                            <ul class="space-y-2">
                                <li
                                    v-for="(suggestion, index) in suggestions"
                                    :key="index"
                                    class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background p-3"
                                >
                                    <span class="min-w-0 break-words text-sm">{{ suggestion }}</span>

                                    <Button
                                        class="shrink-0"
                                        variant="outline"
                                        size="icon"
                                        :aria-label="`Adicionar '${suggestion}' como tarefa`"
                                        :title="'Adicionar como tarefa'"
                                        :disabled="addingSuggestion !== null"
                                        @click="createTaskFromSuggestion(suggestion)"
                                    >
                                        <Plus aria-hidden="true" />
                                    </Button>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
