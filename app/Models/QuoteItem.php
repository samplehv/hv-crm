<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteItem extends Model
{
    protected $fillable = ['section', 'description', 'make', 'hsn', 'unit', 'qty', 'rate', 'cost', 'gst_pct', 'position', 'product_id'];

    protected $casts = ['qty' => 'float', 'rate' => 'integer', 'cost' => 'integer', 'gst_pct' => 'float'];
}
