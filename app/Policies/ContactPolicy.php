<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    public function view(User $user, Contact $contact): bool
    {
        return $user->is_active && Contact::visibleTo($user)->whereKey($contact->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasPerm('clients.edit');
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact) && $contact->isEditableBy($user);
    }

    /** DPDP erasure is admin/director only. */
    public function erase(User $user, Contact $contact): bool
    {
        return $user->is_active && $user->isSuper() && ! $contact->erased_at;
    }
}
