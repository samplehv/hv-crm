<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Guarantee extends Model
{
    protected $fillable = ['kind', 'amount', 'mode', 'bank', 'number', 'issued_on', 'due_on', 'status'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'amount' => 'integer'];
    }

    public const STATUS = ['active' => 'Active', 'refunded' => 'Refunded', 'released' => 'Released', 'forfeited' => 'Forfeited'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }

    public function daysLeft(): ?int
    {
        return $this->due_on ? (int) today()->diffInDays($this->due_on, false) : null;
    }
}
