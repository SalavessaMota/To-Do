<?php

namespace App\Providers;

use App\Contracts\TaskAssistant;
use App\Services\AnthropicTaskAssistant;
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
        //
    }
}
