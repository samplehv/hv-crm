<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Visibility for after-sales records (AMC contracts, service tickets), same rule as projects:
 * all = everything, branch = own branch + own records, own = own records only.
 * A record's assignee (if the model has assigned_to) also sees it.
 */
trait OwnedRecord
{
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        if ($user->scope() === 'all') {
            return $q;
        }
        $assignee = in_array('assigned_to', $this->assigneeColumns(), true);

        return $q->where(function (Builder $w) use ($user, $assignee) {
            $w->where($this->qualifyColumn('owner_id'), $user->id);
            if ($assignee) {
                $w->orWhere($this->qualifyColumn('assigned_to'), $user->id);
            }
            if ($user->scope() === 'branch' && $user->branch_id) {
                $w->orWhere($this->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    protected function assigneeColumns(): array
    {
        return [];
    }

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
}
