<?php

namespace App\Policies;

use App\Models\ServiceTicket;
use App\Models\User;

class ServiceTicketPolicy
{
    public function view(User $user, ServiceTicket $record): bool
    {
        return $user->is_active && ServiceTicket::visibleTo($user)->whereKey($record->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->hasPerm('service.edit');
    }

    public function update(User $user, ServiceTicket $record): bool
    {
        return $this->create($user) && $this->view($user, $record);
    }
}
