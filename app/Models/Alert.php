<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    protected $fillable = ['kind', 'dedupe_key', 'project_id', 'title', 'detail', 'urgent'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'emailed_at' => 'datetime', 'urgent' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
}
