<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function view(User $user, Task $task): bool
    {
        return $user->is_active && Task::visibleTo($user)->whereKey($task->id)->exists();
    }

    public function update(User $user, Task $task): bool
    {
        if (! $this->view($user, $task)) {
            return false;
        }
        if ($user->scope() === 'all' || $task->assignee_id === $user->id || $task->created_by === $user->id) {
            return true;
        }

        return $user->scope() === 'branch' && $user->branch_id !== null && $task->branch_id === $user->branch_id;
    }
}
