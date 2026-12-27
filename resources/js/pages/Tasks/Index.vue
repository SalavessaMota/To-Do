<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuickAddTask from '@/components/Tasks/QuickAddTask.vue';
import TaskListPanel from '@/components/Tasks/TaskListPanel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTaskActions } from '@/composables/useTaskActions';
import { useUserToday } from '@/composables/useUserToday';
import AppLayout from '@/layouts/AppLayout.vue';
import { currentWeekDays, formatDate } from '@/lib/dates';
import { PRIORITIES, PRIORITY_ORDER } from '@/lib/priority';
import type { BreadcrumbItem } from '@/types';
import type { Tag, Task, TaskFilters } from '@/types/task';
import { Head, Link, router } from '@inertiajs/vue3';
import { ClipboardList, LoaderCircle, Search, SearchX, SlidersHorizontal } from 'lucide-vue-next';
import { computed, onMounted, reactive, ref } from 'vue';

const props = defineProps<{
    tasks: Task[];
    filters: TaskFilters;
    tags: Tag[];
    limit: number;
    hasMore: boolean;
    pageSize: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tarefas', href: '/tasks' }];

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

// No telemóvel os filtros (além da pesquisa) começam recolhidos; o botão mostra quantos estão ativos
const filtersOpen = ref(false);
const activeFilters = computed(
    // A data de hoje é o ponto de partida da lista, não uma escolha do utilizador: não conta
    () =>
        [filters.state !== 'all', filters.priority !== 'all', filters.tag !== 'all', filters.due_date !== '' && filters.due_date !== today].filter(
            Boolean,
        ).length,
);

// A faixa dos dias tem scroll horizontal em ecrãs estreitos: o dia escolhido fica à vista ao abrir a página
const dayStrip = ref<HTMLElement | null>(null);

onMounted(() => {
    const strip = dayStrip.value;
    const selected = strip?.querySelector<HTMLElement>('[aria-pressed="true"]');

    // Só o scroll horizontal da faixa: scrollIntoView também mexeria no scroll da página
    if (strip && selected) {
        strip.scrollLeft = selected.offsetLeft - (strip.clientWidth - selected.offsetWidth) / 2;
    }
});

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

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6">
            <!-- Sem botão de nova tarefa aqui: está sempre na barra lateral e, no telemóvel, na barra inferior -->
            <PageHeader title="Tarefas" description="Pesquise, filtre e organize o que tem para fazer." />

            <!-- Criação rápida: uma frase, e o formulário abre preenchido -->
            <div class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                <QuickAddTask />
            </div>

            <!-- Pesquisa e filtros -->
            <form class="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5" @submit.prevent="applyFilters">
                <!-- A pesquisa ocupa a primeira linha inteira; os filtros repartem a segunda -->
                <div id="task-filters" class="grid gap-3 sm:grid-cols-2" :class="tags.length > 0 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'">
                    <div class="grid gap-1.5 sm:col-span-2" :class="tags.length > 0 ? 'lg:col-span-4' : 'lg:col-span-3'">
                        <Label for="filter-q">Pesquisar</Label>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <!-- type="search": Enter aplica os filtros e o campo traz o seu próprio botão de limpar -->
                            <Input id="filter-q" v-model="filters.q" type="search" maxlength="100" placeholder="Título ou notas" class="pl-9" />
                        </div>
                        <!-- No telemóvel os restantes filtros ficam recolhidos, para as tarefas aparecerem logo -->
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 self-start rounded-md py-1 text-sm font-medium text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:hidden"
                            :aria-expanded="filtersOpen"
                            aria-controls="task-filters"
                            @click="filtersOpen = !filtersOpen"
                        >
                            <SlidersHorizontal class="h-4 w-4" aria-hidden="true" />
                            {{ filtersOpen ? 'Esconder filtros' : 'Mais filtros' }}
                            <span v-if="!filtersOpen && activeFilters > 0" class="rounded-full bg-accent px-1.5 text-xs text-accent-foreground">
                                {{ activeFilters }}
                                <span class="sr-only">{{ activeFilters === 1 ? 'filtro ativo' : 'filtros ativos' }}</span>
                            </span>
                        </button>
                    </div>

                    <div class="gap-1.5" :class="filtersOpen ? 'motion-rise-mobile grid' : 'hidden sm:grid'">
                        <Label for="filter-state">Estado</Label>
                        <Select v-model="filters.state">
                            <SelectTrigger id="filter-state"><SelectValue placeholder="Todos os estados" /></SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="all">Todos</SelectItem>
                                    <SelectItem value="pending">Pendentes</SelectItem>
                                    <SelectItem value="completed">Concluídas</SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="gap-1.5" :class="filtersOpen ? 'motion-rise-mobile grid' : 'hidden sm:grid'">
                        <Label for="filter-priority">Prioridade</Label>
                        <Select v-model="filters.priority">
                            <SelectTrigger id="filter-priority"><SelectValue placeholder="Todas as prioridades" /></SelectTrigger>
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

                    <!-- Só aparece a quem já criou etiquetas -->
                    <div v-if="tags.length > 0" class="gap-1.5" :class="filtersOpen ? 'motion-rise-mobile grid' : 'hidden sm:grid'">
                        <Label for="filter-tag">Etiqueta</Label>
                        <Select v-model="filters.tag">
                            <SelectTrigger id="filter-tag"><SelectValue placeholder="Todas as etiquetas" /></SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    <SelectItem value="all">Todas</SelectItem>
                                    <SelectItem v-for="tag in tags" :key="tag.id" :value="String(tag.id)">{{ tag.name }}</SelectItem>
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="gap-1.5" :class="filtersOpen ? 'motion-rise-mobile grid' : 'hidden sm:grid'">
                        <Label for="filter-due-date">Data</Label>
                        <Input id="filter-due-date" v-model="filters.due_date" type="date" />
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                    <!-- Filtros rápidos por dia desta semana -->
                    <!-- No telemóvel a faixa desliza com o dedo, sem barra de scroll visível; em ecrãs maiores os dias mudam de linha -->
                    <div
                        ref="dayStrip"
                        class="-mx-1 flex min-w-0 items-center gap-1 overflow-x-auto px-1 py-1 [scrollbar-width:none] sm:flex-wrap sm:overflow-visible [&::-webkit-scrollbar]:hidden"
                        role="group"
                        aria-label="Dias desta semana"
                    >
                        <button
                            v-for="day in daysOfWeek"
                            :key="day.date"
                            type="button"
                            class="shrink-0 rounded-full border px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            :class="[
                                filters.due_date === day.date
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                                day.isToday && filters.due_date !== day.date ? 'border-primary text-primary' : '',
                            ]"
                            :aria-pressed="filters.due_date === day.date"
                            @click="showDay(day.date)"
                        >
                            {{ day.label }}
                        </button>
                        <button
                            type="button"
                            class="shrink-0 rounded-full border px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            :class="
                                filters.due_date === ''
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:bg-accent hover:text-accent-foreground'
                            "
                            :aria-pressed="filters.due_date === ''"
                            @click="showDay('')"
                        >
                            Mostrar todos os dias
                        </button>
                    </div>

                    <div class="flex shrink-0 gap-2">
                        <Button type="button" variant="ghost" @click="resetFilters">Limpar</Button>
                        <Button type="submit">Aplicar</Button>
                    </div>
                </div>
            </form>

            <!-- Tarefas agrupadas por dia -->
            <div class="flex flex-col gap-6">
                <TaskListPanel
                    v-for="group in groupedTasks"
                    :key="group.date"
                    :title="group.date === today ? `Hoje · ${groupTitle(group.date)}` : groupTitle(group.date)"
                    :is-today="group.date === today"
                    :tasks="group.tasks"
                    :show-date="false"
                    empty-message="Sem tarefas neste dia."
                    @toggle="toggleTask"
                    @delete="deleteTask"
                />

                <!-- Estado vazio -->
                <div v-if="tasks.length === 0" class="rounded-xl border border-dashed border-border">
                    <EmptyState
                        :icon="props.filters.q ? SearchX : ClipboardList"
                        :title="
                            props.filters.q
                                ? `Não foram encontradas tarefas com &quot;${props.filters.q}&quot;.`
                                : 'Não há tarefas para os filtros escolhidos.'
                        "
                    >
                        <Button as-child>
                            <Link :href="route('tasks.create')">Criar uma tarefa</Link>
                        </Button>
                    </EmptyState>
                </div>

                <!-- Mais tarefas -->
                <div v-if="hasMore" class="flex justify-center">
                    <Button variant="outline" :disabled="loadingMore" @click="loadMore">
                        <LoaderCircle v-if="loadingMore" class="animate-spin" aria-hidden="true" />
                        Carregar mais
                    </Button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
