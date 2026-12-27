<?php

namespace App\Providers;

use App\Contracts\TaskAssistant;
use App\Services\AnthropicTaskAssistant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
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
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Registo, recuperar e repor palavra-passe: 5 pedidos por minuto por endereço IP,
        // contados à parte para cada formulário.
        RateLimiter::for('auth-forms', function (Request $request) {
            return Limit::perMinute(5)->by($request->route()?->uri().'|'.$request->ip());
        });
    }
}
