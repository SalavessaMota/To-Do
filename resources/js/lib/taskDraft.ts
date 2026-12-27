import type { TaskPriority } from '@/types/task';

/**
 * Rascunho do formulário de tarefa, guardado no sessionStorage do separador.
 * Serve para não perder o que se escreveu ao recarregar a página ou ao voltar atrás.
 * Nunca guarda ficheiros. Apaga-se ao guardar a tarefa, ao sair sem guardar e ao terminar sessão.
 */
export interface TaskDraft {
    title: string;
    notes: string;
    due_date: string;
    start_time: string;
    end_time: string;
    priority: TaskPriority;
    completed: boolean;
    /** Repetição (os rascunhos mais antigos não a têm) */
    recurrence?: string;
    recurrence_until?: string;
    /** Lembrete: 'none' ou os minutos de antecedência em texto (os rascunhos mais antigos não o têm) */
    reminder?: string;
    /** Ids das etiquetas escolhidas (os rascunhos mais antigos não o têm) */
    tags?: number[];
    /** Subtarefas tal como estavam no formulário (os rascunhos mais antigos não as têm) */
    subtasks?: { id: number | null; title: string; completed: boolean }[];
    /** 'assistant' quando os valores vieram do assistente de IA (criação rápida) e ainda não foram mexidos */
    source?: 'assistant';
    /** updated_at da tarefa quando o rascunho foi escrito; null ao criar. Um rascunho de uma versão antiga é ignorado. */
    basis: string | null;
}

const PREFIX = 'task-form-draft:';

function storage(): Storage | null {
    try {
        return typeof window === 'undefined' ? null : window.sessionStorage;
    } catch {
        // Armazenamento bloqueado pelo browser
        return null;
    }
}

/** A chave leva o utilizador: no mesmo separador pode entrar outra conta e não deve ver o rascunho da anterior. */
export function draftKey(userId: number, taskId?: number): string {
    return `${PREFIX}${userId}:${taskId ?? 'new'}`;
}

export function readDraft(key: string): TaskDraft | null {
    try {
        const raw = storage()?.getItem(key);

        return raw ? (JSON.parse(raw) as TaskDraft) : null;
    } catch {
        return null;
    }
}

/** Guarda o rascunho e diz se ficou guardado. */
export function writeDraft(key: string, draft: TaskDraft): boolean {
    try {
        const store = storage();

        store?.setItem(key, JSON.stringify(draft));

        return store !== null;
    } catch {
        // Sem espaço ou armazenamento bloqueado: o formulário funciona na mesma, só não há rascunho
        return false;
    }
}

export function removeDraft(key: string): void {
    try {
        storage()?.removeItem(key);
    } catch {
        // Nada a fazer
    }
}

/**
 * Apaga os rascunhos: todos (ao terminar sessão) ou, com "keepUserId", só os que não são desse utilizador
 * (ao abrir o formulário, para não ficarem no separador rascunhos de uma sessão anterior).
 */
export function clearTaskDrafts(keepUserId?: number): void {
    const store = storage();

    if (!store) return;

    const kept = keepUserId === undefined ? null : `${PREFIX}${keepUserId}:`;

    try {
        Object.keys(store)
            .filter((key) => key.startsWith(PREFIX) && (kept === null || !key.startsWith(kept)))
            .forEach((key) => store.removeItem(key));
    } catch {
        // Nada a fazer
    }
}
