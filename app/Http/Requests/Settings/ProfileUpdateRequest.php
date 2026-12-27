<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Um nome antigo de fuso horário (ex.: Europe/Kiev) é trocado pelo atual antes de validar:
     * nem todos os servidores conhecem os antigos.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('timezone'))) {
            $this->merge(['timezone' => User::currentTimezoneName($this->input('timezone'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Os nomes antigos já foram trocados pelos atuais (ver prepareForValidation)
            'timezone' => ['sometimes', 'required', 'timezone:all_with_bc'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'timezone' => 'fuso horário',
        ];
    }
}
