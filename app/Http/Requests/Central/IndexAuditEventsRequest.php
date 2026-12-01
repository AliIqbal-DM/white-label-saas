<?php

namespace App\Http\Requests\Central;

use App\Models\AuditEvent;
use Illuminate\Foundation\Http\FormRequest;

class IndexAuditEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central')?->can('viewAny', AuditEvent::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
