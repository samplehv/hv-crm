<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\Project;
use App\Models\User;

/** Documents follow their project: see it to download, edit it to upload; only director/admin remove. */
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        return $document->project !== null && $user->can('view', $document->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $user->can('update', $project);
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->is_active && $user->isSuper() && $this->view($user, $document);
    }
}
