<?php

namespace App\Enums;

enum TenantRole: string
{
    case Admin = 'admin';
    case User = 'user';
}
