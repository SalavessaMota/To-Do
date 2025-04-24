<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Claude\Claude3Api\Client as ClaudeClient;
use Claude\Claude3Api\Config as ClaudeConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SuggestionController extends Controller
{
    /**
     * Gera sugestões personalizadas com base na cidade e interesses do utilizador.
     */
    public function getSuggestions(Request $request)
    {
        $userId = Auth::id();
        $cooldownKey = 'cooldown_suggestions_user_' . $userId;
        $cooldownSeconds = 60;

        // Validação dos dados fornecidos
        $request->validate([
            'city'      => 'required|string|max:100',
            'interests' => 'required|string|max:255',
        ]);

        // Verifica se o utilizador ainda está em período de espera (cooldown)
        if (Cache::has($cooldownKey)) {
            $expiresAt = Cache::get($cooldownKey);
            $remaining = $expiresAt - now()->timestamp;

            return response()->json([
                'suggestions' => ["⏳ Por favor, aguarde {$remaining} segundos antes de pedir novas sugestões."]
            ]);
        }

        $city = $request->input('city');
        $interests = $request->input('interests');

        $anthropicConfig = new ClaudeConfig(config('services.anthropic.key'));
        $anthropicClient = new ClaudeClient($anthropicConfig);

        try {
            // Inicia o cooldown para este utilizador
            Cache::put($cooldownKey, now()->addSeconds($cooldownSeconds)->timestamp, $cooldownSeconds);

            // Chamada à API do Claude com instruções específicas
            $response = $anthropicClient->chat([
                'model'     => 'claude-3-opus-20240229',
                'maxTokens' => 512,
                'messages'  => [[
                    'role'    => 'user',
                    'content' => "Given I am interested in $interests, search the web and give me a list of 5 suggestions (without any introduction) to do in $city or nearby (within 5 kilometers).
                                    Make sure the suggestions you give can be done any day.
                                    Answer in European Portuguese, as a Markdown-style bullet list (e.g., each suggestion starts with -).
                                    Example of expected answer:
                                    '
                                        - Passear na praia de carcavelos.
                                        - Visitar a Torre de Belém.
                                    '
                                    Answer only with the list of suggestions and nothing else.
                                    Try to answer in short sentences.
                                    If the mentioned $city and $interests make no sense, please just answer exactly 'Não é possível obter sugestões para os dados inseridos'
                                    ",
                ]]
            ]);

            $text = trim($response->getContent()[0]['text'] ?? '');

            // Converte a resposta num array de sugestões limpas
            $suggestions = collect(preg_split("/\r\n|\n|\r/", $text))
                ->map(fn($line) => trim(ltrim($line, '-• ')))
                ->filter();

            return response()->json([
                'suggestions' => $suggestions->values(),
            ]);
        } catch (\Exception $e) {
            // Em caso de erro, regista-o e devolve uma mensagem genérica
            Log::error("Erro ao gerar sugestões com Claude: " . $e->getMessage());

            return response()->json([
                'suggestions' => 'Ocorreu um erro ao tentar obter sugestões. Por favor, tenta novamente mais tarde.',
            ], 500);
        }
    }
}
