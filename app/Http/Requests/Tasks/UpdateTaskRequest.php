<?php

namespace App\Http\Requests\Tasks;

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
