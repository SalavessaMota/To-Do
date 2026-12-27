export type TaskPriority = 'high' | 'medium' | 'low';

export type TaskRecurrence = 'daily' | 'weekdays' | 'weekly' | 'monthly' | 'yearly';

export type TagColor = 'gray' | 'red' | 'orange' | 'amber' | 'green' | 'teal' | 'blue' | 'indigo' | 'purple' | 'pink';

export interface Tag {
    id: number;
    name: string;
    color: TagColor;
    /** Só na página de gestão das etiquetas */
    tasks_count?: number;
}

export interface Subtask {
    id: number;
    title: string;
    completed: boolean;
    position: number;
}

export interface TaskFile {
    id: number;
    filename: string;
}

export interface Task {
    id: number;
    title: string;
    notes: string | null;
    /** Data no formato Y-m-d */
    due_date: string | null;
    /** Horas no formato H:i:s */
    start_time: string | null;
    end_time: string | null;
    priority: TaskPriority;
    completed: boolean;
    /** Como a tarefa se repete; nulo se não se repete */
    recurrence?: TaskRecurrence | null;
    /** Último dia (Y-m-d) em que ainda se repete; nulo se não tem fim */
    recurrence_until?: string | null;
    /** Minutos de antecedência do lembrete por email (0 = na hora); nulo se não tem lembrete */
    remind_minutes_before?: number | null;
    updated_at?: string;
    files_count?: number;
    files?: TaskFile[];
    tags?: Tag[];
    subtasks?: Subtask[];
}

export interface TaskFilters {
    state: 'all' | 'pending' | 'completed';
    priority: 'all' | TaskPriority;
    due_date: string | null;
    tag: number | null;
    /** Texto pesquisado no título e nas notas; vazio se não há pesquisa */
    q: string;
}
