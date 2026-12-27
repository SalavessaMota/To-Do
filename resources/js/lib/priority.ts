import type { TaskPriority } from '@/types/task';

interface PriorityStyle {
    label: string;
    /** Cor de fundo do indicador: a barra lateral nas listas e o ponto na página da tarefa */
    dot: string;
    /** Texto colorido */
    text: string;
    /** Cor para o calendário e para o gráfico */
    hex: string;
}

/**
 * Único sítio onde se definem os rótulos e as cores de cada prioridade.
 */
export const PRIORITIES: Record<TaskPriority, PriorityStyle> = {
    high: {
        label: 'Alta',
        dot: 'bg-red-500',
        text: 'text-red-700 dark:text-red-400',
        hex: '#FB2C36',
    },
    medium: {
        label: 'Média',
        dot: 'bg-yellow-400',
        text: 'text-amber-700 dark:text-amber-400',
        hex: '#FFD230',
    },
    low: {
        label: 'Baixa',
        dot: 'bg-green-600',
        text: 'text-green-700 dark:text-green-400',
        hex: '#00C950',
    },
};

/** Ordem em que as prioridades aparecem nos selects. */
export const PRIORITY_ORDER: TaskPriority[] = ['high', 'medium', 'low'];

/** Estilo de uma prioridade; uma tarefa sem prioridade conta como média. */
export function priorityOf(priority: TaskPriority | null | undefined): PriorityStyle {
    return PRIORITIES[priority ?? 'medium'];
}
