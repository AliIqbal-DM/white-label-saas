<?php

namespace App\Models;

use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A contact lives in the tenant database. owner_id is not fillable:
 * the acting user is the owner, and a request cannot hand the row to someone else.
 *
 * Lists, search, the tag filter and the dashboard count start from visibleTo().
 * Route model binding does not, so a private contact still reaches the policy.
 * Returning 404 for that row is a possible later hardening.
 * There is no global scope: deleting a user has to see every contact.
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'company',
        'is_shared',
    ];

    protected function casts(): array
    {
        return [
            'is_shared' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tag')->orderBy('tags.name');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /**
     * An admin sees every contact in this tenant. Anyone else sees the
     * contacts they own and the contacts marked shared.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(function (Builder $query) use ($user) {
            $query->where('owner_id', $user->id)
                ->orWhere('is_shared', true);
        });
    }
}
