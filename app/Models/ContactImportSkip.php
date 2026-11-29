<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactImportSkip extends Model
{
    protected $fillable = [
        'row_number',
        'reason',
        'values',
    ];

    protected function casts(): array
    {
        return [
            'values' => 'array',
            'row_number' => 'integer',
        ];
    }

    public function contactImport(): BelongsTo
    {
        return $this->belongsTo(ContactImport::class);
    }
}
