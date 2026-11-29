<?php

namespace App\Actions\Contacts;

use App\Http\Requests\Tenant\ContactRules;
use App\Models\Contact;
use App\Models\Note;
use App\Models\User;

class AddNote
{
    public function __invoke(User $author, Contact $contact, string $body): Note
    {
        $validated = ContactRules::validateNote(['body' => $body]);

        $note = new Note;
        $note->contact_id = $contact->id;
        $note->user_id = $author->id;
        $note->body = $validated['body'];
        $note->save();

        return $note;
    }
}
