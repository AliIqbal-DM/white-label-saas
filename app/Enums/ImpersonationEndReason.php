<?php

namespace App\Enums;

enum ImpersonationEndReason: string
{
    case Stopped = 'stopped';
    case LoggedOut = 'logged_out';
    case Expired = 'expired';
}
