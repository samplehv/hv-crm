<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

class ClientPolicy
{
    public function view(User $user, Client $client): bool
    {
        return $user->is_active && Client::visibleTo($user)->whereKey($client->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasPerm('clients.edit');
    }

    public function update(User $user, Client $client): bool
    {
        return $this->view($user, $client) && $client->isEditableBy($user);
    }
}
