<?php

namespace App\Actions\Users;

use App\Exceptions\ContactReassignmentException;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class DeleteUser
{
    use LocksTenantAdmins;

    /**
     * contacts.owner_id is ON DELETE RESTRICT, so those rows move to the
     * acting admin in this same transaction. Notes and imports use
     * nullOnDelete, which clears the author as the user row goes.
     */
    public function __invoke(User $user, User $actingAdmin): void
    {
        $this->withLockedAdmins($user, function (User $locked, int $adminCount) use ($actingAdmin) {
            if ($locked->isOwner()) {
                throw new AuthorizationException("The owner can't be deleted.");
            }

            $this->guardLastAdmin($locked, $adminCount, true);
            $this->reassignContacts($locked, $actingAdmin);

            app(RevokeUserSessions::class)($locked);

            $locked->delete();
        });
    }

    private function reassignContacts(User $user, User $actingAdmin): void
    {
        $emails = Contact::query()
            ->where('owner_id', $user->id)
            ->whereNotNull('email')
            ->pluck('email');

        $clash = $emails->isNotEmpty() && Contact::query()
            ->where('owner_id', $actingAdmin->id)
            ->whereIn('email', $emails)
            ->exists();

        if ($clash) {
            throw new ContactReassignmentException;
        }

        Contact::query()
            ->where('owner_id', $user->id)
            ->update([
                'owner_id' => $actingAdmin->id,
                'updated_at' => now(),
            ]);
    }
}
