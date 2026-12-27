<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

import DeleteUser from '@/components/DeleteUser.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';
import { ChevronDown } from 'lucide-vue-next';
import { computed } from 'vue';

interface Props {
    mustVerifyEmail: boolean;
    status?: string;
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Definições de perfil',
        href: '/settings/profile',
    },
];

const page = usePage<SharedData>();

// Calculado: depois de mudar o email a página não é recriada, e o aviso de "email não verificado"
// tem de aparecer logo, com os dados que o servidor acabou de devolver.
const user = computed(() => page.props.auth.user as User);

const form = useForm({
    name: user.value.name,
    email: user.value.email,
    timezone: user.value.timezone,
});

// O pedido de reenvio do email de verificação é um link, não este formulário: quando atinge o limite
// de tentativas, o erro chega pelas props da página e não por form.errors.
const emailError = computed(() => form.errors.email ?? (page.props.errors as Record<string, string>).email);

// Lista de fusos do browser; o fuso guardado entra sempre, mesmo que o browser não o conheça
const supportedTimezones: string[] = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [];
const timezones = supportedTimezones.includes(user.value.timezone) ? supportedTimezones : [user.value.timezone, ...supportedTimezones];

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Definições de perfil" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall title="Informações de perfil" description="Atualize o seu nome e endereço de email" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="name">Nome</Label>
                        <Input id="name" class="mt-1 block w-full" v-model="form.name" required autocomplete="name" placeholder="Nome completo" />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Endereço de email</Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            v-model="form.email"
                            required
                            autocomplete="username"
                            placeholder="Endereço de email"
                        />
                        <InputError class="mt-2" :message="emailError" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="timezone">Fuso horário</Label>
                        <!-- Sem a aparência nativa, o texto alinha com o dos inputs e a seta fica igual à dos outros selects -->
                        <div class="relative mt-1">
                            <select
                                id="timezone"
                                v-model="form.timezone"
                                required
                                class="block h-10 w-full appearance-none rounded-md border border-input bg-background py-2 pl-3 pr-9 text-base ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 md:text-sm"
                            >
                                <option v-for="timezone in timezones" :key="timezone" :value="timezone">{{ timezone.replace(/_/g, ' ') }}</option>
                            </select>
                            <ChevronDown
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 opacity-50"
                                aria-hidden="true"
                            />
                        </div>
                        <p class="text-sm text-muted-foreground">Usado para saber que dia é "hoje" e para as horas das tarefas.</p>
                        <InputError class="mt-2" :message="form.errors.timezone" />
                    </div>

                    <div v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="-mt-4 text-sm text-muted-foreground">
                            O seu endereço de email não está verificado.
                            <Link
                                :href="route('verification.send')"
                                method="post"
                                as="button"
                                class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:!decoration-current dark:decoration-neutral-500"
                            >
                                Clique aqui para reenviar o email de verificação.
                            </Link>
                        </p>

                        <div v-if="status === 'verification-link-sent'" class="mt-2 text-sm font-medium text-green-600">
                            Um novo link de verificação foi enviado para o seu email.
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button :disabled="form.processing">Guardar</Button>

                        <Transition
                            enter-active-class="transition ease-in-out"
                            enter-from-class="opacity-0"
                            leave-active-class="transition ease-in-out"
                            leave-to-class="opacity-0"
                        >
                            <p v-show="form.recentlySuccessful" class="text-sm text-neutral-600">Guardado.</p>
                        </Transition>
                    </div>
                </form>
            </div>

            <DeleteUser />
        </SettingsLayout>
    </AppLayout>
</template>
