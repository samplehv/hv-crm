<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Collection;

/** Round-robin assignment of new projects within a branch. */
class AutoAssign
{
    /** Branches this user may auto-assign into. */
    public static function branches(User $user): Collection
    {
        if (! $user->hasPerm('projects.reassign')) {
            return collect();
        }
        $q = Branch::query()->orderBy('name');
        if ($user->scope() === 'all') {
            return $q->get(['id', 'name']);
        }
        if ($user->scope() === 'branch' && $user->branch_id) {
            return $q->whereKey($user->branch_id)->get(['id', 'name']);
        }

        return collect();
    }

    /**
     * The active sales engineer in the branch who was assigned least recently
     * (never-assigned first, then by id). Falls back to the branch's manager.
     * Call inside a transaction: the row is locked and stamped.
     */
    public static function pick(int $branchId): ?User
    {
        $base = fn (string $role) => User::query()->where('is_active', true)->where('branch_id', $branchId)->where('role', $role)
            ->orderByRaw('last_assigned_at is not null')->orderBy('last_assigned_at')->orderBy('id')->lockForUpdate();
        $user = $base('sales_engineer')->first() ?? $base('sales_manager')->first();
        if ($user) {
            $user->forceFill(['last_assigned_at' => now()])->save();
        }

        return $user;
    }
}
