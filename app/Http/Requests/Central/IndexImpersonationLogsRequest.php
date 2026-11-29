<?php

namespace App\Http\Requests\Central;

use App\Models\ImpersonationLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexImpersonationLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central')?->can('viewAny', ImpersonationLog::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tenant' => ['nullable', 'string', 'max:50'],
            'context' => ['nullable', 'string', Rule::in(['all', 'central', 'tenant'])],
            'status' => ['nullable', 'string', Rule::in(['all', 'open', 'ended'])],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
