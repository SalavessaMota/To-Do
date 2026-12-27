import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

export interface LeaveGuardHooks {
    /** A saída foi confirmada e a visita vai começar. */
    onConfirm?: () => void;
    /** A página mudou mesmo. */
    onLeft?: () => void;
    /** A visita não chegou ao fim (sem rede, erro, cancelada): continua-se no formulário. */
    onFailed?: () => void;
}

/**
 * Avisa antes de se sair de um formulário com alterações por guardar.
 *
 * - Navegação dentro da aplicação (links, menu): a visita é suspensa e mostra-se um diálogo da
 *   aplicação (ver LeaveConfirmDialog); "confirmLeave" retoma a visita, "cancelLeave" fica na página.
 * - Recarregar, fechar o separador, sair do site ou usar os botões de recuar e avançar: o browser
 *   mostra o seu próprio aviso (ou nenhum, no caso de recuar), que não pode ser personalizado.
 *
 * Não interfere com o envio do formulário nem com ações na mesma página (por exemplo, eliminar um anexo).
 */
export function useLeaveGuard(hasUnsavedChanges: () => boolean, hooks: LeaveGuardHooks = {}) {
    const leaveDialogOpen = ref(false);

    let pendingUrl: string | null = null;
    let leaving = false;

    // Número da tentativa de saída em curso e sinal de que a visita a começar é a do próprio guarda
    let attempt = 0;
    let ownVisit = false;

    const stopListening = router.on('before', (event) => {
        const visit = event.detail.visit;

        if (ownVisit || visit.prefetch) {
            return;
        }

        // Só interessa a saída para outra página: os envios (POST, PUT...) e os pedidos à própria página passam
        if (visit.method !== 'get' || visit.url.pathname === window.location.pathname) {
            return;
        }

        if (leaving) {
            // A saída já foi confirmada e, com a página ainda a carregar, escolheu-se outro destino:
            // segue pelo mesmo caminho, para o rascunho ter o mesmo fim
            event.preventDefault();
            leaveTo(visit.url.href);

            return;
        }

        if (!hasUnsavedChanges()) {
            return;
        }

        event.preventDefault();

        pendingUrl = visit.url.href;
        leaveDialogOpen.value = true;
    });

    function leaveTo(url: string) {
        const current = ++attempt;

        leaving = true;
        hooks.onConfirm?.();

        let settled = false;

        // Só se dá a saída por feita quando a página muda; se a visita falhar, volta tudo ao que estava.
        // Uma tentativa substituída por outra mais recente já não decide nada.
        const fail = () => {
            if (settled || current !== attempt) return;

            settled = true;
            leaving = false;
            hooks.onFailed?.();
        };

        // Sem páginas pedidas em antecipação: uma visita servida por uma delas repete os callbacks do pedido
        // original (o "finish" antes do "success") e, se esse pedido ainda correr e falhar, não chama nenhum
        router.flushAll();

        ownVisit = true;

        try {
            router.visit(url, {
                onSuccess: () => {
                    if (current !== attempt) return;

                    settled = true;
                    hooks.onLeft?.();
                },
                onCancel: fail,
                onFinish: fail,
            });
        } finally {
            ownVisit = false;
        }
    }

    function confirmLeave() {
        const url = pendingUrl;

        pendingUrl = null;
        leaveDialogOpen.value = false;

        if (url) {
            leaveTo(url);
        }
    }

    function cancelLeave() {
        pendingUrl = null;
        leaveDialogOpen.value = false;
    }

    function onBeforeUnload(event: BeforeUnloadEvent) {
        if (leaving || !hasUnsavedChanges()) {
            return;
        }

        event.preventDefault();
        // Os browsers antigos precisam de um valor para mostrarem o aviso
        event.returnValue = '';
    }

    // Ao voltar atrás, o browser pode repor a página tal como ficou em memória: os estados provisórios são limpos
    function onPageShow(event: PageTransitionEvent) {
        if (event.persisted) {
            leaving = false;
            cancelLeave();
        }
    }

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);
        window.addEventListener('pageshow', onPageShow);
    });

    onBeforeUnmount(() => {
        stopListening();
        window.removeEventListener('beforeunload', onBeforeUnload);
        window.removeEventListener('pageshow', onPageShow);
    });

    return { leaveDialogOpen, confirmLeave, cancelLeave };
}
