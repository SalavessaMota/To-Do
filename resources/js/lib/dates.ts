/**
 * Datas no fuso horário do browser.
 * Não usar toISOString() para obter o dia: devolve a data em UTC, que perto da meia-noite
 * não é a do utilizador.
 */

/** Converte um Date para Y-m-d no fuso horário local. */
export function toLocalDateString(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** Data de hoje (Y-m-d) no fuso horário local. */
export function todayLocal(): string {
    return toLocalDateString(new Date());
}
