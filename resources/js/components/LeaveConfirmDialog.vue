<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useSidebar } from '@/components/ui/sidebar';
import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Diálogo mostrado quando se tenta sair de um formulário com alterações por guardar (ver useLeaveGuard).
 * Fechar com Escape ou com o X é o mesmo que continuar a editar.
 */
const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

// Fora de um layout com barra lateral não há contexto: o diálogo funciona na mesma
const sidebar = useSidebar(null);

// Quem tinha o foco quando o diálogo abriu (o link clicado). O diálogo não tem botão próprio
// que o abra, por isso é preciso devolver o foco à mão quando fecha.
let opener: HTMLElement | null = null;

// O diálogo só aparece quando não há outro painel modal aberto ou a fechar (o menu lateral do telemóvel,
// o menu do utilizador). Esses painéis bloqueiam os cliques na página enquanto existem e repõem-nos ao
// sair; se o diálogo abrisse por cima, guardava "bloqueado" como estado normal e a página ficava sem
// responder a cliques depois de ele fechar.
const visible = ref(false);

let waiting: number | null = null;

function stopWaiting() {
    if (waiting !== null) {
        cancelAnimationFrame(waiting);
        waiting = null;
    }
}

function showWhenClear(deadline: number) {
    waiting = null;

    if (document.body.style.pointerEvents !== 'none' || performance.now() > deadline) {
        visible.value = true;

        return;
    }

    waiting = requestAnimationFrame(() => showWhenClear(deadline));
}

watch(
    open,
    (value) => {
        stopWaiting();

        if (!value) {
            visible.value = false;

            return;
        }

        opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;

        // No telemóvel o menu lateral é outro painel modal: fecha-se para não ficarem dois abertos
        sidebar?.setOpenMobile(false);

        // Um segundo chega para qualquer animação de fecho; depois disso abre de qualquer maneira
        showWhenClear(performance.now() + 1000);
    },
    // sync: tem de correr antes de o foco sair do link clicado
    { flush: 'sync' },
);

onBeforeUnmount(stopWaiting);

function onCloseAutoFocus(event: Event) {
    // Se o link já não existe (estava no menu lateral do telemóvel), o foco vai para o botão que abre esse menu
    const target = opener?.isConnected ? opener : document.querySelector<HTMLElement>('[data-sidebar="trigger"]');

    opener = null;

    if (target) {
        event.preventDefault();
        target.focus();
    }
}

function onOpenChange(value: boolean) {
    if (!value) {
        emit('cancel');
    }
}
</script>

<template>
    <Dialog :open="visible" @update:open="onOpenChange">
        <DialogContent class="max-w-sm" @close-auto-focus="onCloseAutoFocus">
            <DialogHeader>
                <DialogTitle>Sair sem guardar?</DialogTitle>
                <DialogDescription>Tem alterações por guardar. Se sair agora, perdem-se.</DialogDescription>
            </DialogHeader>
            <DialogFooter class="mt-4 flex justify-end gap-2">
                <Button variant="outline" @click="emit('cancel')">Continuar a editar</Button>
                <Button variant="destructive" @click="emit('confirm')">Sair sem guardar</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
