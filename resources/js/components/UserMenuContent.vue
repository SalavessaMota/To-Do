<script setup lang="ts">
import UserInfo from '@/components/UserInfo.vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { useToast } from '@/components/ui/toast/use-toast';
import { type Appearance, useAppearance } from '@/composables/useAppearance';
import { disablePushOnLogout } from '@/lib/push';
import { clearTaskDrafts } from '@/lib/taskDraft';
import type { User } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Monitor, Moon, Settings, Sun } from 'lucide-vue-next';

interface Props {
    user: User;
}

defineProps<Props>();

const { dismiss } = useToast();

// Tema claro, escuro ou o do sistema: atalho para a mesma escolha de Definições › Aparência
const { appearance, updateAppearance } = useAppearance();

const themes: { value: Appearance; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Claro', icon: Sun },
    { value: 'dark', label: 'Escuro', icon: Moon },
    { value: 'system', label: 'Sistema', icon: Monitor },
];

let leaving = false;

// Ao terminar sessão apagam-se os rascunhos de tarefas guardados neste separador, fecham-se os avisos
// abertos (um "Anular" de uma tarefa eliminada não pode ficar à vista na página de entrada) e este
// browser deixa de receber as notificações da conta. Só depois segue o pedido de saída: a subscrição
// tem de ser apagada enquanto a sessão ainda existe.
async function logout() {
    if (leaving) return;

    leaving = true;

    clearTaskDrafts();
    dismiss();

    await disablePushOnLogout();

    router.post(route('logout'), {}, { onFinish: () => (leaving = false) });
}
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full" :href="route('profile.edit')" as="button">
                <Settings class="mr-2 h-4 w-4" />
                Definições
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuLabel class="text-xs font-medium text-muted-foreground">Tema</DropdownMenuLabel>
    <!-- @select.prevent: escolher um tema não fecha o menu, para se ver logo o resultado -->
    <DropdownMenuRadioGroup :model-value="appearance" @update:model-value="(value) => updateAppearance(value as Appearance)">
        <DropdownMenuRadioItem v-for="theme in themes" :key="theme.value" :value="theme.value" @select.prevent>
            <component :is="theme.icon" class="mr-2 h-4 w-4" aria-hidden="true" />
            {{ theme.label }}
        </DropdownMenuRadioItem>
    </DropdownMenuRadioGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <button type="button" class="block w-full" @click="logout">
            <LogOut class="mr-2 h-4 w-4" />
            Sair
        </button>
    </DropdownMenuItem>
</template>
