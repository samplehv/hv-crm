<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Price list item. Cost is shown only to people with quotes.margin. */
class Product extends Model
{
    protected $fillable = ['code', 'name', 'make', 'section', 'unit', 'hsn', 'gst_pct', 'rate', 'active'];

    protected $hidden = ['cost'];

    protected function casts(): array
    {
        return ['rate' => 'integer', 'cost' => 'integer', 'gst_pct' => 'float', 'active' => 'boolean'];
    }
}
