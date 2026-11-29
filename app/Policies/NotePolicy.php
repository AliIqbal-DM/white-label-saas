<?php

namespace App\Policies;

use App\Models\Note;
use App\Models\User;

class NotePolicy
{
    public function update(User $user, Note $note): bool
    {
        return $this->changes($user, $note);
    }

    public function delete(User $user, Note $note): bool
    {
        return $this->changes($user, $note);
    }

    /**
     * A deleted author leaves user_id null, so only an admin can still change it.
     */
    private function changes(User $user, Note $note): bool
    {
        return $user->isAdmin() || $note->user_id === $user->id;
    }
}
