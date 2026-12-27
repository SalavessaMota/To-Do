<?php

namespace App\Http\Controllers\Api;

use App\Contracts\TaskAssistant;
use App\Exceptions\AssistantUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuggestionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sugestões de atividades por cidade e interesses, pedidas ao assistente de IA.
 * Cada pedido tem custo, por isso há um período de espera por utilizador e tetos diários.
 */
class SuggestionController extends Controller
{
    /** Segundos de espera entre pedidos de sugestões do mesmo utilizador. */
    public const COOLDOWN = 60;

    /** Espera mais curta depois de uma falha de rede ou da API, para se poder tentar outra vez. */
    public const COOLDOWN_AFTER_FAILURE = 10;

    private const DAY = 86400;

    /**
     * Gera sugestões de atividades com base na cidade e nos interesses do utilizador.
     *
     * Respostas: 200 com "suggestions" (e "message" quando a lista vem vazia),
     * 422 dados inválidos, 429 em período de espera ou limite diário (com "retry_after"),
     * 503 serviço indisponível.
     */
    public function getSuggestions(SuggestionRequest $request, TaskAssistant $assistant): JsonResponse
    {
        $user = $request->user();
        $cooldownKey = 'suggestions:'.$user->id;

        // hit() incrementa de forma atómica: de vários pedidos em simultâneo, só o primeiro passa
        if (RateLimiter::hit($cooldownKey, self::COOLDOWN) > 1) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return $this->tooManyRequests("Aguarde {$seconds} segundos antes de pedir novas sugestões.", $seconds);
        }

        // Tetos diários, por utilizador e no total: cada pedido tem custo na API
        $limits = [
            'suggestions-day:'.$user->id => (int) config('services.anthropic.daily_limit_per_user'),
            'suggestions-day:all' => (int) config('services.anthropic.daily_limit'),
        ];

        foreach ($limits as $key => $limit) {
            if (RateLimiter::hit($key, self::DAY) > $limit) {
                return $this->tooManyRequests('Foi atingido o limite diário de sugestões. Tente novamente amanhã.', RateLimiter::availableIn($key));
            }
        }

        $city = $request->validated('city');
        $interests = $request->validated('interests');

        // Fica guardado para o formulário vir preenchido da próxima vez
        $user->forceFill(['suggestion_city' => $city, 'suggestion_interests' => $interests])->save();

        try {
            $suggestions = $assistant->suggestActivities($city, $interests);
        } catch (AssistantUnavailable $exception) {
            Log::warning('Sugestões indisponíveis: '.$exception->getMessage(), ['user_id' => $user->id]);

            // Só as falhas de rede ou da API encurtam a espera. Uma recusa ou uma resposta cortada
            // já foi cobrada, por isso mantém a espera normal.
            if ($exception->transient) {
                RateLimiter::clear($cooldownKey);
                RateLimiter::hit($cooldownKey, self::COOLDOWN_AFTER_FAILURE);
            }

            return response()->json([
                'message' => 'Não foi possível obter sugestões. Tente novamente mais tarde.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($suggestions === []) {
            return response()->json([
                'suggestions' => [],
                'message' => 'Não foi possível encontrar sugestões para a cidade e os interesses indicados.',
            ]);
        }

        return response()->json(['suggestions' => $suggestions]);
    }

    private function tooManyRequests(string $message, int $retryAfter): JsonResponse
    {
        return response()->json(['message' => $message, 'retry_after' => $retryAfter], Response::HTTP_TOO_MANY_REQUESTS);
    }
}
