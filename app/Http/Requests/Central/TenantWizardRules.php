<?php

namespace App\Http\Requests\Central;

use App\Rules\TenantDomainList;
use App\Rules\UniqueDomain;
use App\Rules\ValidTenantDomain;
use App\Rules\ValidTenantId;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * One set of rules for the creation wizard. The step check and the final
 * request both call these methods, so a rule is not written twice.
 *
 * The first admin comes before branding. Branding rules are the branding
 * form request's rules, nested under branding.
 */
class TenantWizardRules
{
    /**
     * @return list<array{key: string, label: string}>
     */
    public static function steps(): array
    {
        return [
            ['key' => 'details', 'label' => 'Details'],
            ['key' => 'domains', 'label' => 'Domains'],
            ['key' => 'admin', 'label' => 'First admin'],
            ['key' => 'branding', 'label' => 'Branding'],
            ['key' => 'review', 'label' => 'Review'],
        ];
    }

    /**
     * Steps the validate endpoint accepts. Review only submits the whole form.
     *
     * @return list<string>
     */
    public static function validatable(): array
    {
        return ['details', 'domains', 'admin', 'branding'];
    }

    public static function centralDomain(): string
    {
        return strtolower((string) config('tenancy.central_domains')[0]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function idRules(): array
    {
        return ['bail', 'required', 'string', new ValidTenantId];
    }

    public static function nameRules(): array
    {
        return ['bail', 'required', 'string', 'max:255'];
    }

    /**
     * @return array<int, mixed>
     */
    public static function domainListRules(): array
    {
        return ['required', 'array', 'min:1', new TenantDomainList];
    }

    /**
     * @return array<int, mixed>
     */
    public static function hostnameRules(): array
    {
        return ['bail', 'required', 'string', 'max:253', new ValidTenantDomain, new UniqueDomain];
    }

    /**
     * @return array<string, mixed>
     */
    public static function adminRules(bool $confirmPassword = true): array
    {
        return [
            'admin.name' => ['bail', 'required', 'string', 'max:255'],
            'admin.email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'admin.password' => $confirmPassword
                ? ['bail', 'required', 'string', 'confirmed']
                : ['bail', 'required', 'string'],
        ];
    }

    /**
     * Branding is optional. Skipping the step sends no branding array, and
     * the nested required rules stay quiet unless that array is present.
     *
     * @return array<string, mixed>
     */
    public static function brandingRules(): array
    {
        $rules = [
            'branding' => ['sometimes', 'array'],
        ];

        foreach (SaveBrandingRequest::prefixedRules('branding') as $field => $fieldRules) {
            $rules[$field] = array_merge(['exclude_without:branding'], $fieldRules);
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    public static function rulesFor(string $step): array
    {
        return match ($step) {
            'details' => [
                'id' => self::idRules(),
                'name' => self::nameRules(),
            ],
            'domains' => [
                'domains' => self::domainListRules(),
                'domains.*.type' => ['required', Rule::in(['subdomain', 'custom'])],
                'domains.*.domain' => self::hostnameRules(),
                'domains.*.is_primary' => ['required', 'boolean'],
            ],
            'branding' => self::brandingRules(),
            'admin' => self::adminRules(),
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            ...self::rulesFor('details'),
            ...self::rulesFor('domains'),
            ...self::rulesFor('branding'),
            ...self::rulesFor('admin'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'id' => 'tenant ID',
            'name' => 'name',
            'domains.*.label' => 'label',
            'domains.*.domain' => 'domain',
            'branding.app_name' => 'app name',
            'branding.primary_color' => 'primary colour',
            'branding.accent_color' => 'accent colour',
            'branding.support_email' => 'support email',
            'admin.name' => 'name',
            'admin.email' => 'email',
            'admin.password' => 'password',
        ];
    }

    /**
     * Turn a subdomain label into the full hostname before the shared
     * hostname rules run. The password is left untouched and is not stored.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function prepare(array $input): array
    {
        if (array_key_exists('id', $input)) {
            $input['id'] = trim((string) $input['id']);
        }

        if (array_key_exists('name', $input)) {
            $input['name'] = trim((string) $input['name']);
        }

        if (isset($input['admin']) && is_array($input['admin']) && array_key_exists('name', $input['admin'])) {
            $input['admin']['name'] = trim((string) $input['admin']['name']);
        }

        if (isset($input['branding']) && is_array($input['branding'])) {
            $input['branding'] = SaveBrandingRequest::normalize($input['branding']);
        }

        if (! isset($input['domains']) || ! is_array($input['domains'])) {
            return $input;
        }

        $central = self::centralDomain();

        $input['domains'] = array_values(array_map(function ($row) use ($central) {
            if (! is_array($row)) {
                return $row;
            }

            $type = (string) ($row['type'] ?? '');
            $label = strtolower(trim((string) ($row['label'] ?? '')));
            $domain = ValidTenantDomain::normalize((string) ($row['domain'] ?? ''));

            if ($type === 'subdomain') {
                $domain = $label === '' ? '' : $label.'.'.$central;
            }

            return [
                'type' => $type,
                'label' => $label,
                'domain' => $domain,
                'is_primary' => filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }, $input['domains']));

        return $input;
    }

    public static function after(Validator $validator): void
    {
        $domains = $validator->getData()['domains'] ?? null;

        if (! is_array($domains)) {
            return;
        }

        foreach ($domains as $index => $row) {
            if (! is_array($row) || ($row['type'] ?? '') !== 'subdomain') {
                continue;
            }

            $label = (string) ($row['label'] ?? '');

            if ($label === '' || preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
                $validator->errors()->add("domains.{$index}.label", 'The label must be a single hostname label.');
            }
        }
    }

    /**
     * The earliest step that has an error, so the wizard can reopen there.
     *
     * @param  list<string>  $keys
     */
    public static function firstInvalidStep(array $keys): string
    {
        foreach (['id' => 'details', 'name' => 'details', 'domains' => 'domains', 'admin' => 'admin', 'branding' => 'branding'] as $prefix => $step) {
            foreach ($keys as $key) {
                if ($key === $prefix || str_starts_with($key, $prefix.'.')) {
                    return $step;
                }
            }
        }

        return 'details';
    }
}
