<?php

namespace App\Http\Requests\Central;

use App\Enums\LinkType;
use App\Models\Tenant;
use App\Models\TenantLink;
use App\Rules\SafeLinkUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class SaveLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = $this->route('tenant');

        return $tenant instanceof Tenant
            && ($this->user('central')?->can('update', $tenant) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(LinkType::class)],
            'label' => ['required', 'string', 'max:40'],
            'url' => ['required', 'string', 'max:2048', new SafeLinkUrl],
            'icon' => [
                'nullable',
                'string',
                'max:40',
                Rule::prohibitedIf(fn () => $this->input('type') !== LinkType::Sidebar->value),
                Rule::in(config('branding.icons')),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tenant = $this->route('tenant');
            $type = LinkType::tryFrom((string) $this->input('type'));

            if (! $tenant instanceof Tenant || $type === null) {
                return;
            }

            $existing = $this->route('link');

            self::assertWithinLimit(
                $tenant,
                $type,
                $existing instanceof TenantLink ? $existing : null,
                $validator,
            );
        });
    }

    public static function assertWithinLimit(Tenant $tenant, LinkType $type, ?TenantLink $existing, ?Validator $validator = null): void
    {
        if ($existing !== null) {
            return;
        }

        $limit = (int) config('branding.limits.'.$type->value);
        $count = $tenant->links()->where('type', $type->value)->count();

        if ($count < $limit) {
            return;
        }

        $message = "A tenant can have at most {$limit} {$type->value} links.";

        if ($validator !== null) {
            $validator->errors()->add('label', $message);

            return;
        }

        throw ValidationException::withMessages([
            'label' => $message,
        ]);
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['label', 'url', 'icon'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $merge[$field] = trim($this->input($field));
            }
        }

        if (array_key_exists('icon', $merge) && $merge['icon'] === '') {
            $merge['icon'] = null;
        }

        $this->merge($merge);
    }
}
