<?php

namespace App\Enums;

enum ImpersonationContext: string
{
    case Central = 'central';
    case Tenant = 'tenant';
}
