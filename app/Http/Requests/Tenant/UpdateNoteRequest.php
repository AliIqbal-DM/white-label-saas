<?php

namespace App\Http\Requests\Tenant;

use App\Models\Note;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNoteRequest extends FormRequest
{
    use NormalizesContactFields;

    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof Note
            && ($this->user('tenant')?->can('update', $note) ?? false);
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
