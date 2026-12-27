import { ToastAction } from '@/components/ui/toast';
import { useToast } from '@/components/ui/toast/use-toast';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { h, type InjectionKey, provide, reactive } from 'vue';

/**
 * Estado provisório das linhas das listas, mostrado antes de o servidor responder.
 */
export interface TaskRowState {
    /** Valor de "concluída" escolhido no clique, por tarefa. */
    completed: Map<number, boolean>;
    /** Tarefas cujo pedido de concluir ainda corre: um novo clique é ignorado (ver TaskItem). */
    toggling: Set<number>;
    /** Tarefas a ser eliminadas: saem logo da lista (ver TaskListPanel). */
    deleting: Set<number>;
    /** Valor de "concluída" escolhido no clique, por subtarefa. */
    subtasks: Map<number, boolean>;
    /** Subtarefas cujo pedido ainda corre: um novo clique na caixa é ignorado (ver TaskItem). */
    togglingSubtasks: Set<number>;
    /** Passa para hoje uma tarefa atrasada (ver TaskItem). */
    moveToToday: (taskId: number) => void;
    /** Conclui ou reabre uma subtarefa (ver TaskItem). */
    toggleSubtask: (taskId: number, subtaskId: number, completed: boolean) => void;
}

export const TASK_ROW_STATE: InjectionKey<TaskRowState> = Symbol('taskRowState');

// O servidor responde em JSON a estes pedidos em vez de redirecionar (ver TaskController::done)
const JSON_REQUEST = { headers: { Accept: 'application/json' } };

/**
 * Acompanhamento das visitas do Inertia, partilhado por todas as páginas:
 * - "navigating": há uma navegação do utilizador em curso (mudar de página, aplicar filtros);
 * - "idleWaiters": quem espera que ela termine;
 * - "loadWaiters": quem espera pela próxima página carregada com sucesso.
 */
let tracking = false;
let navigating = false;
// Houve alguma alteração a tarefas desde que a aplicação abriu
let mutated = false;
// A página acabou de ser reposta pelo histórico (recuar ou avançar) depois de uma alteração
let restoredFromHistory = false;
const idleWaiters: Array<() => void> = [];
const loadWaiters: Array<() => void> = [];

function settleNavigation() {
    navigating = false;

    // Quando uma visita interrompe outra, o "finish" da primeira chega mesmo antes do "start" da segunda:
    // só se avisa quem espera se, passado esse instante, continuar a não haver navegação
    queueMicrotask(() => {
        if (!navigating) {
            idleWaiters.splice(0).forEach((resolve) => resolve());
        }
    });
}

function trackVisits() {
    if (tracking || typeof window === 'undefined') return;

    tracking = true;

    // As visitas "async" (recarregar dados, pedidos em antecipação) não contam como navegação.
    // Conta-se desde o "before": uma visita servida por um pedido em antecipação não tem "start" nem "finish".
    router.on('before', (event) => {
        if (event.detail.visit.async) return;

        // Só depois de todos os ouvintes correrem se sabe se a visita foi cancelada (aviso de alterações por guardar)
        queueMicrotask(() => {
            if (!event.defaultPrevented) {
                navigating = true;
            }
        });
    });

    router.on('start', (event) => {
        if (!event.detail.visit.async) {
            navigating = true;
        }
    });

    router.on('finish', (event) => {
        if (!event.detail.visit.async) {
            settleNavigation();
        }
    });

    router.on('navigate', () => {
        settleNavigation();

        // Recuar ou avançar repõe a página tal como ficou guardada no histórico, com os dados de antes das
        // alterações (uma tarefa eliminada voltava a aparecer). Pedem-se os dados de novo.
        if (restoredFromHistory) {
            restoredFromHistory = false;
            router.reload();
        }
    });

    router.on('exception', settleNavigation);

    window.addEventListener('popstate', () => {
        restoredFromHistory = mutated;
    });

    router.on('success', () => loadWaiters.splice(0).forEach((clear) => clear()));
}

/** Resolve quando não há navegação em curso (ou ao fim de 15 s, para nunca ficar preso). */
function idle(): Promise<void> {
    if (!navigating) return Promise.resolve();

    return new Promise((resolve) => {
        idleWaiters.push(resolve);
        setTimeout(resolve, 15000);
    });
}

/**
 * Ações sobre tarefas partilhadas pelas páginas com listas (início e lista de tarefas):
 * concluir, eliminar e anular a eliminação, concluir subtarefas e passar tarefas atrasadas para hoje.
 *
 * São pedidos HTTP simples e não visitas do Inertia: uma visita é cancelada pela navegação seguinte
 * (e pela ação seguinte), e com ela perdia-se o resultado e o aviso com "Anular". Depois de cada
 * pedido, os dados da página são pedidos de novo.
 */
export function useTaskActions() {
    const { toast } = useToast();

    trackVisits();

    const state: TaskRowState = {
        completed: reactive(new Map<number, boolean>()),
        toggling: new Set<number>(),
        deleting: reactive(new Set<number>()),
        subtasks: reactive(new Map<number, boolean>()),
        togglingSubtasks: new Set<number>(),
        toggleSubtask,
        moveToToday,
    };

    provide(TASK_ROW_STATE, state);

    // Pedidos de recuperação em curso, por tarefa
    const restoring = new Set<number>();

    // Tarefas cujo visto já foi guardado no servidor mas cujos dados novos ainda não chegaram à página
    const awaitingData = new Set<number>();

    let running: Promise<boolean> | null = null;
    let queued: Promise<boolean> | null = null;

    /**
     * Pede de novo os dados da página atual e diz se chegaram. Espera primeiro por uma navegação em curso:
     * recarregar a meio dela pedia o endereço antigo e a resposta podia repor a lista sem os filtros novos.
     */
    function reloadPage(): Promise<boolean> {
        return idle().then(
            () =>
                new Promise<boolean>((resolve) => {
                    let loaded = false;

                    router.reload({
                        onSuccess: () => {
                            loaded = true;
                        },
                        onCancel: () => resolve(false),
                        onFinish: () => resolve(loaded),
                    });
                }),
        );
    }

    /**
     * Só corre um recarregamento de cada vez: se já houver um em curso, pode ter lido os dados
     * antes desta alteração, por isso marca-se mais um para quando ele terminar.
     */
    function refresh(): Promise<boolean> {
        mutated = true;

        // As páginas pedidas em antecipação ficaram desatualizadas
        router.flushAll();

        if (!running) {
            running = reloadPage().finally(() => {
                running = null;
            });

            return running;
        }

        if (!queued) {
            queued = running.then(() => {
                queued = null;

                return refresh();
            });
        }

        return queued;
    }

    /**
     * Tira um estado provisório: já, se os dados novos chegaram; senão (recarregamento cancelado por uma
     * navegação ou falhado), quando a próxima página chegar. Tirá-lo antes mostrava os dados antigos:
     * a tarefa eliminada de volta à lista, o visto ao contrário do que o servidor guardou.
     */
    function release(loaded: boolean, clear: () => void) {
        if (loaded) {
            clear();
        } else {
            loadWaiters.push(clear);
        }
    }

    function failed(error: unknown, message: string, retry?: { label: string; altText: string; run: () => void }) {
        const status = axios.isAxiosError(error) ? error.response?.status : undefined;

        // Sessão ou token expirados: recarregar leva à página de entrada (ou traz um token novo)
        if (status === 401 || status === 419) {
            window.location.reload();

            return;
        }

        const offline = status === undefined;

        toast({
            title: offline ? 'Sem ligação à internet' : message,
            ...(offline ? { description: 'Verifique a ligação e tente novamente.' } : {}),
            ...(retry ? { duration: 8000, action: h(ToastAction, { altText: retry.altText, onClick: retry.run }, () => retry.label) } : {}),
            variant: 'destructive',
        });

        // O servidor respondeu com um erro (por exemplo 404: a tarefa foi eliminada noutro separador): a lista está desatualizada
        if (!offline) {
            refresh();
        }
    }

    /**
     * A linha já mudou o visto por conta própria; aqui confirma-se no servidor.
     * No fim o valor provisório sai e fica o que o servidor devolveu.
     */
    async function toggleTask(id: number) {
        if (state.toggling.has(id)) return;

        state.toggling.add(id);

        // Um pedido mais recente da mesma tarefa fica com o seu próprio valor provisório
        const clear = () => {
            if (!state.toggling.has(id)) {
                state.completed.delete(id);
                awaitingData.delete(id);
            }
        };

        try {
            await axios.patch(route('tasks.toggle', id), {}, JSON_REQUEST);
        } catch (error) {
            state.toggling.delete(id);

            if (awaitingData.has(id)) {
                // O valor anterior ainda era provisório (guardado no servidor, mas sem dados novos na página): repõe-se esse
                state.completed.set(id, !state.completed.get(id));
            } else {
                state.completed.delete(id);
            }

            failed(error, 'Não foi possível atualizar a tarefa.');

            return;
        }

        const loaded = await refresh();

        state.toggling.delete(id);

        if (!loaded) {
            awaitingData.add(id);
        }

        release(loaded, clear);
    }

    async function restoreTask(id: number) {
        if (restoring.has(id)) return;

        restoring.add(id);

        try {
            await axios.patch(route('tasks.restore', id), {}, JSON_REQUEST);
        } catch (error) {
            restoring.delete(id);

            // O aviso com "Anular" fechou-se no clique e não há outra forma de recuperar a tarefa: oferece-se nova tentativa
            failed(error, 'Não foi possível recuperar a tarefa.', {
                label: 'Tentar de novo',
                altText: 'Tentar de novo anular a eliminação da tarefa',
                run: () => restoreTask(id),
            });

            return;
        }

        toast({ title: 'Tarefa recuperada.' });

        await refresh();

        restoring.delete(id);
    }

    /**
     * Elimina sem pedir confirmação: a linha sai logo da lista, a tarefa vai para a reciclagem
     * e o aviso traz um botão para anular durante alguns segundos.
     */
    async function deleteTask(id: number) {
        if (state.deleting.has(id)) return;

        state.deleting.add(id);

        let endedSeries = false;

        try {
            const { data } = await axios.delete<{ ended_series?: boolean }>(route('tasks.destroy', id), JSON_REQUEST);

            endedSeries = data.ended_series === true;
        } catch (error) {
            // A linha volta à lista
            state.deleting.delete(id);
            failed(error, 'Não foi possível eliminar a tarefa.');

            return;
        }

        // O aviso só aparece depois de o servidor confirmar a eliminação
        toast({
            title: 'Tarefa eliminada!',
            // Sem a ocorrência por concluir, uma tarefa que se repete não volta a aparecer
            description: endedSeries ? 'A tarefa repetia-se: a repetição termina aqui. Anule para a manter.' : 'A tarefa foi removida da sua lista.',
            duration: 8000,
            action: h(ToastAction, { altText: 'Anular a eliminação da tarefa', onClick: () => restoreTask(id) }, () => 'Anular'),
        });

        // Os dados novos já não trazem a tarefa (ou trazem-na de volta, se entretanto foi recuperada)
        release(await refresh(), () => state.deleting.delete(id));
    }

    const togglingSubtasks = state.togglingSubtasks;

    /**
     * A caixa já mudou no clique; aqui confirma-se no servidor e pedem-se os dados novos.
     */
    async function toggleSubtask(taskId: number, subtaskId: number, completed: boolean) {
        if (togglingSubtasks.has(subtaskId)) return;

        togglingSubtasks.add(subtaskId);
        state.subtasks.set(subtaskId, completed);

        const clear = () => {
            if (!togglingSubtasks.has(subtaskId)) {
                state.subtasks.delete(subtaskId);
            }
        };

        try {
            await axios.patch(route('tasks.subtasks.toggle', [taskId, subtaskId]), {}, JSON_REQUEST);
        } catch (error) {
            togglingSubtasks.delete(subtaskId);
            clear();
            failed(error, 'Não foi possível atualizar a subtarefa.');

            return;
        }

        const loaded = await refresh();

        togglingSubtasks.delete(subtaskId);
        release(loaded, clear);
    }

    // Pedidos de "passar para hoje" em curso: por tarefa, e o de todas as atrasadas
    const moving = new Set<number>();
    let movingAll = false;

    async function moveToToday(taskId: number) {
        if (moving.has(taskId) || movingAll) return;

        moving.add(taskId);

        try {
            await axios.patch(route('tasks.move-to-today', taskId), {}, JSON_REQUEST);

            toast({ title: 'Tarefa passada para hoje.' });

            await refresh();
        } catch (error) {
            failed(error, 'Não foi possível passar a tarefa para hoje.');
        } finally {
            moving.delete(taskId);
        }
    }

    async function moveOverdueToToday() {
        // Com uma tarefa a ser passada à parte, espera-se por ela: os dois pedidos ao mesmo tempo davam avisos a dobrar
        if (movingAll || moving.size > 0) return;

        movingAll = true;

        try {
            const { data } = await axios.patch<{ moved: number }>(route('tasks.overdue.move-to-today'), {}, JSON_REQUEST);

            // Zero: a lista estava desatualizada (as tarefas foram tratadas noutro separador)
            const title =
                data.moved === 0
                    ? 'Não havia tarefas por passar.'
                    : data.moved === 1
                      ? '1 tarefa passada para hoje.'
                      : `${data.moved} tarefas passadas para hoje.`;

            toast({ title });

            await refresh();
        } catch (error) {
            failed(error, 'Não foi possível passar as tarefas para hoje.');
        } finally {
            movingAll = false;
        }
    }

    return { toggleTask, deleteTask, moveOverdueToToday };
}
