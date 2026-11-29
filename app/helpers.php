<?php

if (! function_exists('central_url')) {
    /**
     * Absolute URL on the central domain from config.
     * During impersonation the request host is the tenant, so url() would
     * build the wrong origin.
     */
    function central_url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME);
        $scheme = is_string($scheme) && $scheme !== '' ? $scheme : 'https';
        $domain = (string) config('tenancy.central_domains.0');
        $path = '/'.ltrim($path, '/');

        return $scheme.'://'.$domain.$path;
    }
}
