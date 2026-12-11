<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    protected $fillable = ['type', 'outcome', 'body', 'contact_id', 'lat', 'lng'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }

    public function isSystem(): bool
    {
        return in_array($this->type, ['stage', 'approval', 'system'], true);
    }

    public function typeLabel(): string
    {
        return config('crm.activity_types')[$this->type] ?? ucfirst($this->type);
    }
}
