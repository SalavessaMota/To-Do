/**
 * Datas e horas no fuso horário do browser.
 * Não usar toISOString() para obter o dia: devolve a data em UTC, que perto da meia-noite
 * não é a do utilizador.
 */

const LOCALE = 'pt-PT';

/** Converte um Date para Y-m-d no fuso horário local. */
export function toLocalDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** Converte um Date para H:i no fuso horário local. */
export function toLocalTimeString(date: Date): string {
    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
}

/** Data de hoje (Y-m-d) no fuso horário local. */
export function todayLocal(): string {
    return toLocalDateString(new Date());
}

/** Data de hoje (Y-m-d) num fuso horário específico, por exemplo o do perfil do utilizador. */
export function todayIn(timeZone: string): string {
    try {
        // O formato en-CA escreve as datas como Y-m-d
        return new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    } catch {
        // Fuso horário que o browser não conhece
        return todayLocal();
    }
}

/**
 * Lê um Y-m-d como meia-noite local. new Date('2026-06-17') seria meia-noite em UTC,
 * que a oeste de Greenwich cai no dia anterior.
 */
export function parseLocalDate(value: string): Date {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

type DateStyle = 'short' | 'long' | 'full' | 'weekday';

const DATE_FORMATS: Record<DateStyle, Intl.DateTimeFormatOptions> = {
    // 17/06
    short: { day: '2-digit', month: '2-digit' },
    // 17 de junho de 2026
    long: { day: 'numeric', month: 'long', year: 'numeric' },
    // Quarta-feira, 17 de junho de 2026
    full: { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' },
    // Dia da semana abreviado, dia e mês (a forma exata depende do browser)
    weekday: { weekday: 'short', day: 'numeric', month: 'short' },
};

function capitalize(text: string): string {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/** Formata um Y-m-d para mostrar ao utilizador. */
export function formatDate(value: string | null | undefined, style: DateStyle = 'long'): string {
    if (!value) return '';

    const formatted = new Intl.DateTimeFormat(LOCALE, DATE_FORMATS[style]).format(parseLocalDate(value));

    return style === 'full' || style === 'weekday' ? capitalize(formatted) : formatted;
}

/** Reduz H:i:s a H:i. */
export function formatTime(value: string | null | undefined): string {
    return value ? value.slice(0, 5) : '';
}

/** "09:00 – 10:30", ou vazio se faltar alguma das horas. */
export function formatTimeRange(start: string | null | undefined, end: string | null | undefined): string {
    return start && end ? `${formatTime(start)} – ${formatTime(end)}` : '';
}

/** Duração entre duas horas, por exemplo "1h 30m". */
export function formatDuration(start: string | null | undefined, end: string | null | undefined): string {
    if (!start || !end) return '';

    const [startHours, startMinutes] = start.split(':').map(Number);
    const [endHours, endMinutes] = end.split(':').map(Number);

    let minutes = endHours * 60 + endMinutes - (startHours * 60 + startMinutes);
    // Fim antes do início: a duração conta como passando pela meia-noite
    if (minutes < 0) minutes += 24 * 60;

    const hours = Math.floor(minutes / 60);

    return hours ? `${hours}h ${minutes % 60}m` : `${minutes}m`;
}

export interface WeekDay {
    date: string;
    label: string;
    isToday: boolean;
}

/** Os sete dias da semana de um dado dia (Y-m-d, por omissão hoje), de segunda a domingo. */
export function currentWeekDays(todayString: string = todayLocal()): WeekDay[] {
    const today = parseLocalDate(todayString);
    // getDay() começa no domingo (0): (dia + 6) % 7 dá os dias passados desde segunda-feira
    const monday = new Date(today.getFullYear(), today.getMonth(), today.getDate() - ((today.getDay() + 6) % 7));

    return Array.from({ length: 7 }, (_, index) => {
        const date = toLocalDateString(new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + index));

        return { date, label: formatDate(date, 'weekday'), isToday: date === todayString };
    });
}
