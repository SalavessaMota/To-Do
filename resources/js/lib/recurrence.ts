import type { Task, TaskRecurrence } from '@/types/task';

/**
 * Único sítio onde se definem os textos da repetição. As chaves são as de Task::RECURRENCES no servidor.
 */
export const RECURRENCES: Record<TaskRecurrence, string> = {
    daily: 'Todos os dias',
    weekdays: 'Dias úteis',
    weekly: 'Todas as semanas',
    monthly: 'Todos os meses',
    yearly: 'Todos os anos',
};

export const RECURRENCE_ORDER: TaskRecurrence[] = ['daily', 'weekdays', 'weekly', 'monthly', 'yearly'];

/** Texto da repetição de uma tarefa (por exemplo "Todas as semanas, até 31/12/2026"), ou vazio se não se repete. */
export function recurrenceLabel(task: Pick<Task, 'recurrence' | 'recurrence_until'>): string {
    const label = task.recurrence ? RECURRENCES[task.recurrence] : undefined;

    if (!label) return '';

    if (!task.recurrence_until) return label;

    // Com o ano: o fim da repetição pode estar longe
    const [year, month, day] = task.recurrence_until.slice(0, 10).split('-');

    return `${label}, até ${day}/${month}/${year}`;
}
