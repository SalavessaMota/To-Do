<?php

namespace App\Contracts;

use App\Exceptions\AssistantUnavailable;
use Carbon\CarbonImmutable;

/**
 * Assistente de IA da aplicação. A implementação real fala com a API da Anthropic;
 * os testes usam um duplo, para nunca dependerem da rede.
 */
interface TaskAssistant
{
    /**
     * Sugere atividades para fazer numa cidade, de acordo com os interesses indicados.
     *
     * @return list<string> Frases curtas, prontas a servir de título de tarefa.
     *                      Lista vazia quando os dados não permitem sugerir nada.
     *
     * @throws AssistantUnavailable Quando o serviço de IA falha ou não está configurado.
     */
    public function suggestActivities(string $city, string $interests): array;

    /**
     * Interpreta uma frase do utilizador ("Dentista amanhã às 15h, todas as semanas") como uma tarefa.
     *
     * @param  CarbonImmutable  $now  Momento atual no fuso horário do utilizador, para "hoje", "amanhã", "sexta"...
     * @return array{title: string, notes: string, due_date: string, start_time: string, end_time: string, priority: string, recurrence: string}|null
     *                                                                                                                                                  Campos prontos para o formulário de tarefa (vazios quando a frase não os indica;
     *                                                                                                                                                  "recurrence" é "none" quando não se repete). Nulo quando a frase não descreve uma tarefa.
     *
     * @throws AssistantUnavailable Quando o serviço de IA falha ou não está configurado.
     */
    public function parseTask(string $text, CarbonImmutable $now): ?array;
}
