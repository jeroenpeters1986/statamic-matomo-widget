<?php

return [
    'url' => env('MATOMO_URL', ''),
    'site_id' => (int) env('MATOMO_SITE_ID', 1),
    'token' => env('MATOMO_API_TOKEN', ''),
    'cache_minutes' => (int) env('MATOMO_CACHE_MINUTES', 5),
    'widget' => [
        'title' => env('MATOMO_WIDGET_TITLE', 'Matomo Statistics'),
        'days' => (int) env('MATOMO_WIDGET_DAYS', 30),
        'metrics' => ['nb_visits', 'nb_actions'],
        'chart_type' => 'line',
        'chart_height' => 300,
    ],
];
