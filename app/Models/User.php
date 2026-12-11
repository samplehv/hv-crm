<?php

namespace App\Models;

use App\Support\Access;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // role, branch_id and is_active are never mass-assignable: only the admin
    // Users screen sets them, explicitly.
    protected $fillable = ['name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token'];

    public function alerts(): HasMany { return $this->hasMany(Alert::class)->latest('id'); }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isSuper(): bool
    {
        return in_array($this->role, config('crm.super_roles'), true);
    }

    public function needsLoginCode(): bool
    {
        return $this->isSuper();
    }

    public function hasPerm(string $permission): bool
    {
        return Access::allows($this, $permission);
    }

    public function scope(): string
    {
        return Access::scope($this);
    }

    public function roleLabel(): string
    {
        return config('crm.roles')[$this->role] ?? $this->role;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    public function shortName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));

        return count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $this->name;
    }
}
