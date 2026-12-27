<?php

namespace App\Http\Controllers\Api;

use App\Contracts\TaskAssistant;
use App\Exceptions\AssistantUnavailable;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Criação de tarefas em linguagem natural: o utilizador escreve uma frase ("Dentista amanhã às 15h")
 * e o assistente devolve os campos de uma tarefa, para o formulário vir preenchido.
 * Nada é guardado aqui: a tarefa só existe depois de o utilizador a confirmar no formulário.
 */
class TaskParseController extends Controller
{
    /** Segundos de espera entre pedidos do mesmo utilizador. */
    public const COOLDOWN = 5;

    private const DAY = 86400;

    /**
     * Respostas: 200 com "task" (ou "task" a nulo e "message" quando a frase não descreve uma tarefa),
     * 422 dados inválidos, 429 em período de espera ou limite diário (com "retry_after"),
     * 503 serviço indisponível.
     */
    public function __invoke(Request $request, TaskAssistant $assistant): JsonResponse
    {
        $text = $request->validate(
            ['text' => ['required', 'string', 'max:500']],
            ['text.required' => 'Escreva a tarefa.', 'text.max' => 'A frase pode ter no máximo :max caracteres.'],
        )['text'];

        $user = $request->user();
        $cooldownKey = 'task-parse:'.$user->id;

        // hit() incrementa de forma atómica: de vários pedidos em simultâneo, só o primeiro passa
        if (RateLimiter::hit($cooldownKey, self::COOLDOWN) > 1) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return $this->tooManyRequests("Aguarde {$seconds} segundos antes de tentar de novo.", $seconds);
        }

        // Tetos diários próprios, por utilizador e no total: cada pedido tem custo na API
        $limits = [
            'task-parse-day:'.$user->id => (int) config('services.anthropic.daily_limit_per_user'),
            'task-parse-day:all' => (int) config('services.anthropic.daily_limit'),
        ];

        foreach ($limits as $key => $limit) {
            if (RateLimiter::hit($key, self::DAY) > $limit) {
                return $this->tooManyRequests('Foi atingido o limite diário de pedidos ao assistente. Tente novamente amanhã.', RateLimiter::availableIn($key));
            }
        }

        try {
            $task = $assistant->parseTask($text, $user->localNow());
        } catch (AssistantUnavailable $exception) {
            Log::warning('Assistente indisponível ao interpretar uma tarefa: '.$exception->getMessage(), ['user_id' => $user->id]);

            return response()->json([
                'message' => 'O assistente não está disponível neste momento. Pode criar a tarefa à mão.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($task === null) {
            return response()->json([
                'task' => null,
                'message' => 'Não foi possível perceber a tarefa. Tente descrevê-la de outra forma.',
            ]);
        }

        return response()->json(['task' => $task]);
    }

    private function tooManyRequests(string $message, int $retryAfter): JsonResponse
    {
        return response()->json(['message' => $message, 'retry_after' => $retryAfter], Response::HTTP_TOO_MANY_REQUESTS);
    }
}
