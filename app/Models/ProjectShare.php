<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectShare extends Model
{
    protected $fillable = ['user_id', 'can_edit'];

    protected $casts = ['can_edit' => 'boolean'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function grantor(): BelongsTo { return $this->belongsTo(User::class, 'granted_by'); }
}
