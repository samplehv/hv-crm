<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\LoginCode;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', ['users' => User::with('branch')->orderBy('is_active', 'desc')->orderBy('name')->get()]);
    }

    public function create()
    {
        $u = new User();
        $u->role = 'sales_engineer';

        return view('admin.users.form', ['u' => $u, 'branches' => Branch::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $this->normaliseEmail($request);
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', self::passwordRule()],
        ]);
        $u = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null, 'password' => $data['password']]);
        $this->applyAccess($u, $data, $request);
        $u->save();
        Audit::log('user.created', $u, ['role' => $u->role, 'branch_id' => $u->branch_id, 'active' => $u->is_active]);

        return redirect()->route('admin.users.index')->with('status', $u->name.' added.');
    }

    public function edit(User $user)
    {
        return view('admin.users.form', ['u' => $user, 'branches' => Branch::orderBy('name')->get(), 'devices' => TrustedDevice::where('user_id', $user->id)->where('expires_at', '>', now())->count()]);
    }

    public function update(Request $request, User $user)
    {
        $this->normaliseEmail($request);
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
        ]);
        if ($user->id === $request->user()->id && ($data['role'] !== $user->role || ! $request->boolean('is_active'))) {
            throw ValidationException::withMessages(['role' => 'You can’t change your own role or turn off your own account. Ask another admin.']);
        }
        $before = ['role' => $user->role, 'branch_id' => $user->branch_id, 'active' => $user->is_active];
        DB::transaction(function () use ($user, $data, $request, $before) {
            $user->fill(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'phone' => $data['phone'] ?? null]);
            $this->applyAccess($user, $data, $request);
            $this->keepOneSuper($user);
            $user->save();
            // Any change to role, branch or active state signs them out everywhere
            // and voids pending codes, so new rights start from a fresh sign-in;
            // a role change or deactivation also drops trusted devices (F-27).
            $roleChanged = $user->role !== $before['role'];
            if ($roleChanged || (string) $user->branch_id !== (string) $before['branch_id'] || $user->is_active !== $before['active']) {
                $this->signOutEverywhere($user, $roleChanged || ! $user->is_active);
            }
            Audit::log('user.updated', $user, ['before' => $before, 'after' => ['role' => $user->role, 'branch_id' => $user->branch_id, 'active' => $user->is_active]]);
        });

        return redirect()->route('admin.users.index')->with('status', 'Saved.');
    }

    public function resetPassword(Request $request, User $user)
    {
        $data = $request->validate(['password' => ['required', 'confirmed', self::passwordRule()]]);
        $user->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        $this->signOutEverywhere($user, true);
        Audit::log('user.password_reset', $user);

        return back()->with('status', 'Password changed and all their sessions signed out. Share the new password in person or by phone, never by email.');
    }

    public function clearDevices(User $user)
    {
        TrustedDevice::where('user_id', $user->id)->delete();
        Audit::log('user.devices_cleared', $user);

        return back()->with('status', 'Trusted devices cleared. They will need an email code next time.');
    }

    private function normaliseEmail(Request $request): void
    {
        // Lower-case before the unique check, so a mixed-case duplicate is caught
        // by validation and not by the database index (F-28).
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
    }

    private function signOutEverywhere(User $user, bool $dropDevices): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        LoginCode::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
        if ($dropDevices) {
            TrustedDevice::where('user_id', $user->id)->delete();
        }
    }

    public static function passwordRule(): Password
    {
        $rule = Password::min(12)->max(128);

        return app()->environment('production') ? $rule->uncompromised() : $rule;
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s-]{10,16}$/'],
            'role' => ['required', Rule::in(array_keys(config('crm.roles')))],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    private function applyAccess(User $u, array $data, Request $request): void
    {
        $u->role = $data['role'];
        $u->branch_id = $data['branch_id'] ?? null;
        $u->is_active = $request->boolean('is_active');
        if (in_array($u->role, ['sales_manager', 'sales_engineer'], true) && ! $u->branch_id) {
            throw ValidationException::withMessages(['branch_id' => 'Sales managers and engineers need a branch.']);
        }
    }

    private function keepOneSuper(User $u): void
    {
        $others = User::whereKeyNot($u->id)->whereIn('role', config('crm.super_roles'))->where('is_active', true)->count();
        if ($others === 0 && (! $u->isSuper() || ! $u->is_active)) {
            throw ValidationException::withMessages(['role' => 'Keep at least one active admin or director.']);
        }
    }
}
