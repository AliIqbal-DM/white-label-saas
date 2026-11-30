<?php

namespace App\Support;

/**
 * Names kept for the platform itself. A tenant id and a platform subdomain
 * label both draw from this list, so the two cannot drift apart.
 */
class ReservedNames
{
    /** @var list<string> */
    public const LIST = [
        'admin',
        'www',
        'api',
        'app',
        'mail',
        'platform',
        'central',
        'login',
        'logout',
        'static',
        'assets',
        'support',
        'help',
        'status',
        'docs',
    ];
}
