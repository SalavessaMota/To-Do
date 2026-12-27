<script setup lang="ts">
import QuickAddTask from '@/components/Tasks/QuickAddTask.vue';
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTaskActions } from '@/composables/useTaskActions';
import { useUserToday } from '@/composables/useUserToday';
import AppLayout from '@/layouts/AppLayout.vue';
import { currentWeekDays, formatDate } from '@/lib/dates';
import { PRIORITIES, PRIORITY_ORDER } from '@/lib/priority';
import type { Tag, Task, TaskFilters } from '@/types/task';
import { Head, Link, router } from '@inertiajs/vue3';
import { ClipboardPen, LoaderCircle } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    tasks: Task[];
    filters: TaskFilters;
    tags: Tag[];
    limit: number;
    hasMore: boolean;
    pageSize: number;
}>();

const NO_DATE = 'Sem data';

// "Hoje" no fuso horário do perfil, o mesmo que o servidor usa para filtrar
const today = useUserToday();
const daysOfWeek = currentWeekDays(today);

const filters = reactive({
    state: props.filters.state ?? 'all',
    priority: props.filters.priority ?? 'all',
    due_date: props.filters.due_date ?? '',
    // O select trabalha com texto: 'all' ou o id da etiqueta
    tag: props.filters.tag ? String(props.filters.tag) : 'all',
    q: props.filters.q ?? '',
});

// Sem etiqueta escolhida o campo vai vazio, para o servidor o ler como "todas"
const tagParam = (tag: string | number | null) => (tag && tag !== 'all' ? tag : '');

const { toggleTask, deleteTask } = useTaskActions();

/**
 * Submete os filtros via Inertia
 */
function applyFilters() {
    // Uma pesquisa nova procura em todos os dias: a lista abre no dia de hoje e, com essa data, a pesquisa
    // só encontraria tarefas de hoje. Depois disso pode voltar a escolher-se um dia para a afinar.
    if (filters.q.trim() !== '' && filters.q.trim() !== props.filters.q) {
        filters.due_date = '';
    }

    router.get(route('tasks.index'), { ...filters, tag: tagParam(filters.tag) }, { preserveState: true, preserveScroll: true });
}

function resetFilters() {
    filters.state = 'all';
    filters.priority = 'all';
    filters.due_date = '';
    filters.tag = 'all';
    filters.q = '';
    applyFilters();
}

function showDay(date: string) {
    filters.due_date = date;
    applyFilters();
}

/**
 * Pede a mesma lista com um limite maior. Usa os filtros que estão aplicados (os das props),
 * não os que estejam escolhidos no formulário e ainda não tenham sido aplicados.
 */
const loadingMore = ref(false);

function loadMore() {
    router.get(
        route('tasks.index'),
        {
            state: props.filters.state,
            priority: props.filters.priority,
            due_date: props.filters.due_date ?? '',
            tag: tagParam(props.filters.tag),
            q: props.filters.q,
            limit: props.limit + props.pageSize,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['tasks', 'limit', 'hasMore'],
            onStart: () => (loadingMore.value = true),
            onFinish: () => (loadingMore.value = false),
        },
    );
}

/**
 * Agrupa tarefas por data
 */
const groupedTasks = computed(() => {
    const groups: Record<string, Task[]> = {};

    props.tasks.forEach((task) => {
        const date = task.due_date || NO_DATE;
        if (!groups[date]) groups[date] = [];
        groups[date].push(task);
    });

    return Object.entries(groups)
        .map(([date, tasks]) => ({ date, tasks }))
        .sort((a, b) => {
            if (a.date === NO_DATE) return 1;
            if (b.date === NO_DATE) return -1;
            return a.date.localeCompare(b.date);
        });
});

function groupTitle(date: string): string {
    return date === NO_DATE ? NO_DATE : formatDate(date, 'full');
}
</script>

<template>
    <Head title="Tarefas" />

    <AppLayout>
        <!-- Cabeçalho -->
        <div class="p-6">
            <div class="mx-auto my-5 flex flex-col justify-start sm:flex-row">
                <h1 class="mr-3 text-3xl font-bold">As minhas tarefas</h1>
                <Button as-child>
                    <Link :href="route('tasks.create')" prefetch><ClipboardPen class="mr-2 h-4 w-4" aria-hidden="true" /> Nova Tarefa</Link>
                </Button>
            </div>

            <!-- Criação rápida: uma frase, e o formulário abre preenchido -->
            <div class="mb-6 max-w-2xl">
                <QuickAddTask />
            </div>

            <!-- Filtros -->
            <form @submit.prevent="applyFilters" class="mb-6 mt-3 flex flex-col gap-4 sm:flex-row sm:flex-wrap">
                <div class="flex flex-col">
                    <label for="filter-q" class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Pesquisar</label>
                    <!-- type="search": Enter aplica os filtros e o campo traz o seu próprio botão de limpar -->
                    <Input
                        id="filter-q"
                        type="search"
                        v-model="filters.q"
                        maxlength="100"
                        placeholder="Título ou notas"
                        class="w-full sm:w-[220px]"
                    />
                </div>

                <div class="flex flex-col">
                    <label for="filter-state" class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Estado</label>
                    <Select v-model="filters.state">
                        <SelectTrigger id="filter-state" class="w-[180px]"><SelectValue placeholder="Todos os estados" /></SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="pending">Pendentes</SelectItem>
                                <SelectItem value="completed">Concluídas</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col">
                    <label for="filter-priority" class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Prioridade</label>
                    <Select v-model="filters.priority">
                        <SelectTrigger id="filter-priority" class="w-[180px]"><SelectValue placeholder="Todas as prioridades" /></SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Todas</SelectItem>
                                <SelectItem v-for="priority in PRIORITY_ORDER" :key="priority" :value="priority">
                                    {{ PRIORITIES[priority].label }}
                                </SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col">
                    <label for="filter-due-date" class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Data de Vencimento</label>
                    <Input id="filter-due-date" type="date" v-model="filters.due_date" class="w-[180px] border p-2 dark:bg-black dark:text-white" />
                </div>

                <!-- Só aparece a quem já criou etiquetas -->
                <div v-if="tags.length > 0" class="flex flex-col">
                    <label for="filter-tag" class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Etiqueta</label>
                    <Select v-model="filters.tag">
                        <SelectTrigger id="filter-tag" class="w-[180px]"><SelectValue placeholder="Todas as etiquetas" /></SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Todas</SelectItem>
                                <SelectItem v-for="tag in tags" :key="tag.id" :value="String(tag.id)">{{ tag.name }}</SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col justify-between gap-3 sm:flex-row">
                    <Button type="submit" variant="secondary" class="mt-auto">Aplicar</Button>
                    <Button type="button" variant="outline" class="mt-auto" @click="resetFilters">Limpar</Button>
                </div>
            </form>
        </div>

        <!-- Filtros rápidos por dia -->
        <div class="mb-10 mt-14 flex flex-col justify-between gap-3">
            <div class="mx-auto flex flex-col items-center gap-2 overflow-x-auto px-6 lg:flex-row">
                <!-- No modo escuro o dia escolhido inverte as cores: preto sobre fundo escuro não se distinguia -->
                <Button
                    v-for="day in daysOfWeek"
                    :key="day.date"
                    @click="showDay(day.date)"
                    variant="outline"
                    :aria-pressed="filters.due_date === day.date"
                    :class="[
                        filters.due_date === day.date
                            ? 'bg-black text-white hover:bg-black hover:text-white dark:bg-white dark:text-black dark:hover:bg-white dark:hover:text-black'
                            : 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-white',
                        day.isToday ? 'border-black font-semibold dark:border-gray-300' : 'border-gray-300 dark:border-none',
                    ]"
                >
                    {{ day.label }}
                </Button>
            </div>

            <Button variant="outline" class="mx-auto mt-3" @click="showDay('')">Mostrar todos os dias</Button>
        </div>

        <!-- Listagem de tarefas agrupadas -->
        <div class="mx-auto flex w-full flex-col md:w-2/3 xl:w-1/2">
            <TaskListPanel
                v-for="group in groupedTasks"
                :key="group.date"
                :title="groupTitle(group.date)"
                :is-today="group.date === today"
                :tasks="group.tasks"
                @toggle="toggleTask"
                @delete="deleteTask"
            />

            <!-- Estado vazio -->
            <div v-if="tasks.length === 0" class="px-6 py-10 text-center text-gray-500">
                <p v-if="props.filters.q">Não foram encontradas tarefas com "{{ props.filters.q }}".</p>
                <p v-else>Não há tarefas para os filtros escolhidos.</p>
                <Button class="mt-4" as-child>
                    <Link :href="route('tasks.create')">Criar uma tarefa</Link>
                </Button>
            </div>

            <!-- Mais tarefas -->
            <div v-if="hasMore" class="flex justify-center px-6 pb-10">
                <Button variant="outline" :disabled="loadingMore" @click="loadMore">
                    <LoaderCircle v-if="loadingMore" class="h-4 w-4 animate-spin" aria-hidden="true" />
                    Carregar mais
                </Button>
            </div>
        </div>
    </AppLayout>
</template>
