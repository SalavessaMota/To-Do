<?php

namespace App\Http\Requests\Tasks;

class RescheduleTaskRequest extends TaskRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->scheduleRules(),
            'due_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
