<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company: client, consultant/architect or competitor.
 * Company records hold no personal data, so sales staff see every client in
 * their branch plus head-office (no branch) records. Edits follow scope.
 */
class Client extends Model
{
    protected $fillable = ['name', 'type', 'sector', 'city', 'gstin', 'address'];

    public const TYPES = ['client' => 'Client', 'consultant' => 'Consultant', 'competitor' => 'Competitor'];

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->scope() === 'all') {
            return $q;
        }

        return $q->where(function (Builder $w) use ($user) {
            $w->whereNull($this->qualifyColumn('branch_id'))->orWhere($this->qualifyColumn('owner_id'), $user->id)
                ->orWhereIn($this->qualifyColumn('id'), Project::visibleTo($user)->select('client_id'));
            if ($user->branch_id) {
                $w->orWhere($this->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    public function isEditableBy(User $user): bool
    {
        if (! $user->hasPerm('clients.edit')) {
            return false;
        }

        return match ($user->scope()) {
            'all' => true,
            'branch' => $this->owner_id === $user->id || $this->branch_id === null || $this->branch_id === $user->branch_id,
            default => $this->owner_id === $user->id,
        };
    }

    public function contacts(): HasMany { return $this->hasMany(Contact::class); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
    public function specified(): HasMany { return $this->hasMany(Project::class, 'consultant_id'); }
    public function wins(): HasMany { return $this->hasMany(Project::class, 'winning_competitor_id'); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
}
