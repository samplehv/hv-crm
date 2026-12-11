<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $fillable = ['title', 'due_on'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $scope = $user->scope();
        if ($scope === 'all') {
            return $q;
        }

        return $q->where(function (Builder $w) use ($user, $scope) {
            $w->where($this->qualifyColumn('assignee_id'), $user->id)->orWhere($this->qualifyColumn('created_by'), $user->id)
                ->orWhereIn($this->qualifyColumn('project_id'), Project::visibleTo($user)->select('id'));
            if ($scope === 'branch' && $user->branch_id) {
                $w->orWhere($this->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_on && $this->due_on->lt(today());
    }

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assignee_id'); }
}
