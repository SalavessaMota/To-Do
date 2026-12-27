<?php

namespace Tests\Fakes;

use App\Contracts\TaskAssistant;
use App\Exceptions\AssistantUnavailable;
use Carbon\CarbonImmutable;

/**
 * Duplo do assistente de IA: devolve o que o teste definir e regista as chamadas.
 */
class FakeTaskAssistant implements TaskAssistant
{
    /** @var list<array{city: string, interests: string}> */
    public array $calls = [];

    /** @var list<array{text: string, now: string}> */
    public array $parseCalls = [];

    /**
     * O que parseTask devolve; nulo simula uma frase que não descreve uma tarefa.
     *
     * @var array<string, string>|null
     */
    public ?array $parsed = null;

    /**
     * @param  list<string>  $suggestions
     * @param  bool  $unavailable  Faz o assistente falhar.
     * @param  bool  $transient  A falha simulada é de rede ou da API (true) ou do próprio pedido (false).
     */
    public function __construct(
        public array $suggestions = [],
        public bool $unavailable = false,
        public bool $transient = true,
    ) {}

    public function suggestActivities(string $city, string $interests): array
    {
        $this->calls[] = ['city' => $city, 'interests' => $interests];

        if ($this->unavailable) {
            throw new AssistantUnavailable('Falha simulada.', transient: $this->transient);
        }

        return $this->suggestions;
    }

    public function parseTask(string $text, CarbonImmutable $now): ?array
    {
        $this->parseCalls[] = ['text' => $text, 'now' => $now->format('Y-m-d H:i e')];

        if ($this->unavailable) {
            throw new AssistantUnavailable('Falha simulada.', transient: $this->transient);
        }

        return $this->parsed;
    }
}
