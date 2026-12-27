export type TaskPriority = 'high' | 'medium' | 'low';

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
    updated_at?: string;
    files_count?: number;
    files?: TaskFile[];
}

export interface TaskFilters {
    state: 'all' | 'pending' | 'completed';
    priority: 'all' | TaskPriority;
    due_date: string | null;
}
