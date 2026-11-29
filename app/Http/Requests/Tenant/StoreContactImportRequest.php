<?php

namespace App\Http\Requests\Tenant;

use App\Enums\ImportStatus;
use App\Models\ContactImport;
use App\Models\User;
use App\Support\Contacts\ContactCsvFile;
use App\Support\Contacts\InvalidContactCsv;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class StoreContactImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant')?->can('create', ContactImport::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'extensions:csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose a CSV file to import.',
            'file.file' => 'Choose a CSV file to import.',
            'file.extensions' => 'The file must be a .csv or .txt file.',
            'file.max' => 'The file must be 5 MB or smaller.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->user('tenant');

            if ($user instanceof User && $this->importInProgress($user)) {
                $validator->errors()->add(
                    'file',
                    'You already have an import in progress. Wait for it to finish before starting another.',
                );

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->validateContents($validator);
        });
    }

    private function importInProgress(User $user): bool
    {
        return ContactImport::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [ImportStatus::Pending, ImportStatus::Processing])
            ->exists();
    }

    private function validateContents(Validator $validator): void
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            return;
        }

        $path = $file->getRealPath();

        if ($path === false || ! ContactCsvFile::isUtf8Text($path)) {
            $validator->errors()->add('file', 'The file must be UTF-8 text.');

            return;
        }

        try {
            $csv = ContactCsvFile::open($path);
        } catch (InvalidContactCsv $exception) {
            $validator->errors()->add('file', $exception->getMessage());

            return;
        }

        try {
            if ($csv->dataRowCount() > ContactCsvFile::MAX_DATA_ROWS) {
                $validator->errors()->add('file', 'A CSV import can include at most 10,000 contacts.');
            }
        } finally {
            $csv->close();
        }
    }
}
