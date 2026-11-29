<?php

namespace App\Http\Requests\Tenant;

use App\Models\Contact;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Shared field rules for contacts and notes.
 * The form requests, the contact actions, and the later CSV import all use these.
 */
class ContactRules
{
    public const MAX_TAGS = 10;

    public const MAX_TAG_LENGTH = 30;

    public const DUPLICATE_EMAIL = 'This owner already has a contact with this email.';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        if (array_key_exists('name', $input) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        if (array_key_exists('email', $input) && is_string($input['email'])) {
            $email = strtolower(trim($input['email']));
            $input['email'] = $email === '' ? null : $email;
        }

        foreach (['phone', 'company'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $value = trim($input[$field]);
                $input[$field] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('body', $input) && is_string($input['body'])) {
            $input['body'] = trim($input['body']);
        }

        if (array_key_exists('tags', $input) && is_array($input['tags'])) {
            $input['tags'] = array_map(
                fn ($tag) => is_string($tag) ? trim($tag) : $tag,
                $input['tags'],
            );
        }

        return $input;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validateContact(array $input, int $ownerId, ?int $ignoreContactId = null): array
    {
        return Validator::make(self::normalize($input), [
            'name' => self::name(),
            'email' => self::email($ownerId, $ignoreContactId),
            'phone' => self::phone(),
            'company' => self::company(),
            'is_shared' => self::isShared(),
            'tags' => self::tags(),
            'tags.*' => self::tag(),
        ], self::messages())->validate();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validateNote(array $input): array
    {
        return Validator::make(self::normalize($input), [
            'body' => self::noteBody(),
        ], self::messages())->validate();
    }

    /**
     * @return array<int, mixed>
     */
    public static function name(): array
    {
        return ['bail', 'required', 'string', 'max:120'];
    }

    /**
     * The same email may belong to two owners. It may not belong to one owner twice.
     * A null email is skipped, so contacts without an email can repeat.
     *
     * @return array<int, mixed>
     */
    public static function email(int $ownerId, ?int $ignoreContactId = null): array
    {
        $unique = Rule::unique(Contact::class, 'email')
            ->where(fn (Builder $query) => $query->where('owner_id', $ownerId));

        if ($ignoreContactId !== null) {
            $unique->ignore($ignoreContactId);
        }

        return ['bail', 'nullable', 'string', 'email', 'max:255', $unique];
    }

    /**
     * @return array<int, mixed>
     */
    public static function phone(): array
    {
        // At least five digits, and only digits, spaces, and + - ( ) .
        return ['bail', 'nullable', 'string', 'min:5', 'max:30', 'regex:/^(?=(?:\D*\d){5})[0-9+\-(). ]+$/'];
    }

    /**
     * @return array<int, mixed>
     */
    public static function company(): array
    {
        return ['nullable', 'string', 'max:120'];
    }

    /**
     * @return array<int, mixed>
     */
    public static function isShared(): array
    {
        return ['boolean'];
    }

    /**
     * @return array<int, mixed>
     */
    public static function tags(): array
    {
        return ['array', 'max:'.self::MAX_TAGS];
    }

    /**
     * @return array<int, mixed>
     */
    public static function tag(): array
    {
        return ['string', 'max:'.self::MAX_TAG_LENGTH];
    }

    /**
     * @return array<int, mixed>
     */
    public static function noteBody(): array
    {
        return ['bail', 'required', 'string', 'max:5000'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'email.unique' => self::DUPLICATE_EMAIL,
            'phone.regex' => 'The phone must contain at least 5 digits and may only use digits, spaces, and + - ( ) .',
        ];
    }
}
