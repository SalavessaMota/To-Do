<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Testing
    |--------------------------------------------------------------------------
    |
    | As páginas deste projeto estão em resources/js/pages (minúsculas). Sem
    | isto, assertInertia()->component() falha em sistemas de ficheiros que
    | distinguem maiúsculas, como o Linux do CI.
    |
    */

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [
            resource_path('js/pages'),
        ],
        'page_extensions' => [
            'vue',
        ],
    ],

];
