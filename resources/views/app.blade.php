<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @php
            $branding = $page['props']['branding'] ?? null;
            $branded = is_array($branding);
            $primary = $branded && is_string($branding['primary_color'] ?? null) && preg_match('/^#[0-9A-F]{6}$/', $branding['primary_color']) === 1
                ? $branding['primary_color']
                : null;
            $accent = $branded && is_string($branding['accent_color'] ?? null) && preg_match('/^#[0-9A-F]{6}$/', $branding['accent_color']) === 1
                ? $branding['accent_color']
                : null;
            $contrast = $branded && in_array($branding['primary_contrast'] ?? null, ['black', 'white'], true)
                ? $branding['primary_contrast']
                : null;
            $favicon = $branded && is_string($branding['favicon_url'] ?? null) && preg_match('#^/branding/favicon\?v=[a-f0-9]{40}$#', $branding['favicon_url']) === 1
                ? $branding['favicon_url']
                : null;
            $title = $branded && is_string($branding['app_name'] ?? null) && $branding['app_name'] !== ''
                ? $branding['app_name']
                : config('app.name', 'Laravel');
        @endphp

        <title inertia>{{ $title }}</title>

        @if ($favicon)
            <link rel="icon" href="{{ $favicon }}">
        @endif

        @if ($primary && $accent && $contrast)
            <style>
                :root {
                    --brand: {{ $primary }};
                    --accent: {{ $accent }};
                    --brand-contrast: {{ $contrast }};
                }
            </style>
        @endif

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @viteReactRefresh
        @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
