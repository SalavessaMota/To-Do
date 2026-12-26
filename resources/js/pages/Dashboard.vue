<script setup lang="ts">
import DeleteTaskDialog from '@/components/Tasks/DeleteTaskDialog.vue';
import TaskChart from '@/components/Tasks/TaskChart.vue';
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast/use-toast';
import { useTaskActions } from '@/composables/useTaskActions';
import AppLayout from '@/layouts/AppLayout.vue';
import { useUserToday } from '@/composables/useUserToday';
import { formatDate } from '@/lib/dates';
import type { BreadcrumbItem } from '@/types';
import type { Task } from '@/types/task';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { Loader2 } from 'lucide-vue-next';
import { ref } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Início', href: '/dashboard' }];

defineProps<{
    todayTasks: Task[];
    uncompletedPastTasks: Task[];
    futureTasks: Task[];
    chartData: { date: string; high: number; medium: number; low: number }[];
}>();

const { toast } = useToast();

const { toggleTask, showDeleteModal, deleting, openDeleteModal, cancelDelete, confirmDelete } = useTaskActions();

/**
 * Sugestões baseadas em cidade e interesses
 */
const city = ref('');
const interests = ref('');
const suggestions = ref<string[]>([]);
const suggestionsError = ref('');
const loadingSuggestions = ref(false);

async function getSuggestions() {
    loadingSuggestions.value = true;
    suggestionsError.value = '';

    try {
        const response = await axios.post(route('suggestions'), {
            city: city.value,
            interests: interests.value,
        });

        suggestions.value = Array.isArray(response.data.suggestions) ? response.data.suggestions : [];
    } catch {
        suggestions.value = [];
        suggestionsError.value = 'Não foi possível obter sugestões. Tente novamente mais tarde.';
    } finally {
        loadingSuggestions.value = false;
    }
}

// Enquanto o servidor devolver avisos misturados com as sugestões, só as frases a sério têm botão
function canBecomeTask(suggestion: string): boolean {
    const text = suggestion.toLowerCase();

    return suggestion.length > 10 && !text.includes('aguarde') && !text.includes('dados inseridos');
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

            <!-- Secção principal de tarefas -->
            <!-- min-w-0: sem isto as colunas da grelha crescem com o conteúdo e a página ganha scroll horizontal -->
            <div class="grid auto-rows-min gap-6 xl:grid-cols-3">
                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel title="Tarefas por concluir (dias anteriores)" :tasks="uncompletedPastTasks" @toggle="toggleTask" @delete="openDeleteModal" />
                </div>

                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel :title="`Tarefas para hoje (${todayFormatted})`" :tasks="todayTasks" @toggle="toggleTask" @delete="openDeleteModal" />
                </div>

                <div class="min-w-0 rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                    <TaskListPanel title="Tarefas futuras" :tasks="futureTasks" @toggle="toggleTask" @delete="openDeleteModal" />
                </div>
            </div>

            <!-- Gráfico de tarefas da semana -->
            <div class="flex w-full min-w-0 flex-col items-center justify-center rounded-xl border border-zinc-300 p-4 dark:border-zinc-700">
                <h2 class="mb-4 text-center text-xl font-semibold">A sua semana</h2>
                <TaskChart :chart-data="chartData" />
            </div>

            <!-- Secção de sugestões personalizadas -->
            <div class="content-center rounded-xl border border-zinc-300 px-4 py-6 dark:border-zinc-700">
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

                    <p v-if="suggestionsError" role="alert" class="text-center text-sm text-red-600 dark:text-red-500">{{ suggestionsError }}</p>
                </form>

                <!-- Sugestões apresentadas. A região aria-live existe sempre, para o leitor de ecrã anunciar o que lá aparecer. -->
                <div aria-live="polite">
                <div v-if="suggestions.length" class="mt-6 rounded-xl bg-gray-100 p-4 dark:bg-zinc-900">
                    <h3 class="mb-2 font-semibold">Sugestões para hoje:</h3>
                    <p class="my-2 text-center text-xs italic text-gray-500">
                        As sugestões são geradas automaticamente e podem não ser 100% precisas ou disponíveis na sua cidade.
                    </p>

                    <ul class="space-y-2">
                        <li
                            v-for="(suggestion, index) in suggestions"
                            :key="index"
                            class="flex items-center justify-between gap-3 rounded-xl bg-white p-4 dark:bg-zinc-800"
                        >
                            <span class="text-gray-800 dark:text-gray-200">{{ suggestion }}</span>

                            <Button
                                v-if="canBecomeTask(suggestion)"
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

            <DeleteTaskDialog v-model:open="showDeleteModal" :deleting="deleting" @confirm="confirmDelete" @cancel="cancelDelete" />
        </div>
    </AppLayout>
</template>
