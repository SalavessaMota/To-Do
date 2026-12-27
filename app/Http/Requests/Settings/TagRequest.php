<?php

namespace App\Http\Requests\Settings;

use App\Models\Tag;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar ou alterar uma etiqueta. A autorização é feita no controlador, pela TagPolicy.
 */
class TagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            // Espaços a mais não contam: "Casa " e "Casa" são a mesma etiqueta
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:30', $this->withinLimit(), $this->uniqueForUser()],
            'color' => ['required', Rule::in(Tag::COLORS)],
        ];
    }

    /**
     * O limite só conta ao criar; alterar uma etiqueta existente é sempre possível.
     */
    private function withinLimit(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->route('tag') === null && $this->user()->tags()->count() >= Tag::MAX_PER_USER) {
                $fail('Atingiu o limite de '.Tag::MAX_PER_USER.' etiquetas.');
            }
        };
    }

    /**
     * Compara em PHP, sem distinguir maiúsculas nem acentos de forma diferente entre bases de dados
     * (o SQLite só ignora maiúsculas em ASCII; o MySQL depende da collation).
     */
    private function uniqueForUser(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $current = $this->route('tag');

            $taken = $this->user()->tags()
                ->when($current, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->pluck('name')
                ->contains(fn (string $name) => mb_strtolower($name) === mb_strtolower((string) $value));

            if ($taken) {
                $fail('Já tem uma etiqueta com esse nome.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Indique o nome da etiqueta.',
            'name.max' => 'O nome pode ter no máximo :max caracteres.',
            'color.required' => 'Escolha uma cor.',
            'color.in' => 'Escolha uma das cores disponíveis.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'color' => 'cor',
        ];
    }
}
