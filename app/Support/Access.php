<?php

namespace App\Support;

use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Role permissions. Admin and director always have everything. For sales
 * manager and sales engineer the admin can change the matrix on the Roles
 * screen; anything not stored falls back to config('crm.permissions').
 * Scope is stored as permission "scope:<all|branch|own>".
 */
class Access
{
    public static function allows(?User $user, string $permission): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }
        if ($user->isSuper()) {
            return true;
        }

        return (bool) (self::matrix()[$user->role][$permission] ?? false);
    }

    public static function scope(User $user): string
    {
        if ($user->isSuper()) {
            return 'all';
        }
        $scope = self::matrix()[$user->role]['scope'] ?? 'own';

        return in_array($scope, ['all', 'branch', 'own'], true) ? $scope : 'own';
    }

    /** @return array<string, array<string, bool|string>> */
    public static function matrix(): array
    {
        return Cache::remember('crm.role_matrix', 300, function () {
            $m = [];
            foreach (config('crm.permissions') as $perm => $def) {
                foreach ($def['defaults'] as $role => $value) {
                    $m[$role][$perm] = $value;
                }
            }
            if (Schema::hasTable('role_permissions')) {
                foreach (RolePermission::all() as $row) {
                    if (str_starts_with($row->permission, 'scope:')) {
                        if ($row->allowed) {
                            $m[$row->role]['scope'] = substr($row->permission, 6);
                        }
                    } else {
                        $m[$row->role][$row->permission] = $row->allowed;
                    }
                }
            }

            return $m;
        });
    }

    public static function forget(): void
    {
        Cache::forget('crm.role_matrix');
    }
}
