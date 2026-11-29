<?php

namespace App\Rules;

use Closure;
use finfo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Logo and favicon uploads. The mime type comes from the file contents,
 * so a renamed SVG or a fake extension does not get through.
 */
class BrandAssetFile implements ValidationRule
{
    public function __construct(private string $kind) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The :attribute must be a file.');

            return;
        }

        $rules = config('branding.assets.'.$this->kind);

        if (! is_array($rules)) {
            $fail('The :attribute type is not allowed.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());

        if (! in_array($extension, $rules['extensions'], true)) {
            $fail('The :attribute must be a '.implode(', ', $rules['extensions']).' file.');

            return;
        }

        $maxBytes = (int) $rules['max_kilobytes'] * 1024;

        if ($value->getSize() > $maxBytes) {
            $fail('The :attribute must be '.$rules['max_kilobytes'].' KB or smaller.');

            return;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($value->getPathname()) ?: '';

        if (! in_array($mime, $rules['mimes'], true)) {
            $fail('The :attribute contents are not an allowed image.');
        }
    }
}
