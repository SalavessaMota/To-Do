<?php

namespace App\Http\Requests\Tasks;

/**
 * Edição de uma tarefa: a data pode ficar vazia ou no passado, e o estado de conclusão
 * pode vir no mesmo pedido.
 */
class UpdateTaskRequest extends TaskRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->detailRules(),
            ...$this->scheduleRules(),
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'completed' => ['sometimes', 'boolean'],
        ];
    }
}
