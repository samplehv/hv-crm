<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->is_active && $project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPerm('projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->view($user, $project) && $project->isEditableBy($user);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->update($user, $project) && $user->hasPerm('projects.delete');
    }

    public function share(User $user, Project $project): bool
    {
        if (! $user->hasPerm('projects.share') || ! $this->view($user, $project)) {
            return false;
        }
        if ($user->isSuper()) {
            return true;
        }

        // A manager shares only projects of their own branch.
        return $user->branch_id !== null && $project->branch_id === $user->branch_id;
    }

    public function reassign(User $user, Project $project): bool
    {
        return $this->update($user, $project) && $user->hasPerm('projects.reassign');
    }
}
