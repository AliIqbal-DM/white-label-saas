<?php

namespace App\Http\Requests\Tenant;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;

class StoreNoteRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact instanceof Contact
            && ($this->user('tenant')?->can('addNote', $contact) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ContactRules::noteBody(),
        ];
    }
}
