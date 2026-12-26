<?php

namespace App\Contracts;

use App\Exceptions\AssistantUnavailable;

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
}
