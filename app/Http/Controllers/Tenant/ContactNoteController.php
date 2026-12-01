<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\DeleteNote;
use App\Actions\Contacts\UpdateNote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreNoteRequest;
use App\Http\Requests\Tenant\UpdateNoteRequest;
use App\Models\Contact;
use App\Models\Note;
use App\Models\User;
use App\Support\TenantArea;
use Illuminate\Http\RedirectResponse;

class ContactNoteController extends Controller
{
    public function store(StoreNoteRequest $request, Contact $contact, AddNote $addNote): RedirectResponse
    {
        $this->authorize('addNote', $contact);

        $actor = $request->user('tenant');

        abort_unless($actor instanceof User, 403);

        $addNote($actor, $contact, $request->validated('body'));

        return redirect()
            ->to(TenantArea::route('contacts.show', $contact))
            ->with('success', 'Note added.');
    }

    public function update(UpdateNoteRequest $request, Contact $contact, Note $note, UpdateNote $updateNote): RedirectResponse
    {
        $this->ensureNote($contact, $note);
        $this->authorize('update', $note);

        $updateNote($note, $request->validated('body'));

        return redirect()
            ->to(TenantArea::route('contacts.show', $contact))
            ->with('success', 'Note updated.');
    }

    public function destroy(Contact $contact, Note $note, DeleteNote $deleteNote): RedirectResponse
    {
        $this->ensureNote($contact, $note);
        $this->authorize('delete', $note);

        $deleteNote($note);

        return redirect()
            ->to(TenantArea::route('contacts.show', $contact))
            ->with('success', 'Note deleted.');
    }

    /**
     * A note id from another contact is not this contact's note.
     */
    private function ensureNote(Contact $contact, Note $note): void
    {
        abort_unless((int) $note->contact_id === (int) $contact->id, 404);
    }
}
