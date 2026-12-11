<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['field', 'old_value', 'new_value', 'user_id'];

    protected $casts = ['created_at' => 'datetime'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
