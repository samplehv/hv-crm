<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Target extends Model
{
    protected $fillable = ['value', 'orders'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'orders' => 'integer'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
