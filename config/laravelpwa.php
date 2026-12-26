<?php

/*
 * Os ícones e as imagens de arranque foram gerados a partir de public/images/icons/to-do-list.png,
 * um ficheiro por tamanho: o tamanho declarado tem de ser o tamanho real da imagem.
 */

$sizes = [72, 96, 128, 144, 152, 192, 384, 512];

$iconPath = fn (int $size) => "/images/icons/icon-{$size}x{$size}.png";

$splash = fn (string $size) => "/images/icons/splash-{$size}.png";

// Ícones do manifest: um por tamanho, mais uma variante "maskable" com margem maior,
// para o Android a poder recortar em círculo ou quadrado arredondado sem cortar o desenho.
$manifestIcons = array_map(fn (int $size) => [
    'src' => $iconPath($size),
    'type' => 'image/png',
    'sizes' => "{$size}x{$size}",
    'purpose' => 'any',
], $sizes);

$manifestIcons[] = [
    'src' => '/images/icons/icon-maskable-512x512.png',
    'type' => 'image/png',
    'sizes' => '512x512',
    'purpose' => 'maskable',
];

$shortcut = fn (string $name, string $description, string $url) => [
    'name' => $name,
    'description' => $description,
    'url' => $url,
    'icons' => [['src' => $iconPath(96), 'type' => 'image/png', 'sizes' => '96x96']],
];

return [
    'name' => 'To Do',
    'manifest' => [
        // O nome é fixo: não depende do APP_NAME, que numa instalação nova ainda diz "Laravel"
        'name' => 'To Do',
        'short_name' => 'To Do',
        // A aplicação instalada abre no início; sem sessão, o Laravel encaminha para o login
        'start_url' => '/dashboard',
        'background_color' => '#ffffff',
        'theme_color' => '#000000',
        'display' => 'standalone',
        'orientation' => 'any',
        'status_bar' => 'black',

        // Usados pelas etiquetas <link> e <meta> da página (o último é o ícone do iOS).
        // O manifest usa a lista completa definida em "custom".
        'icons' => collect($sizes)->mapWithKeys(fn (int $size) => [
            "{$size}x{$size}" => ['path' => $iconPath($size), 'purpose' => 'any'],
        ])->all(),

        'splash' => [
            '640x1136' => $splash('640x1136'),
            '750x1334' => $splash('750x1334'),
            '828x1792' => $splash('828x1792'),
            '1125x2436' => $splash('1125x2436'),
            '1242x2208' => $splash('1242x2208'),
            '1242x2688' => $splash('1242x2688'),
            '1536x2048' => $splash('1536x2048'),
            '1668x2224' => $splash('1668x2224'),
            '1668x2388' => $splash('1668x2388'),
            '2048x2732' => $splash('2048x2732'),
        ],

        // Definidos em "custom": o package não escreve o tamanho dos ícones dos atalhos
        'shortcuts' => [],

        // Chaves escritas tal e qual no manifest (sobrepõem-se às que o package gera)
        'custom' => [
            'id' => '/',
            'scope' => '/',
            'lang' => 'pt-PT',
            'description' => 'Gestão de tarefas pessoais com calendário e sugestões de atividades.',
            'icons' => $manifestIcons,
            // Atalhos do ícone da aplicação instalada
            'shortcuts' => [
                $shortcut('Nova tarefa', 'Adicionar uma nova tarefa', '/tasks/create'),
                $shortcut('Calendário', 'Ver as tarefas no calendário', '/tasks/calendar'),
            ],
        ],
    ],
];
