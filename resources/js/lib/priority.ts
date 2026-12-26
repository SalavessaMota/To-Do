import type { TaskPriority } from '@/types/task';

interface PriorityStyle {
    label: string;
    /** Quadrado indicador nas listas e legendas */
    dot: string;
    /** Texto colorido */
    text: string;
    /** Contorno do cartão de detalhes */
    card: string;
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
        text: 'text-red-500',
        card: 'border-red-600 shadow-red-600',
        hex: '#FB2C36',
    },
    medium: {
        label: 'Média',
        dot: 'bg-yellow-400',
        text: 'text-yellow-500',
        card: 'border-yellow-600 shadow-yellow-600',
        hex: '#FFD230',
    },
    low: {
        label: 'Baixa',
        dot: 'bg-green-600',
        text: 'text-green-600',
        card: 'border-green-500 shadow-green-500',
        hex: '#00C950',
    },
};

/** Ordem em que as prioridades aparecem nos selects. */
export const PRIORITY_ORDER: TaskPriority[] = ['high', 'medium', 'low'];

export function priorityOf(priority: TaskPriority | null | undefined): PriorityStyle {
    return PRIORITIES[priority ?? 'medium'];
}
