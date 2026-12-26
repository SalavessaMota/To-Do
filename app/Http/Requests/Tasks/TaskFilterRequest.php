<?php

namespace App\Http\Requests\Tasks;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaskFilterRequest extends FormRequest
{
    private const KEYS = ['state', 'priority', 'due_date'];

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
        ];
    }

    /**
     * Filtros normalizados. Sem nenhum filtro no pedido, mostra as tarefas de hoje.
     *
     * @return array{state: string, priority: string, due_date: ?string}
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
        ];
    }
}
