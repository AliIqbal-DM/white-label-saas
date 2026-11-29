<?php

namespace App\Policies;

use App\Models\ContactImport;
use App\Models\User;

class ContactImportPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ContactImport $import): bool
    {
        return $user->isAdmin() || $import->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
