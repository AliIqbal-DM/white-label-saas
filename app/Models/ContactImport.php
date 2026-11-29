<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Database\Factories\ContactImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * user_id is not fillable. The database sets it null when the importer
 * is deleted, and the file record stays.
 */
class ContactImport extends Model
{
    /** @use HasFactory<ContactImportFactory> */
    use HasFactory;

    protected $fillable = [
        'original_filename',
        'stored_path',
        'status',
        'total_rows',
        'imported_count',
        'skipped_count',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'total_rows' => 'integer',
            'imported_count' => 'integer',
            'skipped_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function skips(): HasMany
    {
        return $this->hasMany(ContactImportSkip::class);
    }
}
