<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PushSubscriptionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notificações push: cada browser onde o utilizador as ativa fica com uma subscrição.
 */
class PushSubscriptionController extends Controller
{
    /**
     * Máximo de browsers com notificações por utilizador. Ao passar, sai a subscrição mais antiga.
     */
    public const MAX_PER_USER = 10;

    /**
     * Página de definições das notificações.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('settings/Notifications', [
            // Chave pública com que o browser cria a subscrição; nula se faltar alguma das duas chaves
            // (só com a pública a página deixava ativar, mas nada seria enviado)
            'vapidPublicKey' => config('webpush.vapid.public_key') && config('webpush.vapid.private_key')
                ? config('webpush.vapid.public_key')
                : null,
            // Impressões digitais dos endereços das subscrições do utilizador. O browser compara a sua com
            // estas: uma subscrição deixada por outra conta no mesmo browser não conta como ativa.
            'endpoints' => $request->user()->pushSubscriptions()->pluck('endpoint')->map(fn (string $endpoint) => hash('sha256', $endpoint))->values(),
        ]);
    }

    /**
     * Guarda (ou atualiza) a subscrição deste browser.
     */
    public function store(PushSubscriptionRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? null,
        )->touch();

        // As mais antigas saem: são de browsers que provavelmente já não existem
        $user->pushSubscriptions()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->slice(self::MAX_PER_USER)
            ->each->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Apaga a subscrição deste browser (só se for do utilizador).
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);

        $request->user()->pushSubscriptions()->where('endpoint', $data['endpoint'])->delete();

        return response()->json(['success' => true]);
    }
}
