<script setup lang="ts">
/**
 * Página inicial pública: apresenta a aplicação a quem ainda não tem conta.
 */
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { vReveal } from '@/lib/reveal';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, BellRing, CalendarDays, ListChecks, Repeat, Search, Sparkles } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const imageMissing = ref(false);

// Com sessão iniciada, os botões de entrar e de criar conta dão lugar ao atalho para as tarefas
const signedIn = computed(() => !!usePage<SharedData>().props.auth?.user);

const features = [
    {
        icon: ListChecks,
        title: 'Tarefas com tudo o que precisa',
        text: 'Prioridade, notas, subtarefas, etiquetas e anexos. Concluir, adiar para hoje ou anular uma eliminação é um clique.',
    },
    {
        icon: CalendarDays,
        title: 'Calendário interativo',
        text: 'Veja a semana ou o mês de relance, arraste as tarefas para outro dia e exporte tudo para o seu calendário.',
    },
    {
        icon: BellRing,
        title: 'Lembretes a horas',
        text: 'Por email e por notificação no telemóvel ou no computador, com a antecedência que escolher.',
    },
    {
        icon: Repeat,
        title: 'Tarefas que se repetem',
        text: 'Todos os dias, nos dias úteis, todas as semanas, meses ou anos. Ao concluir uma, a seguinte aparece sozinha.',
    },
    {
        icon: Sparkles,
        title: 'Uma frase chega',
        text: 'Escreva "Dentista amanhã às 15h" e a IA preenche a tarefa por si. E sugere-lhe o que fazer nos dias livres.',
    },
    {
        icon: Search,
        title: 'Encontre num instante',
        text: 'Pesquise por título ou notas e filtre por estado, prioridade, etiqueta ou dia.',
    },
];
</script>

<template>
    <Head title="Organize o seu dia" />

    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <!-- Cabeçalho -->
        <header class="mx-auto flex w-full max-w-6xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
            <Link
                :href="route('home')"
                class="flex items-center gap-2 rounded-md text-base font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <span class="flex size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                To Do
            </Link>

            <nav class="flex items-center gap-2" aria-label="Conta">
                <Button v-if="signedIn" as-child>
                    <Link :href="route('dashboard')">As minhas tarefas</Link>
                </Button>
                <template v-else>
                    <Button variant="ghost" as-child>
                        <Link :href="route('login')">Entrar</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="route('register')">Criar conta grátis</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main class="flex-1">
            <!-- Apresentação -->
            <section
                class="mx-auto grid w-full max-w-6xl items-center gap-10 px-4 pb-16 pt-8 sm:px-6 lg:gap-14 lg:px-8 lg:pb-24 lg:pt-16"
                :class="{ 'lg:grid-cols-2': !imageMissing }"
            >
                <div class="motion-rise">
                    <p class="mb-4 inline-flex items-center gap-1.5 rounded-full bg-accent px-3 py-1 text-xs font-medium text-accent-foreground">
                        <Sparkles class="h-3.5 w-3.5" aria-hidden="true" />
                        Com sugestões e criação de tarefas por IA
                    </p>
                    <h1 class="text-4xl font-semibold leading-tight tracking-tight sm:text-5xl">
                        O seu dia, organizado <span class="text-primary">sem esforço</span>
                    </h1>
                    <p class="mt-5 max-w-xl text-lg text-muted-foreground">
                        Uma forma inteligente de planear o seu dia com tarefas, calendário, lembretes e sugestões personalizadas.
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Button v-if="signedIn" size="lg" as-child>
                            <Link :href="route('dashboard')">
                                Ir para as minhas tarefas
                                <ArrowRight aria-hidden="true" />
                            </Link>
                        </Button>
                        <template v-else>
                            <Button size="lg" as-child>
                                <Link :href="route('register')">
                                    Criar conta grátis
                                    <ArrowRight aria-hidden="true" />
                                </Link>
                            </Button>
                            <Button size="lg" variant="outline" as-child>
                                <Link :href="route('login')">Entrar</Link>
                            </Button>
                        </template>
                    </div>
                </div>

                <!-- Se a imagem falhar, a coluna não é mostrada -->
                <div v-if="!imageMissing" class="motion-rise motion-delay-3 overflow-hidden rounded-2xl border border-border shadow-xl">
                    <img
                        src="/images/welcome-desk.png"
                        width="1200"
                        height="800"
                        decoding="async"
                        alt=""
                        class="aspect-[3/2] h-full w-full object-cover"
                        @error="imageMissing = true"
                    />
                </div>
            </section>

            <!-- O que a aplicação faz -->
            <section class="border-t border-border bg-muted/40" aria-labelledby="features-title">
                <div class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                    <h2 id="features-title" v-reveal class="text-2xl font-semibold sm:text-3xl">Tudo o que precisa para não se esquecer de nada</h2>
                    <p class="mt-2 max-w-2xl text-muted-foreground">Simples no dia a dia, completo quando é preciso.</p>

                    <!-- Abaixo do primeiro ecrã, os blocos aparecem ao fazer scroll -->
                    <ul v-reveal.stagger class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="feature in features" :key="feature.title" class="rounded-xl border border-border bg-card p-5 shadow-sm">
                            <span class="mb-4 flex h-10 w-10 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                                <component :is="feature.icon" class="h-5 w-5" aria-hidden="true" />
                            </span>
                            <h3 class="font-semibold">{{ feature.title }}</h3>
                            <p class="mt-1.5 text-sm text-muted-foreground">{{ feature.text }}</p>
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Chamada final -->
            <section v-if="!signedIn" class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                <div
                    v-reveal
                    class="flex flex-col items-start justify-between gap-6 rounded-2xl bg-primary p-8 text-primary-foreground sm:flex-row sm:items-center sm:p-10"
                >
                    <div>
                        <h2 class="text-2xl font-semibold">Comece hoje</h2>
                        <p class="mt-1 text-primary-foreground/85">Criar uma conta é grátis e demora menos de um minuto.</p>
                    </div>
                    <Button size="lg" variant="secondary" class="shrink-0" as-child>
                        <Link :href="route('register')">
                            Criar conta grátis
                            <ArrowRight aria-hidden="true" />
                        </Link>
                    </Button>
                </div>
            </section>
        </main>

        <footer class="border-t border-border">
            <p class="mx-auto w-full max-w-6xl px-4 py-6 text-sm text-muted-foreground sm:px-6 lg:px-8">To Do · Organize o seu dia</p>
        </footer>
    </div>
</template>
