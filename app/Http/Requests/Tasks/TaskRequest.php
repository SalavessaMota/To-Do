<?php

namespace App\Http\Requests\Tasks;

use App\Models\Tag;
use App\Models\Task;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Regras partilhadas pelos pedidos que criam ou alteram tarefas.
 * A autorização é feita no controlador, pela TaskPolicy.
 */
abstract class TaskRequest extends FormRequest
{
    /**
     * Tipos de anexo aceites. Ficam de fora HTML, SVG e scripts, que o browser executaria.
     */
    public const ATTACHMENT_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'txt', 'csv', 'zip',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aceita horas com segundos (H:i:s), como as devolve a base de dados, e valida-as como H:i.
     */
    protected function prepareForValidation(): void
    {
        $times = [];

        foreach (['start_time', 'end_time'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
                $times[$field] = substr($value, 0, 5);
            }
        }

        if ($times !== []) {
            $this->merge($times);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function scheduleRules(): array
    {
        return [
            'start_time' => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', $this->endsAfterStart()],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function detailRules(): array
    {
        $tags = $this->input('tags');

        // Com etiquetas a mais o pedido já é recusado; não se verifica cada uma na base de dados
        $tagRules = is_array($tags) && count($tags) > Tag::MAX_PER_TASK
            ? []
            : ['tags.*' => ['integer', 'distinct', Rule::exists('tags', 'id')->where('user_id', $this->user()->id)]];

        return [
            ...$tagRules,
            'title' => ['required', 'string', 'max:255'],
            // As notas são cifradas; 5000 caracteres cabem com folga numa coluna TEXT do MySQL
            'notes' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_TASK],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:'.implode(',', self::ATTACHMENT_EXTENSIONS), 'max:10240'],
        ];
    }

    protected function endsAfterStart(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $start = $this->input('start_time');

            if ($start && $value && $value <= $start) {
                $fail('A hora de término deve ser depois da hora de início.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'due_date.required' => 'Selecione uma data.',
            'due_date.date_format' => 'Selecione uma data válida.',
            'start_time.required_with' => 'Indique a hora de início.',
            'attachments.*.mimes' => 'Tipo de ficheiro não permitido. Aceites: :values.',
            'due_date.after_or_equal' => 'A data para realização deve ser hoje ou no futuro.',
            'start_time.date_format' => 'A hora de início deve ter o formato HH:MM.',
            'end_time.date_format' => 'A hora de término deve ter o formato HH:MM.',
            'tags.max' => 'Uma tarefa pode ter no máximo :max etiquetas.',
            'tags.*.exists' => 'Escolha uma das suas etiquetas.',
            'tags.*.integer' => 'Escolha uma das suas etiquetas.',
            'attachments.max' => 'Pode anexar no máximo :max ficheiros de cada vez.',
            'attachments.*.max' => 'Cada anexo pode ter no máximo 10 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'título',
            'notes' => 'notas',
            'due_date' => 'data',
            'start_time' => 'hora de início',
            'end_time' => 'hora de término',
            'priority' => 'prioridade',
            'completed' => 'estado',
            'attachments' => 'anexos',
            'tags' => 'etiquetas',
        ];
    }
}
