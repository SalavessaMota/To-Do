import type { TagColor } from '@/types/task';

interface TagStyle {
    label: string;
    /** Etiqueta nas listas e nos formulários */
    chip: string;
    /** Círculo de cor no seletor */
    swatch: string;
}

/**
 * Único sítio onde se definem os nomes e as cores das etiquetas.
 * As chaves são as de Tag::COLORS no servidor.
 */
export const TAG_COLORS: Record<TagColor, TagStyle> = {
    gray: { label: 'Cinzento', chip: 'bg-gray-200 text-gray-800 dark:bg-zinc-700 dark:text-gray-100', swatch: 'bg-gray-400' },
    red: { label: 'Vermelho', chip: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200', swatch: 'bg-red-500' },
    orange: { label: 'Laranja', chip: 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200', swatch: 'bg-orange-500' },
    amber: { label: 'Âmbar', chip: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200', swatch: 'bg-amber-400' },
    green: { label: 'Verde', chip: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200', swatch: 'bg-green-500' },
    teal: { label: 'Verde-azulado', chip: 'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-200', swatch: 'bg-teal-500' },
    blue: { label: 'Azul', chip: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200', swatch: 'bg-blue-500' },
    indigo: { label: 'Índigo', chip: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200', swatch: 'bg-indigo-500' },
    purple: { label: 'Roxo', chip: 'bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-200', swatch: 'bg-purple-500' },
    pink: { label: 'Rosa', chip: 'bg-pink-100 text-pink-800 dark:bg-pink-950 dark:text-pink-200', swatch: 'bg-pink-500' },
};

/** Uma cor que o front-end não conheça (acrescentada só no servidor) aparece a cinzento. */
export function tagStyle(color: string | null | undefined): TagStyle {
    return TAG_COLORS[color as TagColor] ?? TAG_COLORS.gray;
}
