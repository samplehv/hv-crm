<?php

namespace App\Policies;

use App\Models\AmcContract;
use App\Models\User;

class AmcContractPolicy
{
    public function view(User $user, AmcContract $record): bool
    {
        return $user->is_active && AmcContract::visibleTo($user)->whereKey($record->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->hasPerm('service.edit');
    }

    public function update(User $user, AmcContract $record): bool
    {
        return $this->create($user) && $this->view($user, $record);
    }
}
