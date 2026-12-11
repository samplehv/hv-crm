<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustedDevice extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'label', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];
}
