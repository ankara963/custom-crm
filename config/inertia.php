<?php

return [
    'ssr' => ['enabled' => false],
    'history' => ['encrypt' => true],
    'pages' => [
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['jsx'],
        'ensure_pages_exist' => true,
    ],
];
