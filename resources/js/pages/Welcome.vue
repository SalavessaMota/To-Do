<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
</script>

<template>
    <Head title="Welcome">
        <link rel="preconnect" href="https://rsms.me/" />
        <link rel="stylesheet" href="https://rsms.me/inter/inter.css" />
    </Head>

    <div class="relative min-h-screen w-full overflow-hidden">

        <video
            autoplay
            muted
            loop
            playsinline
            class="absolute top-0 left-0 w-full h-full object-cover z-0 brightness-90 dark:brightness-50"
        >
            <source src="/backgroundVideoToDo.mp4" type="video/mp4" />
            O seu browser não suporta vídeos HTML5.
        </video>

        <div class="absolute inset-0 bg-black/40 z-10"></div>

        <div class="relative z-20 flex min-h-screen flex-col p-6 text-[#1b1b18] justify-center lg:p-8 dark:text-[#EDEDEC]">
            <div class="duration-750 starting:opacity-0 flex w-full items-center justify-center opacity-100 transition-opacity lg:grow">
                <main class="flex w-full max-w-[335px] flex-col-reverse overflow-hidden rounded-lg lg:max-w-4xl lg:flex-row bg-white dark:bg-[#101010] shadow-lg">

                    <div class="flex flex-col justify-center p-8 lg:w-1/2">
                        <h1 class="text-3xl font-bold text-[#1b1b18] dark:text-white mb-4">
                            Bem-vindo ao <span class="font-extrabold">To Do</span>
                        </h1>
                        <p class="text-base text-[#3f3f3c] dark:text-gray-400 mb-6">
                            Uma forma inteligente de planear o seu dia com tarefas, calendário e sugestões personalizadas.
                        </p>

                        <ul class="space-y-3 text-sm text-[#3f3f3c] dark:text-gray-400 mb-6">
                            <li class="flex items-start gap-2">
                                <span class="text-green-500 mt-0.5">✓</span> Crie e organize tarefas de forma rápida e simples
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="text-green-500 mt-0.5">✓</span> Visualize e planeie com o calendário interativo
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="text-green-500 mt-0.5">✓</span> Receba sugestões personalizadas com base nos seus interesses
                            </li>
                        </ul>

                        <div class="flex flex-col sm:flex-row justify-between gap-4">
                            <Button>
                                <Link :href="route('login')">Entrar</Link>
                            </Button>
                            <Button>
                                <Link :href="route('register')">Criar conta grátis</Link>
                            </Button>
                        </div>
                    </div>

                    <div class="lg:w-1/2 h-56 lg:h-auto">
                        <img
                            src="/storage/todoTech.jpg"
                            alt="To Do illustration"
                            class="w-full h-full object-cover"
                        />
                    </div>
                </main>
            </div>
        </div>

    </div>
</template>

