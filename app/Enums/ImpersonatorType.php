<?php

namespace App\Enums;

enum ImpersonatorType: string
{
    case CentralAdmin = 'central_admin';
    case TenantUser = 'tenant_user';
}
