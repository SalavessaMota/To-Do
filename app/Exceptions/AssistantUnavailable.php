<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * O assistente de IA não conseguiu responder (erro da API, recusa, tempo esgotado,
 * resposta inválida ou chave em falta). A mensagem é para o log, não para o utilizador.
 */
class AssistantUnavailable extends RuntimeException
{
    /**
     * @param  bool  $transient  true para falhas de rede ou da API, em que vale a pena tentar de novo em breve;
     *                           false quando o pedido chegou a ser processado (e cobrado) ou há um problema de configuração.
     */
    public function __construct(string $message, public readonly bool $transient = false, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
