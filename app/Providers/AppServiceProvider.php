<?php

namespace App\Providers;

use App\Contracts\TaskAssistant;
use App\Services\AnthropicTaskAssistant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Regista os serviços da aplicação.
     */
    public function register(): void
    {
        $this->app->bind(TaskAssistant::class, function () {
            $config = config('services.anthropic');

            return new AnthropicTaskAssistant(
                apiKey: $config['key'],
                model: $config['model'],
                webSearch: $config['web_search'],
                timeout: $config['timeout'],
            );
        });
    }

    /**
     * Configura os limites de pedidos e o registo das notificações que falham.
     */
    public function boot(): void
    {
        // Registo, recuperar e repor palavra-passe: 5 pedidos por minuto por endereço IP,
        // contados à parte para cada formulário.
        RateLimiter::for('auth-forms', function (Request $request) {
            return Limit::perMinute(5)->by($request->route()?->uri().'|'.$request->ip());
        });

        // O canal de push não lança erro quando o serviço recusa uma notificação (chaves erradas, limite
        // atingido): só dispara este evento. Sem o registar, as notificações falhavam sem ninguém saber.
        Event::listen(NotificationFailed::class, function (NotificationFailed $event): void {
            $report = $event->data['report'] ?? null;

            Log::warning('Notificação não entregue', [
                'channel' => $event->channel,
                'notification' => $event->notification::class,
                'user_id' => $event->notifiable->id ?? null,
                'reason' => is_object($report) && method_exists($report, 'getReason') ? $report->getReason() : null,
                // Só o servidor do endereço: o endereço completo identifica o dispositivo
                'host' => is_object($report) && method_exists($report, 'getEndpoint') ? parse_url($report->getEndpoint(), PHP_URL_HOST) : null,
            ]);
        });
    }
}
