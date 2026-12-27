<?php

namespace App\Http\Requests\Tasks;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Intervalo de datas pedido pelo calendário.
 */
class CalendarEventsRequest extends FormRequest
{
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
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
        ];
    }

    /**
     * Intervalo [início, fim[ em dias. O calendário envia datas ISO com hora e desvio;
     * interessa o dia tal como foi escrito, e o fim é exclusivo.
     *
     * @return array{0: string, 1: string}
     */
    public function range(): array
    {
        $validated = $this->validated();

        return [
            Carbon::parse($validated['start'])->toDateString(),
            Carbon::parse($validated['end'])->toDateString(),
        ];
    }
}
