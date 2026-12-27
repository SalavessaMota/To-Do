<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Limite de tentativas atingido num formulário: em vez da página de erro 429 (que o Inertia
        // abriria numa janela), volta-se ao formulário com a mensagem junto ao campo do email.
        // Os pedidos JSON continuam a receber a resposta 429 normal.
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->expectsJson() || $request->isMethod('GET')) {
                return null;
            }

            $seconds = (int) ($exception->getHeaders()['Retry-After'] ?? 60);

            // Sem withInput(): os formulários (Inertia) mantêm os seus valores, e guardar o pedido na
            // sessão deixaria lá palavras-passe ou o token de reposição.
            return back()->withErrors(['email' => "Demasiadas tentativas. Tente novamente dentro de {$seconds} segundos."]);
        });
    })->create();
