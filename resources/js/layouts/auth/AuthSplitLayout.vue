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
    <div class="grid min-h-dvh bg-background text-foreground lg:grid-cols-2">
        <!-- Painel da marca (só em ecrãs largos): fotografia com um véu índigo, para o texto branco se ler sempre -->
        <div class="relative hidden flex-col overflow-hidden bg-primary p-10 text-white lg:flex">
            <div class="absolute inset-0" aria-hidden="true">
                <!-- Se a imagem falhar, fica só a cor de marca -->
                <img
                    v-show="!imageMissing"
                    src="/images/auth-desk.png"
                    width="1024"
                    height="1024"
                    decoding="async"
                    alt=""
                    class="h-full w-full object-cover"
                    @error="imageMissing = true"
                />
                <div class="absolute inset-0 bg-gradient-to-t from-indigo-950/90 via-indigo-950/70 to-indigo-950/70"></div>
            </div>

            <Link
                :href="route('home')"
                class="relative z-10 flex items-center gap-2 self-start rounded-md text-lg font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
            >
                <span class="flex size-9 items-center justify-center rounded-lg bg-white/15 backdrop-blur">
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                {{ name }}
            </Link>

            <blockquote v-if="quote" class="relative z-10 mt-auto max-w-md space-y-3">
                <p class="text-2xl font-medium leading-snug">&ldquo;{{ quote.message }}&rdquo;</p>
                <footer class="text-sm text-white/80">{{ quote.author }}</footer>
            </blockquote>
        </div>

        <!-- Formulário -->
        <div class="flex items-center justify-center px-6 py-10 sm:px-8">
            <div class="flex w-full max-w-sm flex-col gap-6">
                <!-- No telemóvel não há painel da marca: o logótipo vem por cima do título -->
                <Link
                    :href="route('home')"
                    class="flex items-center gap-2 self-center rounded-md text-base font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring lg:hidden"
                >
                    <span class="flex size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                        <AppLogoIcon class="size-5 fill-current" />
                    </span>
                    {{ name }}
                </Link>

                <div class="flex flex-col gap-1.5 text-center">
                    <h1 v-if="title" class="text-2xl font-semibold">{{ title }}</h1>
                    <p v-if="description" class="text-sm text-muted-foreground">{{ description }}</p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
