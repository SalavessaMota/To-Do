<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast/use-toast';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { currentSubscription, disablePush, enablePush, endpointHash, pushPermission, pushSupported } from '@/lib/push';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { BellOff, BellRing, LoaderCircle } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    /** Chave pública do servidor; nula se as notificações não estiverem configuradas */
    vapidPublicKey: string | null;
    /** Impressões digitais dos endereços das subscrições desta conta */
    endpoints: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notificações', href: '/settings/notifications' }];

const { toast } = useToast();

/**
 * Estado deste browser. Só se sabe depois de a página abrir (depende do browser e do service worker).
 */
const ready = ref(false);
const supported = ref(false);
const permission = ref<NotificationPermission>('default');
// Impressão digital da subscrição deste browser, se a tiver
const deviceHash = ref<string | null>(null);
const working = ref(false);

async function readDevice() {
    supported.value = pushSupported();
    permission.value = pushPermission();

    try {
        const subscription = await currentSubscription();

        deviceHash.value = subscription ? await endpointHash(subscription) : null;
    } catch {
        // O service worker não ficou pronto: sem ele não há notificações neste browser
        supported.value = false;
        deviceHash.value = null;
    }
}

onMounted(async () => {
    await readDevice();
    ready.value = true;
});

// Ativas neste dispositivo: há permissão e a subscrição do browser é desta conta. Uma subscrição
// deixada por outra conta no mesmo browser, ou já apagada no servidor, não conta.
const enabled = computed(() => permission.value === 'granted' && deviceHash.value !== null && props.endpoints.includes(deviceHash.value));

const otherDevices = computed(() => props.endpoints.filter((hash) => hash !== deviceHash.value).length);

// O botão que tinha o foco é trocado pelo outro: o foco passa para o novo, em vez de se perder
const toggleButton = ref<InstanceType<typeof Button> | null>(null);

watch(enabled, () => {
    if (ready.value) {
        // Só depois de o botão novo estar na página
        setTimeout(() => (toggleButton.value?.$el as HTMLElement | undefined)?.focus());
    }
});

/** Depois de mudar alguma coisa, lê-se de novo o estado do browser e a lista de subscrições da conta. */
async function refresh() {
    await readDevice();

    // As páginas pedidas em antecipação ficaram desatualizadas
    router.flushAll();

    await new Promise<void>((resolve) => router.reload({ only: ['endpoints'], onFinish: () => resolve() }));
}

function failed(error: unknown, fallback: string) {
    // Num pedido recusado pelo servidor mostra-se o motivo (por exemplo, um serviço de notificações desconhecido)
    const message = axios.isAxiosError(error) && error.response?.status === 422 ? error.response.data?.message : undefined;

    toast({
        title: fallback,
        description: typeof message === 'string' && message !== '' ? message : 'Tente novamente dentro de momentos.',
        variant: 'destructive',
    });
}

async function enable() {
    if (!props.vapidPublicKey || working.value) return;

    working.value = true;

    try {
        const granted = await enablePush(props.vapidPublicKey);

        await refresh();

        if (granted) {
            toast({ title: 'Notificações ativadas neste dispositivo.' });
        }
    } catch (error) {
        await readDevice();
        failed(error, 'Não foi possível ativar as notificações.');
    } finally {
        working.value = false;
    }
}

async function disable() {
    if (working.value) return;

    working.value = true;

    try {
        await disablePush();
        await refresh();
        toast({ title: 'Notificações desativadas neste dispositivo.' });
    } catch (error) {
        await readDevice();
        failed(error, 'Não foi possível desativar as notificações.');
    } finally {
        working.value = false;
    }
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Notificações" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall title="Notificações" description="Receba os lembretes das tarefas também como notificação neste dispositivo" />

                <p class="text-sm text-muted-foreground">
                    Os lembretes das tarefas chegam sempre por email. Com as notificações ativas, chegam também a este dispositivo, mesmo com a
                    aplicação fechada. A escolha é feita em cada dispositivo e browser onde usa a aplicação, e termina quando sai da conta.
                </p>

                <div class="rounded-md border p-4">
                    <!-- Enquanto não se sabe o estado deste browser -->
                    <p v-if="!ready" class="flex items-center gap-2 text-sm text-muted-foreground">
                        <LoaderCircle class="h-4 w-4 animate-spin" aria-hidden="true" />
                        A verificar este dispositivo...
                    </p>

                    <p v-else-if="!vapidPublicKey" class="text-sm text-muted-foreground">
                        As notificações ainda não estão configuradas neste servidor. Os lembretes continuam a chegar por email.
                    </p>

                    <p v-else-if="!supported" class="text-sm text-muted-foreground">
                        Este browser não suporta notificações. No iPhone e no iPad é preciso adicionar primeiro a aplicação ao ecrã principal.
                    </p>

                    <p v-else-if="!enabled && permission === 'denied'" class="flex items-start gap-2 text-sm text-muted-foreground">
                        <BellOff class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                        As notificações deste site estão bloqueadas no browser. Para as ativar, permita-as nas definições do site (o cadeado junto ao
                        endereço) e volte a esta página.
                    </p>

                    <div v-else class="flex flex-wrap items-center justify-between gap-3">
                        <!-- role="status": só o texto do estado é lido quando muda, depois de ativar ou desativar -->
                        <p class="flex items-center gap-2 text-sm" :class="{ 'font-medium': enabled }" role="status">
                            <BellRing v-if="enabled" class="h-4 w-4 text-success" aria-hidden="true" />
                            <BellOff v-else class="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                            {{ enabled ? 'Notificações ativas neste dispositivo' : 'Notificações desativadas neste dispositivo' }}
                        </p>
                        <Button v-if="enabled" ref="toggleButton" variant="outline" :disabled="working" @click="disable">
                            <LoaderCircle v-if="working" class="h-4 w-4 animate-spin" aria-hidden="true" />
                            Desativar
                        </Button>
                        <Button v-else ref="toggleButton" :disabled="working" @click="enable">
                            <LoaderCircle v-if="working" class="h-4 w-4 animate-spin" aria-hidden="true" />
                            Ativar notificações
                        </Button>
                    </div>
                </div>

                <p v-if="ready && otherDevices > 0" class="text-sm text-muted-foreground">
                    {{
                        otherDevices === 1
                            ? 'Tem notificações ativas em mais 1 dispositivo.'
                            : `Tem notificações ativas em mais ${otherDevices} dispositivos.`
                    }}
                </p>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
