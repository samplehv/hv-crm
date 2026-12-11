<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavedView extends Model
{
    /** Filters a saved view may hold: the same ones the Projects screen accepts. */
    public const KEYS = ['view', 'pipeline', 'stage', 'owner', 'q', 'layout'];

    public const MAX_PER_USER = 12;

    protected $fillable = ['name', 'params'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }
}
