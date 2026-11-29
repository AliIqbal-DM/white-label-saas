<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

/**
 * The list itself is filtered by Contact::visibleTo(). viewAny is open
 * to every tenant user. A single private contact is not.
 */
class ContactPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Contact $contact): bool
    {
        return $user->isAdmin()
            || $contact->owner_id === $user->id
            || $contact->is_shared;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->manages($user, $contact);
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $this->manages($user, $contact);
    }

    public function addNote(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact);
    }

    /**
     * Sharing is an update: only an admin or the owner can set is_shared.
     */
    private function manages(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $contact->owner_id === $user->id;
    }
}
