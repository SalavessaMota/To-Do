import { todayIn, todayLocal } from '@/lib/dates';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';

/**
 * Data de hoje (Y-m-d) no fuso horário do perfil do utilizador, que é o que o servidor
 * usa para filtrar e validar. Sem sessão iniciada, usa o fuso horário do browser.
 */
export function useUserToday(): string {
    const timezone = usePage<SharedData>().props.auth?.user?.timezone;

    return timezone ? todayIn(timezone) : todayLocal();
}
