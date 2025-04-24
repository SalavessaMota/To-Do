<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <link rel="icon" type="image/svg+xml" href="data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iaXNvLTg4NTktMSI/Pg0KPCEtLSBVcGxvYWRlZCB0bzogU1ZHIFJlcG8sIHd3dy5zdmdyZXBvLmNvbSwgR2VuZXJhdG9yOiBTVkcgUmVwbyBNaXhlciBUb29scyAtLT4NCjxzdmcgZmlsbD0iIzAwMDAwMCIgdmVyc2lvbj0iMS4xIiBpZD0iQ2FwYV8xIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHhtbG5zOnhsaW5rPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5L3hsaW5rIiANCgkgdmlld0JveD0iMCAwIDI5NyAyOTciIHhtbDpzcGFjZT0icHJlc2VydmUiPg0KPGc+DQoJPHBhdGggZD0iTTIzNy4zMzMsMzNoLTUwLjE0Yy0yLjU1OC0xOC42MTMtMTguNTU2LTMzLTM3Ljg2LTMzcy0zNS4zMDMsMTQuMzg3LTM3Ljg2LDMzaC01MS4xNEM1MC40MDgsMzMsNDIsNDEuMDc1LDQyLDUxdjIyOA0KCQljMCw5LjkyNSw4LjQwOCwxOCwxOC4zMzMsMThoMTc3YzkuOTI1LDAsMTcuNjY3LTguMDc1LDE3LjY2Ny0xOFY1MUMyNTUsNDEuMDc1LDI0Ny4yNTgsMzMsMjM3LjMzMywzM3ogTTkzLjA1Miw0OA0KCQljMy40MzIsMTguMDMzLDE5LjA4NCwzMSwzOC4wOTIsMzFoMzYuMzc5YzE5LjAwOCwwLDM0LjY2LTEyLjk2NywzOC4wOTItMzFIMjIzdjIxNkg3NVY0OEg5My4wNTJ6IE0xNDkuMzMzLDE2DQoJCWMxMC40NTYsMCwxOS4yNDIsNy4yNTksMjEuNjAxLDE3aC00My4yMDFDMTMwLjA5MSwyMy4yNTksMTM4Ljg3NywxNiwxNDkuMzMzLDE2eiIvPg0KCTxyZWN0IHg9Ijk5IiB5PSIxMDkiIHdpZHRoPSI1MCIgaGVpZ2h0PSIxNSIvPg0KCTxwb2x5Z29uIHBvaW50cz0iMjAwLjY4OSwxMDUuMDc2IDE4OS42NDUsOTQuOTI0IDE3NS40MjcsMTEwLjM5IDE2OS4yMzcsMTA1LjM0NyAxNTkuNzYzLDExNi45NzYgMTc2LjkwNywxMzAuOTQ0IAkiLz4NCgk8cmVjdCB4PSI5OSIgeT0iMTU3IiB3aWR0aD0iNTAiIGhlaWdodD0iMTUiLz4NCgk8cG9seWdvbiBwb2ludHM9IjIwMC42ODksMTUzLjA3NiAxODkuNjQ1LDE0Mi45MjQgMTc1LjQyNywxNTguMzkgMTY5LjIzNywxNTMuMzQ3IDE1OS43NjMsMTY0Ljk3NiAxNzYuOTA3LDE3OC45NDQgCSIvPg0KCTxyZWN0IHg9Ijk5IiB5PSIyMDUiIHdpZHRoPSI1MCIgaGVpZ2h0PSIxNSIvPg0KCTxwb2x5Z29uIHBvaW50cz0iMjAwLjY4OSwyMDEuMDc2IDE4OS42NDUsMTkwLjkyNCAxNzUuNDI3LDIwNi4zOSAxNjkuMjM3LDIwMS4zNDcgMTU5Ljc2MywyMTIuOTc2IDE3Ni45MDcsMjI2Ljk0NCAJIi8+DQo8L2c+DQo8L3N2Zz4=">

        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

        <meta name="csrf-token" content="{{ csrf_token() }}">

        @laravelPWA

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <title inertia>{{ config('app.name', 'To Do') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @routes
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
