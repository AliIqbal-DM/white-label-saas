<?php

namespace App\Actions\Contacts;

use App\Http\Requests\Tenant\ContactRules;
use App\Models\Note;

class UpdateNote
{
    public function __invoke(Note $note, string $body): Note
    {
        $validated = ContactRules::validateNote(['body' => $body]);

        $note->body = $validated['body'];
        $note->save();

        return $note;
    }
}
