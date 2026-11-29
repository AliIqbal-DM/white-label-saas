<?php

namespace App\Actions\Contacts;

use App\Http\Requests\Tenant\ContactRules;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateContact
{
    /**
     * The owner is the acting user. Nothing in the input can choose a different one.
     *
     * @param  list<mixed>  $tags
     */
    public function __invoke(
        User $owner,
        string $name,
        ?string $email = null,
        ?string $phone = null,
        ?string $company = null,
        bool $isShared = false,
        array $tags = [],
    ): Contact {
        $validated = ContactRules::validateContact([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'company' => $company,
            'is_shared' => $isShared,
            'tags' => $tags,
        ], $owner->id);

        return DB::transaction(function () use ($owner, $validated) {
            $contact = new Contact;
            $contact->owner_id = $owner->id;
            $this->fill($contact, $validated);

            try {
                $contact->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'email' => ContactRules::DUPLICATE_EMAIL,
                ]);
            }

            app(SyncContactTags::class)($contact, $validated['tags'] ?? []);

            return $contact;
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fill(Contact $contact, array $validated): void
    {
        $contact->fill([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'company' => $validated['company'] ?? null,
            'is_shared' => (bool) ($validated['is_shared'] ?? false),
        ]);
    }
}
