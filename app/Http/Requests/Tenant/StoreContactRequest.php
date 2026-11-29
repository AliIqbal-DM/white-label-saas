<?php

namespace App\Http\Requests\Tenant;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        return $this->user('tenant')?->can('create', Contact::class) ?? false;
    }

    /**
     * The owner is the acting user. owner_id is not a field here.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $owner = $this->user('tenant');

        return [
            'name' => ContactRules::name(),
            'email' => ContactRules::email($owner->id),
            'phone' => ContactRules::phone(),
            'company' => ContactRules::company(),
            'is_shared' => ContactRules::isShared(),
            'tags' => ContactRules::tags(),
            'tags.*' => ContactRules::tag(),
        ];
    }
}
