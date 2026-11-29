<?php

namespace App\Enums;

enum TenantRole: string
{
    case Admin = 'admin';
    case User = 'user';

    /**
     * Higher rank may act on a lower one. Equal ranks are not higher.
     */
    public function rank(): int
    {
        return match ($this) {
            self::User => 1,
            self::Admin => 2,
        };
    }

    public function outranks(self $other): bool
    {
        return $this->rank() > $other->rank();
    }
}
