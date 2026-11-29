<?php

/**
 * White-label defaults. The displayed app name is the tenant's own name
 * until a branding row sets one. These values are read from the central
 * app, including during a tenant request.
 */
return [

    'defaults' => [
        'primary_color' => '#4F46E5',
        'accent_color' => '#F59E0B',
    ],

    'limits' => [
        'sidebar' => 10,
        'footer' => 8,
    ],

    'icons' => [
        'home',
        'users',
        'book-open',
        'life-buoy',
        'link',
        'mail',
        'settings',
        'bar-chart',
        'file-text',
        'help-circle',
        'shield',
        'credit-card',
    ],

    'assets' => [
        'logo' => [
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
            'max_kilobytes' => 2048,
        ],
        'favicon' => [
            'extensions' => ['png', 'ico'],
            'mimes' => ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'],
            'max_kilobytes' => 512,
        ],
    ],

];
