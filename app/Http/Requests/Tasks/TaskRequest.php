<?php

namespace App\Http\Requests\Tasks;

use App\Models\Subtask;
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
            'recurrence' => ['nullable', Rule::in(Task::RECURRENCES), $this->needsDate()],
            'recurrence_until' => ['nullable', 'date_format:Y-m-d', $this->endsOnOrAfterDueDate()],
            'remind_minutes_before' => ['nullable', 'integer', Rule::in(Task::REMINDER_OPTIONS), $this->needsDate('Para receber um lembrete, escolha uma data.'), $this->reminderStillAhead()],
            'tags' => ['nullable', 'array', 'max:'.Tag::MAX_PER_TASK],
            ...$this->subtaskRules(),
            // No máximo 10 ficheiros por pedido, de 10 MB cada (10240 KB)
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:'.implode(',', self::ATTACHMENT_EXTENSIONS), 'max:10240'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function subtaskRules(): array
    {
        $subtasks = $this->input('subtasks');

        $rules = ['subtasks' => ['nullable', 'array', 'max:'.Subtask::MAX_PER_TASK]];

        // Com subtarefas a mais o pedido já é recusado; não se valida cada uma
        if (is_array($subtasks) && count($subtasks) > Subtask::MAX_PER_TASK) {
            return $rules;
        }

        return [
            ...$rules,
            'subtasks.*' => ['array'],
            'subtasks.*.id' => ['nullable', 'integer'],
            'subtasks.*.title' => ['required', 'string', 'max:255'],
            'subtasks.*.completed' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Uma tarefa que se repete, ou com lembrete, precisa de uma data.
     */
    private function needsDate(string $message = 'Para a tarefa se repetir, escolha uma data.'): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message): void {
            // "0" (lembrete na hora) também conta como preenchido
            if ($value !== null && $value !== '' && ! $this->input('due_date')) {
                $fail($message);
            }
        };
    }

    /**
     * Um lembrete cuja hora já passou nunca seria enviado: recusa-se, para não parecer que está marcado.
     * Só quando o lembrete é novo ou a data, a hora ou a antecedência mudam; editar outra coisa numa
     * tarefa cujo lembrete já saiu não dá erro.
     */
    private function reminderStillAhead(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $dueDate = $this->input('due_date');

            if ($value === null || $value === '' || ! is_string($dueDate) || $dueDate === '') {
                return;
            }

            $candidate = new Task([
                'due_date' => $dueDate,
                'start_time' => $this->input('start_time') ?: null,
                'remind_minutes_before' => (int) $value,
            ]);
            $candidate->setRelation('user', $this->user());

            $current = $this->route('task');

            if ($current instanceof Task
                && substr((string) $current->due_date, 0, 10) === $candidate->due_date
                && $current->start_time === $candidate->start_time
                && $current->remind_minutes_before === $candidate->remind_minutes_before) {
                return;
            }

            try {
                $remindAt = $candidate->remindAt();
            } catch (\Throwable) {
                // Data ou hora inválidas: as regras desses campos já tratam do erro
                return;
            }

            if ($remindAt?->isPast()) {
                $fail('A hora deste lembrete já passou. Escolha outra antecedência ou tire o lembrete.');
            }
        };
    }

    /**
     * As datas são Y-m-d, por isso comparam-se como texto.
     */
    private function endsOnOrAfterDueDate(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $dueDate = $this->input('due_date');

            if ($value && is_string($dueDate) && $value < $dueDate) {
                $fail('A repetição não pode acabar antes da data da tarefa.');
            }
        };
    }

    /**
     * As horas são H:i, por isso comparam-se como texto.
     */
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
            'recurrence.in' => 'Escolha uma das opções de repetição.',
            'remind_minutes_before.in' => 'Escolha uma das opções de lembrete.',
            'remind_minutes_before.integer' => 'Escolha uma das opções de lembrete.',
            'recurrence_until.date_format' => 'Selecione uma data válida.',
            'due_date.date_format' => 'Selecione uma data válida.',
            'start_time.required_with' => 'Indique a hora de início.',
            'attachments.*.mimes' => 'Tipo de ficheiro não permitido. Aceites: :values.',
            'due_date.after_or_equal' => 'A data para realização deve ser hoje ou no futuro.',
            'start_time.date_format' => 'A hora de início deve ter o formato HH:MM.',
            'end_time.date_format' => 'A hora de término deve ter o formato HH:MM.',
            'tags.max' => 'Uma tarefa pode ter no máximo :max etiquetas.',
            'tags.*.exists' => 'Escolha uma das suas etiquetas.',
            'tags.*.integer' => 'Escolha uma das suas etiquetas.',
            'subtasks.max' => 'Uma tarefa pode ter no máximo :max subtarefas.',
            'subtasks.*.title.required' => 'Escreva a subtarefa ou remova-a.',
            'subtasks.*.title.max' => 'Cada subtarefa pode ter no máximo :max caracteres.',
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
            'recurrence' => 'repetição',
            'remind_minutes_before' => 'lembrete',
            'recurrence_until' => 'fim da repetição',
            'completed' => 'estado',
            'attachments' => 'anexos',
            'tags' => 'etiquetas',
            'subtasks' => 'subtarefas',
            'subtasks.*.title' => 'subtarefa',
        ];
    }
}
