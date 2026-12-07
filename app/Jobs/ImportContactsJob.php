<?php

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Http\Requests\Tenant\ContactRules;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactImportSkip;
use App\Models\Tag;
use App\Support\Contacts\ContactCsvFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

/**
 * Import one uploaded CSV.
 *
 * Dispatch this while tenancy is initialized. Stancl's queue bootstrapper
 * stores the tenant id on the payload and initializes that tenant in the
 * worker before handle() runs, then ends tenancy before the next job.
 * The constructor takes the import id only. An Eloquent model serialized
 * into the job would be tied to whichever connection was active at
 * dispatch, and a worker that restores a different tenant could read or
 * write the wrong database.
 */
class ImportContactsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    private const CHUNK = 500;

    private const MAX_STORED_SKIPS = 1000;

    private int $totalRows = 0;

    private int $importedCount = 0;

    private int $skippedCount = 0;

    private int $storedSkips = 0;

    /** @var array<string, true> */
    private array $seenEmails = [];

    /**
     * Tag ids for this job only. A static cache would survive into the next
     * tenant's job in the same worker and attach the wrong tags.
     *
     * @var array<string, int>
     */
    private array $tagIds = [];

    public function __construct(public int $importId) {}

    /**
     * Horizon calls this when the job is pushed, before the worker restores
     * any tenant. It reads the tenant that is dispatching the import, and the
     * result is stored on the payload. No tenant means no tag, not "tenant:".
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tenantId = tenant('id');

        return $tenantId === null ? [] : ['tenant:'.$tenantId];
    }

    public function handle(): void
    {
        $import = ContactImport::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        try {
            $import->status = ImportStatus::Processing;
            $import->started_at = now();
            $import->error_message = null;
            $import->save();

            $this->importRows($import);

            $import->status = ImportStatus::Completed;
            $import->finished_at = now();
            $import->total_rows = $this->totalRows;
            $import->imported_count = $this->importedCount;
            $import->skipped_count = $this->skippedCount;
            $import->save();
        } catch (Throwable $exception) {
            $this->markFailed($import, $exception);

            throw $exception;
        } finally {
            $this->deleteStoredFile($import);
        }
    }

    /**
     * The worker calls this while the tenant restored for the job is still
     * current. The JobFailed event, which ends tenancy, is raised afterwards.
     * If tenancy is already gone, do nothing: a write here would hit the
     * central database.
     */
    public function failed(?Throwable $exception): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $import = ContactImport::query()->find($this->importId);

        if ($import === null || $import->status === ImportStatus::Completed) {
            return;
        }

        $this->markFailed($import, $exception);
    }

    private function importRows(ContactImport $import): void
    {
        $ownerId = $import->user_id;

        if ($ownerId === null) {
            throw new RuntimeException('The user who started this import no longer exists.');
        }

        $absolute = $this->absolutePath($import);
        $csv = ContactCsvFile::open($absolute);

        try {
            $this->preloadEmails($ownerId);
            $pending = [];

            $csv->eachDataRow(function (int $rowNumber, array $row, bool $blank) use ($import, $ownerId, $csv, &$pending): void {
                if ($blank) {
                    return;
                }

                $original = $csv->values($row);
                $data = $this->input($original);
                $messages = $this->messagesFor($data, $ownerId);

                if ($messages !== []) {
                    $this->skip($import, $rowNumber, implode(' ', $messages), $original);
                    $this->checkpoint($import, $pending);

                    return;
                }

                $pending[] = [
                    'data' => $data,
                    'tag_ids' => $this->tagIdsFor($data['tags']),
                ];
                $this->importedCount++;
                $this->totalRows++;
                $this->checkpoint($import, $pending);
            });

            $this->flush($import, $pending);
        } finally {
            $csv->close();
        }
    }

    private function absolutePath(ContactImport $import): string
    {
        if ($import->stored_path === null || ! Storage::disk('local')->exists($import->stored_path)) {
            throw new RuntimeException('The import file could not be read.');
        }

        return Storage::disk('local')->path($import->stored_path);
    }

    private function preloadEmails(int $ownerId): void
    {
        Contact::query()
            ->where('owner_id', $ownerId)
            ->whereNotNull('email')
            ->pluck('email')
            ->each(function ($email): void {
                $this->seenEmails[mb_strtolower((string) $email)] = true;
            });
    }

    /**
     * @param  array<string, string>  $original
     * @return array{name: string, email: ?string, phone: ?string, company: ?string, is_shared: bool, tags: list<string>}
     */
    private function input(array $original): array
    {
        $normalized = ContactRules::normalize([
            'name' => $original['name'] ?? '',
            'email' => $original['email'] ?? '',
            'phone' => $original['phone'] ?? '',
            'company' => $original['company'] ?? '',
            'is_shared' => false,
            'tags' => $this->splitTagCell($original['tags'] ?? ''),
        ]);

        return [
            'name' => is_string($normalized['name'] ?? null) ? $normalized['name'] : '',
            'email' => is_string($normalized['email'] ?? null) ? $normalized['email'] : null,
            'phone' => is_string($normalized['phone'] ?? null) ? $normalized['phone'] : null,
            'company' => is_string($normalized['company'] ?? null) ? $normalized['company'] : null,
            'is_shared' => false,
            'tags' => is_array($normalized['tags'] ?? null) ? array_values($normalized['tags']) : [],
        ];
    }

    /**
     * @return list<string>
     */
    private function splitTagCell(string $cell): array
    {
        if (trim($cell) === '') {
            return [];
        }

        $tags = [];

        foreach (explode(';', $cell) as $tag) {
            $tag = trim($tag);

            if ($tag !== '') {
                $tags[] = $tag;
            }
        }

        return $tags;
    }

    /**
     * @param  array{name: string, email: ?string, phone: ?string, company: ?string, is_shared: bool, tags: list<string>}  $data
     * @return list<string>
     */
    private function messagesFor(array $data, int $ownerId): array
    {
        $validator = Validator::make($data, [
            'name' => ContactRules::name(),
            'email' => ContactRules::email($ownerId),
            'phone' => ContactRules::phone(),
            'company' => ContactRules::company(),
            'is_shared' => ContactRules::isShared(),
            'tags' => ContactRules::tags(),
            'tags.*' => ContactRules::tag(),
        ], ContactRules::messages());

        $validator->fails();
        $messages = $validator->errors()->all();
        $email = $data['email'];

        if (is_string($email) && $email !== '' && isset($this->seenEmails[$email]) && ! in_array(ContactRules::DUPLICATE_EMAIL, $messages, true)) {
            $messages[] = ContactRules::DUPLICATE_EMAIL;
        }

        if (is_string($email) && $email !== '') {
            $this->seenEmails[$email] = true;
        }

        return $messages;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function skip(ContactImport $import, int $rowNumber, string $reason, array $values): void
    {
        $this->skippedCount++;
        $this->totalRows++;

        if ($this->storedSkips >= self::MAX_STORED_SKIPS) {
            return;
        }

        $skip = new ContactImportSkip;
        $skip->contact_import_id = $import->id;
        $skip->row_number = $rowNumber;
        $skip->reason = $reason;
        $skip->values = $values;
        $skip->save();
        $this->storedSkips++;
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    private function tagIdsFor(array $names): array
    {
        $ids = [];

        foreach ($names as $name) {
            $key = mb_strtolower($name);

            if (! isset($this->tagIds[$key])) {
                $this->tagIds[$key] = $this->findOrCreateTag($name)->id;
            }

            $ids[] = $this->tagIds[$key];
        }

        return array_values(array_unique($ids));
    }

    /**
     * Match an existing tag without regard to case. The stored spelling stays,
     * the same way SyncContactTags does it for the contact form.
     */
    private function findOrCreateTag(string $name): Tag
    {
        $existing = $this->findTag($name);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $tag = new Tag;
            $tag->name = $name;
            $tag->save();

            return $tag;
        } catch (UniqueConstraintViolationException) {
            $found = $this->findTag($name);

            if ($found === null) {
                throw new RuntimeException('The tag could not be saved.');
            }

            return $found;
        }
    }

    private function findTag(string $name): ?Tag
    {
        return Tag::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->first();
    }

    /**
     * @param  list<array{data: array<string, mixed>, tag_ids: list<int>}>  $pending
     */
    private function checkpoint(ContactImport $import, array &$pending): void
    {
        if (count($pending) >= self::CHUNK || $this->totalRows % self::CHUNK === 0) {
            $this->flush($import, $pending);
        }
    }

    /**
     * @param  list<array{data: array<string, mixed>, tag_ids: list<int>}>  $pending
     */
    private function flush(ContactImport $import, array &$pending): void
    {
        if ($pending !== []) {
            $ownerId = (int) $import->user_id;

            DB::transaction(function () use ($pending, $ownerId): void {
                foreach ($pending as $row) {
                    $this->insertContact($ownerId, $row['data'], $row['tag_ids']);
                }
            });

            $pending = [];
        }

        $import->total_rows = $this->totalRows;
        $import->imported_count = $this->importedCount;
        $import->skipped_count = $this->skippedCount;
        $import->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $tagIds
     */
    private function insertContact(int $ownerId, array $data, array $tagIds): void
    {
        $contact = new Contact;
        $contact->owner_id = $ownerId;
        $contact->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'company' => $data['company'],
            'is_shared' => false,
        ]);
        $contact->save();

        if ($tagIds !== []) {
            $contact->tags()->sync($tagIds);
        }
    }

    private function deleteStoredFile(ContactImport $import): void
    {
        if ($import->stored_path === null) {
            return;
        }

        Storage::disk('local')->delete($import->stored_path);
    }

    private function markFailed(ContactImport $import, ?Throwable $exception): void
    {
        $import->status = ImportStatus::Failed;
        $import->error_message = $this->shortMessage($exception);
        $import->finished_at = now();
        $import->save();
    }

    private function shortMessage(?Throwable $exception): string
    {
        $message = $exception === null ? '' : $exception->getMessage();
        $line = trim(strtok($message, "\n") ?: '');

        if ($line === '') {
            $line = 'The import failed.';
        }

        return mb_substr($line, 0, 200);
    }
}
