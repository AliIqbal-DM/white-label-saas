<?php

namespace App\Actions\Contacts;

use App\Http\Requests\Tenant\ContactRules;
use App\Models\Contact;
use App\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class SyncContactTags
{
    /**
     * @param  list<mixed>  $names
     */
    public function __invoke(Contact $contact, array $names): void
    {
        $clean = $this->clean($names);
        $ids = [];

        foreach ($clean as $name) {
            $ids[] = $this->findOrCreate($name)->id;
        }

        $contact->tags()->sync($ids);
    }

    /**
     * @param  list<mixed>  $names
     * @return list<string>
     */
    private function clean(array $names): array
    {
        $clean = [];
        $seen = [];

        foreach ($names as $name) {
            if (! is_string($name)) {
                throw ValidationException::withMessages([
                    'tags' => 'A tag must be text.',
                ]);
            }

            $name = trim($name);

            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name);

            if (isset($seen[$key])) {
                continue;
            }

            if (mb_strlen($name) > ContactRules::MAX_TAG_LENGTH) {
                throw ValidationException::withMessages([
                    'tags' => 'A tag may not be longer than '.ContactRules::MAX_TAG_LENGTH.' characters.',
                ]);
            }

            $seen[$key] = true;
            $clean[] = $name;
        }

        if (count($clean) > ContactRules::MAX_TAGS) {
            throw ValidationException::withMessages([
                'tags' => 'A contact can have at most '.ContactRules::MAX_TAGS.' tags.',
            ]);
        }

        return $clean;
    }

    /**
     * Match an existing tag without regard to case. The stored spelling stays.
     */
    private function findOrCreate(string $name): Tag
    {
        $existing = $this->find($name);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $tag = new Tag;
            $tag->name = $name;
            $tag->save();

            return $tag;
        } catch (UniqueConstraintViolationException) {
            $found = $this->find($name);

            if ($found === null) {
                throw ValidationException::withMessages([
                    'tags' => 'That tag could not be saved.',
                ]);
            }

            return $found;
        }
    }

    private function find(string $name): ?Tag
    {
        return Tag::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->first();
    }
}
