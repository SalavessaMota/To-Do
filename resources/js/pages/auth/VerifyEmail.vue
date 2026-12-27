<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    status?: string;
}>();

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

// O limite de tentativas devolve a mensagem na chave "email", que este formulário (sem campos) não declara
const throttleError = computed(() => (form.errors as Record<string, string>).email);
</script>

<template>
    <AuthLayout title="Verifique o seu email" description="Por favor, verifique o seu endereço de email clicando no link que acabámos de lhe enviar.">
        <Head title="Verificação de email" />

        <div v-if="status === 'verification-link-sent'" class="mb-4 text-center text-sm font-medium text-green-600">
            Um novo link de verificação foi enviado para o endereço de email que forneceu durante o registo.
        </div>

        <!-- Só aparece quando se pede o reenvio vezes de mais em pouco tempo -->
        <InputError class="mb-4 text-center" :message="throttleError" />

        <form @submit.prevent="submit" class="space-y-6 text-center">
            <Button :disabled="form.processing" variant="secondary">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                Reenviar email de verificação
            </Button>

            <!-- Para quem se enganou no endereço ao registar-se: as definições da conta não exigem o email verificado -->
            <TextLink :href="route('profile.edit')" class="mx-auto block text-sm">Alterar o endereço de email</TextLink>

            <TextLink :href="route('logout')" method="post" as="button" class="mx-auto block text-sm"> Terminar sessão </TextLink>
        </form>
    </AuthLayout>
</template>
