<?php

namespace App\Actions\Contacts;

use App\Models\Note;

class DeleteNote
{
    public function __invoke(Note $note): void
    {
        $note->delete();
    }
}
