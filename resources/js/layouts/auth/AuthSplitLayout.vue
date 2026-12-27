<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

const imageMissing = ref(false);

const page = usePage<SharedData>();
const name = page.props.name;
const quote = page.props.quote;

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <!-- No modo escuro o texto passa a claro: preto sobre o fundo escuro não se lia -->
    <div
        class="relative grid h-dvh flex-col items-center justify-center px-8 text-black dark:text-white sm:px-0 lg:max-w-none lg:grid-cols-2 lg:px-0"
    >
        <div class="relative hidden h-full flex-col bg-muted p-10 dark:border-r lg:flex">
            <div class="absolute inset-0">
                <!-- Se a imagem falhar, fica só o fundo do painel -->
                <img
                    v-show="!imageMissing"
                    src="/images/auth-desk.png"
                    width="1024"
                    height="1024"
                    decoding="async"
                    alt=""
                    class="brightness-85 h-full w-full object-cover"
                    @error="imageMissing = true"
                />
                <!-- No modo escuro o nome da aplicação é branco: a fotografia escurece mais para ele se ler -->
                <div class="absolute inset-0 bg-black/20 dark:bg-black/50"></div>
            </div>
            <Link :href="route('home')" class="relative z-20 flex items-center text-lg font-medium">
                <AppLogoIcon class="mr-2 size-8 fill-current" />
                {{ name }}
            </Link>
            <!-- A caixa da citação é sempre clara, por isso o texto fica sempre escuro -->
            <!-- No modo escuro a caixa fica mais opaca: sobre o fundo escuro, a 50% dava cinzento sobre cinzento -->
            <div v-if="quote" class="relative z-20 mt-auto rounded-lg bg-gray-100/50 p-6 text-center text-black dark:bg-gray-100/90">
                <blockquote class="space-y-2">
                    <p class="text-xl">&ldquo;{{ quote.message }}&rdquo;</p>
                    <footer class="text-sm text-gray-700">{{ quote.author }}</footer>
                </blockquote>
            </div>
        </div>
        <div class="lg:p-8">
            <div class="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[350px]">
                <div class="flex flex-col space-y-2 text-center">
                    <h1 class="text-xl font-medium tracking-tight" v-if="title">{{ title }}</h1>
                    <p class="text-sm text-muted-foreground" v-if="description">{{ description }}</p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
