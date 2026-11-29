<?php

namespace App\Http\Requests\Tenant;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContactRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact instanceof Contact
            && ($this->user('tenant')?->can('update', $contact) ?? false);
    }

    /**
     * The email must be unique for the contact's owner, who does not change.
     * Sharing is is_shared on this same request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Contact $contact */
        $contact = $this->route('contact');

        return [
            'name' => ContactRules::name(),
            'email' => ContactRules::email((int) $contact->owner_id, (int) $contact->id),
            'phone' => ContactRules::phone(),
            'company' => ContactRules::company(),
            'is_shared' => ContactRules::isShared(),
            'tags' => ContactRules::tags(),
            'tags.*' => ContactRules::tag(),
        ];
    }
}
