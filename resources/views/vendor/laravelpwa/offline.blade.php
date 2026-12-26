{{--
    Página mostrada pelo service worker quando não há rede.
    É autónoma de propósito: sem layout, sem Vite e sem nenhum outro ficheiro, porque
    tem de aparecer inteira a partir da cache. O ícone vai embutido na própria página:
    o service worker só responde a navegações, por isso uma imagem à parte não chegaria sem rede.

    Ao alterar esta página, atualizar a VERSION em public/serviceworker.js (o teste indica o valor).
--}}
@php
    $icon = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/icons/icon-192x192.png')));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Sem ligação - {{ config('app.name', 'To Do') }}</title>

        <style>
            :root {
                color-scheme: light dark;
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
                font-family: ui-sans-serif, system-ui, sans-serif;
                background: #ffffff;
                color: #0a0a0a;
            }

            main {
                max-width: 24rem;
                text-align: center;
            }

            img {
                width: 96px;
                height: 96px;
                border-radius: 1rem;
            }

            h1 {
                margin: 1.5rem 0 0.5rem;
                font-size: 1.5rem;
                font-weight: 600;
            }

            p {
                margin: 0 0 1.5rem;
                line-height: 1.5;
                color: #525252;
            }

            button {
                font: inherit;
                font-weight: 500;
                cursor: pointer;
                border: 0;
                border-radius: 0.375rem;
                padding: 0.625rem 1.25rem;
                background: #171717;
                color: #fafafa;
            }

            button:focus-visible {
                outline: 2px solid #171717;
                outline-offset: 2px;
            }

            @media (prefers-color-scheme: dark) {
                body {
                    background: #0a0a0a;
                    color: #fafafa;
                }

                p {
                    color: #a3a3a3;
                }

                button {
                    background: #fafafa;
                    color: #171717;
                }

                button:focus-visible {
                    outline-color: #fafafa;
                }
            }
        </style>
    </head>
    <body>
        <main>
            <img src="{{ $icon }}" alt="" width="96" height="96">
            <h1>Está sem ligação à internet</h1>
            <p>Não foi possível carregar a página. Verifique a ligação e tente novamente.</p>
            <button type="button" onclick="window.location.reload()">Tentar novamente</button>
        </main>
    </body>
</html>
