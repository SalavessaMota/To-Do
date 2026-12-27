/**
 * Único sítio onde se definem os textos do lembrete. Os minutos são os de Task::REMINDER_OPTIONS no servidor.
 */
export const REMINDERS: { minutes: number; label: string }[] = [
    { minutes: 0, label: 'Na hora' },
    { minutes: 10, label: '10 minutos antes' },
    { minutes: 30, label: '30 minutos antes' },
    { minutes: 60, label: '1 hora antes' },
    { minutes: 1440, label: '1 dia antes' },
];

/** Texto do lembrete de uma tarefa (por exemplo "30 minutos antes"), ou vazio se não tem lembrete. */
export function reminderLabel(minutes: number | null | undefined): string {
    if (minutes === null || minutes === undefined) return '';

    return REMINDERS.find((reminder) => reminder.minutes === minutes)?.label ?? `${minutes} minutos antes`;
}
