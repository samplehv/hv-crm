<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class People
{
    /** Users this person may make the owner of a record. */
    public static function assignable(User $user): Collection
    {
        $q = User::query()->where('is_active', true)->orderBy('name');
        $scope = $user->scope();
        if ($scope === 'all') {
            return $q->get();
        }
        if ($scope === 'branch' && $user->branch_id) {
            return $q->where('branch_id', $user->branch_id)->get();
        }

        return $q->whereKey($user->id)->get();
    }

    /** Engineers a user may share a project with. */
    public static function shareable(User $user): Collection
    {
        $q = User::query()->where('is_active', true)->whereKeyNot($user->id)->orderBy('name');
        if ($user->isSuper()) {
            return $q->whereNotIn('role', config('crm.super_roles'))->get();
        }

        if ($user->branch_id === null) {
            return new Collection;
        }

        return $q->where('branch_id', $user->branch_id)->where('role', 'sales_engineer')->get();
    }

    /** Throws a validation error unless each given id is a record the user may see. */
    public static function ensureVisible(User $user, array $ids): void
    {
        foreach ($ids as $field => [$class, $id]) {
            if ($id === null || $id === '') {
                continue;
            }
            /** @var class-string<Client|Contact> $class */
            if (! $class::visibleTo($user)->whereKey($id)->exists()) {
                throw ValidationException::withMessages([$field => 'Pick a record from the list.']);
            }
        }
    }
}
