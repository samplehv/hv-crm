<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataRequest extends Model
{
    protected $fillable = ['kind', 'note', 'due_on'];

    protected $casts = ['due_on' => 'date', 'closed_at' => 'datetime'];

    public const KINDS = ['access' => 'Access', 'correction' => 'Correction', 'erasure' => 'Erasure', 'withdrawal' => 'Consent withdrawal'];

    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function logger(): BelongsTo { return $this->belongsTo(User::class, 'logged_by'); }
}
