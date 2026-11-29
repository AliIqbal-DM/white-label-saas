<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Contacts\CreateContact;
use App\Actions\Contacts\DeleteContact;
use App\Actions\Contacts\UpdateContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreContactRequest;
use App\Http\Requests\Tenant\UpdateContactRequest;
use App\Models\Contact;
use App\Models\Note;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contacts live in the current tenant database. {contact} is resolved
 * without visibleTo, so a private contact owned by someone else reaches
 * the policy and returns 403. An id that is not in this tenant is 404.
 * Returning 404 for a private contact is a possible later hardening.
 */
class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Contact::class);

        $actor = $this->actor($request);
        $search = $request->string('q')->trim()->toString();
        $tag = $request->string('tag')->toString();
        $tagId = ctype_digit($tag) ? (int) $tag : null;

        $contacts = Contact::query()
            ->visibleTo($actor)
            ->with(['owner:id,name', 'tags'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$this->escapeLike(mb_strtolower($search)).'%';

                $query->where(function ($query) use ($like) {
                    $query->whereRaw('lower(name) like ?', [$like])
                        ->orWhereRaw('lower(email) like ?', [$like])
                        ->orWhereRaw('lower(phone) like ?', [$like])
                        ->orWhereRaw('lower(company) like ?', [$like]);
                });
            })
            ->when($tagId !== null, function ($query) use ($tagId) {
                $query->whereHas('tags', fn ($query) => $query->whereKey($tagId));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Contact $contact) => $this->summarize($contact, $actor));

        return Inertia::render('Tenant/Contacts/Index', [
            'contacts' => $contacts,
            'filters' => [
                'q' => $search,
                'tag' => $tagId === null ? '' : (string) $tagId,
            ],
            'tags' => $this->tagOptions(),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Contact::class);

        return Inertia::render('Tenant/Contacts/Create', [
            'tags' => $this->tagOptions(),
        ]);
    }

    public function store(StoreContactRequest $request, CreateContact $createContact): RedirectResponse
    {
        $this->authorize('create', Contact::class);

        $contact = $createContact(
            $this->actor($request),
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('phone'),
            $request->validated('company'),
            $request->boolean('is_shared'),
            $this->tags($request),
        );

        return redirect()
            ->route('tenant.contacts.show', $contact)
            ->with('success', 'Contact created.');
    }

    public function show(Request $request, Contact $contact): Response
    {
        $this->authorize('view', $contact);

        $actor = $this->actor($request);
        $contact->load(['owner:id,name', 'tags']);

        $notes = $contact->notes()
            ->with('author:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Note $note) => [
                'id' => $note->id,
                'body' => $note->body,
                'author' => $note->author?->name ?? 'Former user',
                'created_at' => $note->created_at?->format('M j, Y g:i a'),
                'canUpdate' => $actor->can('update', $note),
                'canDelete' => $actor->can('delete', $note),
            ])
            ->all();

        return Inertia::render('Tenant/Contacts/Show', [
            'contact' => [
                'id' => $contact->id,
                'name' => $contact->name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'company' => $contact->company,
                'is_shared' => $contact->is_shared,
                'owner' => $contact->owner->name,
                'tags' => $contact->tags->map(fn (Tag $tag) => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                ])->all(),
                'notes' => $notes,
            ],
            'canUpdate' => $actor->can('update', $contact),
            'canDelete' => $actor->can('delete', $contact),
            'canAddNote' => $actor->can('addNote', $contact),
        ]);
    }

    public function edit(Request $request, Contact $contact): Response
    {
        $this->authorize('update', $contact);

        $contact->load('tags');

        return Inertia::render('Tenant/Contacts/Edit', [
            'contact' => [
                'id' => $contact->id,
                'name' => $contact->name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'company' => $contact->company,
                'is_shared' => $contact->is_shared,
                'tags' => $contact->tags->pluck('name')->values()->all(),
            ],
            'tags' => $this->tagOptions(),
            'canDelete' => $this->actor($request)->can('delete', $contact),
        ]);
    }

    public function update(UpdateContactRequest $request, Contact $contact, UpdateContact $updateContact): RedirectResponse
    {
        $this->authorize('update', $contact);

        $updateContact(
            $contact,
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('phone'),
            $request->validated('company'),
            $request->boolean('is_shared'),
            $this->tags($request),
        );

        return redirect()
            ->route('tenant.contacts.show', $contact)
            ->with('success', 'Contact updated.');
    }

    public function destroy(Request $request, Contact $contact, DeleteContact $deleteContact): RedirectResponse
    {
        $this->authorize('delete', $contact);

        $deleteContact($contact);

        return redirect()
            ->route('tenant.contacts.index')
            ->with('success', 'Contact deleted.');
    }

    /**
     * Placeholder until the CSV import screen exists.
     */
    public function import(): Response
    {
        $this->authorize('viewAny', Contact::class);

        return Inertia::render('Tenant/Contacts/Import');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('tenant');

        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    /**
     * @return list<string>
     */
    private function tags(StoreContactRequest|UpdateContactRequest $request): array
    {
        $tags = $request->validated('tags');

        return is_array($tags) ? array_values($tags) : [];
    }

    /**
     * The owner name is for admins, and for a shared contact it is for everyone.
     *
     * @return array<string, mixed>
     */
    private function summarize(Contact $contact, User $actor): array
    {
        $showOwner = $actor->isAdmin() || $contact->is_shared;

        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'company' => $contact->company,
            'is_shared' => $contact->is_shared,
            'owner' => $showOwner ? $contact->owner->name : null,
            'tags' => $contact->tags->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
            ])->all(),
            'canUpdate' => $actor->can('update', $contact),
            'canDelete' => $actor->can('delete', $contact),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function tagOptions(): array
    {
        return Tag::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
            ])
            ->all();
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
