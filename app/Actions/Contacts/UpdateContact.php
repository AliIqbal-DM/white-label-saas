<?php

namespace App\Actions\Contacts;

use App\Http\Requests\Tenant\ContactRules;
use App\Models\Contact;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateContact
{
    /**
     * Sharing is is_shared on this update. The owner never changes.
     *
     * @param  list<mixed>  $tags
     */
    public function __invoke(
        Contact $contact,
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
        ], $contact->owner_id, $contact->id);

        return DB::transaction(function () use ($contact, $validated) {
            $contact->fill([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'company' => $validated['company'] ?? null,
                'is_shared' => (bool) ($validated['is_shared'] ?? false),
            ]);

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
}
