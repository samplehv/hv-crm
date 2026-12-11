<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only. The database also blocks UPDATE and DELETE with a trigger. */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log is append-only.'));
        static::deleting(fn () => throw new LogicException('Audit log is append-only.'));
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
