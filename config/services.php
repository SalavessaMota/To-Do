<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),

        // Modelo usado pelo assistente (sugestões de atividades e criação de tarefas por frase)
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),

        // Deixa o modelo pesquisar na web antes de sugerir atividades (mais lento e com custo por pesquisa);
        // não se aplica às tarefas por frase
        'web_search' => (bool) env('ANTHROPIC_WEB_SEARCH', true),

        // Segundos de espera por cada pedido à API (um valor vazio não pode significar "sem limite")
        'timeout' => (float) (env('ANTHROPIC_TIMEOUT') ?: 25),

        // Tetos diários de pedidos ao assistente, para limitar o custo: por utilizador e no total.
        // Contam à parte para as sugestões de atividades e para a criação de tarefas por frase,
        // por isso o máximo diário de pedidos é o dobro destes valores.
        'daily_limit_per_user' => (int) (env('ANTHROPIC_DAILY_LIMIT_PER_USER') ?: 30),
        'daily_limit' => (int) (env('ANTHROPIC_DAILY_LIMIT') ?: 300),
    ],
];
