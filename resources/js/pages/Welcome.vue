<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const imageMissing = ref(false);
</script>

<template>
    <Head title="Welcome">
        <link rel="preconnect" href="https://rsms.me/" />
        <link rel="stylesheet" href="https://rsms.me/inter/inter.css" />
    </Head>

    <div class="relative min-h-screen w-full overflow-hidden">
        <video autoplay muted loop playsinline class="absolute left-0 top-0 z-0 h-full w-full object-cover brightness-90 dark:brightness-50">
            <source src="/backgroundVideoToDo.mp4" type="video/mp4" />
            O seu browser não suporta vídeos HTML5.
        </video>

        <div class="absolute inset-0 z-10 bg-black/40"></div>

        <div class="relative z-20 flex min-h-screen flex-col justify-center p-6 text-[#1b1b18] dark:text-[#EDEDEC] lg:p-8">
            <div class="duration-750 starting:opacity-0 flex w-full items-center justify-center opacity-100 transition-opacity lg:grow">
                <!-- Sem a imagem, o cartão fica só com a coluna de texto em vez de metade vazia -->
                <main
                    class="flex w-full max-w-[335px] flex-col-reverse overflow-hidden rounded-lg bg-white shadow-lg dark:bg-[#101010] lg:flex-row"
                    :class="imageMissing ? 'lg:max-w-md' : 'lg:max-w-4xl'"
                >
                    <div class="flex flex-col justify-center p-8" :class="{ 'lg:w-1/2': !imageMissing }">
                        <h1 class="mb-4 text-3xl font-bold text-[#1b1b18] dark:text-white">Bem-vindo ao <span class="font-extrabold">To Do</span></h1>
                        <p class="mb-6 text-base text-[#3f3f3c] dark:text-gray-400">
                            Uma forma inteligente de planear o seu dia com tarefas, calendário e sugestões personalizadas.
                        </p>

                        <ul class="mb-6 space-y-3 text-sm text-[#3f3f3c] dark:text-gray-400">
                            <li class="flex items-start gap-2">
                                <span class="mt-0.5 text-green-500">✓</span> Crie e organize tarefas de forma rápida e simples
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="mt-0.5 text-green-500">✓</span> Visualize e planeie com o calendário interativo
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="mt-0.5 text-green-500">✓</span> Receba sugestões personalizadas com base nos seus interesses
                            </li>
                        </ul>

                        <div class="flex flex-col justify-between gap-4 sm:flex-row">
                            <Button as-child>
                                <Link :href="route('login')">Entrar</Link>
                            </Button>
                            <Button as-child>
                                <Link :href="route('register')">Criar conta grátis</Link>
                            </Button>
                        </div>
                    </div>

                    <!-- Se a imagem falhar, a coluna não é mostrada -->
                    <div v-if="!imageMissing" class="h-56 lg:h-auto lg:w-1/2">
                        <img
                            src="/images/welcome-desk.png"
                            width="1200"
                            height="800"
                            decoding="async"
                            alt=""
                            class="h-full w-full object-cover"
                            @error="imageMissing = true"
                        />
                    </div>
                </main>
            </div>
        </div>
    </div>
</template>
