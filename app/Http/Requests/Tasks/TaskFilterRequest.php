<?php

namespace App\Http\Requests\Tasks;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros e paginação da lista de tarefas.
 */
class TaskFilterRequest extends FormRequest
{
    /**
     * Tarefas mostradas de cada vez.
     */
    public const PAGE_SIZE = 50;

    /**
     * Limite máximo que "Carregar mais" pode pedir.
     */
    public const MAX_LIMIT = 1000;

    /**
     * Parâmetros que contam como filtro. "limit" fica de fora: carregar mais sem filtros
     * continua a mostrar as tarefas de hoje.
     */
    private const KEYS = ['state', 'priority', 'due_date', 'tag', 'q'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'state' => ['nullable', Rule::in(['all', 'pending', 'completed'])],
            'priority' => ['nullable', Rule::in(['all', ...Task::PRIORITIES])],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'tag' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ];
    }

    /**
     * Quantas tarefas mostrar. O botão "Carregar mais" pede a mesma lista com um limite maior.
     */
    public function limit(): int
    {
        return (int) ($this->validated()['limit'] ?? self::PAGE_SIZE);
    }

    /**
     * Uma etiqueta que não é do utilizador ou que já foi apagada (um endereço guardado, outro separador)
     * conta como "sem filtro", em vez de recusar o pedido.
     */
    private function knownTag(mixed $tag): ?int
    {
        if ($tag === null || $tag === '') {
            return null;
        }

        return $this->user()->tags()->whereKey((int) $tag)->exists() ? (int) $tag : null;
    }

    /**
     * Filtros normalizados. Sem nenhum filtro no pedido, mostra as tarefas de hoje.
     *
     * @return array{state: string, priority: string, due_date: ?string, tag: ?int, q: string}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'state' => $validated['state'] ?? 'all',
            'priority' => $validated['priority'] ?? 'all',
            'due_date' => $this->hasAny(self::KEYS)
                ? ($validated['due_date'] ?? null)
                : $this->user()->today(),
            'tag' => $this->knownTag($validated['tag'] ?? null),
            'q' => trim((string) ($validated['q'] ?? '')),
        ];
    }
}
