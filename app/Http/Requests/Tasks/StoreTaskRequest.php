<?php

namespace App\Http\Requests\Tasks;

use Closure;

/**
 * Criação de uma tarefa: a data é obrigatória e, tal como a hora de início, não pode estar no passado.
 */
class StoreTaskRequest extends TaskRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $now = $this->user()->localNow();
        $today = $now->toDateString();

        $rules = [
            ...$this->detailRules(),
            ...$this->scheduleRules(),
            // Ao criar, a data é obrigatória e não pode ser no passado; só na edição pode ficar vazia
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
        ];

        $rules['start_time'][] = function (string $attribute, mixed $value, Closure $fail) use ($now, $today): void {
            if ($value && $this->input('due_date') === $today && $value < $now->format('H:i')) {
                $fail('A hora de início não pode ser no passado.');
            }
        };

        return $rules;
    }
}
