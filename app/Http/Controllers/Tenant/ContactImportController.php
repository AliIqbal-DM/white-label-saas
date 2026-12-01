<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreContactImportRequest;
use App\Jobs\ImportContactsJob;
use App\Models\ContactImport;
use App\Models\ContactImportSkip;
use App\Models\User;
use App\Support\Contacts\ContactCsvFile;
use App\Support\TenantArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Imports belong to the signed-in tenant. The file is written with the
 * local disk while tenancy is initialized, so it lives in that tenant's
 * storage directory. The queued job receives the import id only.
 */
class ContactImportController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ContactImport::class);

        $actor = $this->actor($request);

        $imports = ContactImport::query()
            ->with('user:id,name')
            ->when(! $actor->isAdmin(), fn ($query) => $query->where('user_id', $actor->id))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ContactImport $import) => $this->summarize($import));

        return Inertia::render('Tenant/Imports/Index', [
            'imports' => $imports,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', ContactImport::class);

        return Inertia::render('Tenant/Imports/Create');
    }

    public function store(StoreContactImportRequest $request): RedirectResponse
    {
        $this->authorize('create', ContactImport::class);

        $file = $request->file('file');
        $import = new ContactImport;
        $import->user_id = $this->actor($request)->id;
        $import->original_filename = $this->filename($file->getClientOriginalName());
        $import->stored_path = ContactCsvFile::store($file);
        $import->status = ImportStatus::Pending;
        $import->save();

        // Tenancy is initialized for this request. The queue bootstrapper
        // puts the tenant id on the payload, and the worker initializes
        // that tenant before the job runs. Only the import id is passed.
        ImportContactsJob::dispatch($import->id);

        return redirect()->to(TenantArea::route('imports.show', $import));
    }

    public function show(Request $request, ContactImport $import): Response
    {
        $this->authorize('view', $import);

        $import->load([
            'user:id,name',
            'skips' => fn ($query) => $query->orderBy('row_number')->orderBy('id')->limit(1000),
        ]);

        return Inertia::render('Tenant/Imports/Show', [
            'contactImport' => $this->detail($import),
        ]);
    }

    public function sample(): StreamedResponse
    {
        $this->authorize('create', ContactImport::class);

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['name', 'email', 'phone', 'company', 'tags'], ',', '"', '');
            fputcsv($out, ['Ada Lovelace', 'ada@example.com', '+1 555 010 1000', 'Analytical Engines', 'vip; client'], ',', '"', '');
            fputcsv($out, ['Grace Hopper', 'grace@example.com', '555-010-1234', 'Navy', 'compiler'], ',', '"', '');
            fclose($out);
        }, 'contacts.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('tenant');

        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function filename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = $name === '' ? 'contacts.csv' : $name;

        return mb_substr($name, 0, 255);
    }

    /**
     * @return array<string, mixed>
     */
    private function summarize(ContactImport $import): array
    {
        return [
            'id' => $import->id,
            'original_filename' => $import->original_filename,
            'status' => $import->status->value,
            'total_rows' => $import->total_rows,
            'imported_count' => $import->imported_count,
            'skipped_count' => $import->skipped_count,
            'user' => $import->user?->name ?? 'Former user',
            'created_at' => $import->created_at?->format('M j, Y g:i a'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(ContactImport $import): array
    {
        $listed = $import->skips->count();

        return [
            'id' => $import->id,
            'original_filename' => $import->original_filename,
            'status' => $import->status->value,
            'total_rows' => $import->total_rows,
            'imported_count' => $import->imported_count,
            'skipped_count' => $import->skipped_count,
            'error_message' => $import->error_message,
            'user' => $import->user?->name ?? 'Former user',
            'created_at' => $import->created_at?->format('M j, Y g:i a'),
            'started_at' => $import->started_at?->format('M j, Y g:i a'),
            'finished_at' => $import->finished_at?->format('M j, Y g:i a'),
            'running' => in_array($import->status, [ImportStatus::Pending, ImportStatus::Processing], true),
            'unlisted_skips' => max(0, $import->skipped_count - $listed),
            'skips' => $import->skips->map(fn (ContactImportSkip $skip) => [
                'id' => $skip->id,
                'row_number' => $skip->row_number,
                'reason' => $skip->reason,
                'values' => $skip->values,
            ])->all(),
        ];
    }
}
