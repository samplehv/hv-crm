<?php

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return $user->can('view', $quote->project);
    }

    public function update(User $user, Quote $quote): bool
    {
        return $quote->isEditable() && $user->can('update', $quote->project);
    }

    public function submit(User $user, Quote $quote): bool
    {
        return $quote->isEditable() && $user->can('update', $quote->project);
    }

    /** Only approved (or already sent) quotes leave HV, by people who can work on the project. */
    public function email(User $user, Quote $quote): bool
    {
        return in_array($quote->status, ['approved', 'sent'], true)
            && $user->hasPerm('quotes.email')
            && $user->can('update', $quote->project);
    }

    /** Nobody approves their own quote. */
    public function approve(User $user, Quote $quote): bool
    {
        return $quote->status === 'pending'
            && $user->hasPerm('quotes.approve')
            && $quote->created_by !== $user->id
            && $user->can('view', $quote->project);
    }
}
