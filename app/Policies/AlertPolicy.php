<?php

namespace App\Policies;

use App\Models\Alert;
use App\Models\User;

class AlertPolicy
{
    /** Alerts are personal: only the person they were made for. */
    public function view(User $user, Alert $alert): bool
    {
        return $user->is_active && $alert->user_id === $user->id;
    }
}
