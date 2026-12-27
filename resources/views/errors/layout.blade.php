<!DOCTYPE html>
<html lang="pt">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <link rel="icon" href="{{ asset('images/icons/icon-72x72.png') }}">
        {{-- A fonte é a da aplicação; se não carregar, a página usa a do sistema --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..600&display=swap">
        <title>@yield('title') - {{ config('app.name', 'To Do') }}</title>

        {{-- Página autónoma: os estilos vão embutidos, para aparecer mesmo quando os ficheiros da aplicação falham.
             As cores são as do tema da aplicação (resources/css/app.css). --}}
        <style>
            :root {
                color-scheme: light dark;
                --background: hsl(240 20% 99%);
                --foreground: hsl(232 25% 12%);
                --muted: hsl(232 10% 40%);
                --border: hsl(235 18% 90%);
                --card: #fff;
                --primary: hsl(243 75% 59%);
                --primary-foreground: #fff;
                --accent: hsl(235 85% 96%);
                --accent-foreground: hsl(245 58% 45%);
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    --background: hsl(232 22% 8%);
                    --foreground: hsl(225 25% 95%);
                    --muted: hsl(228 14% 68%);
                    --border: hsl(232 15% 24%);
                    --card: hsl(232 20% 12%);
                    --primary: hsl(234 89% 74%);
                    --primary-foreground: hsl(232 40% 10%);
                    --accent: hsl(238 35% 20%);
                    --accent-foreground: hsl(232 95% 88%);
                }
            }

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem;
                background: var(--background);
                color: var(--foreground);
                font-family: Inter, ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                -webkit-font-smoothing: antialiased;
            }

            main {
                width: 100%;
                max-width: 28rem;
                padding: 2rem;
                text-align: center;
                background: var(--card);
                border: 1px solid var(--border);
                border-radius: 0.875rem;
                box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
            }

            .code {
                display: inline-block;
                margin: 0 0 1rem;
                padding: 0.25rem 0.75rem;
                border-radius: 999px;
                background: var(--accent);
                color: var(--accent-foreground);
                font-size: 0.8125rem;
                font-weight: 600;
            }

            h1 {
                margin: 0 0 0.5rem;
                font-size: 1.5rem;
                font-weight: 600;
                letter-spacing: -0.01em;
            }

            p {
                margin: 0 0 1.5rem;
                color: var(--muted);
                line-height: 1.5;
            }

            a {
                display: inline-block;
                padding: 0.625rem 1.25rem;
                border-radius: 0.5rem;
                background: var(--primary);
                color: var(--primary-foreground);
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
            }

            a:focus-visible {
                outline: 2px solid var(--primary);
                outline-offset: 2px;
            }
        </style>
    </head>
    <body>
        <main>
            <p class="code">Erro @yield('code')</p>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            {{-- Num pedido do Inertia a página aparece numa janela sobreposta e isolada, onde uma ligação não
                 consegue navegar: aí não se mostra o botão (a janela fecha-se com Escape ou clicando fora). --}}
            @unless (request()->header('X-Inertia'))
                <a href="{{ url('/') }}">Voltar ao início</a>
            @endunless
        </main>
    </body>
</html>
