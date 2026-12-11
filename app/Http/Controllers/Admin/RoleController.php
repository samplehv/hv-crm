<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin edits what sales managers and engineers can do. Admin/director always have everything. */
class RoleController extends Controller
{
    private const EDITABLE = ['sales_manager', 'sales_engineer'];

    public function index()
    {
        return view('admin.roles', ['matrix' => Access::matrix(), 'roles' => self::EDITABLE]);
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (self::EDITABLE as $role) {
            $rules["scope.$role"] = ['required', Rule::in(array_keys(config('crm.scopes')))];
        }
        $data = $request->validate($rules + ['perm' => ['array']]);
        $before = Access::matrix();

        $perms = (array) $request->input('perm', []); // keys contain dots, so read the array directly
        DB::transaction(function () use ($data, $perms) {
            foreach (self::EDITABLE as $role) {
                RolePermission::where('role', $role)->where('permission', 'like', 'scope:%')->delete();
                RolePermission::create(['role' => $role, 'permission' => 'scope:'.$data['scope'][$role], 'allowed' => true]);
                foreach (config('crm.permissions') as $perm => $def) {
                    if ($perm === 'scope') {
                        continue;
                    }
                    RolePermission::updateOrCreate(['role' => $role, 'permission' => $perm], ['allowed' => ! empty($perms[$role][$perm])]);
                }
            }
        });
        Access::forget();
        Audit::log('roles.updated', null, ['before' => $before, 'after' => Access::matrix()]);

        return back()->with('status', 'Role permissions saved. They apply from the next page load.');
    }
}
